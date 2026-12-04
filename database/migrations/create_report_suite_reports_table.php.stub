<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create(config('filament-report-suite.table_prefix').'reports', function (Blueprint $table): void {
            $table->id();
            $table->nullableMorphs('owner');
            $table->string('panel');
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('source');
            $table->json('definition');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(config('filament-report-suite.table_prefix').'reports');
    }
};
