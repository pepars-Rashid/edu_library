<?php

namespace Tests\Feature;

use App\Enums\BorrowOrderStatus;
use App\Models\BorrowOrder;

class OrderLifecycleTest extends ApiTestCase
{
    public function test_forward_lifecycle_and_complete_endpoint_release_stock_once_without_refund(): void
    {
        $user = $this->createUserWithDeposit(100);
        $admin = $this->createAdmin();
        $bookA = $this->makeBook('Lifecycle A', 10, 3);
        $bookB = $this->makeBook('Lifecycle B', 20, 2);

        $order = $this->createOrder($user, [
            ['book_id' => $bookA->id, 'quantity' => 2],
            ['book_id' => $bookB->id, 'quantity' => 1],
        ])->assertCreated()->json('order');
        $orderId = $order['order_id'];

        $this->assertNull($order['picked_up_at']);
        $this->assertEquals(60, (float) $user->fresh()->deposit);

        $sending = $this->assertApiContract($this->actingAsApi($admin)
            ->putJson('/api/orders/update', ['order_id' => $orderId, 'status' => BorrowOrderStatus::Sending->value]), 200);
        $sending->assertJsonPath('order.status', BorrowOrderStatus::Sending->value)
            ->assertJsonPath('order.status_name', 'Sending');
        $this->assertEquals(1, $bookA->fresh()->active_quantity);
        $this->assertEquals(2, $bookA->fresh()->borrowed_quantity);

        $received = $this->assertApiContract($this->actingAsApi($admin)
            ->putJson('/api/orders/update', ['order_id' => $orderId, 'status' => 'received']), 200);
        $received->assertJsonPath('order.status', BorrowOrderStatus::Received->value)
            ->assertJsonPath('order.status_name', 'Received');
        $this->assertNotNull($received->json('order.picked_up_at'));
        $this->assertEquals(1, $bookA->fresh()->active_quantity);
        $this->assertEquals(2, $bookA->fresh()->borrowed_quantity);

        $completed = $this->assertApiContract($this->actingAsApi($admin)
            ->postJson('/api/orders/complete', ['order_id' => $orderId]), 200);
        $completed->assertJsonPath('order.status', BorrowOrderStatus::Completed->value)
            ->assertJsonPath('order.status_name', 'Completed');

        $this->assertEquals(3, $bookA->fresh()->active_quantity);
        $this->assertEquals(0, $bookA->fresh()->borrowed_quantity);
        $this->assertEquals(2, $bookB->fresh()->active_quantity);
        $this->assertEquals(0, $bookB->fresh()->borrowed_quantity);
        $this->assertEquals(60, (float) $user->fresh()->deposit);

        $this->assertApiContract($this->actingAsApi($admin)
            ->postJson('/api/orders/complete', ['order_id' => $orderId]), 200);
        $this->assertApiContract($this->actingAsApi($admin)
            ->putJson('/api/orders/update', ['order_id' => $orderId, 'status' => 'completed']), 200);
        $this->assertApiContract($this->actingAsApi($admin)
            ->postJson('/api/orders/update', ['order_id' => $orderId, 'status' => 4]), 200);

        $this->assertEquals(3, $bookA->fresh()->active_quantity);
        $this->assertEquals(0, $bookA->fresh()->borrowed_quantity);
        $this->assertGreaterThanOrEqual(0, $bookA->fresh()->borrowed_quantity);
        $this->assertEquals(2, $bookB->fresh()->active_quantity);
        $this->assertEquals(0, $bookB->fresh()->borrowed_quantity);
        $this->assertEquals(60, (float) $user->fresh()->deposit);
    }

