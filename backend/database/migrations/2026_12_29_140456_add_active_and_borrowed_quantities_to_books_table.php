<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('books', function (Blueprint $table) {
            $table->unsignedInteger('active_quantity')->default(0)->after('quantity');
            $table->unsignedInteger('borrowed_quantity')->default(0)->after('active_quantity');
        });

        DB::table('books')->update([
            'active_quantity' => DB::raw('quantity'),
            'borrowed_quantity' => 0,
        ]);
    }

    public function down(): void
    {
        Schema::table('books', function (Blueprint $table) {
            $table->dropColumn(['active_quantity', 'borrowed_quantity']);
        });
    }
};
