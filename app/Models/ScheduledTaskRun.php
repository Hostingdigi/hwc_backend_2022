<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One run of a tracked scheduled task (see App\Services\ScheduledTasks). */
class ScheduledTaskRun extends Model
{
    public const RUNNING = 'running';
    public const SUCCESS = 'success';
    public const FAILED = 'failed';

    protected $fillable = ['task', 'trigger', 'status', 'started_at', 'finished_at', 'duration_ms', 'exit_code', 'output', 'host'];

    protected $casts = [
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
    ];
}
