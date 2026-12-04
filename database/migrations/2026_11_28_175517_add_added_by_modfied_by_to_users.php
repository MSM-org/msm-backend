<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'added_by')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->foreignId('added_by')->nullable()->constrained('users')->nullOnDelete();
            });
        }

        Schema::create('user_updates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')
                ->constrained('users')
                ->cascadeOnDelete();
            $table->foreignId('updated_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_updates');

        // Older databases shipped both audit columns together and retain them on rollback.
        if (! Schema::hasColumn('users', 'updated_by')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->dropConstrainedForeignId('added_by');
            });
        }
    }
};
