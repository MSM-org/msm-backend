<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('daily_technical_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('technician_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
            $table->string('consultant')->nullable();
            $table->string('site_zone')->nullable();
            $table->string('representative_name')->nullable();
            $table->string('representative_position')->nullable();
            $table->string('representative_phone', 50)->nullable();
            $table->boolean('declaration_confirmed')->default(false);
            $table->string('status', 12)->default('draft');
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->string('submitted_pdf_path')->nullable();
            $table->string('approved_pdf_path')->nullable();
            $table->timestamps();
            $table->index(['technician_id', 'id']);
            $table->index(['status', 'id']);
        });

        Schema::create('daily_site_report_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('report_id')->constrained('daily_technical_reports')->cascadeOnDelete();
            $table->string('category', 24);
            $table->string('original_name');
            $table->string('mime_type', 64);
            $table->unsignedInteger('size');
            $table->string('path');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('daily_site_report_files');
        Schema::dropIfExists('daily_technical_reports');
    }
};
