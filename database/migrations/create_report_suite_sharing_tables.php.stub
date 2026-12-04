<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $prefix = config('filament-report-suite.table_prefix');

        Schema::table($prefix.'reports', function (Blueprint $table): void {
            $table->string('system_key')->nullable()->after('panel');
            $table->boolean('is_global')->default(false)->after('system_key');

            $table->unique(['panel', 'system_key']);
        });

        Schema::create($prefix.'dashboards', function (Blueprint $table): void {
            $table->id();
            $table->nullableMorphs('owner');
            $table->string('panel');
            $table->boolean('is_global')->default(false);
            $table->string('name');
            $table->text('description')->nullable();
            $table->json('widgets');
            $table->timestamps();
        });

        Schema::create($prefix.'shares', function (Blueprint $table): void {
            $table->id();
            $table->morphs('shareable');
            $table->morphs('recipient');
            $table->boolean('can_edit')->default(false);
            $table->timestamps();

            $table->unique(['shareable_type', 'shareable_id', 'recipient_type', 'recipient_id'], 'report_suite_shares_unique');
        });
    }

    public function down(): void
    {
        $prefix = config('filament-report-suite.table_prefix');

        Schema::dropIfExists($prefix.'shares');
        Schema::dropIfExists($prefix.'dashboards');

        Schema::table($prefix.'reports', function (Blueprint $table): void {
            $table->dropUnique(['panel', 'system_key']);
            $table->dropColumn(['system_key', 'is_global']);
        });
    }
};
