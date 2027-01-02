<?php

namespace Tests\Feature;

use App\Enums\BorrowOrderStatus;
use App\Models\BorrowOrder;

class OrderCreationTest extends ApiTestCase
{
    public function test_multi_copy_creation_deducts_deposit_reserves_stock_and_omits_legacy_item_fields(): void
    {
        $user = $this->createUserWithDeposit(100);
        $bookA = $this->makeBook('Book A', 10.50, 5);
        $bookB = $this->makeBook('Book B', 5, 3);

        $response = $this->assertApiContract($this->createOrder($user, [
            ['book_id' => $bookA->id, 'quantity' => 2],
            ['book_id' => $bookB->id, 'quantity' => 1],
        ], ['due_date' => '2027-06-15']), 201);

        $response->assertJsonPath('order.status', BorrowOrderStatus::Preparing->value)
            ->assertJsonPath('order.status_name', 'Preparing')
            ->assertJsonPath('order.is_paid', true)
            ->assertJsonPath('order.due_date', '2027-06-15')
            ->assertJsonPath('order.items.0.quantity', 2)
            ->assertJsonPath('order.items.0.borrow_price', 10.50)
            ->assertJsonPath('order.items.1.quantity', 1)
            ->assertJsonCount(2, 'order.items');

        foreach ($response->json('order.items') as $item) {
            $this->assertArrayNotHasKey('is_returned', $item);
            $this->assertArrayNotHasKey('due_date', $item);
        }

        $this->assertEquals(74, (float) $user->fresh()->deposit);
        $this->assertEquals(3, $bookA->fresh()->active_quantity);
        $this->assertEquals(2, $bookA->fresh()->borrowed_quantity);
        $this->assertEquals(2, $bookB->fresh()->active_quantity);
        $this->assertEquals(1, $bookB->fresh()->borrowed_quantity);
    }

    public function test_borrowing_exact_remaining_quantity_succeeds_then_next_order_is_rejected(): void
    {
        $firstUser = $this->createUserWithDeposit(100);
        $secondUser = $this->createUserWithDeposit(100);
        $book = $this->makeBook('Last Copy Book', 10, 2);

        $this->createOrder($firstUser, [['book_id' => $book->id, 'quantity' => 2]])->assertCreated();
        $this->assertEquals(0, $book->fresh()->active_quantity);
        $this->assertEquals(2, $book->fresh()->borrowed_quantity);

        $en = $this->actingAsApi($secondUser, 'en')
            ->postJson('/api/orders/add', ['items' => [['book_id' => $book->id, 'quantity' => 1]]]);
        $this->assertApiContract($en, 409, 'en');
        $this->assertSame('Last Copy Book', $en->json('errors.unavailable_books.0'));
        $this->assertStringContainsString('Last Copy Book', $en->json('message'));

        $ar = $this->actingAsApi($secondUser, 'ar')
            ->postJson('/api/orders/add', ['items' => [['book_id' => $book->id, 'quantity' => 1]]]);
        $this->assertApiContract($ar, 409, 'ar');
        $this->assertSame('Last Copy Book AR', $ar->json('errors.unavailable_books.0'));
        $this->assertStringContainsString('Last Copy Book AR', $ar->json('message'));

        $this->assertEquals(100, (float) $secondUser->fresh()->deposit);
        $this->assertSame(1, BorrowOrder::count());
    }

