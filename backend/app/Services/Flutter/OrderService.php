<?php

namespace App\Services\Flutter;

use App\DTOs\Flutter\OrderDTO;
use App\Enums\BorrowOrderStatus;
use App\Enums\BorrowingItemStatus;
use App\Exceptions\ApiException;
use App\Models\Book;
use App\Models\BookCopy;
use App\Models\BorrowOrder;
use App\Models\BorrowingItem;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class OrderService
{
    public function listOrders(int $userId, mixed $statusFilter, string $language): array
    {
        $status = $this->parseStatusFilter($statusFilter);

        $orders = BorrowOrder::with(['items.bookCopy.book.category'])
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
        $orders = BorrowOrder::with(['user', 'items.bookCopy.book.category'])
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

    public function getOrder(int $userId, int $orderId, string $language): array
    {
        $order = $this->findUserOrder($orderId, $userId, ['items.bookCopy.book.category']);

        return OrderDTO::fromModel($order, $language)->toArray();
    }

    public function createOrder(int $userId, array $data, string $language): array
    {
        $reservedAt = isset($data['reserved_at']) ? Carbon::parse($data['reserved_at']) : now();
        $dueDate = isset($data['due_date'])
            ? Carbon::parse($data['due_date'])
            : $reservedAt->copy()->addDays(14);

        if ($dueDate->lt($reservedAt->copy()->startOfDay())) {
            throw new ApiException('due_date must not be before reserved_at date', 422, [
                'due_date' => ['due_date must not be before reserved_at date'],
            ]);
        }

        $orderId = DB::transaction(function () use ($userId, $data, $dueDate, $reservedAt) {
            $resolvedItems = $this->resolveItems($data['items'] ?? []);

            $order = BorrowOrder::create([
                'user_id' => $userId,
                'status' => BorrowOrderStatus::Preparing,
                'due_date' => $dueDate,
                'is_paid' => filter_var($data['is_paid'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'reserved_at' => $reservedAt,
                'picked_up_at' => null,
            ]);

            foreach ($resolvedItems as $item) {
                BorrowingItem::create([
                    'borrow_order_id' => $order->id,
                    'book_copy_id' => $item['book_copy_id'],
                    'borrow_price' => $item['borrow_price'],
                    'status' => BorrowingItemStatus::Reserved,
                ]);
            }

            return $order->id;
        });

        $order = $this->loadOrder($orderId);

        return OrderDTO::fromModel($order, $language)->toArray();
    }

    public function addOrUpdateOrder(int $userId, array $data, string $language): array
    {
        $orderId = (int) $data['order_id'];
        $order = $this->findUserOrder($orderId, $userId);

        if ($order->status === BorrowOrderStatus::Cancelled) {
            throw new ApiException('Order is already cancelled', 400);
        }

        if ($order->status === BorrowOrderStatus::Completed) {
            throw new ApiException('Order is already completed', 400);
        }

        $itemsProvided = array_key_exists('items', $data) && $data['items'] !== null;
        $hasItems = $itemsProvided && is_array($data['items']) && count($data['items']) > 0;

        if ($itemsProvided && !$hasItems) {
            throw new ApiException('Items list cannot be empty', 422, [
                'items' => ['Items list cannot be empty'],
            ]);
        }

        $hasDueDate = array_key_exists('due_date', $data) && $data['due_date'] !== null;
        $hasIsPaid = array_key_exists('is_paid', $data) && $data['is_paid'] !== null;

        if (!$hasItems && !$hasDueDate && !$hasIsPaid) {
            throw new ApiException('No changes provided', 422);
        }

        DB::transaction(function () use ($order, $data, $hasItems, $hasDueDate, $hasIsPaid) {
            $updates = [];

            if ($hasIsPaid) {
                $updates['is_paid'] = filter_var($data['is_paid'], FILTER_VALIDATE_BOOLEAN);
            }

            if ($hasDueDate) {
                $dueDate = Carbon::parse($data['due_date']);
                $baseDate = ($order->reserved_at ?? now())->copy()->startOfDay();

                if ($dueDate->lt($baseDate)) {
                    throw new ApiException('due_date must not be before reserved_at date', 422, [
                        'due_date' => ['due_date must not be before reserved_at date'],
                    ]);
                }

                $updates['due_date'] = $dueDate;
            }

            if ($hasItems) {
                $resolvedItems = $this->resolveItems($data['items']);

                foreach ($resolvedItems as $item) {
                    BorrowingItem::create([
                        'borrow_order_id' => $order->id,
                        'book_copy_id' => $item['book_copy_id'],
                        'borrow_price' => $item['borrow_price'],
                        'status' => BorrowingItemStatus::Reserved,
                    ]);
                }
            }

            if (!empty($updates)) {
                $order->update($updates);
            }
        });

        $order = $this->loadOrder($order->id);

        return OrderDTO::fromModel($order, $language)->toArray();
    }

    public function cancelOrder(int $userId, int $orderId, ?array $orderItemIds, string $language): array
    {
        $order = $this->findUserOrder($orderId, $userId);

        if ($order->status === BorrowOrderStatus::Cancelled) {
            throw new ApiException('Order is already cancelled', 400);
        }

        if ($order->status === BorrowOrderStatus::Completed) {
            throw new ApiException('Cannot cancel a completed order', 400);
        }

        $validIds = [];
        if ($orderItemIds !== null) {
            foreach ($orderItemIds as $id) {
                if (is_numeric($id) && (int) $id > 0) {
                    $validIds[] = (int) $id;
                }
            }
            $validIds = array_values(array_unique($validIds));
        }

        $cancelWholeOrder = $orderItemIds === null;

        DB::transaction(function () use ($order, $cancelWholeOrder, $validIds) {
            if ($cancelWholeOrder) {
                BorrowingItem::where('borrow_order_id', $order->id)
                    ->where('status', '!=', BorrowingItemStatus::Cancelled->value)
                    ->update([
                        'status' => BorrowingItemStatus::Cancelled->value,
                        'updated_at' => now(),
                    ]);

                $order->update(['status' => BorrowOrderStatus::Cancelled]);

                return;
            }

            BorrowingItem::where('borrow_order_id', $order->id)
                ->whereIn('id', $validIds)
                ->where('status', '!=', BorrowingItemStatus::Cancelled->value)
                ->update([
                    'status' => BorrowingItemStatus::Cancelled->value,
                    'updated_at' => now(),
                ]);

            $remainingActiveItems = BorrowingItem::where('borrow_order_id', $order->id)
                ->where('status', '!=', BorrowingItemStatus::Cancelled->value)
                ->count();

            if ($remainingActiveItems === 0) {
                $order->update(['status' => BorrowOrderStatus::Cancelled]);
            }
        });

        $order = $this->loadOrder($order->id);

        return OrderDTO::fromModel($order, $language)->toArray();
    }

    /**
     * Validate requested items and resolve them to concrete available book copies.
     *
     * @return array<int, array{book_copy_id: int, borrow_price: float}>
     */
    private function resolveItems(array $items): array
    {
        if (count($items) === 0) {
            throw new ApiException('Cannot create an empty order', 422, [
                'items' => ['Cannot create an empty order'],
            ]);
        }

        $selectedCopyIds = [];
        $resolvedItems = [];

        foreach ($items as $index => $item) {
            if (!is_array($item)) {
                throw new ApiException('Invalid order item at index '.$index, 422);
            }

            $bookId = isset($item['book_id']) ? (int) $item['book_id'] : null;
            $copyId = isset($item['book_copy_id']) ? (int) $item['book_copy_id'] : null;
            $quantity = isset($item['quantity']) ? (int) $item['quantity'] : 1;

            if ($bookId === null && $copyId === null) {
                throw new ApiException('Each item must include book_id or book_copy_id', 422, [
                    'items.'.$index => ['Each item must include book_id or book_copy_id'],
                ]);
            }

            if ($quantity < 1) {
                throw new ApiException('Quantity must be at least 1', 422, [
                    'items.'.$index.'.quantity' => ['Quantity must be at least 1'],
                ]);
            }

            if ($copyId !== null) {
                if ($quantity > 1) {
                    throw new ApiException('Quantity cannot be greater than 1 when book_copy_id is provided', 422, [
                        'items.'.$index.'.quantity' => ['Quantity cannot be greater than 1 when book_copy_id is provided'],
                    ]);
                }

                $copy = BookCopy::with('book')->find($copyId);

                if (!$copy) {
                    throw new ApiException('Book copy not found by ID: '.$copyId, 404);
                }

                if ($bookId !== null && (int) $copy->book_id !== $bookId) {
                    throw new ApiException('book_copy_id does not belong to book_id', 422, [
                        'items.'.$index.'.book_copy_id' => ['book_copy_id does not belong to book_id'],
                    ]);
                }

                $book = $copy->book;
                if (!$book) {
                    throw new ApiException('Book not found for copy ID: '.$copyId, 404);
                }

                if (!$book->is_active) {
                    throw new ApiException('Book is not available for borrowing', 422, [
                        'items.'.$index.'.book_id' => ['Book is not available for borrowing'],
                    ]);
                }

                if (isset($selectedCopyIds[$copy->id])) {
                    throw new ApiException('Duplicate book copy in request: '.$copy->id, 422, [
                        'items.'.$index.'.book_copy_id' => ['Duplicate book copy in request'],
                    ]);
                }

                if (!$this->isCopyAvailable($copy->id)) {
                    throw new ApiException('Book copy is not available: '.$copyId, 409);
                }

                $selectedCopyIds[$copy->id] = true;
                $resolvedItems[] = [
                    'book_copy_id' => (int) $copy->id,
                    'borrow_price' => (float) $book->price,
                ];

                continue;
            }

            $book = Book::find($bookId);

            if (!$book) {
                throw new ApiException('Book not found by ID: '.$bookId, 404);
            }

            if (!$book->is_active) {
                throw new ApiException('Book is not available for borrowing', 422, [
                    'items.'.$index.'.book_id' => ['Book is not available for borrowing'],
                ]);
            }

            $copiesQuery = $this->availableCopiesQuery($book->id);

            if (!empty($selectedCopyIds)) {
                $copiesQuery->whereNotIn('id', array_keys($selectedCopyIds));
            }

            $copies = $copiesQuery->orderBy('id')->limit($quantity)->get();

            if ($copies->count() < $quantity) {
                throw new ApiException('Not enough available copies for book ID: '.$bookId, 409);
            }

            foreach ($copies as $copy) {
                $selectedCopyIds[$copy->id] = true;
                $resolvedItems[] = [
                    'book_copy_id' => (int) $copy->id,
                    'borrow_price' => (float) $book->price,
                ];
            }
        }

        return $resolvedItems;
    }

    private function isCopyAvailable(int $copyId): bool
    {
        return BookCopy::whereKey($copyId)
            ->whereDoesntHave('borrowingItems', function (Builder $query) {
                $query->where('status', BorrowingItemStatus::Reserved->value)
                    ->whereHas('borrowOrder', function (Builder $orderQuery) {
                        $orderQuery->whereIn('status', [
                            BorrowOrderStatus::Preparing->value,
                            BorrowOrderStatus::Received->value,
                        ]);
                    });
            })
            ->exists();
    }

    private function availableCopiesQuery(int $bookId): Builder
    {
        return BookCopy::query()
            ->where('book_id', $bookId)
            ->whereDoesntHave('borrowingItems', function (Builder $query) {
                $query->where('status', BorrowingItemStatus::Reserved->value)
                    ->whereHas('borrowOrder', function (Builder $orderQuery) {
                        $orderQuery->whereIn('status', [
                            BorrowOrderStatus::Preparing->value,
                            BorrowOrderStatus::Received->value,
                        ]);
                    });
            });
    }

    private function findUserOrder(int $orderId, int $userId, array $with = []): BorrowOrder
    {
        $order = BorrowOrder::with($with)->find($orderId);

        if (!$order) {
            throw new ApiException('Order not found by ID', 404);
        }

        if ((int) $order->user_id !== $userId) {
            throw new ApiException('Order does not belong to this user', 403);
        }

        return $order;
    }

    private function loadOrder(int $orderId): BorrowOrder
    {
        $order = BorrowOrder::with(['items.bookCopy.book.category'])->find($orderId);

        if (!$order) {
            throw new ApiException('Order not found by ID', 404);
        }

        return $order;
    }

    public function parseStatusFilter(mixed $status, string $errorMessage = 'Invalid order status filter'): ?BorrowOrderStatus
    {
        if ($status === null || $status === '') {
            return null;
        }

        if (!is_scalar($status)) {
            throw new ApiException($errorMessage, 422, [
                'status' => [$errorMessage],
            ]);
        }

        if (is_numeric($status)) {
            $enum = BorrowOrderStatus::tryFrom((int) $status);
        } else {
            $needle = strtolower(trim((string) $status));
            $enum = null;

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
}
