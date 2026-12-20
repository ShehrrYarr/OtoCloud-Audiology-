<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audiology_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lab_id')->constrained()->cascadeOnDelete();
            $table->foreignId('patient_id')->constrained()->cascadeOnDelete();
            $table->string('examiner_name', 100)->nullable();
            $table->string('protocol_name', 100)->default('Diagnostic Suite');
            $table->dateTime('session_datetime');
            $table->text('comments')->nullable();
            $table->text('diagnosis')->nullable();
            $table->text('recommendations')->nullable();
            $table->json('counseling_overlays_json')->nullable();
            $table->string('status', 20)->default('draft');
            $table->timestamps();

            $table->index(['patient_id', 'session_datetime']);
            $table->index(['lab_id', 'session_datetime']);
        });

        Schema::create('audiogram_points', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lab_id')->constrained()->cascadeOnDelete();
            $table->foreignId('audiology_session_id')->constrained()->cascadeOnDelete();
            $table->string('ear', 5)->comment('right, left, ff1, ff2');
            $table->string('conduction', 12)->comment('air, bone, free_field');
            $table->string('transducer', 12)->default('phone')->comment('phone, insert, bone, free_field, hf_phone');
            $table->string('stimulus', 8)->default('tone')->comment('tone, warble, nb, wn');
            $table->boolean('masked')->default(false);
            $table->smallInteger('masking_level_db')->nullable();
            $table->string('curve_type', 10)->default('HL')->comment('HL, MCL, UCL, tinnitus');
            $table->unsignedMediumInteger('frequency_hz');
            $table->smallInteger('db_hl')->comment('-10 to 120');
            $table->boolean('no_response')->default(false);
            $table->timestamps();

            $table->unique(
                ['audiology_session_id', 'ear', 'conduction', 'curve_type', 'masked', 'frequency_hz'],
                'audiogram_points_symbol_unique'
            );
        });

        Schema::create('tympanometry_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lab_id')->constrained()->cascadeOnDelete();
            $table->foreignId('audiology_session_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('patient_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('probe_hz')->default(226);
            $table->string('ear', 5);
            $table->decimal('volume_ml', 4, 2)->nullable();
            $table->smallInteger('pressure_dapa')->nullable();
            $table->decimal('compliance_ml', 4, 2)->nullable();
            $table->smallInteger('gradient_dapa')->nullable();
            $table->string('jerger_type', 3)->nullable()->comment('Clinician override; null = auto-suggest');
            $table->json('curve_points_json')->nullable();
            $table->dateTime('recorded_at');
            $table->timestamps();

            $table->index(['patient_id', 'recorded_at']);
        });

        Schema::create('acoustic_reflexes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lab_id')->constrained()->cascadeOnDelete();
            $table->foreignId('audiology_session_id')->constrained()->cascadeOnDelete();
            $table->string('ear', 5)->comment('Probe ear');
            $table->string('mode', 6)->comment('ipsi, contra');
            $table->unsignedSmallInteger('frequency_hz');
            $table->smallInteger('threshold_db')->nullable();
            $table->boolean('absent')->default(false);
            $table->timestamps();

            $table->unique(['audiology_session_id', 'ear', 'mode', 'frequency_hz'], 'acoustic_reflexes_unique');
        });

        Schema::create('diagnostic_modules_data', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lab_id')->constrained()->cascadeOnDelete();
            $table->foreignId('audiology_session_id')->constrained()->cascadeOnDelete();
            $table->string('module_key', 30);
            $table->json('payload_json')->nullable();
            $table->string('attachment_path')->nullable();
            $table->timestamps();

            $table->unique(['audiology_session_id', 'module_key']);
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lab_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('impersonator_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 60);
            $table->nullableMorphs('subject');
            $table->string('description')->nullable();
            $table->json('properties')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent')->nullable();
            $table->timestamp('created_at')->useCurrent()->index();

            $table->index(['lab_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('diagnostic_modules_data');
        Schema::dropIfExists('acoustic_reflexes');
        Schema::dropIfExists('tympanometry_records');
        Schema::dropIfExists('audiogram_points');
        Schema::dropIfExists('audiology_sessions');
    }
};
