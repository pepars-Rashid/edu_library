<?php

namespace App\DTOs;

use App\Enums\BorrowOrderStatus;
use App\Models\BorrowingItem;
use App\Models\BorrowOrder;

class OrderDTO
{
    public function __construct(
        public int $orderId,
        public int $userId,
        public int $status,
        public string $statusName,
        public ?string $dueDate,
        public bool $isPaid,
        public ?string $reservedAt,
        public ?string $pickedUpAt,
        public array $items,
        public ?string $createdAt,
        public ?string $updatedAt
    ) {}

    public static function fromModel(BorrowOrder $order, string $language): self
    {
        $status = $order->status instanceof BorrowOrderStatus
            ? $order->status
            : BorrowOrderStatus::from((int) $order->status);

        $items = $order->items
            ->map(function (BorrowingItem $item) use ($language) {
                $book = $item->book;
                $bookDto = $book ? BookDTO::fromModel($book, $language)->toArray() : null;

                return [
                    'item_id' => (int) $item->id,
                    'order_id' => (int) $item->borrow_order_id,
                    'book_id' => (int) $item->book_id,
                    'is_returned' => (bool) $item->is_returned,
                    'due_date' => $item->due_date?->toDateString(),
                    'book' => $bookDto,
                    'borrow_price' => (float) $item->borrow_price,
                    'created_at' => $item->created_at?->toDateTimeString(),
                ];
            })
            ->values()
            ->all();

        return new self(
            (int) $order->id,
            (int) $order->user_id,
            $status->value,
            $status->name,
            $order->due_date?->toDateString(),
            (bool) $order->is_paid,
            $order->reserved_at?->toDateTimeString(),
            $order->picked_up_at?->toDateTimeString(),
            $items,
            $order->created_at?->toDateTimeString(),
            $order->updated_at?->toDateTimeString()
        );
    }

    public function toArray(): array
    {
        return [
            'order_id' => $this->orderId,
            'user_id' => $this->userId,
            'status' => $this->status,
            'status_name' => $this->statusName,
            'due_date' => $this->dueDate,
            'is_paid' => $this->isPaid,
            'reserved_at' => $this->reservedAt,
            'picked_up_at' => $this->pickedUpAt,
            'items' => $this->items,
            'created_at' => $this->createdAt,
            'updated_at' => $this->updatedAt,
        ];
    }
}
