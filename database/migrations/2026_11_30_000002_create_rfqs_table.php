<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rfqs', function (Blueprint $table): void {
            $table->id();
            $table->string('full_name');
            $table->string('company_name');
            $table->string('email');
            $table->string('mobile_number', 50);
            $table->string('project_name');
            $table->string('project_location');
            $table->string('service_key', 80);
            $table->string('service_label');
            $table->date('expected_start_date')->nullable();
            $table->text('scope_description')->nullable();
            $table->text('message')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
            $table->index(['created_at', 'id']);
            $table->foreign('service_key')->references('key')->on('rfq_services');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rfqs');
    }
};
