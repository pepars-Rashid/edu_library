<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $book_id
 * @property int $accession_number
 * @property \Illuminate\Support\Carbon $acquired_date
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 *
 * @property-read Book $book
 * @property-read \Illuminate\Database\Eloquent\Collection<int, BorrowingItem> $borrowingItems
 */

class BookCopy extends Model
{
    protected $fillable = [
        'book_id',
        'accession_number',
        'acquired_date',
    ];

    protected $casts = [
        'acquired_date' => 'datetime',
    ];

    public function book(): BelongsTo
    {
        return $this->belongsTo(Book::class);
    }

    public function borrowingItems(): HasMany
    {
        return $this->hasMany(BorrowingItem::class);
    }
}