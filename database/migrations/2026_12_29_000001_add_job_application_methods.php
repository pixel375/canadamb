<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('job_postings', function (Blueprint $table) {
            $table->string('application_email', 254)->nullable();
            // Null preserves the inquiry behaviour of earlier website postings.
            $table->boolean('application_messaging')->nullable();
        });
    }

    public function down(): void
    {
        if (DB::table('job_postings')->whereNotNull('application_email')->orWhereNotNull('application_messaging')->exists()) {
            throw new RuntimeException('Preserve the recorded job application methods before reversing this migration.');
        }

        Schema::table('job_postings', function (Blueprint $table) {
            $table->dropColumn(['application_email', 'application_messaging']);
        });
    }
};