    public function test_completion_via_both_update_methods_releases_stock_once(): void
    {
        $user = $this->createUserWithDeposit(100);
        $admin = $this->createAdmin();
        $book = $this->makeBook('Update Complete Book', 10, 4);

        $firstOrder = $this->createOrder($user, [['book_id' => $book->id, 'quantity' => 3]])->json('order.order_id');
        $this->advanceOrderToReceived($admin, $firstOrder);

        $this->assertApiContract($this->actingAsApi($admin)
            ->putJson('/api/orders/update', ['order_id' => $firstOrder, 'status' => 4]), 200)
            ->assertJsonPath('order.status', 4);
        $this->assertEquals(4, $book->fresh()->active_quantity);
        $this->assertEquals(0, $book->fresh()->borrowed_quantity);

        $secondOrder = $this->createOrder($user, [['book_id' => $book->id, 'quantity' => 2]])->json('order.order_id');
        $this->advanceOrderToReceived($admin, $secondOrder);

        $this->assertApiContract($this->actingAsApi($admin)
            ->postJson('/api/orders/update', ['order_id' => $secondOrder, 'status' => 'completed']), 200)
            ->assertJsonPath('order.status', 4);
        $this->assertEquals(4, $book->fresh()->active_quantity);
        $this->assertEquals(0, $book->fresh()->borrowed_quantity);
        $this->assertEquals(50, (float) $user->fresh()->deposit);
    }

    public function test_invalid_forward_and_backward_transitions_are_rejected_with_400(): void
    {
        $user = $this->createUserWithDeposit(500);
        $admin = $this->createAdmin();
        $book = $this->makeBook('Transition Book', 10, 20);

        $orderId = $this->createOrder($user, [['book_id' => $book->id, 'quantity' => 1]])->json('order.order_id');
        $this->assertApiContract($this->actingAsApi($admin)
            ->putJson('/api/orders/update', ['order_id' => $orderId, 'status' => 3]), 400);
        $this->assertApiContract($this->actingAsApi($admin)
            ->putJson('/api/orders/update', ['order_id' => $orderId, 'status' => 4]), 400);
        $this->assertApiContract($this->actingAsApi($admin)
            ->postJson('/api/orders/complete', ['order_id' => $orderId]), 400);

        $this->assertApiContract($this->actingAsApi($admin)
            ->putJson('/api/orders/update', ['order_id' => $orderId, 'status' => 2]), 200);
        $this->assertApiContract($this->actingAsApi($admin)
            ->putJson('/api/orders/update', ['order_id' => $orderId, 'status' => 4]), 400);
        $this->assertApiContract($this->actingAsApi($admin)
            ->putJson('/api/orders/update', ['order_id' => $orderId, 'status' => 1]), 400);
        $this->assertApiContract($this->actingAsApi($admin)
            ->postJson('/api/orders/complete', ['order_id' => $orderId]), 400);

        $this->assertApiContract($this->actingAsApi($admin)
            ->putJson('/api/orders/update', ['order_id' => $orderId, 'status' => 3]), 200);
        $this->assertApiContract($this->actingAsApi($admin)
            ->putJson('/api/orders/update', ['order_id' => $orderId, 'status' => 2]), 400);
        $this->assertApiContract($this->actingAsApi($admin)
            ->putJson('/api/orders/update', ['order_id' => $orderId, 'status' => 1]), 400);

        $this->assertApiContract($this->actingAsApi($admin)
            ->postJson('/api/orders/complete', ['order_id' => $orderId]), 200);
        foreach ([3, 2, 1] as $backwardStatus) {
            $this->assertApiContract($this->actingAsApi($admin)
                ->putJson('/api/orders/update', ['order_id' => $orderId, 'status' => $backwardStatus]), 400);
        }

        $this->assertEquals(20, $book->fresh()->active_quantity);
        $this->assertEquals(0, $book->fresh()->borrowed_quantity);
        $this->assertSame(BorrowOrderStatus::Completed->value, BorrowOrder::findOrFail($orderId)->status->value);
    }

