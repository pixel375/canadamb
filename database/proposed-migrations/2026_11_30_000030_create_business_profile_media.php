<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('business_profile_media', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->restrictOnDelete();
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('reviewer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('kind', 12);
            $table->string('image_path');
            $table->string('thumbnail_path');
            $table->char('image_sha256', 64);
            $table->char('thumbnail_sha256', 64);
            $table->string('status', 12)->default('pending');
            $table->string('review_note', 1000)->nullable();
            $table->timestamps();
            $table->index(['business_id', 'status', 'kind']);
        });
    }

    public function down(): void
    {
        if (DB::table('business_profile_media')->exists()) {
            throw new RuntimeException('Review media retention before removing the schema.');
        }
        Schema::dropIfExists('business_profile_media');
    }
};
