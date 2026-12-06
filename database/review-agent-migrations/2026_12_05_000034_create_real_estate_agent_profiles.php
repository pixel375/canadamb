<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Review only: outside ordinary and frozen approved migration manifests.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('real_estate_agent_profiles', function (Blueprint $table) {
            $table->foreignId('user_id')->primary()->constrained('users')->restrictOnDelete();
            $table->string('registered_name', 180);
            $table->string('brokerage_name', 180);
            $table->string('designation', 40);
            $table->string('registration_reference', 120);
            $table->char('approved_registration_key', 64)->nullable()->unique();
            $table->uuid('approval_generation')->nullable();
            $table->string('business_email', 254);
            $table->string('business_phone', 40);
            $table->date('registration_expires_on');
            $table->string('status', 20)->default('pending')->index();
            $table->foreignId('reviewer_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('registry_checked_at')->nullable();
            $table->timestamp('business_email_confirmed_at')->nullable();
            $table->timestamp('recheck_at')->nullable();
            $table->unsignedInteger('revision')->default(1);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        if (DB::table('real_estate_agent_profiles')->exists()) {
            throw new RuntimeException('Review agent records and retention before rollback.');
        }
        Schema::dropIfExists('real_estate_agent_profiles');
    }
};
