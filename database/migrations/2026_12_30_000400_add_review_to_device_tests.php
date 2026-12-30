<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** What the audiologist decided about a device test: moved marks, seen or doubtful, the result, which test prints. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('device_tests', function (Blueprint $table) {
            $table->json('review_json')->nullable()->after('payload_json')->comment('Emptied when the test is taken away from its client');
        });
    }

    public function down(): void
    {
        Schema::table('device_tests', fn (Blueprint $table) => $table->dropColumn('review_json'));
    }
};
