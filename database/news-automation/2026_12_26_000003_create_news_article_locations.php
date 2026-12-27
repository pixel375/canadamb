<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('news_article_locations', function (Blueprint $table) {
            $table->foreignId('news_article_id')->constrained()->cascadeOnDelete();
            $table->foreignId('location_id')->constrained()->cascadeOnDelete();
            $table->primary(['news_article_id', 'location_id']);
            $table->index(['location_id', 'news_article_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('news_article_locations');
    }
};
