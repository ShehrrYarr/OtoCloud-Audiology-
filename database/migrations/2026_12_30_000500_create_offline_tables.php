<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Clinic laptops that work without internet (see app/Offline). The website and a laptop use
 * the same tables; offline_state is only filled on a laptop.
 */
return new class extends Migration
{
    public function up(): void
    {
        // One laptop per lab, and the PIN used on it.
        Schema::create('offline_clinics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lab_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('pin_hash')->nullable();
            $table->timestamp('pin_set_at')->nullable();
            $table->char('setup_code_hash', 64)->nullable()->unique()->comment('SHA-256; shown once');
            $table->timestamp('setup_code_expires_at')->nullable();
            $table->char('token_hash', 64)->nullable()->unique()->comment('SHA-256 of the laptop\'s own key');
            $table->string('laptop_name', 80)->nullable();
            $table->string('laptop_version', 20)->nullable();
            $table->timestamp('set_up_at')->nullable();
            $table->timestamp('last_sync_at')->nullable();
            $table->timestamps();
        });

        // The permanent number of every synced record, and when each of its fields last changed.
        Schema::create('sync_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lab_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20);
            $table->unsignedBigInteger('row_id')->nullable()->comment('Empty once the record is deleted');
            $table->uuid('sync_id');
            $table->json('times')->comment('Field => time in ms; * is every field not named');
            $table->unsignedBigInteger('deleted_ms')->nullable();
            $table->uuid('merged_into')->nullable()->comment('Joined with this record; references follow it');
            $table->unsignedBigInteger('change_no');
            $table->boolean('pending')->default(false)->comment('Laptop: not sent yet');
            $table->string('problem')->nullable()->comment('Laptop: why the website did not take it');

            $table->unique(['lab_id', 'type', 'sync_id']);
            $table->index(['type', 'row_id']);
            $table->index(['lab_id', 'change_no']);
            $table->index(['lab_id', 'pending']);
        });

        Schema::create('sync_counters', function (Blueprint $table) {
            $table->unsignedBigInteger('lab_id')->primary();
            $table->unsignedBigInteger('value')->default(0);
            $table->foreign('lab_id')->references('id')->on('labs')->cascadeOnDelete();
        });

        // Values that lost when the same thing was changed on the laptop and on the website.
        Schema::create('sync_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lab_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20);
            $table->uuid('sync_id');
            $table->string('field', 60);
            $table->longText('old_value')->nullable();
            $table->longText('kept_value')->nullable();
            $table->string('old_from', 10)->comment('laptop, website');
            $table->dateTime('old_changed_at');
            $table->timestamp('restored_at')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['lab_id', 'created_at']);
        });

        Schema::create('possible_doubles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lab_id')->constrained()->cascadeOnDelete();
            $table->foreignId('patient_a_id')->constrained('patients')->cascadeOnDelete();
            $table->foreignId('patient_b_id')->constrained('patients')->cascadeOnDelete();
            $table->timestamp('dismissed_at')->nullable();
            $table->timestamps();

            $table->unique(['patient_a_id', 'patient_b_id']);
            $table->index(['lab_id', 'dismissed_at']);
        });

        Schema::create('offline_state', function (Blueprint $table) {
            $table->string('key', 40)->primary();
            $table->text('value')->nullable();
        });

        Schema::table('patients', function (Blueprint $table) {
            // ",20122601,20122602,": numbers of clients that were joined into this one.
            $table->string('previous_ids')->nullable()->after('person_id');
        });
    }

    public function down(): void
    {
        Schema::table('patients', fn (Blueprint $table) => $table->dropColumn('previous_ids'));
        foreach (['offline_state', 'possible_doubles', 'sync_history', 'sync_counters', 'sync_records', 'offline_clinics'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
