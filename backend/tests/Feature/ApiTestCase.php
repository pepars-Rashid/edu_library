<?php

namespace Tests\Feature;

use App\Models\Author;
use App\Models\Book;
use App\Models\Category;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

abstract class ApiTestCase extends TestCase
{
    use RefreshDatabase;

    protected Author $author;

    protected Category $category;

    protected function setUp(): void
    {
        parent::setUp();

        $this->author = Author::create([
            'name_ar' => 'Author AR',
            'name_en' => 'Author',
            'bio_ar' => 'Bio AR',
            'bio_en' => 'Bio',
        ]);

        $this->category = Category::create([
            'name_ar' => 'Novels AR',
            'name_en' => 'Novels',
            'is_active' => true,
        ]);
    }

    protected function apiHeaders(string $language = 'en'): array
    {
        return [
            'Accept' => 'application/json',
            'Accept-Language' => $language,
        ];
    }

    protected function actingAsApi(User $user, string $language = 'en'): static
    {
        return $this->actingAs($user, 'sanctum')->withHeaders($this->apiHeaders($language));
    }

    protected function assertApiContract(TestResponse $response, int $expectedStatus, string $language = 'en'): TestResponse
    {
        $response->assertStatus($expectedStatus)
            ->assertJsonPath('success', $expectedStatus >= 200 && $expectedStatus < 300)
            ->assertJsonPath('status_code', $expectedStatus)
            ->assertHeader('Content-Language', $language)
            ->assertHeader('X-App-Language', $language);

        $this->assertIsArray($response->json());
        $this->assertArrayNotHasKey('language', $response->json());

        return $response;
    }

    protected function createAdmin(array $attributes = []): User
    {
        return User::factory()->admin()->create($attributes);
    }

    protected function createUserWithDeposit(float $deposit = 0, array $attributes = []): User
    {
        return User::factory()->create(array_merge(['deposit' => $deposit], $attributes));
    }

    protected function makeBook(
        string $nameEn,
        float $price = 10,
        int $activeQuantity = 1,
        bool $isActive = true,
        ?Category $category = null,
        ?Author $author = null
    ): Book {
        return Book::create([
            'author_id' => ($author ?? $this->author)->id,
            'category_id' => ($category ?? $this->category)->id,
            'name_ar' => $nameEn.' AR',
            'name_en' => $nameEn,
            'description_ar' => 'Description AR',
            'description_en' => 'Description',
            'price' => $price,
            'active_quantity' => $activeQuantity,
            'borrowed_quantity' => 0,
            'is_active' => $isActive,
        ]);
    }

    protected function createOrder(User $user, array $items, array $extra = []): TestResponse
    {
        return $this->actingAsApi($user)
            ->postJson('/api/orders/add', array_merge(['items' => $items], $extra));
    }

    protected function advanceOrderToReceived(User $admin, int $orderId): void
    {
        $this->actingAsApi($admin)
            ->putJson('/api/orders/update', ['order_id' => $orderId, 'status' => 2])
            ->assertOk();

        $this->actingAsApi($admin)
            ->putJson('/api/orders/update', ['order_id' => $orderId, 'status' => 3])
            ->assertOk();
    }
}
