<?php

namespace App\Services\Dashboard;

use App\Enums\BorrowOrderStatus;
use App\Enums\BorrowingItemStatus;
use App\Models\BookCopy;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class BookCopyService
{
    public function listByBook(int $bookId): array
    {
        return BookCopy::query()
            ->where('book_id', $bookId)
            ->withExists(['borrowingItems as has_active_reservation' => function ($query) {
                $query->where('status', BorrowingItemStatus::Reserved->value)
                    ->whereHas('borrowOrder', function ($orderQuery) {
                        $orderQuery->whereIn('status', [
                            BorrowOrderStatus::Preparing->value,
                            BorrowOrderStatus::Received->value,
                        ]);
                    });
            }])
            ->orderBy('id')
            ->get()
            ->map(fn (BookCopy $copy) => $this->formatCopy($copy))
            ->all();
    }

    public function createCopies(int $bookId, int $count = 1, ?string $acquiredDate = null): array
    {
        $copies = DB::transaction(function () use ($bookId, $count, $acquiredDate) {
            $nextAccessionNumber = ((int) BookCopy::max('accession_number')) + 1;
            $date = $acquiredDate !== null ? Carbon::parse($acquiredDate) : now();
            $created = [];

            for ($i = 0; $i < $count; $i++) {
                $created[] = BookCopy::create([
                    'book_id' => $bookId,
                    'accession_number' => $nextAccessionNumber + $i,
                    'acquired_date' => $date,
                ]);
            }

            return $created;
        });

        return collect($copies)
            ->map(fn (BookCopy $copy) => $this->formatCopy($copy))
            ->all();
    }

    private function formatCopy(BookCopy $copy): array
    {
        return [
            'copy_id' => (int) $copy->id,
            'book_id' => (int) $copy->book_id,
            'accession_number' => (int) $copy->accession_number,
            'acquired_date' => $copy->acquired_date?->toDateTimeString(),
            'is_available' => ! (bool) ($copy->has_active_reservation ?? false),
        ];
    }
}
