<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('member_email_preferences', function (Blueprint $table) {
            $table->foreignId('user_id')->primary()->constrained('users')->cascadeOnDelete();
            $table->boolean('messages')->default(true);
            $table->boolean('notifications')->default(true);
        });
        Schema::create('transactional_email_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('kind', 24);
            $table->unsignedBigInteger('event_id');
            $table->char('recipient_fingerprint', 64);
            $table->timestamp('created_at');
            $table->timestamp('claimed_at')->nullable();
            $table->unique(['kind', 'event_id', 'user_id'], 'transactional_email_event_unique');
        });
    }

    public function down(): void
    {
        if (! app()->environment('testing')) {
            throw new RuntimeException('Preserve email preferences and delivery history; disable delivery instead.');
        }
        Schema::dropIfExists('transactional_email_events');
        Schema::dropIfExists('member_email_preferences');
    }
};
