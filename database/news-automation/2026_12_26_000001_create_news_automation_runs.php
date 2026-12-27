<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('news_automation_runs', function (Blueprint $table) {
            $table->id();
            $table->uuid('run_id')->unique();
            $table->uuid('request_id')->unique();
            $table->string('status', 16);
            $table->json('scope');
            $table->unsignedSmallInteger('item_count')->default(0);
            $table->unsignedSmallInteger('draft_count')->default(0);
            $table->unsignedSmallInteger('published_count')->default(0);
            $table->timestamp('started_at');
            $table->timestamp('lease_expires_at');
            $table->timestamp('finished_at')->nullable();
            $table->uuid('receipt_id')->nullable()->unique();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('news_automation_runs');
    }
};
