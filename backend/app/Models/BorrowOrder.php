<?php

namespace App\Models;

use App\Enums\BorrowOrderStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $user_id
 * @property \App\Enums\BorrowOrderStatus $status
 * @property \Illuminate\Support\Carbon|null $due_date
 * @property bool $is_paid
 * @property \Illuminate\Support\Carbon $reserved_at
 * @property \Illuminate\Support\Carbon|null $picked_up_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 *
 * @property-read User $user
 * @property-read \Illuminate\Database\Eloquent\Collection<int, BorrowingItem> $items
 */

class BorrowOrder extends Model
{
    protected $fillable = [
        'user_id',
        'status',
        'due_date',
        'is_paid',
        'reserved_at',
        'picked_up_at',
    ];

    protected $casts = [
        'status' => BorrowOrderStatus::class,
        'is_paid' => 'boolean',
        'due_date' => 'datetime',
        'reserved_at' => 'datetime',
        'picked_up_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(BorrowingItem::class);
    }
}