    public function test_availability_failures_reject_entire_order_with_localized_names_and_no_side_effects(): void
    {
        $user = $this->createUserWithDeposit(100);
        $bookA = $this->makeBook('Short Book', 10, 1);
        $bookB = $this->makeBook('Zero Stock Book', 5, 0);
        $bookC = $this->makeBook('Disabled Book', 5, 5, false);
        $bookOk = $this->makeBook('Healthy Book', 5, 10);

        $en = $this->actingAsApi($user, 'en')->postJson('/api/orders/add', [
            'items' => [
                ['book_id' => $bookOk->id, 'quantity' => 1],
                ['book_id' => $bookA->id, 'quantity' => 2],
                ['book_id' => $bookB->id, 'quantity' => 1],
                ['book_id' => $bookC->id, 'quantity' => 1],
            ],
        ]);
        $this->assertApiContract($en, 409, 'en');
        $this->assertEqualsCanonicalizing(
            ['Short Book', 'Zero Stock Book', 'Disabled Book'],
            $en->json('errors.unavailable_books')
        );
        foreach ($en->json('errors.unavailable_books') as $name) {
            $this->assertStringContainsString($name, $en->json('message'));
        }

        $ar = $this->actingAsApi($user, 'ar')->postJson('/api/orders/add', [
            'items' => [
                ['book_id' => $bookOk->id, 'quantity' => 1],
                ['book_id' => $bookA->id, 'quantity' => 2],
                ['book_id' => $bookB->id, 'quantity' => 1],
                ['book_id' => $bookC->id, 'quantity' => 1],
            ],
        ]);
        $this->assertApiContract($ar, 409, 'ar');
        $this->assertEqualsCanonicalizing(
            ['Short Book AR', 'Zero Stock Book AR', 'Disabled Book AR'],
            $ar->json('errors.unavailable_books')
        );

        $this->assertEquals(100, (float) $user->fresh()->deposit);
        $this->assertEquals(10, $bookOk->fresh()->active_quantity);
        $this->assertEquals(0, $bookOk->fresh()->borrowed_quantity);
        $this->assertEquals(1, $bookA->fresh()->active_quantity);
        $this->assertEquals(0, $bookA->fresh()->borrowed_quantity);
        $this->assertSame(0, BorrowOrder::count());
    }

    public function test_deposit_boundaries_and_shortfall_reject_without_side_effects(): void
    {
        $user = $this->createUserWithDeposit(20);
        $bookA = $this->makeBook('Boundary A', 10, 3);
        $bookB = $this->makeBook('Boundary B', 5, 3);

        $zeroDepositUser = $this->createUserWithDeposit(0);
        $this->assertApiContract($this->createOrder($zeroDepositUser, [
            ['book_id' => $bookA->id, 'quantity' => 1],
        ]), 422)->assertJsonPath('errors.deposit.0', 'Insufficient deposit to cover the order cost');

        $shortByOneCent = $this->actingAsApi($user)->postJson('/api/orders/add', [
            'items' => [
                ['book_id' => $bookA->id, 'quantity' => 2],
                ['book_id' => $bookB->id, 'quantity' => 1],
            ],
        ]);
        $this->assertApiContract($shortByOneCent, 422)
            ->assertJsonPath('errors.deposit.0', 'Insufficient deposit to cover the order cost');

        $this->assertEquals(20, (float) $user->fresh()->deposit);
        $this->assertEquals(0, (float) $zeroDepositUser->fresh()->deposit);
        $this->assertEquals(3, $bookA->fresh()->active_quantity);
        $this->assertEquals(3, $bookB->fresh()->active_quantity);
        $this->assertSame(0, BorrowOrder::count());

        $exact = $this->createOrder($user, [
            ['book_id' => $bookA->id, 'quantity' => 1],
            ['book_id' => $bookB->id, 'quantity' => 2],
        ]);
        $this->assertApiContract($exact, 201);
        $this->assertEquals(0, (float) $user->fresh()->deposit);
        $this->assertEquals(2, $bookA->fresh()->active_quantity);
        $this->assertEquals(1, $bookA->fresh()->borrowed_quantity);
        $this->assertEquals(1, $bookB->fresh()->active_quantity);
        $this->assertEquals(2, $bookB->fresh()->borrowed_quantity);
    }

