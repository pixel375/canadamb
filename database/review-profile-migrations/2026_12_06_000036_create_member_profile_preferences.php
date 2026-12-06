<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Review-only proposal; no ordinary or frozen production migration change.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('member_profile_preferences', function (Blueprint $table) {
            $table->foreignId('user_id')->primary()->constrained('users')->restrictOnDelete();
            $table->string('biography', 500)->nullable();
            $table->boolean('hide_all')->default(false);
            $table->boolean('marketplace')->default(true);
            $table->boolean('discussions')->default(true);
            $table->boolean('businesses')->default(true);
            $table->boolean('active_properties')->default(true);
            $table->boolean('sold_properties')->default(true);
            $table->unsignedInteger('revision')->default(1);
            $table->timestamp('updated_at');
        });
    }

    public function down(): void
    {
        if (DB::table('member_profile_preferences')->exists()) {
            throw new RuntimeException('Preserve member privacy choices before rollback.');
        }
        Schema::dropIfExists('member_profile_preferences');
    }
};
