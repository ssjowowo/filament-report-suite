<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email');
            $table->string('password');
            $table->boolean('is_admin')->default(false);
            $table->string('locale')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('notifications', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });

        Schema::create('roles', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('role_user', function (Blueprint $table): void {
            $table->foreignId('role_id');
            $table->foreignId('user_id');
        });

        Schema::create('countries', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('code');
            $table->timestamps();
        });

        Schema::create('authors', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('country_id')->nullable();
            $table->string('name');
            $table->string('email')->nullable();
            $table->boolean('is_active')->default(true);
            $table->string('api_token')->nullable();
            $table->text('secret_note')->nullable();
            $table->text('internal_notes')->nullable();
            $table->json('settings')->nullable();
            $table->timestamps();
        });

        Schema::create('profiles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('author_id');
            $table->text('bio')->nullable();
            $table->timestamps();
        });

        Schema::create('posts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('author_id')->nullable();
            $table->string('title');
            $table->string('status');
            $table->unsignedInteger('views')->default(0);
            $table->decimal('rating', 3, 1)->nullable();
            $table->boolean('is_featured')->default(false);
            $table->date('published_on')->nullable();
            $table->dateTime('published_at')->nullable();
            $table->timestamps();
        });

        (require __DIR__.'/../../../database/migrations/create_report_suite_reports_table.php.stub')->up();
        (require __DIR__.'/../../../database/migrations/create_report_suite_sharing_tables.php.stub')->up();
        (require __DIR__.'/../../../database/migrations/create_report_suite_schedules_tables.php.stub')->up();
    }
};
