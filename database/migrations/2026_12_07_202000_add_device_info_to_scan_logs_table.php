<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Menambahkan informasi perangkat yang digunakan saat melakukan scan absensi.
     */
    public function up(): void
    {
        Schema::table('scan_logs', function (Blueprint $table) {
            $table->string('device_name', 150)->nullable()->index()->after('failure_reason');
            $table->string('user_agent', 500)->nullable()->after('device_name');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('scan_logs', function (Blueprint $table) {
            $table->dropIndex(['device_name']);
            $table->dropColumn(['device_name', 'user_agent']);
        });
    }
};
