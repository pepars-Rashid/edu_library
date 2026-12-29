<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Author;
use App\Models\Book;
use App\Models\BorrowingItem;
use App\Models\BorrowOrder;
use App\Models\Category;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class LibraryDepositAndOrdersTest extends TestCase
{
    use RefreshDatabase;

    public function test_signup_initializes_deposit_and_admin_deposit_is_null(): void
    {
        $admin = User::factory()->admin()->create();
        $this->assertNull($admin->fresh()->deposit);

        $response = $this->postJson('/api/signup', [
            'name' => 'Reader',
            'phone' => '0912345678',
            'password' => 'password123',
        ]);

        $response->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('user.role', UserRole::User->value)
            ->assertJsonPath('user.deposit', 0);

        $user = User::where('phone', '0912345678')->firstOrFail();
        $this->assertEquals(0, (float) $user->deposit);
    }

    public function test_admin_can_recharge_regular_user_but_not_admin(): void
    {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->create();
        $otherAdmin = User::factory()->admin()->create();

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/users/recharge', ['user_id' => $user->id, 'amount' => 50])
            ->assertForbidden();

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/users/recharge', ['user_id' => $user->id, 'amount' => 100.50])
            ->assertOk()
            ->assertJsonPath('user.deposit', 100.5);

        $this->assertEquals(100.50, (float) $user->fresh()->deposit);

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/users/recharge', ['user_id' => $otherAdmin->id, 'amount' => 10])
            ->assertStatus(422);

        $this->assertNull($otherAdmin->fresh()->deposit);
    }

    public function test_schema_has_expected_columns(): void
    {
        $this->assertTrue(Schema::hasColumn('users', 'deposit'));
        $this->assertTrue(Schema::hasColumn('books', 'active_quantity'));
        $this->assertTrue(Schema::hasColumn('books', 'borrowed_quantity'));
        $this->assertTrue(Schema::hasColumn('borrowing_items', 'is_returned'));
        $this->assertFalse(Schema::hasColumn('borrowing_items', 'quantity'));
    }

    public function test_admin_book_quantities_and_available_filter(): void
    {
        $admin = User::factory()->admin()->create();
        $author = Author::create(['name_ar' => 'كاتب', 'name_en' => 'Author', 'bio_ar' => 'سيرة', 'bio_en' => 'Bio']);
        $category = Category::create(['name_ar' => 'روايات', 'name_en' => 'Novels', 'is_active' => true]);

        $created = $this->actingAs($admin, 'sanctum')
            ->postJson('/api/books/write', [
                'author_id' => $author->id,
                'category_id' => $category->id,
                'name_ar' => 'كتاب',
                'name_en' => 'Book',
                'description_ar' => 'وصف',
                'description_en' => 'Description',
                'price' => 20,
                'quantity' => 3,
            ])
            ->assertCreated()
            ->assertJsonPath('book.active_quantity', 3)
            ->assertJsonPath('book.borrowed_quantity', 0)
            ->json('book');

        $this->actingAs($admin, 'sanctum')
            ->putJson('/api/books/update', ['book_id' => $created['book_id'], 'active_quantity' => 1])
            ->assertOk()
            ->assertJsonPath('book.active_quantity', 1)
            ->assertJsonPath('book.borrowed_quantity', 0)
            ->assertJsonPath('book.quantity', 1);

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/books/read?available_only=1')
            ->assertOk();
    }

    public function test_order_rejects_unavailable_book_with_name_and_insufficient_deposit(): void
    {
        $user = User::factory()->create(['deposit' => 30]);
        $author = Author::create(['name_ar' => 'كاتب', 'name_en' => 'Author', 'bio_ar' => 'سيرة', 'bio_en' => 'Bio']);
        $category = Category::create(['name_ar' => 'روايات', 'name_en' => 'Novels', 'is_active' => true]);

        $available = $this->makeBook($author, $category, 'Available Book', 20, 2);
        $unavailable = $this->makeBook($author, $category, 'Sold Out Book', 15, 0);

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/orders/add', [
                'items' => [
                    ['book_id' => $available->id],
                    ['book_id' => $unavailable->id],
                ],
            ])
            ->assertStatus(409)
            ->assertJsonPath('errors.unavailable_books.0', 'Sold Out Book');

        $this->assertEquals(30, (float) $user->fresh()->deposit);
        $this->assertEquals(2, $available->fresh()->active_quantity);
        $this->assertEquals(0, BorrowOrder::count());

        $user->update(['deposit' => 10]);

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/orders/add', [
                'items' => [['book_id' => $available->id]],
            ])
            ->assertStatus(422)
            ->assertJsonPath('success', false);

        $this->assertEquals(10, (float) $user->fresh()->deposit);
        $this->assertEquals(2, $available->fresh()->active_quantity);
    }

    public function test_order_acceptance_deducts_deposit_and_updates_book_quantities(): void
    {
        $user = User::factory()->create(['deposit' => 100]);
        $author = Author::create(['name_ar' => 'كاتب', 'name_en' => 'Author', 'bio_ar' => 'سيرة', 'bio_en' => 'Bio']);
        $category = Category::create(['name_ar' => 'روايات', 'name_en' => 'Novels', 'is_active' => true]);
        $bookA = $this->makeBook($author, $category, 'Book A', 25.50, 2);
        $bookB = $this->makeBook($author, $category, 'Book B', 14.50, 1);

        $response = $this->actingAs($user, 'sanctum')
            ->postJson('/api/orders/add', [
                'due_date' => '2027-01-20',
                'items' => [
                    ['book_id' => $bookA->id, 'due_date' => '2027-01-10'],
                    ['book_id' => $bookB->id, 'due_date' => '2027-01-15'],
                ],
            ])
            ->assertCreated()
            ->assertJsonPath('order.status', 1)
            ->assertJsonPath('order.is_paid', true)
            ->assertJsonPath('order.due_date', '2027-01-15')
            ->assertJsonCount(2, 'order.items');

        $this->assertEquals(60, (float) $user->fresh()->deposit);
        $this->assertEquals(1, $bookA->fresh()->active_quantity);
        $this->assertEquals(1, $bookA->fresh()->borrowed_quantity);
        $this->assertEquals(0, $bookB->fresh()->active_quantity);
        $this->assertEquals(1, $bookB->fresh()->borrowed_quantity);

        $item = $response->json('order.items.0');
        $this->assertArrayNotHasKey('quantity', $item);
        $this->assertFalse($item['is_returned']);

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/orders/add', [
                'items' => [['book_id' => $bookA->id], ['book_id' => $bookA->id]],
            ])
            ->assertStatus(422);

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/orders/add', [
                'items' => [['book_id' => $bookA->id, 'quantity' => 2]],
            ])
            ->assertStatus(422);
    }

    public function test_add_item_while_preparing_and_no_deletion_or_cancellation(): void
    {
        $user = User::factory()->create(['deposit' => 100]);
        $admin = User::factory()->admin()->create();
        $author = Author::create(['name_ar' => 'كاتب', 'name_en' => 'Author', 'bio_ar' => 'سيرة', 'bio_en' => 'Bio']);
        $category = Category::create(['name_ar' => 'روايات', 'name_en' => 'Novels', 'is_active' => true]);
        $bookA = $this->makeBook($author, $category, 'Book A', 30, 2);
        $bookB = $this->makeBook($author, $category, 'Book B', 20, 2);
        $bookC = $this->makeBook($author, $category, 'Book C', 25, 0);

        $orderId = $this->actingAs($user, 'sanctum')
            ->postJson('/api/orders/add', ['items' => [['book_id' => $bookA->id]]])
            ->assertCreated()
            ->json('order.order_id');

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/orders/items/add', ['order_id' => $orderId, 'book_id' => $bookA->id])
            ->assertStatus(409);

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/orders/items/add', ['order_id' => $orderId, 'book_id' => $bookC->id])
            ->assertStatus(409)
            ->assertJsonPath('errors.unavailable_books.0', 'Book C');

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/orders/items/add', ['order_id' => $orderId, 'book_id' => $bookB->id])
            ->assertCreated()
            ->assertJsonCount(2, 'order.items');

        $this->assertEquals(50, (float) $user->fresh()->deposit);
        $this->assertEquals(1, $bookB->fresh()->active_quantity);
        $this->assertEquals(1, $bookB->fresh()->borrowed_quantity);

        $this->actingAs($user, 'sanctum')
            ->putJson('/api/orders/update', [
                'order_id' => $orderId,
                'items' => [['book_id' => $bookA->id]],
            ])
            ->assertStatus(422);

        $this->actingAs($admin, 'sanctum')
            ->putJson('/api/orders/update', ['order_id' => $orderId, 'status' => 2])
            ->assertOk()
            ->assertJsonPath('order.status', 2);

        $this->assertEquals(50, (float) $user->fresh()->deposit);
        $this->assertEquals(1, $bookA->fresh()->active_quantity);

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/orders/items/add', ['order_id' => $orderId, 'book_id' => $bookC->id])
            ->assertStatus(400);
    }

    public function test_return_items_one_by_one_and_all_at_once_completes_order(): void
    {
        $user = User::factory()->create(['deposit' => 200]);
        $admin = User::factory()->admin()->create();
        $author = Author::create(['name_ar' => 'كاتب', 'name_en' => 'Author', 'bio_ar' => 'سيرة', 'bio_en' => 'Bio']);
        $category = Category::create(['name_ar' => 'روايات', 'name_en' => 'Novels', 'is_active' => true]);
        $bookA = $this->makeBook($author, $category, 'Book A', 30, 2);
        $bookB = $this->makeBook($author, $category, 'Book B', 20, 1);
        $bookC = $this->makeBook($author, $category, 'Book C', 10, 1);

        $order = $this->actingAs($user, 'sanctum')
            ->postJson('/api/orders/add', [
                'items' => [
                    ['book_id' => $bookA->id, 'due_date' => '2027-01-05'],
                    ['book_id' => $bookB->id, 'due_date' => '2027-01-10'],
                    ['book_id' => $bookC->id],
                ],
            ])
            ->assertCreated()
            ->json('order');

        $this->actingAs($admin, 'sanctum')
            ->putJson('/api/orders/update', ['order_id' => $order['order_id'], 'status' => 2])
            ->assertOk()
            ->assertJsonPath('order.status', 2);

        $itemA = $order['items'][0]['item_id'];
        $itemB = $order['items'][1]['item_id'];

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/orders/items/return', ['order_id' => $order['order_id'], 'item_id' => $itemA])
            ->assertOk()
            ->assertJsonPath('order.status', 2);

        $this->assertTrue((bool) BorrowingItem::find($itemA)->is_returned);
        $this->assertEquals(2, $bookA->fresh()->active_quantity);
        $this->assertEquals(0, $bookA->fresh()->borrowed_quantity);

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/orders/return', ['order_id' => $order['order_id'], 'item_ids' => [$itemB]])
            ->assertOk()
            ->assertJsonPath('order.status', 2);

        $this->assertEquals(1, $bookB->fresh()->active_quantity);
        $this->assertEquals(0, $bookB->fresh()->borrowed_quantity);

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/orders/return', ['order_id' => $order['order_id']])
            ->assertOk()
            ->assertJsonPath('order.status', 3);

        $this->assertEquals(1, $bookC->fresh()->active_quantity);
        $this->assertEquals(0, $bookC->fresh()->borrowed_quantity);
        $this->assertEquals(140, (float) $user->fresh()->deposit);

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/orders/return', ['order_id' => $order['order_id']])
            ->assertOk()
            ->assertJsonPath('order.status', 3);

        $this->assertEquals(1, $bookC->fresh()->active_quantity);
    }

    private function makeBook(
        Author $author,
        Category $category,
        string $nameEn,
        float $price,
        int $activeQuantity
    ): Book {
        return Book::create([
            'author_id' => $author->id,
            'category_id' => $category->id,
            'name_ar' => $nameEn.' عربي',
            'name_en' => $nameEn,
            'description_ar' => 'وصف',
            'description_en' => 'Description',
            'price' => $price,
            'quantity' => $activeQuantity,
            'active_quantity' => $activeQuantity,
            'borrowed_quantity' => 0,
            'is_active' => true,
        ]);
    }
}
