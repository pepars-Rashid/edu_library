<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('borrowing_items', function (Blueprint $table) {
            $table->dropColumn('quantity');
            $table->boolean('is_returned')->default(false)->after('due_date');
        });
    }

    public function down(): void
    {
        Schema::table('borrowing_items', function (Blueprint $table) {
            $table->dropColumn('is_returned');
            $table->unsignedInteger('quantity')->default(1)->after('book_id');
        });
    }
};
