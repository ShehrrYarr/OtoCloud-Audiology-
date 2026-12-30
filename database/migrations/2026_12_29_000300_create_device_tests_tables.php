<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tests sent by the OtoCloud Helper (the Windows app that reads the Sentiero), and the
 * connection codes it signs in with.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('helper_connections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lab_id')->constrained()->cascadeOnDelete();
            $table->string('name', 60)->comment('Which computer, e.g. Clinic laptop');
            $table->char('token_hash', 64)->unique()->comment('SHA-256; the code itself is shown once and never stored');
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
        });

        Schema::create('device_tests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lab_id')->constrained()->cascadeOnDelete();
            $table->foreignId('helper_connection_id')->nullable()->constrained()->nullOnDelete();
            $table->uuid('device_test_id')->comment('The unique number the device gave this test');
            $table->string('type', 12)->comment('abr, quick_abr, teoae');
            $table->string('ear', 5)->comment('right, left');
            $table->dateTime('tested_at');
            // The patient as typed on the device, for matching.
            $table->string('patient_number', 40)->nullable();
            $table->string('patient_name', 200)->nullable();
            $table->date('patient_birth_date')->nullable();
            // Exactly what the device measured. Never edited: moved marks belong in the suite's own data.
            $table->json('payload_json');
            // Empty while the test waits for someone to choose the client.
            $table->foreignId('patient_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('audiology_session_id')->nullable()->constrained()->cascadeOnDelete();
            $table->boolean('session_created')->default(false)->comment('The session was started for this test');
            $table->string('filed_by', 4)->nullable()->comment('auto, user');
            $table->timestamp('filed_at')->nullable();
            $table->timestamp('dismissed_at')->nullable();
            $table->timestamps();

            $table->unique(['lab_id', 'device_test_id']);
            $table->index(['lab_id', 'patient_id', 'dismissed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('device_tests');
        Schema::dropIfExists('helper_connections');
    }
};
