<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $borrow_order_id
 * @property int $book_id
 * @property string $borrow_price
 * @property Carbon|null $due_date
 * @property bool $is_returned
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read BorrowOrder $borrowOrder
 * @property-read Book $book
 */
class BorrowingItem extends Model
{
    protected $fillable = [
        'borrow_order_id',
        'book_id',
        'borrow_price',
        'due_date',
        'is_returned',
    ];

    protected $casts = [
        'borrow_price' => 'decimal:2',
        'due_date' => 'date',
        'is_returned' => 'boolean',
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
