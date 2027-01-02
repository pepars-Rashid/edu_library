<?php

namespace Tests\Feature;

use App\Enums\BorrowOrderStatus;
use App\Enums\UserRole;
use App\Models\BorrowOrder;
use App\Models\User;
use Illuminate\Support\Facades\Schema;

class LibraryDepositAndOrdersTest extends ApiTestCase
{
    public function test_schema_matches_required_contract(): void
    {
        $this->assertTrue(Schema::hasColumn('users', 'deposit'));
        $this->assertTrue(Schema::hasColumn('books', 'active_quantity'));
        $this->assertTrue(Schema::hasColumn('books', 'borrowed_quantity'));
        $this->assertFalse(Schema::hasColumn('books', 'quantity'));
        $this->assertTrue(Schema::hasColumn('borrowing_items', 'quantity'));
        $this->assertFalse(Schema::hasColumn('borrowing_items', 'is_returned'));
        $this->assertFalse(Schema::hasColumn('borrowing_items', 'due_date'));
        $this->assertTrue(Schema::hasColumn('borrow_orders', 'due_date'));
    }

    public function test_signup_returns_role_status_code_and_language_header_only(): void
    {
        $response = $this->withHeaders([
            'Accept' => 'application/json',
            'Accept-Language' => 'en',
        ])->postJson('/api/signup', [
            'name' => 'Reader',
            'phone' => '0912345678',
            'password' => 'password123',
        ]);

        $response->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('status_code', 201)
            ->assertJsonPath('user.role', UserRole::User->value)
            ->assertJsonPath('user.role_name', 'user')
            ->assertJsonPath('user.deposit', 0)
            ->assertHeader('Content-Language', 'en');

        $this->assertArrayNotHasKey('language', $response->json());
        $this->assertEquals(0, (float) User::where('phone', '0912345678')->firstOrFail()->deposit);
    }

    public function test_login_returns_role_and_admin_deposit_is_always_null(): void
    {
        $admin = $this->createAdmin();
        $this->assertNull($admin->fresh()->deposit);
        $admin->deposit = 99.99;
        $admin->save();
        $this->assertNull($admin->fresh()->deposit);

        $response = $this->withHeaders([
            'Accept' => 'application/json',
            'Accept-Language' => 'ar',
        ])->postJson('/api/login', [
            'phone' => $admin->phone,
            'password' => 'password',
        ]);

        $response->assertOk()
            ->assertJsonPath('status_code', 200)
            ->assertJsonPath('user.role', UserRole::Admin->value)
            ->assertJsonPath('user.role_name', 'admin')
            ->assertJsonPath('user.deposit', null)
            ->assertHeader('Content-Language', 'ar');

        $this->assertArrayNotHasKey('language', $response->json());
    }

    public function test_api_user_and_errors_include_status_code_and_language_header(): void
    {
        $user = $this->createUserWithDeposit(5);

        $ok = $this->actingAs($user, 'sanctum')
            ->withHeaders(['Accept' => 'application/json', 'Accept-Language' => 'en'])
            ->getJson('/api/user');

        $ok->assertOk()
            ->assertJsonPath('status_code', 200)
            ->assertJsonPath('user.role_name', 'user')
            ->assertJsonPath('user.deposit', 5)
            ->assertHeader('Content-Language', 'en');
        $this->assertArrayNotHasKey('language', $ok->json());

        $notFound = $this->withHeaders(['Accept' => 'application/json', 'Accept-Language' => 'en'])
            ->getJson('/api/not-found-route');

        $notFound->assertStatus(404)
            ->assertJsonPath('success', false)
            ->assertJsonPath('status_code', 404)
            ->assertHeader('Content-Language', 'en');

        $this->app['auth']->forgetGuards();

        $unauth = $this->withHeaders(['Accept' => 'application/json', 'Accept-Language' => 'ar'])
            ->getJson('/api/orders');

        $unauth->assertStatus(401)
            ->assertJsonPath('success', false)
            ->assertJsonPath('status_code', 401)
            ->assertJsonPath('message', 'Unauthenticated')
            ->assertHeader('Content-Language', 'ar');
    }