    public function test_due_date_update_permissions_and_validation(): void
    {
        $user = $this->createUserWithDeposit(100);
        $other = $this->createUserWithDeposit(100);
        $admin = $this->createAdmin();
        $book = $this->makeBook('Due Date Book', 10, 5);

        $orderId = $this->createOrder($user, [['book_id' => $book->id]], [
            'reserved_at' => '2027-05-10',
            'due_date' => '2027-05-20',
        ])->assertCreated()->json('order.order_id');

        $this->assertApiContract($this->actingAsApi($user)
            ->putJson('/api/orders/update', ['order_id' => $orderId, 'due_date' => '2027-05-25']), 200)
            ->assertJsonPath('order.due_date', '2027-05-25');

        $this->assertApiContract($this->actingAsApi($user)
            ->putJson('/api/orders/update', ['order_id' => $orderId, 'due_date' => '2027-05-09']), 422);

        $this->assertApiContract($this->actingAsApi($user)
            ->putJson('/api/orders/update', ['order_id' => $orderId, 'status' => 2]), 403);
        $this->assertApiContract($this->actingAsApi($user)
            ->putJson('/api/orders/update', ['order_id' => $orderId, 'is_paid' => false]), 403);
        $this->assertApiContract($this->actingAsApi($user)
            ->putJson('/api/orders/update', ['order_id' => $orderId]), 422);
        $this->assertApiContract($this->actingAsApi($other)
            ->putJson('/api/orders/update', ['order_id' => $orderId, 'due_date' => '2027-05-26']), 403);
        $this->assertApiContract($this->actingAsApi($user)
            ->postJson('/api/orders/complete', ['order_id' => $orderId]), 403);
        $this->assertApiContract($this->actingAsApi($user)
            ->getJson('/api/admin/orders/read'), 403);

        $this->assertApiContract($this->actingAsApi($admin)
            ->putJson('/api/orders/update', ['order_id' => $orderId, 'status' => 2]), 200);
        $this->assertApiContract($this->actingAsApi($user)
            ->putJson('/api/orders/update', ['order_id' => $orderId, 'due_date' => '2027-05-30']), 400);
        $this->assertApiContract($this->actingAsApi($admin)
            ->putJson('/api/orders/update', ['order_id' => $orderId, 'is_paid' => false]), 200)
            ->assertJsonPath('order.is_paid', false);

        $this->advanceOrderToReceived($admin, $orderId);
        $this->assertApiContract($this->actingAsApi($user)
            ->putJson('/api/orders/update', ['order_id' => $orderId, 'due_date' => '2027-05-30']), 400);
        $this->assertApiContract($this->actingAsApi($admin)
            ->postJson('/api/orders/complete', ['order_id' => $orderId]), 200);
        $this->assertApiContract($this->actingAsApi($user)
            ->putJson('/api/orders/update', ['order_id' => $orderId, 'due_date' => '2027-05-30']), 400);
    }

    public function test_admin_orders_read_lists_all_orders_and_single_order_with_user_summary(): void
    {
        $user = $this->createUserWithDeposit(100, ['name' => 'Borrower', 'phone' => '0900000010']);
        $admin = $this->createAdmin();
        $book = $this->makeBook('Admin Read Book', 10, 3);
        $orderId = $this->createOrder($user, [['book_id' => $book->id, 'quantity' => 2]])->json('order.order_id');

        $this->assertApiContract($this->actingAsApi($admin)->getJson('/api/admin/orders/read'), 200)
            ->assertJsonCount(1, 'orders')
            ->assertJsonPath('orders.0.order_id', $orderId)
            ->assertJsonPath('orders.0.user.user_id', $user->id)
            ->assertJsonPath('orders.0.user.name', 'Borrower')
            ->assertJsonPath('orders.0.items.0.quantity', 2);

        $this->assertApiContract($this->actingAsApi($admin)->getJson('/api/admin/orders/read?order_id='.$orderId), 200)
            ->assertJsonPath('order.order_id', $orderId);

        $this->assertApiContract($this->actingAsApi($admin)->getJson('/api/admin/orders/read?status=preparing'), 200)
            ->assertJsonCount(1, 'orders');
        $this->assertApiContract($this->actingAsApi($admin)->getJson('/api/admin/orders/read?status=completed'), 200)
            ->assertJsonCount(0, 'orders');
        $this->assertApiContract($this->actingAsApi($admin)->getJson('/api/admin/orders/read?status=invalid'), 422);
        $this->assertApiContract($this->actingAsApi($admin)->getJson('/api/admin/orders/read?order_id=999999'), 404);
    }
}
