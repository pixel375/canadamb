<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('news_automation_submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('run_id')->constrained('news_automation_runs');
            $table->uuid('request_id');
            $table->string('input_hash', 64);
            $table->foreignId('article_id')->nullable()->constrained('news_articles')->nullOnDelete();
            $table->string('outcome', 16);
            $table->timestamp('created_at');
            $table->unique(['run_id', 'request_id']);
            $table->index(['outcome', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('news_automation_submissions');
    }
};
