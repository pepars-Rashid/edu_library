<?php

namespace App\Models;

use App\Enums\UserRole;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\HasApiTokens;

/**
 * @property int $id
 * @property string $name
 * @property string $phone
 * @property string $password
 * @property UserRole $role
 * @property string|float|null $deposit
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Collection<int, BorrowOrder> $borrowOrders
 * @property-read Collection<int, Book> $favoriteBooks
 */
class User extends Authenticatable
{
    use HasApiTokens, HasFactory;

    protected $fillable = [
        'name',
        'phone',
        'password',
        'role',
        'deposit',
    ];

    protected $hidden = [
        'password',
    ];

    protected $casts = [
        'password' => 'hashed',
        'role' => UserRole::class,
        'deposit' => 'decimal:2',
    ];

    protected static function booted(): void
    {
        static::saving(function (User $user): void {
            if ($user->isAdmin()) {
                $user->deposit = null;
            } elseif ($user->deposit === null) {
                $user->deposit = 0;
            }
        });
    }

    public function isAdmin(): bool
    {
        return $this->role === UserRole::Admin;
    }

    public function borrowOrders(): HasMany
    {
        return $this->hasMany(BorrowOrder::class);
    }

    public function favoriteBooks(): BelongsToMany
    {
        return $this->belongsToMany(Book::class, 'favorite_books')
            ->using(FavoriteBook::class)
            ->withTimestamps();
    }
}
