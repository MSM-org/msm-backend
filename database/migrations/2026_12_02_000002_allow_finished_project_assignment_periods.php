<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('project_assignments', function (Blueprint $table): void {
            $table->unsignedTinyInteger('active_slot')->nullable()->virtualAs("CASE WHEN status = 'open' THEN 1 ELSE NULL END");
            $table->index('project_id', 'assignment_project_lookup');
            $table->unique(['project_id', 'user_id', 'active_slot'], 'assignment_unique_open_pair');
            $table->dropUnique(['project_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::table('project_assignments', function (Blueprint $table): void {
            $table->unique(['project_id', 'user_id']);
            $table->dropUnique('assignment_unique_open_pair');
            $table->dropIndex('assignment_project_lookup');
            $table->dropColumn('active_slot');
        });
    }
};
