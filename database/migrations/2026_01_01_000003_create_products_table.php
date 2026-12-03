<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('sku')->unique();
            $table->string('name');
            $table->string('category')->index();
            $table->string('size')->nullable();
            $table->unsignedBigInteger('price');
            $table->integer('stock')->default(0);
            $table->string('color')->default('sand');
            $table->string('tag')->nullable();
            $table->string('image')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
