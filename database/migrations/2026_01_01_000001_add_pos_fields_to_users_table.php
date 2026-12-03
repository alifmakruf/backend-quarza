<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('username')->nullable()->unique()->after('name');
            $table->string('role')->default('sales')->after('email');
            $table->string('code')->nullable()->after('role');
            $table->string('outlet_name')->nullable()->after('code');
            $table->string('outlet_code')->nullable()->after('outlet_name');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['username', 'role', 'code', 'outlet_name', 'outlet_code']);
        });
    }
};
