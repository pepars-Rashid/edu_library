<?php

namespace App\Http\Controllers\Api\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\BookCopy;
use App\Services\Dashboard\BookCopyService;
use App\Support\FlutterHelper;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CopyController extends Controller
{
    public function read(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'book_id' => ['required', 'integer', 'exists:books,id'],
        ]);

        $copies = (new BookCopyService())->listByBook((int) $validated['book_id']);

        return FlutterHelper::success([
            'book_id' => (int) $validated['book_id'],
            'copies' => $copies,
        ]);
    }

    public function write(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'book_id' => ['required', 'integer', 'exists:books,id'],
            'count' => ['nullable', 'integer', 'min:1', 'max:500'],
            'acquired_date' => ['nullable', 'date'],
        ]);

        $count = isset($validated['count']) ? (int) $validated['count'] : 1;

        $copies = (new BookCopyService())->createCopies(
            (int) $validated['book_id'],
            $count,
            $validated['acquired_date'] ?? null
        );

        return FlutterHelper::success([
            'book_id' => (int) $validated['book_id'],
            'copies' => $copies,
        ], 'Book copies created successfully', 201);
    }

    public function delete(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'copy_id' => ['required', 'integer', 'exists:book_copies,id'],
        ]);

        $copy = BookCopy::findOrFail($validated['copy_id']);

        if ($copy->borrowingItems()->exists()) {
            return FlutterHelper::error(
                'Cannot delete book copy because it has borrowing history. Set the book is_active to false instead.',
                409
            );
        }

        $copy->delete();

        return FlutterHelper::success([], 'Book copy deleted successfully');
    }
}
