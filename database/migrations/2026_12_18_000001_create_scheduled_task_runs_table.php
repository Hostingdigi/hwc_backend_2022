<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row per run of a tracked scheduled task (App\Services\ScheduledTasks): when it ran, how it
 * was started (schedule / catch-up / manual) and how it ended. Rows older than 90 days are
 * removed by schedule:catch-up.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('scheduled_task_runs')) {
            return;
        }

        Schema::create('scheduled_task_runs', function (Blueprint $table) {
            $table->id();
            $table->string('task', 150);                 // the artisan command, e.g. "coupons:expire"
            $table->string('trigger', 20);               // schedule, catch-up or manual
            $table->string('status', 20);                // running, success or failed
            $table->dateTime('started_at');
            $table->dateTime('finished_at')->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->integer('exit_code')->nullable();
            $table->text('output')->nullable();          // last part of the command output, or the error
            $table->string('host', 100)->nullable();
            $table->timestamps();

            $table->index(['task', 'started_at']);
            $table->index('started_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('scheduled_task_runs');
    }
};
