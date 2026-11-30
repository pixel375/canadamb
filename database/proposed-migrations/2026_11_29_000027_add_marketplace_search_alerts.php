<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('marketplace_searches', function (Blueprint $table) {
            $table->boolean('alerts')->default(false);
            $table->timestamp('checked_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('marketplace_searches', function (Blueprint $table) {
            $table->dropColumn(['alerts', 'checked_at']);
        });
    }
};
