<?php

namespace App\Http\Controllers\Api\Flutter;

use App\Http\Controllers\Controller;
use App\Services\Flutter\OrderService;
use App\Support\FlutterHelper;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OrderController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['nullable'],
        ]);

        $userId = FlutterHelper::userId($request);
        $language = FlutterHelper::language($request);
        $orders = (new OrderService())->listOrders($userId, $validated['status'] ?? null, $language);

        return FlutterHelper::success([
            'language' => $language,
            'orders' => $orders,
        ]);
    }

    public function read(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'order_id' => ['required', 'integer', 'min:1'],
        ]);

        $userId = FlutterHelper::userId($request);
        $language = FlutterHelper::language($request);
        $order = (new OrderService())->getOrder($userId, (int) $validated['order_id'], $language);

        return FlutterHelper::success([
            'language' => $language,
            'order' => $order,
        ]);
    }

    public function add(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'due_date' => ['nullable', 'date'],
            'reserved_at' => ['nullable', 'date'],
            'is_paid' => ['nullable', 'boolean'],
            'items' => ['required', 'array', 'min:1'],
            'items.*' => ['required', 'array'],
            'items.*.book_id' => ['nullable', 'integer', 'min:1'],
            'items.*.book_copy_id' => ['nullable', 'integer', 'min:1'],
            'items.*.quantity' => ['nullable', 'integer', 'min:1'],
        ], [
            'items.required' => 'Cannot create an empty order',
            'items.array' => 'Cannot create an empty order',
            'items.min' => 'Cannot create an empty order',
            'items.*.required' => 'Invalid order item',
            'items.*.array' => 'Invalid order item',
        ]);

        $userId = FlutterHelper::userId($request);
        $language = FlutterHelper::language($request);
        $order = (new OrderService())->createOrder($userId, $validated, $language);

        return FlutterHelper::success(['order' => $order], 'Order created successfully', 201);
    }

    public function update(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'order_id' => ['required', 'integer', 'min:1'],
            'due_date' => ['nullable', 'date'],
            'is_paid' => ['nullable', 'boolean'],
            'items' => ['nullable', 'array', 'min:1'],
            'items.*' => ['required', 'array'],
            'items.*.book_id' => ['nullable', 'integer', 'min:1'],
            'items.*.book_copy_id' => ['nullable', 'integer', 'min:1'],
            'items.*.quantity' => ['nullable', 'integer', 'min:1'],
        ], [
            'items.min' => 'Items list cannot be empty',
            'items.*.required' => 'Invalid order item',
            'items.*.array' => 'Invalid order item',
        ]);

        $userId = FlutterHelper::userId($request);
        $language = FlutterHelper::language($request);
        $order = (new OrderService())->addOrUpdateOrder($userId, $validated, $language);

        return FlutterHelper::success(['order' => $order], 'Order updated successfully');
    }

    public function cancel(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'order_id' => ['required', 'integer', 'min:1'],
            'order_item_ids' => ['nullable', 'array'],
            'order_item_ids.*' => ['integer', 'min:1'],
        ]);

        $userId = FlutterHelper::userId($request);
        $language = FlutterHelper::language($request);
        $order = (new OrderService())->cancelOrder(
            $userId,
            (int) $validated['order_id'],
            $validated['order_item_ids'] ?? null,
            $language
        );

        return FlutterHelper::success(['order' => $order], 'Order cancellation processed successfully');
    }
}
