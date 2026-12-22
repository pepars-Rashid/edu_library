<?php

namespace App\DTOs\Flutter;

use App\Enums\BorrowOrderStatus;
use App\Models\BorrowOrder;
use App\Models\BorrowingItem;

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
    ) {
    }

    public static function fromModel(BorrowOrder $order, string $language): self
    {
        $status = $order->status instanceof BorrowOrderStatus
            ? $order->status
            : BorrowOrderStatus::from((int) $order->status);

        $items = $order->items
            ->map(fn (BorrowingItem $item) => BorrowingItemDTO::fromModel($item, $language)->toArray())
            ->values()
            ->all();

        return new self(
            (int) $order->id,
            (int) $order->user_id,
            $status->value,
            $status->name,
            $order->due_date?->toDateTimeString(),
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
