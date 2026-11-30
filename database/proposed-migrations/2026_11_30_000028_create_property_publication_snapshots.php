<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('property_publications', function (Blueprint $table) {
            $table->foreignId('property_listing_id')->primary()->constrained('property_listings')->restrictOnDelete();
            $table->foreignId('reviewer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('location_id')->constrained('locations')->restrictOnDelete();
            $table->string('title', 140);
            $table->text('description');
            $table->string('transaction', 12);
            $table->string('property_type', 24);
            $table->string('seller_type', 24);
            $table->unsignedBigInteger('price_cents');
            $table->unsignedSmallInteger('bedrooms')->nullable();
            $table->decimal('bathrooms', 4, 1)->nullable();
            $table->unsignedInteger('floor_area')->nullable();
            $table->decimal('acreage', 12, 4)->nullable();
            $table->unsignedSmallInteger('year_built')->nullable();
            $table->date('available_on')->nullable();
            $table->boolean('pets_allowed')->nullable();
            $table->string('brokerage_name', 180)->nullable();
            $table->string('authority_reference', 120);
            $table->string('registration_reference', 120)->nullable();
            $table->timestamp('approved_at');
            $table->timestamp('expires_at');
            $table->timestamp('revoked_at')->nullable();
            $table->index(['location_id', 'expires_at']);
            $table->index(['revoked_at', 'expires_at']);
        });
        Schema::create('property_publication_photos', function (Blueprint $table) {
            $table->foreignId('property_listing_id')->constrained('property_publications', 'property_listing_id')->restrictOnDelete();
            $table->foreignId('property_photo_id')->constrained('property_photos')->restrictOnDelete();
            $table->string('image_path');
            $table->string('thumbnail_path');
            $table->char('image_sha256', 64);
            $table->char('thumbnail_sha256', 64);
            $table->primary(['property_listing_id', 'property_photo_id']);
        });
    }

    public function down(): void
    {
        if (DB::table('property_publications')->exists() || DB::table('property_publication_photos')->exists()) {
            throw new RuntimeException('Review publication retention and archive approved records before rollback.');
        }
        Schema::dropIfExists('property_publication_photos');
        Schema::dropIfExists('property_publications');
    }
};