    public function test_admin_can_recharge_regular_user_and_rejects_invalid_recharge(): void
    {
        $admin = $this->createAdmin();
        $user = $this->createUserWithDeposit(0);
        $otherAdmin = $this->createAdmin();

        $this->actingAs($admin, 'sanctum')
            ->withHeaders(['Accept' => 'application/json', 'Accept-Language' => 'en'])
            ->postJson('/api/users/recharge', ['user_id' => $user->id, 'amount' => 10.25])
            ->assertOk()
            ->assertJsonPath('status_code', 200)
            ->assertJsonPath('user.deposit', 10.25)
            ->assertJsonPath('user.role_name', 'user');

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/users/recharge', ['user_id' => $user->id, 'amount' => 0.75])
            ->assertOk()
            ->assertJsonPath('user.deposit', 11);

        $this->assertEquals(11.0, (float) $user->fresh()->deposit);

        $this->actingAs($user, 'sanctum')
            ->withHeaders(['Accept' => 'application/json', 'Accept-Language' => 'en'])
            ->postJson('/api/users/recharge', ['user_id' => $user->id, 'amount' => 50])
            ->assertForbidden()
            ->assertJsonPath('status_code', 403)
            ->assertHeader('Content-Language', 'en');

        $this->actingAs($admin, 'sanctum')
            ->withHeaders(['Accept' => 'application/json', 'Accept-Language' => 'en'])
            ->postJson('/api/users/recharge', ['user_id' => $user->id, 'amount' => 0])
            ->assertStatus(422)
            ->assertJsonPath('status_code', 422);
        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/users/recharge', ['user_id' => $user->id, 'amount' => -10])
            ->assertStatus(422);
        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/users/recharge', ['user_id' => $otherAdmin->id, 'amount' => 10])
            ->assertStatus(422);

        $this->assertNull($otherAdmin->fresh()->deposit);
    }

    public function test_multi_copy_order_reserves_stock_deducts_deposit_and_handles_availability(): void
    {
        $user = $this->createUserWithDeposit(100);
        $book = $this->makeBook('Multi Copy Book', 10, 3);

        $response = $this->actingAs($user, 'sanctum')
            ->withHeaders(['Accept' => 'application/json', 'Accept-Language' => 'en'])
            ->postJson('/api/orders/add', [
                'due_date' => '2027-01-20',
                'items' => [['book_id' => $book->id, 'quantity' => 2]],
            ]);

        $response->assertCreated()
            ->assertJsonPath('status_code', 201)
            ->assertJsonPath('order.status', BorrowOrderStatus::Preparing->value)
            ->assertJsonPath('order.status_name', 'Preparing')
            ->assertJsonPath('order.items.0.quantity', 2)
            ->assertHeader('Content-Language', 'en');

        $this->assertArrayNotHasKey('language', $response->json());
        $this->assertEquals(80, (float) $user->fresh()->deposit);
        $this->assertEquals(1, $book->fresh()->active_quantity);
        $this->assertEquals(2, $book->fresh()->borrowed_quantity);
        $this->assertEquals(0, BorrowOrder::where('status', BorrowOrderStatus::Completed->value)->count());
    }

    public function test_insufficient_quantity_or_deposit_rejects_entire_order_with_no_side_effects(): void
    {
        $user = $this->createUserWithDeposit(15);
        $bookA = $this->makeBook('Book A', 10, 1);
        $bookB = $this->makeBook('Book B', 5, 5);

        $this->actingAs($user, 'sanctum')
            ->withHeaders(['Accept' => 'application/json', 'Accept-Language' => 'en'])
            ->postJson('/api/orders/add', [
                'items' => [
                    ['book_id' => $bookA->id, 'quantity' => 2],
                    ['book_id' => $bookB->id, 'quantity' => 1],
                ],
            ])
            ->assertStatus(409)
            ->assertJsonPath('status_code', 409)
            ->assertJsonPath('errors.unavailable_books.0', 'Book A');

        $this->assertEquals(15, (float) $user->fresh()->deposit);
        $this->assertEquals(1, $bookA->fresh()->active_quantity);
        $this->assertEquals(0, $bookA->fresh()->borrowed_quantity);
        $this->assertEquals(0, BorrowOrder::count());

        $user->update(['deposit' => 9]);
        $this->actingAs($user, 'sanctum')
            ->withHeaders(['Accept' => 'application/json', 'Accept-Language' => 'en'])
            ->postJson('/api/orders/add', ['items' => [['book_id' => $bookA->id, 'quantity' => 1]]])
            ->assertStatus(422)
            ->assertJsonPath('status_code', 422)
            ->assertJsonPath('errors.deposit.0', 'Insufficient deposit to cover the order cost');

        $this->assertEquals(9, (float) $user->fresh()->deposit);
        $this->assertEquals(1, $bookA->fresh()->active_quantity);
        $this->assertEquals(0, BorrowOrder::count());
    }

    public function test_add_item_while_preparing_supports_quantity_and_no_deletion(): void
    {
        $user = $this->createUserWithDeposit(100);
        $admin = $this->createAdmin();
        $bookA = $this->makeBook('Book A', 10, 5);
        $bookB = $this->makeBook('Book B', 5, 2);

        $orderId = $this->actingAs($user, 'sanctum')
            ->postJson('/api/orders/add', ['items' => [['book_id' => $bookA->id, 'quantity' => 2]]])
            ->assertCreated()
            ->json('order.order_id');

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/orders/items/add', ['order_id' => $orderId, 'book_id' => $bookB->id, 'quantity' => 2])
            ->assertCreated()
            ->assertJsonPath('order.items.1.quantity', 2);

        $this->assertEquals(70, (float) $user->fresh()->deposit);
        $this->assertEquals(0, $bookB->fresh()->active_quantity);
        $this->assertEquals(2, $bookB->fresh()->borrowed_quantity);

        $this->actingAs($user, 'sanctum')
            ->putJson('/api/orders/update', ['order_id' => $orderId, 'items' => []])
            ->assertStatus(422);

        $this->actingAs($admin, 'sanctum')
            ->putJson('/api/orders/update', ['order_id' => $orderId, 'status' => BorrowOrderStatus::Sending->value])
            ->assertOk()
            ->assertJsonPath('order.status', BorrowOrderStatus::Sending->value);

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/orders/items/add', ['order_id' => $orderId, 'book_id' => $bookA->id, 'quantity' => 1])
            ->assertStatus(400);
    }

