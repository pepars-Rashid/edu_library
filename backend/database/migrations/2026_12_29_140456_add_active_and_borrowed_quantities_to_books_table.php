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
            if (! Schema::hasColumn('books', 'active_quantity')) {
                $table->unsignedInteger('active_quantity')->default(0)->after('price');
            }
            if (! Schema::hasColumn('books', 'borrowed_quantity')) {
                $table->unsignedInteger('borrowed_quantity')->default(0)->after('active_quantity');
            }
        });

        if (Schema::hasColumn('books', 'quantity')) {
            DB::table('books')->where('active_quantity', 0)->where('borrowed_quantity', 0)->update([
                'active_quantity' => DB::raw('quantity'),
            ]);

            Schema::table('books', function (Blueprint $table) {
                $table->dropColumn('quantity');
            });
        }
    }

    public function down(): void
    {
        Schema::table('books', function (Blueprint $table) {
            if (! Schema::hasColumn('books', 'quantity')) {
                $table->unsignedInteger('quantity')->default(0)->after('price');
            }
        });

        DB::table('books')->update([
            'quantity' => DB::raw('active_quantity + borrowed_quantity'),
        ]);

        Schema::table('books', function (Blueprint $table) {
            $columns = array_values(array_filter(['active_quantity', 'borrowed_quantity'], fn ($column) => Schema::hasColumn('books', $column)));
            if ($columns !== []) {
                $table->dropColumn($columns);
            }
        });
    }
};
