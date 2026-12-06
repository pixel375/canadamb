<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Review only. Nonproperty reports retain their existing uniqueness semantics.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('content_reports', function (Blueprint $table) {
            $table->char('target_generation', 64)->default('');
            $table->json('property_evidence')->nullable();
        });
        Schema::table('content_reports', function (Blueprint $table) {
            $table->unique(['reporter_id', 'target_type', 'target_id', 'target_generation'], 'content_report_generation_unique');
        });
        Schema::table('content_reports', function (Blueprint $table) {
            $table->dropUnique(['reporter_id', 'target_type', 'target_id']);
        });
    }

    public function down(): void
    {
        if (DB::table('content_reports')->where('target_generation', '!=', '')->orWhereNotNull('property_evidence')->exists()) {
            throw new RuntimeException('Review property report history before reverting this migration.');
        }
        Schema::table('content_reports', function (Blueprint $table) {
            $table->unique(['reporter_id', 'target_type', 'target_id']);
        });
        Schema::table('content_reports', function (Blueprint $table) {
            $table->dropUnique('content_report_generation_unique');
        });
        Schema::table('content_reports', function (Blueprint $table) {
            $table->dropColumn(['target_generation', 'property_evidence']);
        });
    }
};
