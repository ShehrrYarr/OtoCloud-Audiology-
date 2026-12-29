<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Indexes for the lists that still sorted or counted whole tables, measured on
 * a clinic with 5,000 clients and 20,000 sessions (`php artisan perf:seed`).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('patients', function (Blueprint $table) {
            // Client directory sorted by first name (the other columns had one already).
            $table->index(['lab_id', 'first_name', 'last_name']);
            // Referrals per doctor, in total and in the last 90 days. Covers the shorter index it replaces.
            $table->index(['lab_id', 'referring_doctor_id', 'referred_at'], 'patients_lab_doctor_referred_index');
        });
        Schema::table('patients', fn (Blueprint $table) => $table->dropIndex(['lab_id', 'referring_doctor_id']));

        // Audit log: the list of actions, and the newest entries of one action.
        Schema::table('audit_logs', fn (Blueprint $table) => $table->index(['action', 'created_at']));
    }

    public function down(): void
    {
        Schema::table('audit_logs', fn (Blueprint $table) => $table->dropIndex(['action', 'created_at']));

        Schema::table('patients', fn (Blueprint $table) => $table->index(['lab_id', 'referring_doctor_id']));
        Schema::table('patients', function (Blueprint $table) {
            $table->dropIndex('patients_lab_doctor_referred_index');
            $table->dropIndex(['lab_id', 'first_name', 'last_name']);
        });
    }
};
