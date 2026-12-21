<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Each lab's referring doctors, and who referred each client. A doctor with referred
 * clients is archived instead of deleted, so old clients and reports keep the name.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('doctors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lab_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            // Name without titles or punctuation ("dr. ahmed khan" -> "ahmed khan"): search and duplicate checks.
            $table->string('search_key', 120);
            $table->string('specialty', 80)->nullable();
            $table->string('hospital', 150)->nullable();
            $table->string('city', 100)->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('email')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();

            $table->index(['lab_id', 'archived_at', 'search_key']);
        });

        Schema::table('patients', function (Blueprint $table) {
            $table->foreignId('referring_doctor_id')->nullable()->after('category_2')->constrained('doctors')->nullOnDelete();
            // When the current referral was set (dashboard: top referrers in the last 90 days).
            $table->dateTime('referred_at')->nullable()->after('referring_doctor_id');
            $table->index(['lab_id', 'referring_doctor_id']);
            $table->index(['lab_id', 'referred_at']);
        });
    }

    public function down(): void
    {
        Schema::table('patients', function (Blueprint $table) {
            $table->dropIndex(['lab_id', 'referring_doctor_id']);
            $table->dropIndex(['lab_id', 'referred_at']);
            $table->dropConstrainedForeignId('referring_doctor_id');
            $table->dropColumn('referred_at');
        });

        Schema::dropIfExists('doctors');
    }
};
