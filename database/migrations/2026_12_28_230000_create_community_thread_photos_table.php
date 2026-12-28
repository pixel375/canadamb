<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('community_thread_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('thread_id')->constrained('community_threads')->cascadeOnDelete();
            $table->string('image_path')->unique();
            $table->string('thumbnail_path')->unique();
            $table->unsignedTinyInteger('position');
            $table->unique(['thread_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('community_thread_photos');
    }
};
