<?php

namespace App\Services;

use App\DTOs\OrderDTO;
use App\Enums\BorrowOrderStatus;
use App\Exceptions\ApiException;
use App\Models\Book;
use App\Models\BorrowingItem;
use App\Models\BorrowOrder;
use App\Models\User;
use App\Support\Helper;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class OrderService
{
    public function listOrders(int $userId, mixed $statusFilter, string $language): array
    {
        $status = $this->parseStatusFilter($statusFilter);

        $orders = BorrowOrder::with(['items.book.category'])
            ->where('user_id', $userId)
            ->when($status !== null, fn ($q) => $q->where('status', $status->value))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        return $orders
            ->map(fn (BorrowOrder $order) => OrderDTO::fromModel($order, $language)->toArray())
            ->all();
    }

    public function listAllOrders(?BorrowOrderStatus $status = null, string $language = 'en'): array
    {
        $orders = BorrowOrder::with(['user', 'items.book.category'])
            ->when($status !== null, fn ($q) => $q->where('status', $status->value))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        return $orders
            ->map(function (BorrowOrder $order) use ($language) {
                $data = OrderDTO::fromModel($order, $language)->toArray();
                $data['user'] = $order->user ? [
                    'user_id' => (int) $order->user->id,
                    'name' => (string) $order->user->name,
                    'phone' => (string) $order->user->phone,
                ] : null;

                return $data;
            })
            ->all();
    }

    public function getOrder(int $userId, int $orderId, string $language, bool $isAdmin = false): array
    {
        $order = $this->findOrder($orderId, $userId, ['items.book.category'], $isAdmin);

        return OrderDTO::fromModel($order, $language)->toArray();
    }

    public function createOrder(int $userId, array $data, string $language): array
    {
        $reservedAt = isset($data['reserved_at']) ? Carbon::parse($data['reserved_at']) : now();
        $reservedDate = $reservedAt->copy()->startOfDay();
        $dueDate = isset($data['due_date'])
            ? Carbon::parse($data['due_date'])->startOfDay()
            : $reservedDate->copy()->addDays(14);

        $this->assertNotBefore($dueDate, $reservedDate, 'due_date', 'due_date must not be before reserved_at date');

        $orderId = DB::transaction(function () use ($userId, $data, $reservedAt, $dueDate, $language) {
            $items = $this->normalizeItems($data['items'] ?? []);
            $user = $this->lockUser($userId);

            if ($user->isAdmin()) {
                throw new ApiException('Admin accounts cannot borrow books', 403);
            }

            $bookIds = array_map(fn (array $item) => $item['book_id'], $items);
            $books = $this->lockBooks($bookIds);
            $this->assertBooksAvailable($books, $items, $language);

            $preparedItems = [];
            $totalCents = 0;

            foreach ($items as $item) {
                $book = $books->get($item['book_id']);
                $quantity = $item['quantity'];
                $priceCents = Helper::toCents($book->price) * $quantity;
                $totalCents += $priceCents;

                $preparedItems[] = [
                    'book_id' => $item['book_id'],
                    'quantity' => $quantity,
                    'borrow_price' => Helper::fromCents(Helper::toCents($book->price)),
                ];
            }

            $this->assertSufficientDeposit($user, $totalCents);
            $this->chargeDeposit($user, $totalCents);

            foreach ($preparedItems as $prepared) {
                $this->reserveBook($books->get($prepared['book_id']), $prepared['quantity']);
            }

            $order = BorrowOrder::create([
                'user_id' => $userId,
                'status' => BorrowOrderStatus::Preparing,
                'due_date' => $dueDate->toDateString(),
                'is_paid' => true,
                'reserved_at' => $reservedAt,
                'picked_up_at' => null,
            ]);

            foreach ($preparedItems as $prepared) {
                BorrowingItem::create([
                    'borrow_order_id' => $order->id,
                    'book_id' => $prepared['book_id'],
                    'quantity' => $prepared['quantity'],
                    'borrow_price' => $prepared['borrow_price'],
                ]);
            }

            return $order->id;
        });

        return OrderDTO::fromModel($this->loadOrder($orderId), $language)->toArray();
    }

    public function addItemToOrder(
        int $userId,
        int $orderId,
        array $data,
        string $language,
        bool $isAdmin = false
    ): array {
        DB::transaction(function () use ($userId, $orderId, $data, $language, $isAdmin) {
            $order = BorrowOrder::whereKey($orderId)->lockForUpdate()->first();

            if (! $order) {
                throw new ApiException('Order not found by ID', 404);
            }

            if (! $isAdmin && (int) $order->user_id !== $userId) {
                throw new ApiException('Order does not belong to this user', 403);
            }

            $status = $order->status instanceof BorrowOrderStatus
                ? $order->status
                : BorrowOrderStatus::from((int) $order->status);

            if ($status !== BorrowOrderStatus::Preparing) {
                throw new ApiException('Items can only be added while the order is Preparing', 400);
            }

            $bookId = (int) ($data['book_id'] ?? 0);
            $quantity = (int) ($data['quantity'] ?? 1);

            if ($bookId < 1) {
                throw new ApiException('book_id is required', 422, [
                    'book_id' => ['book_id is required'],
                ]);
            }

            if ($quantity < 1) {
                throw new ApiException('quantity must be at least 1', 422, [
                    'quantity' => ['quantity must be at least 1'],
                ]);
            }

            if ($order->items()->where('book_id', $bookId)->exists()) {
                throw new ApiException('Book already exists in this order', 409, [
                    'book_id' => ['Book already exists in this order'],
                ]);
            }

            $user = $this->lockUser((int) $order->user_id);

            if ($user->isAdmin()) {
                throw new ApiException('Admin accounts cannot borrow books', 403);
            }

            $books = $this->lockBooks([$bookId]);
            $this->assertBooksAvailable($books, [['index' => 0, 'book_id' => $bookId, 'quantity' => $quantity]], $language);

            $book = $books->get($bookId);
            $costCents = Helper::toCents($book->price) * $quantity;
            $this->assertSufficientDeposit($user, $costCents);
            $this->chargeDeposit($user, $costCents);
            $this->reserveBook($book, $quantity);

            BorrowingItem::create([
                'borrow_order_id' => $order->id,
                'book_id' => $bookId,
                'quantity' => $quantity,
                'borrow_price' => Helper::fromCents(Helper::toCents($book->price)),
            ]);
        });

        return OrderDTO::fromModel($this->loadOrder($orderId), $language)->toArray();
    }

    public function completeOrder(
        int $userId,
        int $orderId,
        string $language,
        bool $isAdmin = false
    ): array {
        DB::transaction(function () use ($userId, $orderId, $isAdmin) {
            $order = BorrowOrder::whereKey($orderId)->lockForUpdate()->first();

            if (! $order) {
                throw new ApiException('Order not found by ID', 404);
            }

            if (! $isAdmin && (int) $order->user_id !== $userId) {
                throw new ApiException('Order does not belong to this user', 403);
            }

            $this->transitionToCompleted($order);
        });

        return OrderDTO::fromModel($this->loadOrder($orderId), $language)->toArray();
    }

    public function updateOrder(int $userId, array $data, string $language, bool $isAdmin = false): array
    {
        $orderId = (int) ($data['order_id'] ?? 0);

        if ($orderId < 1) {
            throw new ApiException('order_id is required', 422, [
                'order_id' => ['order_id is required'],
            ]);
        }

        if (! $isAdmin && (array_key_exists('status', $data) || array_key_exists('is_paid', $data))) {
            throw new ApiException('Only admins can change status or is_paid', 403);
        }

        $dueDateProvided = array_key_exists('due_date', $data) && $data['due_date'] !== null;
        $statusProvided = array_key_exists('status', $data) && $data['status'] !== null;
        $isPaidProvided = array_key_exists('is_paid', $data) && $data['is_paid'] !== null;

        if (! $dueDateProvided && ! $statusProvided && ! $isPaidProvided) {
            throw new ApiException('No changes provided', 422);
        }

        $requestedStatus = $statusProvided
            ? $this->parseStatusFilter($data['status'], 'Invalid status value')
            : null;

        DB::transaction(function () use (
            $orderId,
            $userId,
            $isAdmin,
            $data,
            $dueDateProvided,
            $isPaidProvided,
            $statusProvided,
            $requestedStatus
        ) {
            $order = BorrowOrder::whereKey($orderId)->lockForUpdate()->first();

            if (! $order) {
                throw new ApiException('Order not found by ID', 404);
            }

            if (! $isAdmin && (int) $order->user_id !== $userId) {
                throw new ApiException('Order does not belong to this user', 403);
            }

            $oldStatus = $order->status instanceof BorrowOrderStatus
                ? $order->status
                : BorrowOrderStatus::from((int) $order->status);

            if ($dueDateProvided && $oldStatus !== BorrowOrderStatus::Preparing) {
                throw new ApiException('due_date can only be modified while the order is Preparing', 400);
            }

            $reservedAt = $order->reserved_at ? $order->reserved_at->copy() : now();
            $reservedDate = $reservedAt->copy()->startOfDay();
            $updates = [];

            if ($dueDateProvided) {
                $dueDate = Carbon::parse($data['due_date'])->startOfDay();
                $this->assertNotBefore($dueDate, $reservedDate, 'due_date', 'due_date must not be before reserved_at date');
                $updates['due_date'] = $dueDate->toDateString();
            }

            if ($isAdmin && $isPaidProvided) {
                $updates['is_paid'] = filter_var($data['is_paid'], FILTER_VALIDATE_BOOLEAN);
            }

            if (! empty($updates)) {
                $order->update($updates);
            }

            if ($statusProvided && $requestedStatus !== null && $requestedStatus !== $oldStatus) {
                $this->applyStatusTransition($order, $requestedStatus);
            }
        });

        return OrderDTO::fromModel($this->loadOrder($orderId), $language)->toArray();
    }

    public function parseStatusFilter(mixed $status, string $errorMessage = 'Invalid order status filter'): ?BorrowOrderStatus
    {
        if ($status === null || $status === '') {
            return null;
        }

        $enum = null;

        if (is_int($status) || (is_string($status) && preg_match('/^\d+$/', trim($status)))) {
            $enum = BorrowOrderStatus::tryFrom((int) $status);
        } elseif (is_string($status)) {
            $needle = strtolower(trim($status));

            foreach (BorrowOrderStatus::cases() as $case) {
                if (strtolower($case->name) === $needle) {
                    $enum = $case;
                    break;
                }
            }
        }

        if (! $enum) {
            throw new ApiException($errorMessage, 422, [
                'status' => [$errorMessage],
            ]);
        }

        return $enum;
    }

    /**
     * @param  array<int, array{index: int|string, book_id: int, quantity: int}>  $items
     */
    private function assertBooksAvailable(Collection $books, array $items, string $language): void
    {
        foreach ($items as $item) {
            if (! $books->has($item['book_id'])) {
                throw new ApiException('Book not found by ID: '.$item['book_id'], 404);
            }
        }

        $unavailable = [];
        foreach ($items as $item) {
            $book = $books->get($item['book_id']);
            $requestedQuantity = (int) ($item['quantity'] ?? 1);

            if (! $book->is_active || (int) $book->active_quantity < $requestedQuantity) {
                $unavailable[$item['index']] = (string) Helper::localized($book, 'name', $language);
            }
        }

        if ($unavailable !== []) {
            $names = array_values(array_unique(array_values($unavailable)));
            $errors = ['unavailable_books' => $names];

            foreach ($unavailable as $index => $name) {
                $errors['items.'.$index.'.book_id'] = ['Book is not available: '.$name];
            }

            throw new ApiException('Unavailable book(s): '.implode(', ', $names), 409, $errors);
        }
    }

    private function assertSufficientDeposit(User $user, int $costCents): void
    {
        $depositCents = Helper::toCents($user->deposit ?? 0);

        if ($depositCents < $costCents) {
            throw new ApiException(
                'Insufficient deposit: required '.Helper::fromCents($costCents).', available '.Helper::fromCents($depositCents),
                422,
                ['deposit' => ['Insufficient deposit to cover the order cost']]
            );
        }
    }

    private function chargeDeposit(User $user, int $costCents): void
    {
        $newDepositCents = Helper::toCents($user->deposit ?? 0) - $costCents;
        $user->deposit = Helper::fromCents(max(0, $newDepositCents));
        $user->save();
    }

    private function reserveBook(Book $book, int $quantity): void
    {
        $book->active_quantity = max(0, (int) $book->active_quantity - $quantity);
        $book->borrowed_quantity = (int) $book->borrowed_quantity + $quantity;
        $book->save();
    }

    private function releaseBook(Book $book, int $quantity): void
    {
        $releaseQuantity = min($quantity, (int) $book->borrowed_quantity);
        $book->active_quantity = (int) $book->active_quantity + $releaseQuantity;
        $book->borrowed_quantity = max(0, (int) $book->borrowed_quantity - $releaseQuantity);
        $book->save();
    }

    private function applyStatusTransition(BorrowOrder $order, BorrowOrderStatus $newStatus): void
    {
        $oldStatus = $order->status instanceof BorrowOrderStatus
            ? $order->status
            : BorrowOrderStatus::from((int) $order->status);

        if ($newStatus === BorrowOrderStatus::Sending) {
            if ($oldStatus !== BorrowOrderStatus::Preparing) {
                throw new ApiException(
                    'Invalid status transition from '.$oldStatus->name.' to '.$newStatus->name,
                    400
                );
            }

            $order->update(['status' => BorrowOrderStatus::Sending->value]);

            return;
        }

        if ($newStatus === BorrowOrderStatus::Received) {
            if ($oldStatus !== BorrowOrderStatus::Sending) {
                throw new ApiException(
                    'Invalid status transition from '.$oldStatus->name.' to '.$newStatus->name,
                    400
                );
            }

            $updates = ['status' => BorrowOrderStatus::Received->value];
            if ($order->picked_up_at === null) {
                $updates['picked_up_at'] = now();
            }
            $order->update($updates);

            return;
        }

        if ($newStatus === BorrowOrderStatus::Completed) {
            $this->transitionToCompleted($order, $oldStatus);

            return;
        }

        throw new ApiException(
            'Invalid status transition from '.$oldStatus->name.' to '.$newStatus->name,
            400
        );
    }

    private function transitionToCompleted(BorrowOrder $order, ?BorrowOrderStatus $oldStatus = null): void
    {
        $oldStatus ??= $order->status instanceof BorrowOrderStatus
            ? $order->status
            : BorrowOrderStatus::from((int) $order->status);

        if ($oldStatus === BorrowOrderStatus::Completed) {
            return;
        }

        if ($oldStatus !== BorrowOrderStatus::Received) {
            throw new ApiException(
                'Invalid status transition from '.$oldStatus->name.' to '.BorrowOrderStatus::Completed->name,
                400
            );
        }

        $items = $order->items()->get();
        $bookIds = $items->pluck('book_id')->map(fn ($id) => (int) $id)->all();
        $books = $this->lockBooks($bookIds);

        foreach ($items as $item) {
            $book = $books->get((int) $item->book_id);
            if ($book) {
                $this->releaseBook($book, (int) $item->quantity);
            }
        }

        $order->update(['status' => BorrowOrderStatus::Completed->value]);
    }

    /**
     * Validate requested items and normalize them.
     *
     * @return array<int, array{index: int|string, book_id: int, quantity: int}>
     */
    private function normalizeItems(array $items): array
    {
        if (count($items) === 0) {
            throw new ApiException('Cannot create an empty order', 422, [
                'items' => ['Cannot create an empty order'],
            ]);
        }

        $seenBookIds = [];
        $normalized = [];

        foreach ($items as $index => $item) {
            if (! is_array($item)) {
                throw new ApiException('Invalid order item at index '.$index, 422, [
                    'items.'.$index => ['Invalid order item'],
                ]);
            }

            if (! isset($item['book_id']) || ! is_numeric($item['book_id']) || (int) $item['book_id'] < 1) {
                throw new ApiException('Each item must include a valid book_id', 422, [
                    'items.'.$index.'.book_id' => ['book_id is required'],
                ]);
            }

            $bookId = (int) $item['book_id'];

            if (isset($seenBookIds[$bookId])) {
                throw new ApiException('Duplicate book_id in request: '.$bookId, 422, [
                    'items.'.$index.'.book_id' => ['Duplicate book_id in request'],
                ]);
            }
            $seenBookIds[$bookId] = true;

            $quantity = 1;
            if (array_key_exists('quantity', $item) && $item['quantity'] !== null && $item['quantity'] !== '') {
                if (! is_numeric($item['quantity']) || (int) $item['quantity'] < 1) {
                    throw new ApiException('quantity must be at least 1', 422, [
                        'items.'.$index.'.quantity' => ['quantity must be at least 1'],
                    ]);
                }
                $quantity = (int) $item['quantity'];
            }

            $normalized[] = [
                'index' => $index,
                'book_id' => $bookId,
                'quantity' => $quantity,
            ];
        }

        return $normalized;
    }

    private function lockUser(int $userId): User
    {
        $user = User::whereKey($userId)->lockForUpdate()->first();

        if (! $user) {
            throw new ApiException('User not found by ID', 404);
        }

        return $user;
    }

    /**
     * @return Collection<int, Book>
     */
    private function lockBooks(array $bookIds): Collection
    {
        $bookIds = array_values(array_unique(array_map('intval', $bookIds)));
        sort($bookIds);

        if ($bookIds === []) {
            return collect();
        }

        return Book::whereIn('id', $bookIds)
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');
    }

    private function assertNotBefore(Carbon $date, Carbon $minDate, string $key, string $message): void
    {
        if ($date->lt($minDate)) {
            throw new ApiException($message, 422, [
                $key => [$message],
            ]);
        }
    }

    private function findOrder(int $orderId, int $userId, array $with = [], bool $isAdmin = false): BorrowOrder
    {
        $order = BorrowOrder::with($with)->find($orderId);

        if (! $order) {
            throw new ApiException('Order not found by ID', 404);
        }

        if (! $isAdmin && (int) $order->user_id !== $userId) {
            throw new ApiException('Order does not belong to this user', 403);
        }

        return $order;
    }

    private function loadOrder(int $orderId): BorrowOrder
    {
        $order = BorrowOrder::with(['items.book.category'])->find($orderId);

        if (! $order) {
            throw new ApiException('Order not found by ID', 404);
        }

        return $order;
    }
}
