<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const PROFILE_FIELDS = ['project_type', 'building_configuration', 'city', 'area', 'summary'];

    public function up(): void
    {
        if (! Schema::hasColumn('projects', 'website_content')) {
            Schema::table('projects', function (Blueprint $table): void {
                $table->json('website_content')->nullable();
            });
        }

        if (! Schema::hasColumn('projects', 'summary')) {
            return;
        }

        DB::table('projects')->whereNull('website_content')->chunkById(200, function (Collection $projects): void {
            foreach ($projects as $project) {
                $content = [];
                foreach (self::PROFILE_FIELDS as $field) {
                    if ($project->$field !== null) {
                        $content[$field] = $project->$field;
                    }
                }
                if ($project->is_published) {
                    $content['title'] = $project->name;
                    foreach (['description', 'location', 'client_name', 'main_contractor_name', 'scope_of_work', 'status'] as $field) {
                        $content[$field] = $project->$field;
                    }
                    $content['systems'] = DB::table('project_systems')->where('project_id', $project->id)
                        ->orderBy('id')->get(['id', 'project_id', 'discipline', 'system_type', 'manufacturer', 'capacity_tr'])->all();
                }
                if ($content !== []) {
                    DB::table('projects')->where('id', $project->id)->update([
                        'website_content' => json_encode($content, JSON_THROW_ON_ERROR),
                    ]);
                }
            }
        });

        Schema::table('projects', function (Blueprint $table): void {
            $table->dropColumn(self::PROFILE_FIELDS);
        });
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table): void {
            foreach (['project_type', 'building_configuration', 'city', 'area'] as $field) {
                $table->string($field)->nullable();
            }
            $table->text('summary')->nullable();
        });

        DB::table('projects')->whereNotNull('website_content')->chunkById(200, function (Collection $projects): void {
            foreach ($projects as $project) {
                $content = json_decode($project->website_content, true, flags: JSON_THROW_ON_ERROR);
                $fields = array_intersect_key($content, array_flip(self::PROFILE_FIELDS));
                if ($fields !== []) {
                    DB::table('projects')->where('id', $project->id)->update($fields);
                }
            }
        });

        Schema::table('projects', function (Blueprint $table): void {
            $table->dropColumn('website_content');
        });
    }
};
