<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\Author;

class AuthorService
{
    public function listAuthors(string $locale = 'en', ?string $search = null): array
    {
        $query = Author::query();

        if ($search !== null && trim($search) !== '') {
            $term = '%'.trim($search).'%';
            $query->where(function ($sub) use ($term) {
                $sub->where('name_ar', 'like', $term)
                    ->orWhere('name_en', 'like', $term);
            });
        }

        $column = $locale === 'ar' ? 'name_ar' : 'name_en';

        return $query
            ->orderBy($column)
            ->get(['id', 'name_ar', 'name_en', 'bio_ar', 'bio_en'])
            ->toArray();
    }

    public function createAuthor(array $data): Author
    {
        return Author::create([
            'name_ar' => $data['name_ar'],
            'name_en' => $data['name_en'],
            'bio_ar' => $data['bio_ar'],
            'bio_en' => $data['bio_en'],
        ]);
    }

    public function updateAuthor(Author $author, array $data): Author
    {
        $author->update([
            'name_ar' => $data['name_ar'] ?? $author->name_ar,
            'name_en' => $data['name_en'] ?? $author->name_en,
            'bio_ar' => $data['bio_ar'] ?? $author->bio_ar,
            'bio_en' => $data['bio_en'] ?? $author->bio_en,
        ]);

        return $author;
    }

    public function deleteAuthor(Author $author): void
    {
        if ($author->books()->exists()) {
            throw new ApiException(
                'Cannot delete author because they have existing books.',
                409
            );
        }

        $author->delete();
    }
}
