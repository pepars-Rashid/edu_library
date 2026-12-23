<?php

namespace App\Http\Controllers\Api\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\BorrowOrder;
use App\Services\Flutter\OrderService;
use App\Support\FlutterHelper;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OrderController extends Controller
{
    public function read(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['nullable'],
        ]);

        $service = new OrderService();
        $status = $service->parseStatusFilter($validated['status'] ?? null);
        $language = FlutterHelper::language($request);

        $orders = $service->listAllOrders($status, $language);

        return FlutterHelper::success([
            'language' => $language,
            'orders' => $orders,
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'order_id' => ['required', 'integer', 'exists:borrow_orders,id'],
            'status' => ['required'],
        ]);

        $status = (new OrderService())->parseStatusFilter($validated['status'], 'Invalid status value');

        if ($status === null) {
            return FlutterHelper::error('Invalid status value', 422, [
                'status' => ['Invalid status value'],
            ]);
        }

        $order = BorrowOrder::findOrFail($validated['order_id']);
        $order->status = $status;
        $order->save();

        return FlutterHelper::success([
            'order' => [
                'order_id' => $order->id,
                'status' => $order->status->value,
                'status_name' => $order->status->name,
            ],
        ], 'Order updated successfully');
    }
}
