<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('projects')->update(['status' => DB::raw(
            "CASE WHEN LOWER(TRIM(status)) IN ('finished', 'completed', 'closed', 'done') THEN 'finished' ELSE 'ongoing' END"
        )]);

        Schema::table('projects', function (Blueprint $table): void {
            $table->enum('status', ['ongoing', 'finished'])->default('ongoing')->change();
            $table->date('start_date')->nullable();
            $table->date('finish_date')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table): void {
            $table->string('status')->nullable()->change();
            $table->dropColumn(['start_date', 'finish_date']);
        });
    }
};
