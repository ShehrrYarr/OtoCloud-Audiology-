<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Client lists sort by "latest session". Computing that per client on every request got slow
 * for busy labs (~100 ms at 5,000 clients), so it is stored and indexed instead; the
 * AudiologySession model keeps it current. Also indexes "recently added clients".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('patients', function (Blueprint $table) {
            $table->dateTime('last_session_at')->nullable()->after('with_schedule_today');
            $table->index(['lab_id', 'last_session_at']);
            $table->index(['lab_id', 'with_schedule_today', 'last_session_at'], 'patients_lab_schedule_last_session_index');
            $table->index(['lab_id', 'created_at']);
        });

        App\Models\Patient::refreshLastSessionAt();
    }

    public function down(): void
    {
        Schema::table('patients', function (Blueprint $table) {
            $table->dropIndex(['lab_id', 'last_session_at']);
            $table->dropIndex('patients_lab_schedule_last_session_index');
            $table->dropIndex(['lab_id', 'created_at']);
            $table->dropColumn('last_session_at');
        });
    }
};
