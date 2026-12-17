<?php

namespace App\DTOs\Flutter;

use App\Enums\BorrowingItemStatus;
use App\Models\BorrowingItem;

class BorrowingItemDTO
{
    public function __construct(
        public int $itemId,
        public int $orderId,
        public int $bookCopyId,
        public ?int $bookId,
        public ?string $accessionNumber,
        public ?BookDTO $book,
        public float $borrowPrice,
        public int $status,
        public string $statusName,
        public ?string $createdAt
    ) {
    }

    public static function fromModel(BorrowingItem $item, string $language): self
    {
        $copy = $item->bookCopy;
        $book = $copy?->book;
        $bookDto = $book ? BookDTO::fromModel($book, $language) : null;

        $status = $item->status instanceof BorrowingItemStatus
            ? $item->status
            : BorrowingItemStatus::from((int) $item->status);

        return new self(
            (int) $item->id,
            (int) $item->borrow_order_id,
            (int) $item->book_copy_id,
            $book ? (int) $book->id : null,
            $copy?->accession_number !== null ? (string) $copy->accession_number : null,
            $bookDto,
            (float) $item->borrow_price,
            $status->value,
            $status->name,
            $item->created_at?->toDateTimeString()
        );
    }

    public function toArray(): array
    {
        return [
            'item_id' => $this->itemId,
            'order_id' => $this->orderId,
            'book_copy_id' => $this->bookCopyId,
            'book_id' => $this->bookId,
            'accession_number' => $this->accessionNumber,
            'book' => $this->book?->toArray(),
            'borrow_price' => $this->borrowPrice,
            'status' => $this->status,
            'status_name' => $this->statusName,
            'created_at' => $this->createdAt,
        ];
    }
}
