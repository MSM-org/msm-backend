<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('daily_technical_reports', function (Blueprint $table): void {
            $table->string('amended_pdf_path')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('daily_technical_reports', function (Blueprint $table): void {
            $table->dropColumn('amended_pdf_path');
        });
    }
};
