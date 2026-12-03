<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Review-only; never migrate as part of an ordinary production release.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pending_signup_communities', function (Blueprint $table) {
            $table->foreignId('user_id')->primary()->constrained('users')->cascadeOnDelete();
            $table->foreignId('suggestion_id')->constrained('community_suggestions')->restrictOnDelete();
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pending_signup_communities');
    }
};