    public function test_order_creation_validation_and_admin_borrow_rejection_have_no_side_effects(): void
    {
        $user = $this->createUserWithDeposit(100);
        $admin = $this->createAdmin();
        $book = $this->makeBook('Valid Book', 10, 3);

        $this->assertApiContract($this->createOrder($admin, [['book_id' => $book->id, 'quantity' => 1]]), 403);

        $invalidPayloads = [
            [],
            ['items' => []],
            ['items' => [['book_id' => $book->id, 'quantity' => 1], ['book_id' => $book->id, 'quantity' => 1]]],
            ['items' => [['book_id' => $book->id, 'quantity' => 0]]],
            ['items' => [['book_id' => $book->id, 'quantity' => -2]]],
            ['items' => [['book_id' => 999999, 'quantity' => 1]]],
            ['items' => [['quantity' => 1]]],
            ['items' => [['book_id' => $book->id, 'quantity' => 1]], 'due_date' => '2020-01-01'],
            [
                'items' => [['book_id' => $book->id, 'quantity' => 1]],
                'reserved_at' => '2027-05-10',
                'due_date' => '2027-05-01',
            ],
            ['items' => [['book_id' => $book->id, 'quantity' => 1]], 'due_date' => 'not-a-date'],
        ];

        foreach ($invalidPayloads as $payload) {
            $status = isset($payload['items'][0]['book_id']) && $payload['items'][0]['book_id'] === 999999 ? 404 : 422;
            $this->assertApiContract($this->createOrder($user, $payload['items'] ?? [], array_diff_key($payload, ['items' => ''])), $status);
        }

        $this->assertEquals(100, (float) $user->fresh()->deposit);
        $this->assertEquals(3, $book->fresh()->active_quantity);
        $this->assertEquals(0, $book->fresh()->borrowed_quantity);
        $this->assertSame(0, BorrowOrder::count());
    }

    public function test_orders_list_status_filter_and_order_read_ownership(): void
    {
        $user = $this->createUserWithDeposit(200);
        $other = $this->createUserWithDeposit(200);
        $admin = $this->createAdmin();
        $book = $this->makeBook('Filter Book', 10, 10);

        $preparingId = $this->createOrder($user, [['book_id' => $book->id]])->json('order.order_id');
        $sendingId = $this->createOrder($user, [['book_id' => $book->id]])->json('order.order_id');
        $receivedId = $this->createOrder($user, [['book_id' => $book->id]])->json('order.order_id');
        $completedId = $this->createOrder($user, [['book_id' => $book->id]])->json('order.order_id');
        $otherId = $this->createOrder($other, [['book_id' => $book->id]])->json('order.order_id');

        $this->actingAsApi($admin)->putJson('/api/orders/update', ['order_id' => $sendingId, 'status' => 2])->assertOk();
        $this->advanceOrderToReceived($admin, $receivedId);
        $this->advanceOrderToReceived($admin, $completedId);
        $this->assertApiContract($this->actingAsApi($admin)
            ->postJson('/api/orders/complete', ['order_id' => $completedId]), 200);

        $all = $this->assertApiContract($this->actingAsApi($user)->getJson('/api/orders'), 200)
            ->assertJsonCount(4, 'orders')->json('orders');
        $this->assertEqualsCanonicalizing(
            [$preparingId, $sendingId, $receivedId, $completedId],
            array_column($all, 'order_id')
        );

        foreach ([
            '1' => $preparingId, 'preparing' => $preparingId, 'PREPARING' => $preparingId,
            '2' => $sendingId, 'Sending' => $sendingId,
            '3' => $receivedId, 'received' => $receivedId,
            '4' => $completedId, 'COMPLETED' => $completedId,
        ] as $filter => $expectedId) {
            $this->actingAsApi($user)->getJson('/api/orders?status='.$filter)
                ->assertOk()->assertJsonCount(1, 'orders')
                ->assertJsonPath('orders.0.order_id', $expectedId);
        }

        $this->assertApiContract($this->actingAsApi($user)->getJson('/api/orders?status=5'), 422);
        $this->assertApiContract($this->actingAsApi($user)->getJson('/api/orders?status=unknown'), 422);

        $this->assertApiContract($this->actingAsApi($user)->getJson('/api/orders/read?order_id='.$preparingId), 200)
            ->assertJsonPath('order.order_id', $preparingId);
        $this->assertApiContract($this->actingAsApi($user)->getJson('/api/orders/read?order_id='.$otherId), 403);
        $this->assertApiContract($this->actingAsApi($user)->getJson('/api/orders/read?order_id=999999'), 404);
        $this->assertApiContract($this->actingAsApi($user)->getJson('/api/orders/read'), 422);
    }

