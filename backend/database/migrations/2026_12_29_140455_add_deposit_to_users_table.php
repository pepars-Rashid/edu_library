<?php

use App\Enums\UserRole;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->decimal('deposit', 18, 2)->nullable()->default(null)->after('role');
        });

        DB::table('users')
            ->where('role', UserRole::User->value)
            ->whereNull('deposit')
            ->update(['deposit' => 0]);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('deposit');
        });
    }
};
