<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('property_saved_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('site_id')->constrained('sites')->cascadeOnDelete();
            $table->string('kind', 12);
            $table->char('item_key', 64);
            $table->foreignId('property_listing_id')->nullable()->constrained('property_listings')->cascadeOnDelete();
            $table->string('name', 80)->nullable();
            $table->json('filters')->nullable();
            $table->timestamp('created_at');
            $table->unique(['user_id', 'site_id', 'kind', 'item_key'], 'property_saved_items_unique');
        });
    }

    public function down(): void
    {
        if (DB::table('property_saved_items')->exists()) {
            throw new RuntimeException('Review saved property retention before rollback.');
        }
        Schema::dropIfExists('property_saved_items');
    }
};
