<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('books', function (Blueprint $table) {
            $table->id();
            $table->foreignId('author_id')->constrained()->restrictOnDelete();
            $table->foreignId('category_id')->constrained()->restrictOnDelete();
            $table->string('name_ar', 200);
            $table->string('name_en', 200);
            $table->string('description_ar', 1000);
            $table->string('description_en', 1000);
            $table->decimal('price', 18, 2);
            $table->unsignedInteger('active_quantity')->default(0);
            $table->unsignedInteger('borrowed_quantity')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('books');
    }
};