    public function test_status_lifecycle_and_whole_order_completion_releases_stock_once(): void
    {
        $user = $this->createUserWithDeposit(100);
        $admin = $this->createAdmin();
        $bookA = $this->makeBook('Book A', 10, 3);
        $bookB = $this->makeBook('Book B', 20, 2);

        $order = $this->actingAs($user, 'sanctum')
            ->postJson('/api/orders/add', [
                'items' => [
                    ['book_id' => $bookA->id, 'quantity' => 2],
                    ['book_id' => $bookB->id, 'quantity' => 1],
                ],
            ])
            ->assertCreated()
            ->json('order');

        $this->actingAs($admin, 'sanctum')
            ->putJson('/api/orders/update', ['order_id' => $order['order_id'], 'status' => BorrowOrderStatus::Received->value])
            ->assertStatus(400);

        $this->actingAs($admin, 'sanctum')
            ->putJson('/api/orders/update', ['order_id' => $order['order_id'], 'status' => BorrowOrderStatus::Sending->value])
            ->assertOk()
            ->assertJsonPath('order.status', BorrowOrderStatus::Sending->value);

        $this->actingAs($admin, 'sanctum')
            ->putJson('/api/orders/update', ['order_id' => $order['order_id'], 'status' => BorrowOrderStatus::Received->value])
            ->assertOk()
            ->assertJsonPath('order.status', BorrowOrderStatus::Received->value);

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/orders/complete', ['order_id' => $order['order_id']])
            ->assertOk()
            ->assertJsonPath('order.status', BorrowOrderStatus::Completed->value);

        $this->assertEquals(3, $bookA->fresh()->active_quantity);
        $this->assertEquals(0, $bookA->fresh()->borrowed_quantity);
        $this->assertEquals(2, $bookB->fresh()->active_quantity);
        $this->assertEquals(0, $bookB->fresh()->borrowed_quantity);
        $this->assertEquals(60, (float) $user->fresh()->deposit);

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/orders/complete', ['order_id' => $order['order_id']])
            ->assertOk()
            ->assertJsonPath('order.status', BorrowOrderStatus::Completed->value);

        $this->assertEquals(3, $bookA->fresh()->active_quantity);
        $this->assertEquals(0, $bookA->fresh()->borrowed_quantity);
        $this->assertEquals(2, $bookB->fresh()->active_quantity);
        $this->assertEquals(0, $bookB->fresh()->borrowed_quantity);

        $this->actingAs($admin, 'sanctum')
            ->putJson('/api/orders/update', ['order_id' => $order['order_id'], 'status' => BorrowOrderStatus::Completed->value])
            ->assertOk();
    }

    public function test_admin_book_endpoints_use_active_quantity_only_and_return_category_object(): void
    {
        $admin = $this->createAdmin();

        $created = $this->actingAs($admin, 'sanctum')
            ->withHeaders(['Accept' => 'application/json', 'Accept-Language' => 'en'])
            ->postJson('/api/books/write', [
                'author_id' => $this->author->id,
                'category_id' => $this->category->id,
                'name_ar' => 'Book AR',
                'name_en' => 'Book',
                'description_ar' => 'Description AR',
                'description_en' => 'Description',
                'price' => 20,
                'active_quantity' => 3,
            ])
            ->assertCreated()
            ->assertJsonPath('book.active_quantity', 3)
            ->assertJsonPath('book.borrowed_quantity', 0)
            ->json('book');

        $this->assertArrayNotHasKey('quantity', $created);

        $this->actingAs($admin, 'sanctum')
            ->putJson('/api/books/update', ['book_id' => $created['book_id'], 'active_quantity' => 1])
            ->assertOk()
            ->assertJsonPath('book.active_quantity', 1)
            ->assertJsonPath('book.borrowed_quantity', 0);

        $detail = $this->actingAs($admin, 'sanctum')
            ->withHeaders(['Accept' => 'application/json', 'Accept-Language' => 'en'])
            ->getJson('/api/details?book_id='.$created['book_id'])
            ->assertOk()
            ->assertJsonPath('status_code', 200)
            ->assertJsonPath('book.category.id', $this->category->id)
            ->assertHeader('Content-Language', 'en')
            ->json('book');

        $this->assertIsArray($detail['category']);
        $this->assertArrayNotHasKey('language', $detail);
    }
}
