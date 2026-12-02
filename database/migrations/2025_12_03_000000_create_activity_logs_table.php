<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activity_logs', function (Blueprint $table) {
            $table->id();
            $table->string('user_id', 36)->nullable()->index();
            $table->string('user_name')->nullable();
            $table->string('method', 10);
            $table->text('url');
            $table->string('route_name')->nullable();
            $table->unsignedSmallInteger('status_code')->index();
            $table->string('ip_address', 45)->index();   // IPv6 muat di 45 karakter
            $table->text('user_agent')->nullable();
            $table->text('referer')->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->string('error')->nullable();
            $table->timestamp('created_at')->index();

            // Indeks komposit untuk query kandidat blokir (status gagal per rentang waktu).
            $table->index(['created_at', 'status_code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_logs');
    }
};
