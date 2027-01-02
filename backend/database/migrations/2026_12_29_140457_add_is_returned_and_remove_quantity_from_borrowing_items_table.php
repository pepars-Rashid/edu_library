<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('borrowing_items', function (Blueprint $table) {
            if (! Schema::hasColumn('borrowing_items', 'quantity')) {
                $table->unsignedInteger('quantity')->default(1)->after('book_id');
            }
        });

        Schema::table('borrowing_items', function (Blueprint $table) {
            $columns = array_values(array_filter(
                ['due_date', 'is_returned'],
                fn (string $column) => Schema::hasColumn('borrowing_items', $column)
            ));

            if ($columns !== []) {
                $table->dropColumn($columns);
            }
        });
    }

    public function down(): void
    {
        Schema::table('borrowing_items', function (Blueprint $table) {
            if (! Schema::hasColumn('borrowing_items', 'due_date')) {
                $table->date('due_date')->nullable()->after('borrow_price');
            }
            if (! Schema::hasColumn('borrowing_items', 'is_returned')) {
                $table->boolean('is_returned')->default(false)->after('due_date');
            }
        });

        Schema::table('borrowing_items', function (Blueprint $table) {
            if (Schema::hasColumn('borrowing_items', 'quantity')) {
                $table->dropColumn('quantity');
            }
        });
    }
};
