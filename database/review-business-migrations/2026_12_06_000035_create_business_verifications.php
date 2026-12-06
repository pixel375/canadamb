<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Review only; excluded from normal and approved production manifests.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('business_verifications', function (Blueprint $table) {
            $table->id();
            $table->string('application_key', 64)->unique();
            $table->foreignId('business_id')->constrained('businesses')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('claim_id')->nullable()->unique()->constrained('business_claims')->restrictOnDelete();
            $table->string('contact_name', 180);
            $table->string('contact_role', 120);
            $table->string('business_email', 254);
            $table->text('authority_evidence');
            $table->foreignId('reviewer_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('invalidated_at')->nullable();
            $table->char('profile_version', 64)->nullable();
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        if (DB::table('business_verifications')->exists()) {
            throw new RuntimeException('Review business verification records and retention before rollback.');
        }
        Schema::dropIfExists('business_verifications');
    }
};
