<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('whatsapp_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->nullable()->constrained('students')->nullOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('parents')->nullOnDelete();
            $table->string('type', 50)->index(); // clock_in, clock_out, absent, daily_summary, leave_approved, leave_rejected, test, manual
            $table->string('recipient_name')->nullable();
            $table->string('recipient_phone', 30)->index();
            $table->text('message');
            $table->string('provider', 30)->default('log'); // log, fonnte, wablas, generic
            $table->string('status', 20)->index(); // sent, simulated, failed
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->text('gateway_response')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamp('sent_at')->nullable()->index();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('whatsapp_logs');
    }
};
