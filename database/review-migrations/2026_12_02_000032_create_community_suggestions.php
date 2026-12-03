<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Review-only additive proposal. Do not move into the normal or frozen
// proposed migration manifests until activation procedure is reviewed.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('community_suggestions', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->char('name_key', 64)->unique();
            $table->string('status', 20)->default('pending')->index();
            $table->foreignId('location_id')->nullable()->constrained('locations')->restrictOnDelete();
            $table->foreignId('reviewer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_note')->nullable();
            $table->timestamp('created_at');
        });
        Schema::create('community_suggestion_members', function (Blueprint $table) {
            $table->foreignId('suggestion_id')->constrained('community_suggestions')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamp('created_at');
            $table->primary(['suggestion_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('community_suggestion_members');
        Schema::dropIfExists('community_suggestions');
    }
};
