<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\OrderService;
use App\Support\Helper;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OrderController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['nullable'],
        ]);

        $userId = Helper::userId($request);
        $language = Helper::language($request);
        $orders = (new OrderService)->listOrders($userId, $validated['status'] ?? null, $language);

        return Helper::success([
            'orders' => $orders,
        ], null, 200, $language);
    }

    public function read(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'order_id' => ['required', 'integer', 'min:1'],
        ]);

        $userId = Helper::userId($request);
        $language = Helper::language($request);
        $order = (new OrderService)->getOrder($userId, (int) $validated['order_id'], $language);

        return Helper::success([
            'order' => $order,
        ], null, 200, $language);
    }

    public function add(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'due_date' => ['nullable', 'date'],
            'reserved_at' => ['nullable', 'date'],
            'items' => ['required', 'array', 'min:1'],
            'items.*' => ['required', 'array'],
            'items.*.book_id' => ['required', 'integer', 'min:1'],
            'items.*.quantity' => ['nullable', 'integer', 'min:1'],
        ], [
            'items.required' => 'Cannot create an empty order',
            'items.array' => 'Cannot create an empty order',
            'items.min' => 'Cannot create an empty order',
            'items.*.required' => 'Invalid order item',
            'items.*.array' => 'Invalid order item',
        ]);

        $userId = Helper::userId($request);
        $language = Helper::language($request);
        $order = (new OrderService)->createOrder($userId, $validated, $language);

        return Helper::success(['order' => $order], 'Order created successfully', 201, $language);
    }

    public function addItem(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'order_id' => ['required', 'integer', 'min:1'],
            'book_id' => ['required', 'integer', 'min:1'],
            'quantity' => ['nullable', 'integer', 'min:1'],
        ]);

        $userId = Helper::userId($request);
        $language = Helper::language($request);
        $isAdmin = Helper::isAdmin($request);
        $order = (new OrderService)->addItemToOrder(
            $userId,
            (int) $validated['order_id'],
            $validated,
            $language,
            $isAdmin
        );

        return Helper::success(['order' => $order], 'Item added to order successfully', 201, $language);
    }

    public function complete(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'order_id' => ['required', 'integer', 'min:1'],
        ]);

        $userId = Helper::userId($request);
        $language = Helper::language($request);
        $isAdmin = Helper::isAdmin($request);
        $order = (new OrderService)->completeOrder(
            $userId,
            (int) $validated['order_id'],
            $language,
            $isAdmin
        );

        return Helper::success(['order' => $order], 'Order returned and completed successfully', 200, $language);
    }

    public function update(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'order_id' => ['required', 'integer', 'min:1'],
            'due_date' => ['nullable', 'date'],
            'is_paid' => ['nullable', 'boolean'],
            'status' => ['nullable'],
            'items' => ['prohibited'],
        ], [
            'items.prohibited' => 'Items cannot be modified or deleted; use /orders/items/add to add a new item',
        ]);

        $userId = Helper::userId($request);
        $language = Helper::language($request);
        $isAdmin = Helper::isAdmin($request);
        $order = (new OrderService)->updateOrder($userId, $validated, $language, $isAdmin);

        return Helper::success(['order' => $order], 'Order updated successfully', 200, $language);
    }

    public function adminRead(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['nullable'],
            'order_id' => ['nullable', 'integer', 'min:1'],
        ]);

        $language = Helper::language($request);
        $service = new OrderService;

        if (array_key_exists('order_id', $validated) && $validated['order_id'] !== null) {
            $order = $service->getOrder(
                Helper::userId($request),
                (int) $validated['order_id'],
                $language,
                true
            );

            return Helper::success([
                'order' => $order,
            ], null, 200, $language);
        }

        $status = $service->parseStatusFilter($validated['status'] ?? null);
        $orders = $service->listAllOrders($status, $language);

        return Helper::success([
            'orders' => $orders,
        ], null, 200, $language);
    }
}
