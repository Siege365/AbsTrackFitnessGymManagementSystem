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
        if (!Schema::hasTable('security_traffic_events')) {
            Schema::create('security_traffic_events', function (Blueprint $table) {
                $table->id();
                $table->string('ip_address', 45)->index();
                $table->string('method', 16);
                $table->string('path', 500);
                $table->string('user_agent', 500)->nullable();
                $table->string('threat_category', 64)->index(); // sqli_probe, xss_probe, path_traversal, scanner_bot, auth_burst, forbidden_probe
                $table->enum('severity', ['info', 'low', 'medium', 'high', 'critical'])->default('medium');
                $table->text('payload_snippet')->nullable();
                $table->unsignedSmallInteger('status_code')->default(200);
                $table->foreignId('user_id')->nullable()->constrained('users')->onDelete('set null');
                $table->string('user_name')->nullable();
                $table->timestamps();

                $table->index('created_at');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('security_traffic_events');
    }
};

