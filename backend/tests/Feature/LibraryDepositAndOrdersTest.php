<?php

namespace Tests\Feature;

use App\Enums\BorrowOrderStatus;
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

    private Author $author;

    private Category $category;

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

    public function test_schema_has_expected_columns(): void
    {
        $this->assertTrue(Schema::hasColumn('users', 'deposit'));
        $this->assertTrue(Schema::hasColumn('books', 'active_quantity'));
        $this->assertTrue(Schema::hasColumn('books', 'borrowed_quantity'));
        $this->assertTrue(Schema::hasColumn('borrowing_items', 'is_returned'));
        $this->assertFalse(Schema::hasColumn('borrowing_items', 'quantity'));
    }

    public function test_signup_initializes_deposit_and_admin_deposit_is_always_null(): void
    {
        $admin = $this->createAdmin();
        $this->assertNull($admin->fresh()->deposit);

        $admin->deposit = 99.99;
        $admin->save();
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

        $this->assertEquals(0, (float) User::where('phone', '0912345678')->firstOrFail()->deposit);
    }

    public function test_admin_can_recharge_regular_user_with_decimals_and_recharges_accumulate(): void
    {
        $admin = $this->createAdmin();
        $user = $this->createUserWithDeposit(0);

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/users/recharge', ['user_id' => $user->id, 'amount' => 10.25])
            ->assertOk()
            ->assertJsonPath('user.deposit', 10.25)
            ->assertJsonPath('user.added_amount', 10.25);

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/users/recharge', ['user_id' => $user->id, 'amount' => 0.75])
            ->assertOk()
            ->assertJsonPath('user.deposit', 11);

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/users/recharge', ['user_id' => $user->id, 'amount' => '5.01'])
            ->assertOk()
            ->assertJsonPath('user.deposit', 16.01);

        $this->assertEquals(16.01, (float) $user->fresh()->deposit);

        $this->actingAs($user->fresh(), 'sanctum')
            ->getJson('/api/user')
            ->assertOk()
            ->assertJsonPath('deposit', '16.01');

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/users/read?role=1')
            ->assertOk()
            ->assertJsonPath('users.0.deposit', 16.01);
    }

    public function test_recharge_rejects_zero_negative_admin_target_and_non_admin(): void
    {
        $admin = $this->createAdmin();
        $user = $this->createUserWithDeposit(25);
        $otherAdmin = $this->createAdmin();

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/users/recharge', ['user_id' => $user->id, 'amount' => 50])
            ->assertForbidden();

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/users/recharge', ['user_id' => $user->id, 'amount' => 0])
            ->assertStatus(422);

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/users/recharge', ['user_id' => $user->id, 'amount' => -10])
            ->assertStatus(422);

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/users/recharge', ['user_id' => $otherAdmin->id, 'amount' => 10])
            ->assertStatus(422)
            ->assertJsonPath('errors.user_id.0', 'Admin accounts have no deposit');

        $this->assertEquals(25, (float) $user->fresh()->deposit);
        $this->assertNull($otherAdmin->fresh()->deposit);
    }

    public function test_admin_account_cannot_place_a_borrow_order(): void
    {
        $admin = $this->createAdmin();
        $book = $this->makeBook('Admin Book', 10, 2);

        $this->actingAs($admin, 'sanctum')
            ->withHeader('Accept-Language', 'en')
            ->postJson('/api/orders/add', ['items' => [['book_id' => $book->id]]])
            ->assertForbidden();

        $this->assertEquals(0, BorrowOrder::count());
        $this->assertEquals(0, BorrowingItem::count());
        $this->assertEquals(2, $book->fresh()->active_quantity);
        $this->assertEquals(0, $book->fresh()->borrowed_quantity);
    }

    public function test_admin_book_quantities_and_available_filter(): void
    {
        $admin = $this->createAdmin();

        $created = $this->actingAs($admin, 'sanctum')
            ->postJson('/api/books/write', [
                'author_id' => $this->author->id,
                'category_id' => $this->category->id,
                'name_ar' => 'Book AR',
                'name_en' => 'Book',
                'description_ar' => 'Description AR',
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

        $unavailable = $this->makeBook('Unavailable Book', 10, 0);
        $availableBooks = $this->actingAs($admin, 'sanctum')
            ->getJson('/api/books/read?available_only=1')
            ->assertOk()
            ->json('books');

        $this->assertNotContains($unavailable->id, array_column($availableBooks, 'book_id'));
        $this->assertEquals(0, $unavailable->fresh()->active_quantity);
    }

    public function test_unavailable_book_rejects_entire_order_with_name_and_no_side_effects(): void
    {
        $user = $this->createUserWithDeposit(100);
        $available = $this->makeBook('Available Book', 20, 2);
        $unavailable = $this->makeBook('Sold Out Book', 15, 0);

        $this->actingAs($user, 'sanctum')
            ->withHeader('Accept-Language', 'en')
            ->postJson('/api/orders/add', [
                'items' => [
                    ['book_id' => $available->id],
                    ['book_id' => $unavailable->id],
                ],
            ])
            ->assertStatus(409)
            ->assertJsonPath('message', 'Unavailable book(s): Sold Out Book')
            ->assertJsonPath('errors.unavailable_books.0', 'Sold Out Book');

        $this->assertEquals(100, (float) $user->fresh()->deposit);
        $this->assertEquals(2, $available->fresh()->active_quantity);
        $this->assertEquals(0, $available->fresh()->borrowed_quantity);
        $this->assertEquals(0, $unavailable->fresh()->active_quantity);
        $this->assertEquals(0, $unavailable->fresh()->borrowed_quantity);
        $this->assertEquals(0, BorrowOrder::count());
        $this->assertEquals(0, BorrowingItem::count());
    }

    public function test_multiple_unavailable_books_return_all_names(): void
    {
        $user = $this->createUserWithDeposit(100);
        $soldOut = $this->makeBook('Sold Out Book', 10, 0);
        $inactive = $this->makeBook('Inactive Book', 10, 3, false);
        $available = $this->makeBook('Available Book', 10, 1);

        $this->actingAs($user, 'sanctum')
            ->withHeader('Accept-Language', 'en')
            ->postJson('/api/orders/add', [
                'items' => [
                    ['book_id' => $available->id],
                    ['book_id' => $soldOut->id],
                    ['book_id' => $inactive->id],
                ],
            ])
            ->assertStatus(409)
            ->assertJsonPath('errors.unavailable_books', ['Sold Out Book', 'Inactive Book']);

        $this->assertEquals(100, (float) $user->fresh()->deposit);
        $this->assertEquals(1, $available->fresh()->active_quantity);
        $this->assertEquals(0, $available->fresh()->borrowed_quantity);
        $this->assertEquals(0, BorrowOrder::count());
    }

    public function test_last_available_copy_succeeds_then_next_order_is_rejected_with_name(): void
    {
        $userA = $this->createUserWithDeposit(50);
        $userB = $this->createUserWithDeposit(50);
        $book = $this->makeBook('Last Copy Book', 12, 1);

        $this->actingAs($userA, 'sanctum')
            ->postJson('/api/orders/add', ['items' => [['book_id' => $book->id]]])
            ->assertCreated()
            ->assertJsonPath('order.status', BorrowOrderStatus::Preparing->value);

        $this->assertEquals(0, $book->fresh()->active_quantity);
        $this->assertEquals(1, $book->fresh()->borrowed_quantity);
        $this->assertEquals(38, (float) $userA->fresh()->deposit);

        $this->actingAs($userB, 'sanctum')
            ->withHeader('Accept-Language', 'en')
            ->postJson('/api/orders/add', ['items' => [['book_id' => $book->id]]])
            ->assertStatus(409)
            ->assertJsonPath('errors.unavailable_books.0', 'Last Copy Book');

        $this->assertEquals(50, (float) $userB->fresh()->deposit);
        $this->assertEquals(1, BorrowOrder::count());
    }

    public function test_insufficient_deposit_rejects_zero_and_short_by_one_cent_with_no_side_effects(): void
    {
        $book = $this->makeBook('Priced Book', 20, 3);
        $zeroDepositUser = $this->createUserWithDeposit(0);
        $shortUser = $this->createUserWithDeposit(19.99);

        foreach ([$zeroDepositUser, $shortUser] as $user) {
            $beforeDeposit = (float) $user->fresh()->deposit;

            $this->actingAs($user, 'sanctum')
                ->postJson('/api/orders/add', ['items' => [['book_id' => $book->id]]])
                ->assertStatus(422)
                ->assertJsonPath('success', false)
                ->assertJsonPath('errors.deposit.0', 'Insufficient deposit to cover the order cost');

            $this->assertEquals($beforeDeposit, (float) $user->fresh()->deposit);
        }

        $this->assertEquals(3, $book->fresh()->active_quantity);
        $this->assertEquals(0, $book->fresh()->borrowed_quantity);
        $this->assertEquals(0, BorrowOrder::count());
        $this->assertEquals(0, BorrowingItem::count());
    }

    public function test_exact_deposit_boundary_succeeds_and_leaves_zero(): void
    {
        $user = $this->createUserWithDeposit(35.50);
        $bookA = $this->makeBook('Book A', 20.25, 1);
        $bookB = $this->makeBook('Book B', 15.25, 1);

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/orders/add', [
                'items' => [
                    ['book_id' => $bookA->id],
                    ['book_id' => $bookB->id],
                ],
            ])
            ->assertCreated()
            ->assertJsonPath('order.is_paid', true)
            ->assertJsonCount(2, 'order.items');

        $this->assertEquals(0, (float) $user->fresh()->deposit);
        $this->assertEquals(0, $bookA->fresh()->active_quantity);
        $this->assertEquals(1, $bookA->fresh()->borrowed_quantity);
        $this->assertEquals(0, $bookB->fresh()->active_quantity);
        $this->assertEquals(1, $bookB->fresh()->borrowed_quantity);
    }

    public function test_order_rejects_duplicate_book_quantity_gt_one_empty_items_and_past_due_dates(): void
    {
        $user = $this->createUserWithDeposit(200);
        $book = $this->makeBook('Book A', 15, 3);

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/orders/add', [
                'items' => [
                    ['book_id' => $book->id],
                    ['book_id' => $book->id],
                ],
            ])
            ->assertStatus(422);

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/orders/add', [
                'items' => [['book_id' => $book->id, 'quantity' => 2]],
            ])
            ->assertStatus(422);

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/orders/add', ['items' => []])
            ->assertStatus(422);

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/orders/add', [
                'reserved_at' => '2027-02-10 10:00:00',
                'due_date' => '2027-02-09',
                'items' => [['book_id' => $book->id]],
            ])
            ->assertStatus(422)
            ->assertJsonPath('errors.due_date.0', 'due_date must not be before reserved_at date');

        $itemDueDateResponse = $this->actingAs($user, 'sanctum')
            ->postJson('/api/orders/add', [
                'reserved_at' => '2027-02-10 10:00:00',
                'due_date' => '2027-02-20',
                'items' => [['book_id' => $book->id, 'due_date' => '2027-02-09']],
            ])
            ->assertStatus(422);

        $this->assertEquals(
            'due_date must not be before reserved_at date',
            $itemDueDateResponse->json('errors')['items.0.due_date'][0]
        );

        $this->assertEquals(200, (float) $user->fresh()->deposit);
        $this->assertEquals(3, $book->fresh()->active_quantity);
        $this->assertEquals(0, $book->fresh()->borrowed_quantity);
        $this->assertEquals(0, BorrowOrder::count());
    }

    public function test_order_acceptance_deducts_deposit_and_updates_book_quantities(): void
    {
        $user = $this->createUserWithDeposit(100);
        $bookA = $this->makeBook('Book A', 25.50, 2);
        $bookB = $this->makeBook('Book B', 14.50, 1);

        $response = $this->actingAs($user, 'sanctum')
            ->postJson('/api/orders/add', [
                'due_date' => '2027-01-20',
                'items' => [
                    ['book_id' => $bookA->id, 'due_date' => '2027-01-10'],
                    ['book_id' => $bookB->id, 'due_date' => '2027-01-15'],
                ],
            ])
            ->assertCreated()
            ->assertJsonPath('order.status', BorrowOrderStatus::Preparing->value)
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
    }

    public function test_add_item_while_preparing_updates_quantities_deposit_and_later_due_date(): void
    {
        $user = $this->createUserWithDeposit(100);
        $bookA = $this->makeBook('Book A', 30, 2);
        $bookB = $this->makeBook('Book B', 20, 2);

        $order = $this->actingAs($user, 'sanctum')
            ->postJson('/api/orders/add', [
                'due_date' => '2027-01-10',
                'items' => [['book_id' => $bookA->id, 'due_date' => '2027-01-10']],
            ])
            ->assertCreated()
            ->json('order');

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/orders/items/add', [
                'order_id' => $order['order_id'],
                'book_id' => $bookB->id,
                'due_date' => '2027-02-01',
            ])
            ->assertCreated()
            ->assertJsonPath('order.due_date', '2027-02-01')
            ->assertJsonCount(2, 'order.items')
            ->assertJsonPath('order.items.1.is_returned', false)
            ->assertJsonPath('order.items.1.borrow_price', 20);

        $this->assertEquals(50, (float) $user->fresh()->deposit);
        $this->assertEquals(1, $bookA->fresh()->active_quantity);
        $this->assertEquals(1, $bookA->fresh()->borrowed_quantity);
        $this->assertEquals(1, $bookB->fresh()->active_quantity);
        $this->assertEquals(1, $bookB->fresh()->borrowed_quantity);
    }

    public function test_add_item_rejects_insufficient_deposit_and_unavailable_book_with_no_side_effects(): void
    {
        $user = $this->createUserWithDeposit(40);
        $bookA = $this->makeBook('Book A', 30, 2);
        $expensive = $this->makeBook('Expensive Book', 20, 2);
        $soldOut = $this->makeBook('Sold Out Book', 5, 0);
        $inactive = $this->makeBook('Inactive Book', 5, 1, false);

        $orderId = $this->actingAs($user, 'sanctum')
            ->postJson('/api/orders/add', ['items' => [['book_id' => $bookA->id]]])
            ->assertCreated()
            ->json('order.order_id');

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/orders/items/add', ['order_id' => $orderId, 'book_id' => $expensive->id])
            ->assertStatus(422)
            ->assertJsonPath('errors.deposit.0', 'Insufficient deposit to cover the order cost');

        $this->actingAs($user, 'sanctum')
            ->withHeader('Accept-Language', 'en')
            ->postJson('/api/orders/items/add', ['order_id' => $orderId, 'book_id' => $soldOut->id])
            ->assertStatus(409)
            ->assertJsonPath('errors.unavailable_books.0', 'Sold Out Book');

        $this->actingAs($user, 'sanctum')
            ->withHeader('Accept-Language', 'en')
            ->postJson('/api/orders/items/add', ['order_id' => $orderId, 'book_id' => $inactive->id])
            ->assertStatus(409)
            ->assertJsonPath('errors.unavailable_books.0', 'Inactive Book');

        $this->assertEquals(10, (float) $user->fresh()->deposit);
        $this->assertEquals(2, $expensive->fresh()->active_quantity);
        $this->assertEquals(0, $expensive->fresh()->borrowed_quantity);
        $this->assertEquals(1, $inactive->fresh()->active_quantity);
        $this->assertEquals(0, $inactive->fresh()->borrowed_quantity);
        $this->assertCount(1, BorrowingItem::where('borrow_order_id', $orderId)->get());
    }

    public function test_add_item_rejects_duplicate_book_in_same_order(): void
    {
        $user = $this->createUserWithDeposit(100);
        $book = $this->makeBook('Book A', 30, 3);

        $orderId = $this->actingAs($user, 'sanctum')
            ->postJson('/api/orders/add', ['items' => [['book_id' => $book->id]]])
            ->assertCreated()
            ->json('order.order_id');

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/orders/items/add', ['order_id' => $orderId, 'book_id' => $book->id])
            ->assertStatus(409)
            ->assertJsonPath('errors.book_id.0', 'Book already exists in this order');

        $this->assertEquals(70, (float) $user->fresh()->deposit);
        $this->assertEquals(2, $book->fresh()->active_quantity);
        $this->assertEquals(1, $book->fresh()->borrowed_quantity);
        $this->assertCount(1, BorrowingItem::where('borrow_order_id', $orderId)->get());
    }

    public function test_add_item_rejected_after_received_or_completed(): void
    {
        $user = $this->createUserWithDeposit(100);
        $admin = $this->createAdmin();
        $bookA = $this->makeBook('Book A', 30, 2);
        $bookB = $this->makeBook('Book B', 20, 2);

        $orderId = $this->actingAs($user, 'sanctum')
            ->postJson('/api/orders/add', ['items' => [['book_id' => $bookA->id]]])
            ->assertCreated()
            ->json('order.order_id');

        $this->actingAs($admin, 'sanctum')
            ->putJson('/api/orders/update', ['order_id' => $orderId, 'status' => BorrowOrderStatus::Received->value])
            ->assertOk()
            ->assertJsonPath('order.status', BorrowOrderStatus::Received->value);

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/orders/items/add', ['order_id' => $orderId, 'book_id' => $bookB->id])
            ->assertStatus(400);

        $itemId = BorrowingItem::where('borrow_order_id', $orderId)->firstOrFail()->id;
        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/orders/return', ['order_id' => $orderId, 'item_id' => $itemId])
            ->assertOk()
            ->assertJsonPath('order.status', BorrowOrderStatus::Completed->value);

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/orders/items/add', ['order_id' => $orderId, 'book_id' => $bookB->id])
            ->assertStatus(400);

        $this->assertEquals(70, (float) $user->fresh()->deposit);
        $this->assertEquals(2, $bookB->fresh()->active_quantity);
        $this->assertEquals(0, $bookB->fresh()->borrowed_quantity);
        $this->assertCount(1, BorrowingItem::where('borrow_order_id', $orderId)->get());
    }

    public function test_another_user_cannot_add_item_to_order(): void
    {
        $owner = $this->createUserWithDeposit(100);
        $other = $this->createUserWithDeposit(100);
        $bookA = $this->makeBook('Book A', 30, 2);
        $bookB = $this->makeBook('Book B', 20, 2);

        $orderId = $this->actingAs($owner, 'sanctum')
            ->postJson('/api/orders/add', ['items' => [['book_id' => $bookA->id]]])
            ->assertCreated()
            ->json('order.order_id');

        $this->actingAs($other, 'sanctum')
            ->postJson('/api/orders/items/add', ['order_id' => $orderId, 'book_id' => $bookB->id])
            ->assertForbidden();

        $this->assertEquals(70, (float) $owner->fresh()->deposit);
        $this->assertEquals(100, (float) $other->fresh()->deposit);
        $this->assertEquals(2, $bookB->fresh()->active_quantity);
        $this->assertCount(1, BorrowingItem::where('borrow_order_id', $orderId)->get());
    }

    public function test_update_rejects_items_and_non_admin_status_changes(): void
    {
        $user = $this->createUserWithDeposit(100);
        $book = $this->makeBook('Book A', 30, 2);

        $orderId = $this->actingAs($user, 'sanctum')
            ->postJson('/api/orders/add', ['items' => [['book_id' => $book->id]]])
            ->assertCreated()
            ->json('order.order_id');

        $this->actingAs($user, 'sanctum')
            ->putJson('/api/orders/update', [
                'order_id' => $orderId,
                'items' => [['book_id' => $book->id]],
            ])
            ->assertStatus(422)
            ->assertJsonPath('errors.items.0', 'Items cannot be modified or deleted; use /orders/items/add to add a new item');

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/orders/update', [
                'order_id' => $orderId,
                'status' => BorrowOrderStatus::Completed->value,
            ])
            ->assertForbidden();

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/orders/delete', ['order_id' => $orderId])
            ->assertNotFound();

        $this->actingAs($user, 'sanctum')
            ->deleteJson('/api/orders/'.$orderId)
            ->assertNotFound();

        $this->assertEquals(BorrowOrderStatus::Preparing, BorrowOrder::findOrFail($orderId)->status);
        $this->assertCount(1, BorrowingItem::where('borrow_order_id', $orderId)->get());
    }

    public function test_one_by_one_return_keeps_status_received_until_last_item_completes(): void
    {
        $user = $this->createUserWithDeposit(200);
        $admin = $this->createAdmin();
        $bookA = $this->makeBook('Book A', 30, 1);
        $bookB = $this->makeBook('Book B', 20, 1);

        $order = $this->actingAs($user, 'sanctum')
            ->postJson('/api/orders/add', [
                'items' => [
                    ['book_id' => $bookA->id, 'due_date' => '2027-01-05'],
                    ['book_id' => $bookB->id, 'due_date' => '2027-01-10'],
                ],
            ])
            ->assertCreated()
            ->json('order');

        $this->actingAs($admin, 'sanctum')
            ->putJson('/api/orders/update', ['order_id' => $order['order_id'], 'status' => BorrowOrderStatus::Received->value])
            ->assertOk();

        $itemA = $order['items'][0]['item_id'];
        $itemB = $order['items'][1]['item_id'];

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/orders/items/return', ['order_id' => $order['order_id'], 'item_id' => $itemA])
            ->assertOk()
            ->assertJsonPath('order.status', BorrowOrderStatus::Received->value)
            ->assertJsonPath('order.items.0.is_returned', true)
            ->assertJsonPath('order.items.1.is_returned', false);

        $this->assertEquals(1, $bookA->fresh()->active_quantity);
        $this->assertEquals(0, $bookA->fresh()->borrowed_quantity);
        $this->assertEquals(0, $bookB->fresh()->active_quantity);
        $this->assertEquals(1, $bookB->fresh()->borrowed_quantity);
        $this->assertEquals(150, (float) $user->fresh()->deposit);

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/orders/return', ['order_id' => $order['order_id'], 'item_id' => $itemB])
            ->assertOk()
            ->assertJsonPath('order.status', BorrowOrderStatus::Completed->value)
            ->assertJsonPath('order.items.0.is_returned', true)
            ->assertJsonPath('order.items.1.is_returned', true);

        $this->assertEquals(1, $bookB->fresh()->active_quantity);
        $this->assertEquals(0, $bookB->fresh()->borrowed_quantity);
        $this->assertEquals(150, (float) $user->fresh()->deposit);
    }

    public function test_whole_order_return_completes_and_repeat_calls_do_not_double_release(): void
    {
        $user = $this->createUserWithDeposit(100);
        $admin = $this->createAdmin();
        $bookA = $this->makeBook('Book A', 30, 2);
        $bookB = $this->makeBook('Book B', 20, 1);

        $order = $this->actingAs($user, 'sanctum')
            ->postJson('/api/orders/add', [
                'items' => [
                    ['book_id' => $bookA->id],
                    ['book_id' => $bookB->id],
                ],
            ])
            ->assertCreated()
            ->json('order');

        $this->actingAs($admin, 'sanctum')
            ->putJson('/api/orders/update', ['order_id' => $order['order_id'], 'status' => BorrowOrderStatus::Received->value])
            ->assertOk();

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/orders/return', ['order_id' => $order['order_id']])
            ->assertOk()
            ->assertJsonPath('order.status', BorrowOrderStatus::Completed->value);

        $this->assertTrue(BorrowingItem::where('borrow_order_id', $order['order_id'])->get()->every(fn ($item) => (bool) $item->is_returned));
        $this->assertEquals(2, $bookA->fresh()->active_quantity);
        $this->assertEquals(0, $bookA->fresh()->borrowed_quantity);
        $this->assertEquals(1, $bookB->fresh()->active_quantity);
        $this->assertEquals(0, $bookB->fresh()->borrowed_quantity);

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/orders/return', ['order_id' => $order['order_id']])
            ->assertOk()
            ->assertJsonPath('order.status', BorrowOrderStatus::Completed->value);

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/orders/items/return', [
                'order_id' => $order['order_id'],
                'item_ids' => [$order['items'][0]['item_id'], $order['items'][1]['item_id']],
            ])
            ->assertOk()
            ->assertJsonPath('order.status', BorrowOrderStatus::Completed->value);

        $this->assertEquals(2, $bookA->fresh()->active_quantity);
        $this->assertEquals(0, $bookA->fresh()->borrowed_quantity);
        $this->assertEquals(1, $bookB->fresh()->active_quantity);
        $this->assertEquals(0, $bookB->fresh()->borrowed_quantity);
        $this->assertEquals(50, (float) $user->fresh()->deposit);
    }

    public function test_re_returning_already_returned_item_does_not_double_release(): void
    {
        $user = $this->createUserWithDeposit(100);
        $admin = $this->createAdmin();
        $bookA = $this->makeBook('Book A', 30, 1);
        $bookB = $this->makeBook('Book B', 20, 1);

        $order = $this->actingAs($user, 'sanctum')
            ->postJson('/api/orders/add', [
                'items' => [
                    ['book_id' => $bookA->id],
                    ['book_id' => $bookB->id],
                ],
            ])
            ->assertCreated()
            ->json('order');

        $itemA = $order['items'][0]['item_id'];

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/orders/return', ['order_id' => $order['order_id'], 'item_id' => $itemA])
            ->assertOk()
            ->assertJsonPath('order.status', BorrowOrderStatus::Preparing->value);

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/orders/return', ['order_id' => $order['order_id'], 'item_id' => $itemA])
            ->assertOk()
            ->assertJsonPath('order.items.0.is_returned', true)
            ->assertJsonPath('order.status', BorrowOrderStatus::Preparing->value);

        $this->assertEquals(1, $bookA->fresh()->active_quantity);
        $this->assertEquals(0, $bookA->fresh()->borrowed_quantity);
        $this->assertEquals(0, $bookB->fresh()->active_quantity);
        $this->assertEquals(1, $bookB->fresh()->borrowed_quantity);
    }

    public function test_return_requires_admin_and_rejects_item_from_different_order(): void
    {
        $user = $this->createUserWithDeposit(100);
        $admin = $this->createAdmin();
        $bookA = $this->makeBook('Book A', 30, 2);
        $bookB = $this->makeBook('Book B', 20, 2);

        $orderOne = $this->actingAs($user, 'sanctum')
            ->postJson('/api/orders/add', ['items' => [['book_id' => $bookA->id]]])
            ->assertCreated()
            ->json('order');

        $orderTwo = $this->actingAs($user, 'sanctum')
            ->postJson('/api/orders/add', ['items' => [['book_id' => $bookB->id]]])
            ->assertCreated()
            ->json('order');

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/orders/return', ['order_id' => $orderOne['order_id']])
            ->assertForbidden();

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/orders/return', [
                'order_id' => $orderOne['order_id'],
                'item_id' => $orderTwo['items'][0]['item_id'],
            ])
            ->assertNotFound()
            ->assertJsonPath('message', 'Order item not found by ID: '.$orderTwo['items'][0]['item_id']);

        $this->assertEquals(1, $bookA->fresh()->active_quantity);
        $this->assertEquals(1, $bookB->fresh()->active_quantity);
        $this->assertEquals(50, (float) $user->fresh()->deposit);
    }

    public function test_admin_cannot_manually_complete_order_while_any_item_is_unreturned(): void
    {
        $user = $this->createUserWithDeposit(100);
        $admin = $this->createAdmin();
        $bookA = $this->makeBook('Book A', 30, 2);
        $bookB = $this->makeBook('Book B', 20, 2);

        $order = $this->actingAs($user, 'sanctum')
            ->postJson('/api/orders/add', [
                'items' => [
                    ['book_id' => $bookA->id],
                    ['book_id' => $bookB->id],
                ],
            ])
            ->assertCreated()
            ->json('order');

        $this->actingAs($admin, 'sanctum')
            ->putJson('/api/orders/update', ['order_id' => $order['order_id'], 'status' => BorrowOrderStatus::Received->value])
            ->assertOk();

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/orders/items/return', [
                'order_id' => $order['order_id'],
                'item_id' => $order['items'][0]['item_id'],
            ])
            ->assertOk();

        $this->actingAs($admin, 'sanctum')
            ->putJson('/api/orders/update', ['order_id' => $order['order_id'], 'status' => BorrowOrderStatus::Completed->value])
            ->assertStatus(422)
            ->assertJsonPath('message', 'Cannot complete order until all items are returned');

        $this->assertEquals(BorrowOrderStatus::Received, BorrowOrder::findOrFail($order['order_id'])->status);
    }

    private function createAdmin(): User
    {
        return User::factory()->admin()->create();
    }

    private function createUserWithDeposit(float $deposit = 0): User
    {
        return User::factory()->create(['deposit' => $deposit]);
    }

    private function makeBook(
        string $nameEn,
        float $price = 10,
        int $activeQuantity = 1,
        bool $isActive = true
    ): Book {
        return Book::create([
            'author_id' => $this->author->id,
            'category_id' => $this->category->id,
            'name_ar' => $nameEn.' AR',
            'name_en' => $nameEn,
            'description_ar' => 'Description AR',
            'description_en' => 'Description',
            'price' => $price,
            'quantity' => $activeQuantity,
            'active_quantity' => $activeQuantity,
            'borrowed_quantity' => 0,
            'is_active' => $isActive,
        ]);
    }
}
