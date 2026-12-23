<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $borrow_order_id
 * @property int $book_id
 * @property int $quantity
 * @property string $borrow_price
 * @property \Illuminate\Support\Carbon|null $due_date
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 *
 * @property-read BorrowOrder $borrowOrder
 * @property-read Book $book
 */
class BorrowingItem extends Model
{
    protected $fillable = [
        'borrow_order_id',
        'book_id',
        'quantity',
        'borrow_price',
        'due_date',
    ];

    protected $casts = [
        'quantity' => 'integer',
        'borrow_price' => 'decimal:2',
        'due_date' => 'date',
    ];

    public function borrowOrder(): BelongsTo
    {
        return $this->belongsTo(BorrowOrder::class);
    }

    public function book(): BelongsTo
    {
        return $this->belongsTo(Book::class);
    }
}
