<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\Category;

class CatalogAndFavoritesTest extends ApiTestCase
{
    public function test_main_returns_only_active_books_and_respects_available_only(): void
    {
        $user = $this->createUserWithDeposit();
        $activeAvailable = $this->makeBook('Available Book', 10, 3);
        $activeOutOfStock = $this->makeBook('Out Of Stock Book', 12, 0);
        $inactive = $this->makeBook('Inactive Book', 15, 5, false);

        $all = $this->assertApiContract($this->actingAsApi($user, 'en')->getJson('/api/main'), 200, 'en')
            ->assertJsonCount(2, 'books')
            ->json('books');

        $this->assertEqualsCanonicalizing(
            [$activeAvailable->id, $activeOutOfStock->id],
            array_column($all, 'book_id')
        );

        $eachBook = $this->actingAsApi($user, 'en')->getJson('/api/main?available_only=0')->json('books.0');
        $this->assertArrayHasKey('active_quantity', $eachBook);
        $this->assertArrayHasKey('borrowed_quantity', $eachBook);
        $this->assertArrayHasKey('description', $eachBook);
        $this->assertArrayHasKey('category', $eachBook);
        $this->assertSame($this->category->id, $eachBook['category']['id']);
        $this->assertSame('Novels', $eachBook['category']['name']);
        $this->assertArrayNotHasKey('quantity', $eachBook);

        $available = $this->actingAsApi($user, 'en')->getJson('/api/main?available_only=1')
            ->assertOk()
            ->assertJsonCount(1, 'books')
            ->assertJsonPath('books.0.book_id', $activeAvailable->id);
        $this->assertSame('Available Book', $available->json('books.0.name'));

        $arabic = $this->actingAsApi($user, 'ar')->getJson('/api/main?available_only=1')
            ->assertOk()
            ->assertHeader('Content-Language', 'ar')
            ->assertJsonPath('books.0.name', 'Available Book AR')
            ->assertJsonPath('books.0.category.name', 'Novels AR');
        $this->assertArrayNotHasKey('language', $arabic->json());

        $this->assertFalse($inactive->is_active);
    }

    public function test_search_filters_by_query_name_category_id_category_name_and_availability(): void
    {
        $user = $this->createUserWithDeposit();
        $otherCategory = Category::create([
            'name_ar' => 'Sci-Fi AR',
            'name_en' => 'Sci-Fi',
            'is_active' => true,
        ]);

        $first = $this->makeBook('Dune', 10, 2, true, $this->category);
        $second = $this->makeBook('Foundation', 10, 0, true, $otherCategory);
        $this->makeBook('Hidden Novel', 10, 5, false, $this->category);

        $this->actingAsApi($user)->getJson('/api/search?query=Dune')
            ->assertOk()->assertJsonCount(1, 'books')->assertJsonPath('books.0.book_id', $first->id);

        $this->actingAsApi($user)->getJson('/api/search?name=Foundation')
            ->assertOk()->assertJsonCount(1, 'books')->assertJsonPath('books.0.book_id', $second->id);

        $this->actingAsApi($user)->getJson('/api/search?category_id='.$otherCategory->id)
            ->assertOk()->assertJsonCount(1, 'books')->assertJsonPath('books.0.book_id', $second->id);

        $this->actingAsApi($user)->getJson('/api/search?category_name=Sci')
            ->assertOk()->assertJsonCount(1, 'books')->assertJsonPath('books.0.book_id', $second->id);

        $this->actingAsApi($user)->getJson('/api/search?available_only=1')
            ->assertOk()->assertJsonCount(1, 'books')->assertJsonPath('books.0.book_id', $first->id);

        $this->actingAsApi($user)->getJson('/api/search?available_only=0')
            ->assertOk()->assertJsonCount(2, 'books');

        $this->actingAsApi($user)->getJson('/api/search?query=Novels')
            ->assertOk()->assertJsonCount(1, 'books')->assertJsonPath('books.0.book_id', $first->id);

        $this->assertApiContract($this->actingAsApi($user)->getJson('/api/search?category_id=999999'), 404);
        $this->assertApiContract($this->actingAsApi($user)->getJson('/api/search?category_id=abc'), 422);
    }

