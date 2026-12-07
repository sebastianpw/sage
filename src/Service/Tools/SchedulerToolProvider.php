<?php
// src/Service/Tools/SchedulerToolProvider.php
namespace App\Service\Tools;

class SchedulerToolProvider implements ToolProviderInterface
{
    public function getDefinitions(): array
    {
        return [
            [
                'name' => 'scheduler_get_status',
                'category' => 'scheduler',
                'autoload' => 'on_demand',
                'tool_type' => 'php_service',
                'description' => 'Check scheduler daemon heartbeat, PID status (scheduler & completion tracker), task/run/lock counts, active mutex locks, and recent task_runs.',
                'is_enabled' => true,
                'config' => [
                    'class' => 'App\\Service\\SchedulerEngine',
                    'method' => 'getStatus',
                    'pass_mode' => 'named_params',
                ],
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'recent_runs_limit' => ['type' => 'integer', 'description' => 'Number of recent task_runs to include (default 15, max 50)', 'default' => 15],
                        'include_heartbeat' => ['type' => 'boolean', 'default' => true],
                    ],
                ],
            ],
            [
                'name' => 'scheduler_list_tasks',
                'category' => 'scheduler',
                'autoload' => 'on_demand',
                'tool_type' => 'php_service',
                'description' => 'List, search, and paginate scheduled_tasks (crontab-like shell script runners) with active lock counts and optional recent runs.',
                'is_enabled' => true,
                'config' => [
                    'class' => 'App\\Service\\SchedulerEngine',
                    'method' => 'listTasks',
                    'pass_mode' => 'named_params',
                ],
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'search' => ['type' => 'string', 'description' => 'Optional keyword (name, script_path, args, description) or numeric task_id'],
                        'active_only' => ['type' => 'boolean', 'description' => 'Optional filter: true = only active=1, false = only active=0'],
                        'include_recent_runs' => ['type' => 'boolean', 'default' => false],
                        'page' => ['type' => 'integer', 'default' => 1],
                        'per_page' => ['type' => 'integer', 'default' => 40],
                    ],
                ],
            ],
            [
                'name' => 'scheduler_get_task',
                'category' => 'scheduler',
                'autoload' => 'on_demand',
                'tool_type' => 'php_service',
                'description' => 'Inspect a scheduled task: configuration, script existence check, active locks, recent task_runs, daily execution stats, and linked SAGE Control Deck wrappers.',
                'is_enabled' => true,
                'config' => [
                    'class' => 'App\\Service\\SchedulerEngine',
                    'method' => 'getTask',
                    'pass_mode' => 'named_params',
                ],
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'task_id' => ['type' => 'integer', 'description' => 'Target scheduled_tasks.id'],
                        'runs_limit' => ['type' => 'integer', 'default' => 20],
                        'include_stats' => ['type' => 'boolean', 'default' => true],
                    ],
                    'required' => ['task_id'],
                ],
            ],
            [
                'name' => 'scheduler_manage_task',
                'category' => 'scheduler',
                'autoload' => 'on_demand',
                'tool_type' => 'php_service',
                'description' => 'Create, edit (partial-safe), copy, delete, or toggle_active a scheduled task for any shell script (cron-like schedule_time HH:MM:SS UTC, schedule_interval seconds, schedule_dow, and mutex lock rules).',
                'is_enabled' => true,
                'config' => [
                    'class' => 'App\\Service\\SchedulerEngine',
                    'method' => 'manageTask',
                    'pass_mode' => 'named_params',
                ],
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'operation' => ['type' => 'string', 'enum' => ['create', 'edit', 'copy', 'delete', 'toggle_active']],
                        'task_id' => ['type' => 'integer', 'description' => 'Target scheduled_tasks.id (required for edit, copy, delete, toggle_active)'],
                        'name' => ['type' => 'string', 'description' => 'Task name (required for create)'],
                        'script_path' => ['type' => 'string', 'description' => 'Shell script path relative to project root or absolute (required for create)'],
                        'args' => ['type' => 'string', 'description' => 'Default space-separated CLI arguments (empty string clears)'],
                        'schedule_time' => ['type' => 'string', 'description' => 'UTC daily run time HH:MM:SS (empty string clears)'],
                        'schedule_interval' => ['type' => 'integer', 'description' => 'Repeat interval in seconds (0 or <=0 clears)'],
                        'schedule_dow' => ['type' => 'string', 'description' => 'Comma-separated days of week 0-6 (Sun=0..Sat=6, default 0,1,2,3,4,5,6)'],
                        'active' => ['type' => 'boolean', 'description' => 'Enable/disable automatic schedule'],
                        'description' => ['type' => 'string'],
                        'order' => ['type' => 'integer'],
                        'require_lock' => ['type' => 'boolean'],
                        'lock_scope' => ['type' => 'string', 'enum' => ['global', 'entity', 'none']],
                        'lock_timeout_minutes' => ['type' => 'integer'],
                        'max_concurrent_runs' => ['type' => 'integer'],
                    ],
                    'required' => ['operation'],
                ],
            ],
            [
                'name' => 'scheduler_run_task',
                'category' => 'scheduler',
                'autoload' => 'on_demand',
                'tool_type' => 'php_service',
                'description' => 'Trigger a scheduled_tasks entry immediately (run_now=1), optionally overriding its args and/or waiting up to 30s to observe the spawned task_runs result and logs.',
                'is_enabled' => true,
                'config' => [
                    'class' => 'App\\Service\\SchedulerEngine',
                    'method' => 'runTask',
                    'pass_mode' => 'named_params',
                ],
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'task_id' => ['type' => 'integer', 'description' => 'Target scheduled_tasks.id'],
                        'args' => ['type' => 'string', 'description' => 'Optional CLI args override written to scheduled_tasks.args before triggering'],
                        'wait_seconds' => ['type' => 'integer', 'description' => 'Optional seconds (0..30) to wait for execution & return logs', 'default' => 0],
                    ],
                    'required' => ['task_id'],
                ],
            ],
            [
                'name' => 'scheduler_manage_locks',
                'category' => 'scheduler',
                'autoload' => 'on_demand',
                'tool_type' => 'php_service',
                'description' => 'List active mutex locks (task_locks), force-release a stuck lock by lock_id (marks associated run stale), release all locks for a task_id, or cleanup expired locks.',
                'is_enabled' => true,
                'config' => [
                    'class' => 'App\\Service\\SchedulerEngine',
                    'method' => 'manageLocks',
                    'pass_mode' => 'named_params',
                ],
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'operation' => ['type' => 'string', 'enum' => ['list', 'release', 'release_task', 'cleanup_expired'], 'default' => 'list'],
                        'lock_id' => ['type' => 'integer', 'description' => 'Target task_locks.id (for release)'],
                        'task_id' => ['type' => 'integer', 'description' => 'Optional task_id filter (for list) or target (for release_task)'],
                    ],
                ],
            ],
            [
                'name' => 'scheduler_get_logs',
                'category' => 'scheduler',
                'autoload' => 'on_demand',
                'tool_type' => 'php_service',
                'description' => 'Read stdout/stderr log tails for a task_runs.id or latest run of a task_id, list .log files in logs/, or tail a specific log file.',
                'is_enabled' => true,
                'config' => [
                    'class' => 'App\\Service\\SchedulerEngine',
                    'method' => 'getLogs',
                    'pass_mode' => 'named_params',
                ],
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'run_id' => ['type' => 'integer', 'description' => 'Target task_runs.id'],
                        'task_id' => ['type' => 'integer', 'description' => 'Read logs from the latest run of this scheduled_tasks.id'],
                        'log_type' => ['type' => 'string', 'enum' => ['both', 'stdout', 'stderr'], 'default' => 'both'],
                        'log_file' => ['type' => 'string', 'description' => 'Specific filename inside logs/ directory'],
                        'tail_lines' => ['type' => 'integer', 'default' => 120],
                        'list_files' => ['type' => 'boolean', 'description' => 'Set true to list newest .log files in logs/', 'default' => false],
                    ],
                ],
            ],
        ];
    }
}
