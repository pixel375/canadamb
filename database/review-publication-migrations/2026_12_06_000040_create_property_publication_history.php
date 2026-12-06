<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Review only; historical approval metadata, not a public or restorable ad.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('property_publication_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_listing_id')->constrained('property_listings')->restrictOnDelete();
            $table->foreignId('owner_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('reviewer_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('retired_at');
            $table->string('reason', 20);
            $table->json('record');
            $table->index(['property_listing_id', 'retired_at'], 'property_pub_history_listing_retired_idx');
        });
    }

    public function down(): void
    {
        if (DB::table('property_publication_history')->exists()) {
            throw new RuntimeException('Review retained publication history before rollback.');
        }
        Schema::dropIfExists('property_publication_history');
    }
};
