<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('patients', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lab_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->unique()->constrained()->nullOnDelete()
                ->comment('Linked customer portal account');
            $table->string('person_id', 32)->comment('DDMMYY + daily counter, e.g. 20122601');
            $table->string('first_name', 100);
            $table->string('last_name', 100);
            $table->string('initials', 10)->nullable();
            $table->date('birth_date');
            $table->string('gender', 10);
            $table->string('picture_path')->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('mobile', 20)->nullable()->comment('E.164');
            $table->string('fax', 20)->nullable();
            $table->string('email')->nullable();
            $table->string('cnic', 13)->nullable()->comment('13 digits, no dashes');
            $table->string('address')->nullable();
            $table->string('address2')->nullable();
            $table->string('zipcode', 20)->nullable();
            $table->string('city', 100)->nullable();
            $table->string('country', 100)->nullable();
            $table->string('state', 100)->nullable();
            $table->string('county', 100)->nullable();
            $table->string('category_1', 100)->nullable();
            $table->string('category_2', 100)->nullable();
            $table->boolean('with_schedule_today')->default(false);
            $table->timestamps();

            $table->unique(['lab_id', 'person_id']);
            $table->index(['lab_id', 'last_name', 'first_name']);
            $table->index(['lab_id', 'cnic']);
            $table->index(['lab_id', 'mobile']);
        });

        Schema::create('patient_journals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lab_id')->constrained()->cascadeOnDelete();
            $table->foreignId('patient_id')->constrained()->cascadeOnDelete();
            $table->foreignId('author_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('entry_type', 20)->default('note');
            $table->string('title');
            $table->text('body')->nullable();
            $table->boolean('visible_to_patient')->default(false);
            $table->dateTime('recorded_at');
            $table->timestamps();

            $table->index(['patient_id', 'recorded_at']);
        });

        Schema::create('appointments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lab_id')->constrained()->cascadeOnDelete();
            $table->foreignId('patient_id')->constrained()->cascadeOnDelete();
            $table->string('reference', 16)->unique();
            $table->string('service_type', 30);
            $table->dateTime('scheduled_at');
            $table->unsignedSmallInteger('duration_minutes')->default(30);
            $table->string('status', 20)->default('pending');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['lab_id', 'scheduled_at']);
            $table->index(['patient_id', 'scheduled_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('appointments');
        Schema::dropIfExists('patient_journals');
        Schema::dropIfExists('patients');
    }
};
