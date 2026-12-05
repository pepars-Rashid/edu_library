<?php

namespace App\Models;

use App\Enums\BorrowingItemStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $borrow_order_id
 * @property int $book_copy_id
 * @property string $borrow_price
 * @property \App\Enums\BorrowingItemStatus $status
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 *
 * @property-read BorrowOrder $borrowOrder
 * @property-read BookCopy $bookCopy
 */

class BorrowingItem extends Model
{
    protected $fillable = [
        'borrow_order_id',
        'book_copy_id',
        'borrow_price',
        'status',
    ];

    protected $casts = [
        'borrow_price' => 'decimal:2',
        'status' => BorrowingItemStatus::class,
    ];

    public function borrowOrder(): BelongsTo
    {
        return $this->belongsTo(BorrowOrder::class);
    }

    public function bookCopy(): BelongsTo
    {
        return $this->belongsTo(BookCopy::class);
    }
}