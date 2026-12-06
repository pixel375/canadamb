<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Review-only proposal; requires existing publication and agent schemas.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agent_property_links', function (Blueprint $table) {
            $table->foreignId('property_listing_id')->primary()->constrained('property_publications', 'property_listing_id')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->uuid('approval_generation');
            $table->timestamp('publication_approved_at');
            $table->string('publication_authority_reference', 120);
            $table->uuid('generation');
            $table->timestamp('sold_at')->nullable();
            $table->boolean('show_sold')->default(false);
            $table->index(['user_id', 'sold_at']);
        });
    }

    public function down(): void
    {
        if (DB::table('agent_property_links')->exists()) {
            throw new RuntimeException('Review agent portfolio retention before rollback.');
        }
        Schema::dropIfExists('agent_property_links');
    }
};
