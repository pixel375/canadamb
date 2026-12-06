<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Review only. Requires the existing proposed publication snapshot schema.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('property_automatic_publications', function (Blueprint $table) {
            $table->foreignId('property_listing_id')->primary()->constrained('property_publications', 'property_listing_id')->restrictOnDelete();
            $table->foreignId('owner_id')->constrained('users')->restrictOnDelete();
            $table->timestamp('publication_approved_at');
            $table->string('authority_reference', 120)->unique();
            $table->foreignId('authority_audit_id')->unique()->constrained('audit_logs')->restrictOnDelete();
            $table->foreignId('policy_revision_id')->constrained('configuration_revisions')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        if (DB::table('property_automatic_publications')->exists()) {
            throw new RuntimeException('Review automatic publication records and authority evidence before rollback.');
        }
        Schema::dropIfExists('property_automatic_publications');
    }
};
