<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Review-only proposal, outside the ordinary and frozen migration manifests.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('member_avatars', function (Blueprint $table) {
            $table->foreignId('user_id')->primary()->constrained('users')->restrictOnDelete();
            $table->string('image_path')->nullable()->unique();
            $table->string('thumbnail_path')->nullable()->unique();
            $table->char('thumbnail_sha256', 64)->nullable();
            $table->uuid('generation');
            $table->timestamp('updated_at');
        });
    }

    public function down(): void
    {
        if (DB::table('member_avatars')->exists()) {
            throw new RuntimeException('Review profile picture files and records before rollback.');
        }
        Schema::dropIfExists('member_avatars');
    }
};
