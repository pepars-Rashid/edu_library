<?php

namespace App\Http\Controllers\Api\Dashboard;

use App\Http\Controllers\Controller;
use App\Enums\BorrowOrderStatus;
use App\Enums\BorrowingItemStatus;
use App\Models\Book;
use App\Models\BorrowOrder;
use App\Services\Flutter\OrderService;
use App\Support\FlutterHelper;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OrderController extends Controller
{
    public function read(Request $request): JsonResponse
    {
        $userId = FlutterHelper::userId($request);
        $language = FlutterHelper::language($request);

        $validated = $request->validate([
            'status' => ['nullable', 'string'],
        ]);

        $status = $validated['status'] ?? null;

        // Cast string status to int using enum if provided, otherwise null
        if ($status !== null) {
            $statusInt = (int) BorrowOrderStatus::tryFrom($status)->value ?? null;
        } else {
            $statusInt = null;
        }

        $orders = (new OrderService())->listOrders($userId, $statusInt, $language);

        return FlutterHelper::success([
            'language' => $language,
            'orders' => $orders,
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'order_id' => ['required', 'integer', 'exists:borrow_orders,id'],
            'status' => ['required', 'string'],
        ]);

        // Validate status value - admin can set: preparing, received, completed, cancelled, returned, paid
        $allowedStatuses = ['preparing', 'received', 'completed', 'cancelled', 'returned', 'paid'];
        if (!in_array($validated['status'], $allowedStatuses)) {
            return FlutterHelper::success([], 'Invalid status value', 422);
        }

        $order = BorrowOrder::findOrFail($validated['order_id']);
        $order->status = BorrowOrderStatus::from($validated['status'] ?? 1)->value;
        $order->save();

        return FlutterHelper::success([
            'order' => [
                'order_id' => $order->id,
                'status' => $order->status,
                'status_name' => BorrowOrderStatus::from((int) $order->status)->name ?? '',
            ],
        ], 'Order updated successfully');
    }
}