<?php

namespace App\Services;

use App\DTOs\OrderDTO;
use App\Enums\BorrowOrderStatus;
use App\Exceptions\ApiException;
use App\Models\Book;
use App\Models\BorrowOrder;
use App\Models\BorrowingItem;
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

        $orderId = DB::transaction(function () use ($userId, $data, $reservedAt, $reservedDate, $rootDueDate) {
            $items = $this->normalizeItems($data['items'] ?? []);

            $bookIds = array_map(fn (array $item) => $item['book_id'], $items);
            $books = $this->lockBooks($bookIds);

            $preparedItems = [];
            foreach ($items as $item) {
                $index = $item['index'];
                $bookId = $item['book_id'];
                $book = $books->get($bookId);

                if (!$book) {
                    throw new ApiException('Book not found by ID: '.$bookId, 404);
                }

                if (!$book->is_active) {
                    throw new ApiException('Book is not available for borrowing', 422, [
                        'items.'.$index.'.book_id' => ['Book is not available for borrowing'],
                    ]);
                }

                $dueDate = $item['due_date'] ?? $rootDueDate;
                $this->assertNotBefore(
                    $dueDate,
                    $reservedDate,
                    'items.'.$index.'.due_date',
                    'due_date must not be before reserved_at date'
                );

                if ((int) $book->quantity < $item['quantity']) {
                    throw new ApiException('Not enough available stock for book ID: '.$bookId, 409, [
                        'items.'.$index.'.quantity' => ['Requested quantity is not available'],
                    ]);
                }

                $preparedItems[] = [
                    'book_id' => $bookId,
                    'quantity' => $item['quantity'],
                    'borrow_price' => (float) $book->price,
                    'due_date' => $dueDate,
                ];
            }

            $latestDueDate = $this->latestDueDate($preparedItems) ?? $rootDueDate;

            $order = BorrowOrder::create([
                'user_id' => $userId,
                'status' => BorrowOrderStatus::Preparing,
                'due_date' => $latestDueDate->toDateString(),
                'is_paid' => filter_var($data['is_paid'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'reserved_at' => $reservedAt,
                'picked_up_at' => null,
            ]);

            foreach ($preparedItems as $item) {
                BorrowingItem::create([
                    'borrow_order_id' => $order->id,
                    'book_id' => $item['book_id'],
                    'quantity' => $item['quantity'],
                    'borrow_price' => $item['borrow_price'],
                    'due_date' => $item['due_date']->toDateString(),
                ]);
            }

            return $order->id;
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

        if (!$isAdmin && (array_key_exists('status', $data) || array_key_exists('is_paid', $data))) {
            throw new ApiException('Only admins can change status or is_paid', 403);
        }

        $itemsProvided = array_key_exists('items', $data) && $data['items'] !== null;
        $dueDateProvided = array_key_exists('due_date', $data) && $data['due_date'] !== null;
        $statusProvided = array_key_exists('status', $data) && $data['status'] !== null;
        $isPaidProvided = array_key_exists('is_paid', $data) && $data['is_paid'] !== null;

        if (!$itemsProvided && !$dueDateProvided && !$statusProvided && !$isPaidProvided) {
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
            $itemsProvided,
            $dueDateProvided,
            $isPaidProvided,
            $statusProvided,
            $requestedStatus
        ) {
            $order = BorrowOrder::whereKey($orderId)->lockForUpdate()->first();

            if (!$order) {
                throw new ApiException('Order not found by ID', 404);
            }

            if (!$isAdmin && (int) $order->user_id !== $userId) {
                throw new ApiException('Order does not belong to this user', 403);
            }

            $oldStatus = $order->status instanceof BorrowOrderStatus
                ? $order->status
                : BorrowOrderStatus::from((int) $order->status);

            if (($itemsProvided || $dueDateProvided) && $oldStatus !== BorrowOrderStatus::Preparing) {
                throw new ApiException('Items or due_date can only be modified while the order is Preparing', 400);
            }

            $reservedAt = $order->reserved_at ? $order->reserved_at->copy() : now();
            $reservedDate = $reservedAt->copy()->startOfDay();

            $rootDueDate = null;
            if ($dueDateProvided) {
                $rootDueDate = Carbon::parse($data['due_date'])->startOfDay();
                $this->assertNotBefore($rootDueDate, $reservedDate, 'due_date', 'due_date must not be before reserved_at date');
            }

            $payloadItems = $itemsProvided ? $this->normalizeItems($data['items']) : [];

            $existingItems = $order->items()->get()->keyBy('book_id');
            $bookIds = $existingItems->keys()->map(fn ($id) => (int) $id)->all();
            foreach ($payloadItems as $item) {
                $bookIds[] = $item['book_id'];
            }
            $books = $this->lockBooks($bookIds);

            if ($itemsProvided) {
                foreach ($payloadItems as $item) {
                    $index = $item['index'];
                    $bookId = $item['book_id'];
                    $book = $books->get($bookId);

                    if (!$book) {
                        throw new ApiException('Book not found by ID: '.$bookId, 404);
                    }

                    if (!$book->is_active) {
                        throw new ApiException('Book is not available for borrowing', 422, [
                            'items.'.$index.'.book_id' => ['Book is not available for borrowing'],
                        ]);
                    }

                    if ($item['due_date'] !== null) {
                        $this->assertNotBefore(
                            $item['due_date'],
                            $reservedDate,
                            'items.'.$index.'.due_date',
                            'due_date must not be before reserved_at date'
                        );
                    }

                    $quantity = $item['quantity'];
                    if ((int) $book->quantity < $quantity) {
                        throw new ApiException('Not enough available stock for book ID: '.$bookId, 409, [
                            'items.'.$index.'.quantity' => ['Requested quantity is not available'],
                        ]);
                    }

                    /** @var BorrowingItem|null $existing */
                    $existing = $existingItems->get($bookId);

                    if ($item['due_date'] !== null) {
                        $itemDueDate = $item['due_date'];
                    } elseif ($rootDueDate !== null) {
                        $itemDueDate = $rootDueDate;
                    } elseif ($existing && $existing->due_date !== null) {
                        $itemDueDate = Carbon::parse($existing->due_date)->startOfDay();
                    } elseif ($order->due_date !== null) {
                        $itemDueDate = Carbon::parse($order->due_date)->startOfDay();
                    } else {
                        $itemDueDate = $reservedDate->copy()->addDays(14);
                    }

                    if ($existing) {
                        $existing->update([
                            'quantity' => $quantity,
                            'due_date' => $itemDueDate->toDateString(),
                        ]);
                    } else {
                        BorrowingItem::create([
                            'borrow_order_id' => $order->id,
                            'book_id' => $bookId,
                            'quantity' => $quantity,
                            'borrow_price' => (float) $book->price,
                            'due_date' => $itemDueDate->toDateString(),
                        ]);
                    }
                }
            }

            if ($rootDueDate !== null) {
                $oldOrderDueDate = $order->due_date?->toDateString();

                foreach ($order->items()->get() as $orderItem) {
                    $currentDueDate = $orderItem->due_date?->toDateString();
                    $shouldApply = $currentDueDate === null
                        || (!$itemsProvided && $oldOrderDueDate !== null && $currentDueDate === $oldOrderDueDate);

                    if ($shouldApply) {
                        $orderItem->update(['due_date' => $rootDueDate->toDateString()]);
                    }
                }
            }

            $updates = [];

            $latestItemDueDate = $this->latestDueDate(
                $order->items()->get()->map(fn (BorrowingItem $item) => [
                    'due_date' => $item->due_date !== null
                        ? Carbon::parse($item->due_date)->startOfDay()
                        : null,
                ])->all()
            );

            if ($latestItemDueDate !== null) {
                $updates['due_date'] = $latestItemDueDate->toDateString();
            } elseif ($rootDueDate !== null) {
                $updates['due_date'] = $rootDueDate->toDateString();
            }

            if ($isAdmin && $isPaidProvided) {
                $updates['is_paid'] = filter_var($data['is_paid'], FILTER_VALIDATE_BOOLEAN);
            }

            if ($statusProvided && $requestedStatus !== null) {
                $newStatus = $requestedStatus;

                if ($newStatus === $oldStatus) {
                    // Same-status updates are idempotent no-ops on stock.
                } elseif ($oldStatus === BorrowOrderStatus::Preparing && $newStatus === BorrowOrderStatus::Received) {
                    $this->deductStockForOrder($order);
                    $updates['status'] = BorrowOrderStatus::Received->value;
                    if ($order->picked_up_at === null) {
                        $updates['picked_up_at'] = now();
                    }
                } elseif ($oldStatus === BorrowOrderStatus::Received && $newStatus === BorrowOrderStatus::Completed) {
                    $this->restoreStockForOrder($order);
                    $updates['status'] = BorrowOrderStatus::Completed->value;
                } elseif ($oldStatus === BorrowOrderStatus::Preparing && $newStatus === BorrowOrderStatus::Completed) {
                    throw new ApiException(
                        'Cannot change order status from Preparing to Completed before it is received',
                        422
                    );
                } else {
                    throw new ApiException(
                        'Invalid status transition from '.$oldStatus->name.' to '.$newStatus->name,
                        400
                    );
                }
            }

            if (!empty($updates)) {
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

        if (!$enum) {
            throw new ApiException($errorMessage, 422, [
                'status' => [$errorMessage],
            ]);
        }

        return $enum;
    }

    private function deductStockForOrder(BorrowOrder $order): void
    {
        $quantities = $this->orderItemQuantities($order);
        $books = $this->lockBooks(array_keys($quantities));

        foreach ($quantities as $bookId => $quantity) {
            $book = $books->get($bookId);

            if (!$book) {
                throw new ApiException('Book not found by ID: '.$bookId, 404);
            }

            if ((int) $book->quantity < $quantity) {
                throw new ApiException('Not enough available stock for book ID: '.$bookId, 409, [
                    'items' => ['Not enough available stock for book ID: '.$bookId],
                ]);
            }
        }

        foreach ($quantities as $bookId => $quantity) {
            $book = $books->get($bookId);
            $book->quantity = (int) $book->quantity - $quantity;
            $book->save();
        }
    }

    private function restoreStockForOrder(BorrowOrder $order): void
    {
        $quantities = $this->orderItemQuantities($order);
        $books = $this->lockBooks(array_keys($quantities));

        foreach ($quantities as $bookId => $quantity) {
            $book = $books->get($bookId);
            if (!$book) {
                continue;
            }

            $book->quantity = (int) $book->quantity + $quantity;
            $book->save();
        }
    }

    /**
     * @return array<int, int> book_id => total quantity, sorted by book_id ascending
     */
    private function orderItemQuantities(BorrowOrder $order): array
    {
        $quantities = [];

        foreach ($order->items()->get() as $item) {
            $bookId = (int) $item->book_id;
            $quantities[$bookId] = ($quantities[$bookId] ?? 0) + (int) $item->quantity;
        }

        ksort($quantities);

        return $quantities;
    }

    /**
     * Validate requested items and normalize them.
     *
     * @return array<int, array{index: int|string, book_id: int, quantity: int, due_date: Carbon|null}>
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
            if (!is_array($item)) {
                throw new ApiException('Invalid order item at index '.$index, 422, [
                    'items.'.$index => ['Invalid order item'],
                ]);
            }

            if (!isset($item['book_id']) || !is_numeric($item['book_id']) || (int) $item['book_id'] < 1) {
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

            $quantity = array_key_exists('quantity', $item) && $item['quantity'] !== null
                ? (int) $item['quantity']
                : 1;

            if ($quantity < 1) {
                throw new ApiException('Quantity must be at least 1', 422, [
                    'items.'.$index.'.quantity' => ['Quantity must be at least 1'],
                ]);
            }

            $dueDate = null;
            if (array_key_exists('due_date', $item) && $item['due_date'] !== null && $item['due_date'] !== '') {
                $dueDate = Carbon::parse($item['due_date'])->startOfDay();
            }

            $normalized[] = [
                'index' => $index,
                'book_id' => $bookId,
                'quantity' => $quantity,
                'due_date' => $dueDate,
            ];
        }

        return $normalized;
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
     * @param array<int, array{due_date: Carbon|null}> $items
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

        if (!$order) {
            throw new ApiException('Order not found by ID', 404);
        }

        if (!$isAdmin && (int) $order->user_id !== $userId) {
            throw new ApiException('Order does not belong to this user', 403);
        }

        return $order;
    }

    private function loadOrder(int $orderId): BorrowOrder
    {
        $order = BorrowOrder::with(['items.book.category'])->find($orderId);

        if (!$order) {
            throw new ApiException('Order not found by ID', 404);
        }

        return $order;
    }
}
