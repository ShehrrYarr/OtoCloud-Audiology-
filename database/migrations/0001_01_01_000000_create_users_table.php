<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->unsignedInteger('max_patients')->nullable()->comment('null = unlimited');
            $table->unsignedInteger('max_storage_mb')->nullable()->comment('null = unlimited');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('labs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('code', 10)->unique()->comment('Short lab code, e.g. HLC');
            $table->string('phone', 32)->nullable();
            $table->string('email')->nullable();
            $table->string('address')->nullable();
            $table->string('city', 100)->nullable();
            $table->string('logo_path')->nullable();
            $table->string('signature_path')->nullable()->comment('Examiner signature/stamp for reports');
            $table->boolean('is_active')->default(true)->index();
            $table->boolean('is_demo')->default(false)->index();
            $table->date('subscription_ends_at')->nullable();
            $table->json('settings_json')->nullable();
            $table->timestamps();
        });

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            // RESTRICT, not CASCADE: MySQL forbids cascading actions on a base column of a stored
            // generated column (lab_admin_lock below). Lab::deleting() removes the users first.
            $table->foreignId('lab_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('name');
            $table->string('email')->nullable();
            $table->string('phone', 20)->nullable()->comment('E.164, e.g. +923001234567');
            $table->string('cnic', 13)->nullable()->comment('13 digits, no dashes');
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->string('role', 20)->index();
            $table->boolean('is_demo')->default(false);
            $table->timestamp('last_login_at')->nullable();
            $table->rememberToken();
            $table->timestamps();

            // Customer identifiers are unique per lab (the same person may be a patient at two labs).
            $table->unique(['lab_id', 'email']);
            $table->unique(['lab_id', 'phone']);
            $table->unique(['lab_id', 'cnic']);
            $table->index('phone');
            $table->index('cnic');

            // Staff log in by email alone, so staff emails are unique platform-wide.
            $table->string('staff_email')->nullable()
                ->storedAs("CASE WHEN role IN ('super_admin', 'lab_admin') THEN email END")
                ->unique();

            // One-lab-admin-per-lab: MySQL has no partial unique index, so a generated
            // column holds lab_id only for lab admins and is NULL otherwise (NULLs never collide).
            $table->unsignedBigInteger('lab_admin_lock')->nullable()
                ->storedAs("CASE WHEN role = 'lab_admin' THEN lab_id END")
                ->unique();
        });

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('users');
        Schema::dropIfExists('labs');
        Schema::dropIfExists('plans');
    }
};