    public function test_categories_list_and_filter_in_english_and_arabic(): void
    {
        $user = $this->createUserWithDeposit();
        $second = Category::create(['name_ar' => 'خيال علمي', 'name_en' => 'Sci-Fi', 'is_active' => false]);

        $en = $this->assertApiContract($this->actingAsApi($user, 'en')->getJson('/api/categories'), 200, 'en');
        $en->assertJsonCount(2, 'categories')
            ->assertJsonPath('categories.0.id', $this->category->id)
            ->assertJsonPath('categories.0.name', 'Novels');

        $ar = $this->assertApiContract($this->actingAsApi($user, 'ar')->getJson('/api/categories'), 200, 'ar');
        $ar->assertJsonPath('categories.0.name', 'Novels AR')
            ->assertJsonPath('categories.1.name', 'خيال علمي');

        foreach (['search=Sci', 'name=Sci', 'query=Sci'] as $query) {
            $this->actingAsApi($user, 'en')->getJson('/api/categories?'.$query)
                ->assertOk()->assertJsonCount(1, 'categories')->assertJsonPath('categories.0.id', $second->id);
        }

        $this->actingAsApi($user, 'ar')->getJson('/api/categories?search=خيال')
            ->assertOk()->assertJsonCount(1, 'categories')->assertJsonPath('categories.0.id', $second->id);
    }

    public function test_details_returns_author_and_category_and_rejects_missing_book(): void
    {
        $user = $this->createUserWithDeposit();
        $book = $this->makeBook('Details Book', 25, 4);

        $response = $this->assertApiContract($this->actingAsApi($user, 'en')
            ->getJson('/api/details?book_id='.$book->id), 200, 'en');

        $response->assertJsonPath('book.book_id', $book->id)
            ->assertJsonPath('book.price', 25)
            ->assertJsonPath('book.active_quantity', 4)
            ->assertJsonPath('book.borrowed_quantity', 0)
            ->assertJsonPath('book.category.id', $this->category->id)
            ->assertJsonPath('book.category.name', 'Novels')
            ->assertJsonPath('book.author.id', $this->author->id)
            ->assertJsonPath('book.author.name', 'Author')
            ->assertJsonPath('book.author.bio', 'Bio');

        $this->assertArrayNotHasKey('quantity', $response->json('book'));

        $this->assertApiContract($this->actingAsApi($user)->getJson('/api/details?book_id=999999'), 404);
        $this->assertApiContract($this->actingAsApi($user)->getJson('/api/details'), 422);
    }

    public function test_favorites_add_list_delete_and_error_cases(): void
    {
        $user = $this->createUserWithDeposit();
        $book = $this->makeBook('Favorite Book', 10, 2);

        $this->assertApiContract($this->actingAsApi($user)->getJson('/api/favorite'), 200)
            ->assertJsonCount(0, 'favorites');

        $this->assertApiContract($this->actingAsApi($user)
            ->postJson('/api/favorite/add', ['book_id' => $book->id]), 200);

        $this->assertApiContract($this->actingAsApi($user)
            ->postJson('/api/favorite/add', ['book_id' => $book->id]), 409);

        $this->assertApiContract($this->actingAsApi($user)
            ->postJson('/api/favorite/add', ['book_id' => 999999]), 404);

        $this->assertApiContract($this->actingAsApi($user, 'en')->getJson('/api/favorite'), 200, 'en')
            ->assertJsonCount(1, 'favorites')
            ->assertJsonPath('favorites.0.book_id', $book->id)
            ->assertJsonPath('favorites.0.category.id', $this->category->id);

        $this->assertApiContract($this->actingAsApi($user)
            ->postJson('/api/favorite/delete', ['book_id' => $book->id]), 200);

        $this->assertApiContract($this->actingAsApi($user)
            ->postJson('/api/favorite/delete', ['book_id' => $book->id]), 404);

        $this->assertApiContract($this->actingAsApi($user)
            ->postJson('/api/favorite/delete', ['book_id' => 999999]), 404);

        $this->assertApiContract($this->actingAsApi($user)
            ->postJson('/api/favorite/add', []), 422)
            ->assertJsonValidationErrors('book_id');

        $this->assertSame(0, $user->favoriteBooks()->count());
    }

    public function test_book_dto_always_omits_legacy_quantity_field(): void
    {
        $user = $this->createUserWithDeposit();
        $book = $this->makeBook('DTO Book', 10, 2);
        $user->favoriteBooks()->attach($book->id);

        foreach (['/api/main', '/api/search', '/api/details?book_id='.$book->id, '/api/favorite'] as $uri) {
            $payload = $this->actingAsApi($user)->getJson($uri)->assertOk()->json();
            $books = $uri === '/api/details?book_id='.$book->id ? [$payload['book']] : ($payload['books'] ?? $payload['favorites']);
            foreach ($books as $item) {
                $this->assertArrayNotHasKey('quantity', $item);
                $this->assertArrayHasKey('active_quantity', $item);
                $this->assertArrayHasKey('borrowed_quantity', $item);
                $this->assertArrayHasKey('category', $item);
                $this->assertArrayHasKey('description', $item);
            }
        }

        $this->assertInstanceOf(Book::class, $book->fresh());
    }
}
