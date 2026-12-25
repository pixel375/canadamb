<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('member_ip_records', function (Blueprint $table) {
            $table->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            $table->string('registered_ip', 45)->nullable()->index();
            $table->string('last_ip', 45)->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('member_ip_records');
    }
};
