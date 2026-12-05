<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $name_ar
 * @property string $name_en
 * @property string|null $bio_ar
 * @property string|null $bio_en
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 *
 * @property-read \Illuminate\Database\Eloquent\Collection<int, Book> $books
 */

class Author extends Model
{
    protected $fillable = [
        'name_ar',
        'name_en',
        'bio_ar',
        'bio_en',
    ];

    public function books(): HasMany
    {
        return $this->hasMany(Book::class);
    }
}