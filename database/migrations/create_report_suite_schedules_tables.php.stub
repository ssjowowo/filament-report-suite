<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $prefix = config('filament-report-suite.table_prefix');

        Schema::create($prefix.'schedules', function (Blueprint $table) use ($prefix): void {
            $table->id();
            $table->foreignId('report_id')->constrained($prefix.'reports')->cascadeOnDelete();
            $table->morphs('owner');
            $table->string('panel');
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->string('frequency');
            $table->string('time', 5)->nullable();
            $table->unsignedTinyInteger('day_of_week')->nullable();
            $table->unsignedTinyInteger('day_of_month')->nullable();
            $table->string('cron')->nullable();
            $table->string('timezone');
            $table->string('format');
            $table->json('parameters')->nullable();
            $table->json('condition')->nullable();
            $table->json('recipients')->nullable();
            $table->boolean('notify_in_app')->default(true);
            $table->text('webhook_url')->nullable();
            $table->text('webhook_secret')->nullable();
            $table->text('slack_webhook_url')->nullable();
            $table->timestamp('next_run_at')->nullable()->index();
            $table->timestamp('last_run_at')->nullable();
            $table->timestamps();
        });

        Schema::create($prefix.'schedule_runs', function (Blueprint $table) use ($prefix): void {
            $table->id();
            $table->foreignId('schedule_id')->constrained($prefix.'schedules')->cascadeOnDelete();
            $table->string('status');
            $table->unsignedInteger('row_count')->nullable();
            $table->string('disk')->nullable();
            $table->string('path')->nullable();
            $table->string('filename')->nullable();
            $table->text('message')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index(['schedule_id', 'created_at']);
        });
    }

    public function down(): void
    {
        $prefix = config('filament-report-suite.table_prefix');

        Schema::dropIfExists($prefix.'schedule_runs');
        Schema::dropIfExists($prefix.'schedules');
    }
};
