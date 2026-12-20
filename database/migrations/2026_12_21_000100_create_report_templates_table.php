<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Lab-designed report layouts (built-in templates live in code: App\Reports\BuiltInTemplates). */
    public function up(): void
    {
        Schema::create('report_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lab_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->string('description')->nullable();
            $table->json('layout_json');
            $table->boolean('is_favourite')->default(false);
            $table->timestamps();

            $table->index(['lab_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('report_templates');
    }
};