    public function test_add_item_while_preparing_supports_quantity_and_rejects_all_invalid_cases(): void
    {
        $user = $this->createUserWithDeposit(50);
        $other = $this->createUserWithDeposit(50);
        $admin = $this->createAdmin();
        $bookA = $this->makeBook('Initial Book', 10, 5);
        $bookB = $this->makeBook('Added Book', 5, 3);
        $inactive = $this->makeBook('Inactive Added Book', 5, 3, false);

        $orderId = $this->createOrder($user, [['book_id' => $bookA->id, 'quantity' => 1]])->json('order.order_id');

        $this->assertApiContract($this->actingAsApi($user, 'en')
            ->postJson('/api/orders/items/add', ['order_id' => $orderId, 'book_id' => $bookB->id, 'quantity' => 2]), 201, 'en')
            ->assertJsonPath('order.items.1.quantity', 2)
            ->assertJsonCount(2, 'order.items');

        $this->assertEquals(30, (float) $user->fresh()->deposit);
        $this->assertEquals(1, $bookB->fresh()->active_quantity);
        $this->assertEquals(2, $bookB->fresh()->borrowed_quantity);

        $rejections = [
            ['order_id' => $orderId, 'book_id' => $bookA->id, 'quantity' => 1, 'status' => 409],
            ['order_id' => $orderId, 'book_id' => $bookB->id, 'quantity' => 2, 'status' => 409],
            ['order_id' => $orderId, 'book_id' => $inactive->id, 'quantity' => 1, 'status' => 409],
            ['order_id' => $orderId, 'book_id' => $bookB->id, 'quantity' => 0, 'status' => 422],
            ['order_id' => $orderId, 'book_id' => $bookB->id, 'quantity' => -1, 'status' => 422],
            ['order_id' => $orderId, 'status' => 422],
            ['order_id' => 999999, 'book_id' => $bookB->id, 'status' => 404],
            ['order_id' => $orderId, 'book_id' => 999999, 'status' => 404],
        ];

        foreach ($rejections as $case) {
            $status = $case['status'];
            unset($case['status']);
            $this->assertApiContract($this->actingAsApi($user)->postJson('/api/orders/items/add', $case), $status);
        }

        $this->assertApiContract($this->actingAsApi($other)
            ->postJson('/api/orders/items/add', ['order_id' => $orderId, 'book_id' => $inactive->id, 'quantity' => 1]), 403);

        $freshUser = $this->createUserWithDeposit(10);
        $freshBook = $this->makeBook('Deposit Test Book', 10, 5);
        $tightOrderId = $this->createOrder($freshUser, [['book_id' => $freshBook->id, 'quantity' => 1]])->json('order.order_id');
        $expensiveBook = $this->makeBook('Expensive Book', 5, 5);
        $this->assertApiContract($this->actingAsApi($freshUser)
            ->postJson('/api/orders/items/add', ['order_id' => $tightOrderId, 'book_id' => $expensiveBook->id, 'quantity' => 2]), 422)
            ->assertJsonPath('errors.deposit.0', 'Insufficient deposit to cover the order cost');
        $this->assertEquals(0, (float) $freshUser->fresh()->deposit);
        $this->assertEquals(5, $expensiveBook->fresh()->active_quantity);

        $this->assertApiContract($this->actingAsApi($user)
            ->putJson('/api/orders/update', ['order_id' => $orderId, 'items' => []]), 422);
        $this->assertApiContract($this->actingAsApi($user)
            ->postJson('/api/orders/update', ['order_id' => $orderId, 'items' => []]), 422);

        $this->actingAsApi($admin)->putJson('/api/orders/update', ['order_id' => $orderId, 'status' => 2])->assertOk();
        $this->assertApiContract($this->actingAsApi($admin)
            ->postJson('/api/orders/items/add', ['order_id' => $orderId, 'book_id' => $inactive->id, 'quantity' => 1]), 400);

        $this->advanceOrderToReceived($admin, $orderId);
        $this->assertApiContract($this->actingAsApi($admin)
            ->postJson('/api/orders/items/add', ['order_id' => $orderId, 'book_id' => $inactive->id, 'quantity' => 1]), 400);

        $this->assertApiContract($this->actingAsApi($admin)
            ->postJson('/api/orders/complete', ['order_id' => $orderId]), 200);
        $this->assertApiContract($this->actingAsApi($admin)
            ->postJson('/api/orders/items/add', ['order_id' => $orderId, 'book_id' => $inactive->id, 'quantity' => 1]), 400);

        $this->assertEquals(30, (float) $user->fresh()->deposit);
        $this->assertEquals(3, $inactive->fresh()->active_quantity);
    }
}
