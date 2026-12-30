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
        $rootDueDate = isset($data['due_date'])
            ? Carbon::parse($data['due_date'])->startOfDay()
            : $reservedDate->copy()->addDays(14);

        $this->assertNotBefore($rootDueDate, $reservedDate, 'due_date', 'due_date must not be before reserved_at date');

        $orderId = DB::transaction(function () use ($userId, $data, $reservedAt, $reservedDate, $rootDueDate, $language) {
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
                $dueDate = $this->resolveDueDate($reservedDate, $rootDueDate, $item['due_date']);
                $this->assertNotBefore(
                    $dueDate,
                    $reservedDate,
                    'items.'.$item['index'].'.due_date',
                    'due_date must not be before reserved_at date'
                );
                $priceCents = Helper::toCents($book->price);
                $totalCents += $priceCents;

                $preparedItems[] = [
                    'book_id' => $item['book_id'],
                    'borrow_price' => Helper::fromCents($priceCents),
                    'due_date' => $dueDate,
                ];
            }

            $this->assertSufficientDeposit($user, $totalCents);
            $this->chargeDeposit($user, $totalCents);

            foreach ($preparedItems as $prepared) {
                $this->reserveBook($books->get($prepared['book_id']));
            }

            $latestDueDate = $this->latestDueDate($preparedItems) ?? $rootDueDate;

            $order = BorrowOrder::create([
                'user_id' => $userId,
                'status' => BorrowOrderStatus::Preparing,
                'due_date' => $latestDueDate->toDateString(),
                'is_paid' => true,
                'reserved_at' => $reservedAt,
                'picked_up_at' => null,
            ]);

            foreach ($preparedItems as $prepared) {
                BorrowingItem::create([
                    'borrow_order_id' => $order->id,
                    'book_id' => $prepared['book_id'],
                    'borrow_price' => $prepared['borrow_price'],
                    'due_date' => $prepared['due_date']->toDateString(),
                    'is_returned' => false,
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

            if ($bookId < 1) {
                throw new ApiException('book_id is required', 422, [
                    'book_id' => ['book_id is required'],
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
            $this->assertBooksAvailable($books, [['index' => 0, 'book_id' => $bookId]], $language);

            $reservedDate = $order->reserved_at
                ? $order->reserved_at->copy()->startOfDay()
                : now()->startOfDay();
            $itemDueDate = null;
            if (array_key_exists('due_date', $data) && $data['due_date'] !== null && $data['due_date'] !== '') {
                $itemDueDate = Carbon::parse($data['due_date'])->startOfDay();
                $this->assertNotBefore(
                    $itemDueDate,
                    $reservedDate,
                    'due_date',
                    'due_date must not be before reserved_at date'
                );
            }
            $rootDueDate = $order->due_date ? $order->due_date->copy()->startOfDay() : null;
            $dueDate = $this->resolveDueDate($reservedDate, $rootDueDate, $itemDueDate);

            $book = $books->get($bookId);
            $costCents = Helper::toCents($book->price);
            $this->assertSufficientDeposit($user, $costCents);
            $this->chargeDeposit($user, $costCents);
            $this->reserveBook($book);

            BorrowingItem::create([
                'borrow_order_id' => $order->id,
                'book_id' => $bookId,
                'borrow_price' => Helper::fromCents($costCents),
                'due_date' => $dueDate->toDateString(),
                'is_returned' => false,
            ]);

            $latestDueDate = $this->latestDueDate(
                $order->items()->get()->map(fn (BorrowingItem $item) => [
                    'due_date' => $item->due_date !== null
                        ? Carbon::parse($item->due_date)->startOfDay()
                        : null,
                ])->all()
            );

            if ($latestDueDate !== null) {
                $order->update(['due_date' => $latestDueDate->toDateString()]);
            }
        });

        return OrderDTO::fromModel($this->loadOrder($orderId), $language)->toArray();
    }

    public function returnItems(
        int $userId,
        int $orderId,
        array $data,
        string $language,
        bool $isAdmin = false
    ): array {
        DB::transaction(function () use ($userId, $orderId, $data, $isAdmin) {
            $order = BorrowOrder::whereKey($orderId)->lockForUpdate()->first();

            if (! $order) {
                throw new ApiException('Order not found by ID', 404);
            }

            if (! $isAdmin && (int) $order->user_id !== $userId) {
                throw new ApiException('Order does not belong to this user', 403);
            }

            $allItems = $order->items()->get()->keyBy('id');
            $targetIds = [];

            if (array_key_exists('item_id', $data) && $data['item_id'] !== null) {
                $targetIds[] = (int) $data['item_id'];
            }

            if (array_key_exists('item_ids', $data) && is_array($data['item_ids'])) {
                foreach ($data['item_ids'] as $itemId) {
                    $targetIds[] = (int) $itemId;
                }
            }

            if ($targetIds === []) {
                $targetItems = $allItems->values()->all();
            } else {
                $targetItems = [];
                foreach (array_unique($targetIds) as $itemId) {
                    $item = $allItems->get($itemId);
                    if (! $item) {
                        throw new ApiException('Order item not found by ID: '.$itemId, 404);
                    }
                    $targetItems[] = $item;
                }
            }

            $books = $this->lockBooks(array_map(fn (BorrowingItem $item) => (int) $item->book_id, $targetItems));

            foreach ($targetItems as $item) {
                if ($item->is_returned) {
                    continue;
                }

                $book = $books->get((int) $item->book_id);
                if ($book) {
                    $this->releaseBook($book);
                }

                $item->update(['is_returned' => true]);
            }

            $this->completeOrderIfAllReturned($order);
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
                $rootDueDate = Carbon::parse($data['due_date'])->startOfDay();
                $this->assertNotBefore($rootDueDate, $reservedDate, 'due_date', 'due_date must not be before reserved_at date');
                $oldOrderDueDate = $order->due_date?->toDateString();

                foreach ($order->items()->get() as $orderItem) {
                    $currentDueDate = $orderItem->due_date?->toDateString();
                    $shouldApply = $currentDueDate === null
                        || ($oldOrderDueDate !== null && $currentDueDate === $oldOrderDueDate);

                    if ($shouldApply) {
                        $orderItem->update(['due_date' => $rootDueDate->toDateString()]);
                    }
                }

                $latestItemDueDate = $this->latestDueDate(
                    $order->items()->get()->map(fn (BorrowingItem $item) => [
                        'due_date' => $item->due_date !== null
                            ? Carbon::parse($item->due_date)->startOfDay()
                            : null,
                    ])->all()
                );

                $updates['due_date'] = ($latestItemDueDate ?? $rootDueDate)->toDateString();
            }

            if ($isAdmin && $isPaidProvided) {
                $updates['is_paid'] = filter_var($data['is_paid'], FILTER_VALIDATE_BOOLEAN);
            }

            if ($statusProvided && $requestedStatus !== null) {
                $newStatus = $requestedStatus;

                if ($newStatus !== $oldStatus) {
                    if ($oldStatus === BorrowOrderStatus::Preparing && $newStatus === BorrowOrderStatus::Received) {
                        $updates['status'] = BorrowOrderStatus::Received->value;
                        if ($order->picked_up_at === null) {
                            $updates['picked_up_at'] = now();
                        }
                    } elseif ($newStatus === BorrowOrderStatus::Completed) {
                        $items = $order->items()->get();
                        if ($items->isEmpty() || ! $items->every(fn (BorrowingItem $item) => (bool) $item->is_returned)) {
                            throw new ApiException('Cannot complete order until all items are returned', 422);
                        }
                        $updates['status'] = BorrowOrderStatus::Completed->value;
                    } else {
                        throw new ApiException(
                            'Invalid status transition from '.$oldStatus->name.' to '.$newStatus->name,
                            400
                        );
                    }
                }
            }

            if (! empty($updates)) {
                $order->update($updates);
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
     * @param  array<int, array{index: int|string, book_id: int, due_date: Carbon|null}>  $items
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
            if (! $book->is_active || (int) $book->active_quantity < 1) {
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

    private function reserveBook(Book $book): void
    {
        $book->active_quantity = max(0, (int) $book->active_quantity - 1);
        $book->borrowed_quantity = (int) $book->borrowed_quantity + 1;
        $book->quantity = (int) $book->active_quantity + (int) $book->borrowed_quantity;
        $book->save();
    }

    private function releaseBook(Book $book): void
    {
        $book->active_quantity = (int) $book->active_quantity + 1;
        $book->borrowed_quantity = max(0, (int) $book->borrowed_quantity - 1);
        $book->quantity = (int) $book->active_quantity + (int) $book->borrowed_quantity;
        $book->save();
    }

    private function completeOrderIfAllReturned(BorrowOrder $order): void
    {
        $status = $order->status instanceof BorrowOrderStatus
            ? $order->status
            : BorrowOrderStatus::from((int) $order->status);

        if ($status === BorrowOrderStatus::Completed) {
            return;
        }

        $items = $order->items()->get();

        if ($items->isNotEmpty() && $items->every(fn (BorrowingItem $item) => (bool) $item->is_returned)) {
            $order->update(['status' => BorrowOrderStatus::Completed->value]);
        }
    }

    /**
     * Validate requested items and normalize them.
     *
     * @return array<int, array{index: int|string, book_id: int, due_date: Carbon|null}>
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

            if (array_key_exists('quantity', $item) && $item['quantity'] !== null && (int) $item['quantity'] !== 1) {
                throw new ApiException('Each item represents one borrowed copy; quantity must be 1 or omitted', 422, [
                    'items.'.$index.'.quantity' => ['Each item represents a single copy'],
                ]);
            }

            $bookId = (int) $item['book_id'];

            if (isset($seenBookIds[$bookId])) {
                throw new ApiException('Duplicate book_id in request: '.$bookId, 422, [
                    'items.'.$index.'.book_id' => ['Duplicate book_id in request'],
                ]);
            }
            $seenBookIds[$bookId] = true;

            $dueDate = null;
            if (array_key_exists('due_date', $item) && $item['due_date'] !== null && $item['due_date'] !== '') {
                $dueDate = Carbon::parse($item['due_date'])->startOfDay();
            }

            $normalized[] = [
                'index' => $index,
                'book_id' => $bookId,
                'due_date' => $dueDate,
            ];
        }

        return $normalized;
    }

    private function resolveDueDate(Carbon $reservedDate, ?Carbon $rootDueDate, ?Carbon $itemDueDate): Carbon
    {
        if ($itemDueDate !== null) {
            return $itemDueDate;
        }

        if ($rootDueDate !== null) {
            return $rootDueDate;
        }

        return $reservedDate->copy()->addDays(14);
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

    /**
     * @param  array<int, array{due_date: Carbon|null}>  $items
     */
    private function latestDueDate(array $items): ?Carbon
    {
        $latest = null;

        foreach ($items as $item) {
            $dueDate = $item['due_date'] ?? null;
            if ($dueDate instanceof Carbon && ($latest === null || $dueDate->gt($latest))) {
                $latest = $dueDate;
            }
        }

        return $latest;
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
