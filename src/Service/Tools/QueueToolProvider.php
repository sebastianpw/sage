<?php
// src/Service/Tools/QueueToolProvider.php
namespace App\Service\Tools;

class QueueToolProvider implements ToolProviderInterface
{
    public function getDefinitions(): array
    {
        return [
            [
                'name' => 'queue_get_status',
                'category' => 'queue',
                'autoload' => 'on_demand',
                'tool_type' => 'php_service',
                'description' => 'Inspect map_run_queue (or map_run_queue_archive): status summary counts, pending breakdown by entity_type, paginated queue items with parsed model/provider config, and recent map_runs.',
                'is_enabled' => true,
                'config' => [
                    'class' => 'App\\Service\\QueueEngine',
                    'method' => 'getQueueStatus',
                    'pass_mode' => 'named_params',
                ],
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'status' => ['type' => 'string', 'enum' => ['pending', 'processing', 'completed', 'failed', 'cancelled']],
                        'entity_type' => ['type' => 'string', 'description' => 'Optional filter e.g. sketches, locations, frame_enhancements'],
                        'map_run_id' => ['type' => 'integer', 'description' => 'Optional filter by map_run_id'],
                        'asset_type' => ['type' => 'string', 'description' => 'Optional filter e.g. frames, videos'],
                        'archive' => ['type' => 'boolean', 'description' => 'Set true to inspect map_run_queue_archive', 'default' => false],
                        'page' => ['type' => 'integer', 'default' => 1],
                        'per_page' => ['type' => 'integer', 'default' => 30],
                        'include_map_runs' => ['type' => 'boolean', 'default' => true],
                    ],
                ],
            ],
            [
                'name' => 'queue_enqueue',
                'category' => 'queue',
                'autoload' => 'on_demand',
                'tool_type' => 'php_service',
                'description' => 'Enqueue frame generation tasks into map_run_queue (creates a map_runs record with optional semantic note, clears regenerate_images=0, sets active_map_run_id). Enqueues either explicit entity_ids OR all rows flagged regenerate_images=1 (parity with bash/genframes_queue.sh). Prefer default provider settings unless overriding intentionally.',
                'is_enabled' => true,
                'config' => [
                    'class' => 'App\\Service\\QueueEngine',
                    'method' => 'enqueue',
                    'pass_mode' => 'named_params',
                ],
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'entity_type' => ['type' => 'string', 'description' => 'Entity table name (e.g. sketches, locations, characters, composites)'],
                        'entity_ids' => [
                            'type' => 'array',
                            'description' => 'Optional explicit entity IDs to enqueue (if omitted, enqueues all rows with regenerate_images=1)',
                            'items' => ['type' => 'integer'],
                        ],
                        'note' => ['type' => 'string', 'description' => 'Semantic story context note saved onto the created map_runs row'],
                        'worker_scope' => ['type' => 'string', 'enum' => ['global', 'manual'], 'default' => 'global'],
                        'priority' => ['type' => 'integer', 'description' => 'Priority override (0=normal, 1=high; defaults to 1 in manual scope)'],
                        'endpoint_id' => ['type' => 'integer', 'description' => 'Optional worker_img_api_endpoint.id override'],
                        'model' => ['type' => 'string', 'description' => 'Optional image model override for these queued jobs'],
                        'width' => ['type' => 'integer', 'description' => 'Optional image width override'],
                        'height' => ['type' => 'integer', 'description' => 'Optional image height override'],
                        'limit' => ['type' => 'integer', 'description' => 'Optional style count limit'],
                        'offset' => ['type' => 'integer', 'description' => 'Optional 1-based style offset'],
                        'no_styles' => ['type' => 'boolean', 'description' => 'Skip appending styles if true', 'default' => false],
                        'add_to_prompt' => ['type' => 'string', 'description' => 'Optional text appended to every queued prompt'],
                        'run_worker' => ['type' => 'boolean', 'description' => 'Immediately trigger genworker_queue.sh via scheduler after enqueuing', 'default' => false],
                        'worker_batch_limit' => ['type' => 'integer', 'description' => 'Batch limit passed to genworker_queue.sh when run_worker=true'],
                    ],
                    'required' => ['entity_type'],
                ],
            ],
            [
                'name' => 'queue_run_worker',
                'category' => 'queue',
                'autoload' => 'on_demand',
                'tool_type' => 'php_service',
                'description' => 'Trigger one or up to 6 parallel frame queue workers (bash/genworker_queue.sh or bash/genframe_queue.sh) with a specified batch limit and worker scope (global or manual).',
                'is_enabled' => true,
                'config' => [
                    'class' => 'App\\Service\\QueueEngine',
                    'method' => 'runWorker',
                    'pass_mode' => 'named_params',
                ],
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'limit' => ['type' => 'integer', 'description' => 'Max pending queue tasks per worker run', 'default' => 6],
                        'scope' => ['type' => 'string', 'enum' => ['global', 'manual'], 'default' => 'global'],
                        'worker_type' => ['type' => 'string', 'enum' => ['genworker', 'genframe'], 'default' => 'genworker'],
                        'task_id' => ['type' => 'integer', 'description' => 'Optional explicit scheduled_tasks.id override (auto-resolves #63 / #62 if omitted)'],
                        'wait_seconds' => ['type' => 'integer', 'description' => 'Optional seconds (0..30) to wait for execution & return logs', 'default' => 0],
                        'parallel_workers' => ['type' => 'integer', 'description' => 'Number of parallel worker processes to launch concurrently (1..6, default 1)', 'default' => 1],
                    ],
                ],
            ],
            [
                'name' => 'queue_manage_items',
                'category' => 'queue',
                'autoload' => 'on_demand',
                'tool_type' => 'php_service',
                'description' => 'Manage map_run_queue / archive items: "archive_completed", "cancel" (moves pending to archive), "uncancel" (restores cancelled to pending), "reset_failed", "delete_failed" (explicit ids required), "set_priority", or "set_provider" (set per-job image model, width, height, endpoint_id, or prompt/style overrides before working).',
                'is_enabled' => true,
                'config' => [
                    'class' => 'App\\Service\\QueueEngine',
                    'method' => 'manageQueueItems',
                    'pass_mode' => 'named_params',
                ],
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'operation' => ['type' => 'string', 'enum' => ['archive_completed', 'cancel', 'uncancel', 'reset_failed', 'delete_failed', 'set_priority', 'set_provider']],
                        'id' => ['type' => 'integer', 'description' => 'Single map_run_queue.id'],
                        'ids' => [
                            'type' => 'array',
                            'description' => 'Array of map_run_queue.id values',
                            'items' => ['type' => 'integer'],
                        ],
                        'map_run_id' => ['type' => 'integer', 'description' => 'Apply operation to all matching items in this map_run_id (not permitted for delete_failed)'],
                        'priority' => ['type' => 'integer', 'description' => 'Target priority for set_priority (0 or 1; omit to toggle 0<->1)'],
                        'endpoint_id' => ['type' => 'integer', 'description' => 'For set_provider: worker_img_api_endpoint.id'],
                        'model' => ['type' => 'string', 'description' => 'For set_provider: per-job image model override (empty string clears)'],
                        'width' => ['type' => 'integer', 'description' => 'For set_provider: per-job width (0 clears)'],
                        'height' => ['type' => 'integer', 'description' => 'For set_provider: per-job height (0 clears)'],
                        'limit' => ['type' => 'integer', 'description' => 'For set_provider: style limit (0 clears)'],
                        'offset' => ['type' => 'integer', 'description' => 'For set_provider: style offset (0 clears)'],
                        'no_styles' => ['type' => 'boolean', 'description' => 'For set_provider: skip styles'],
                        'add_to_prompt' => ['type' => 'string', 'description' => 'For set_provider: extra prompt suffix (empty string clears)'],
                        'clear_provider' => ['type' => 'boolean', 'description' => 'For set_provider: clear entire provider override sub-object', 'default' => false],
                    ],
                    'required' => ['operation'],
                ],
            ],
            [
                'name' => 'queue_provider_config',
                'category' => 'queue',
                'autoload' => 'on_demand',
                'tool_type' => 'php_service',
                'description' => 'Inspect or update image worker API endpoints and global/manual scope defaults (worker_img_api_endpoint & worker_img_provider_default), and optionally fetch live available image models from Pollinations.',
                'is_enabled' => true,
                'config' => [
                    'class' => 'App\\Service\\QueueEngine',
                    'method' => 'manageProviderConfig',
                    'pass_mode' => 'named_params',
                ],
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'operation' => ['type' => 'string', 'enum' => ['get', 'set_default'], 'default' => 'get'],
                        'scope' => ['type' => 'string', 'enum' => ['global', 'manual'], 'description' => 'Target scope for set_default'],
                        'endpoint_id' => ['type' => 'integer', 'description' => 'worker_img_api_endpoint.id for set_default'],
                        'model_override' => ['type' => 'string', 'description' => 'Default image model for this scope (empty string clears)'],
                        'width_override' => ['type' => 'integer', 'description' => 'Default width (0 clears)'],
                        'height_override' => ['type' => 'integer', 'description' => 'Default height (0 clears)'],
                        'fetch_remote_models' => ['type' => 'boolean', 'description' => 'For get: fetch live image models list from gen.pollinations.ai', 'default' => false],
                    ],
                ],
            ],
            [
                'name' => 'queue_manage_map_runs',
                'category' => 'queue',
                'autoload' => 'on_demand',
                'tool_type' => 'php_service',
                'description' => 'List or inspect map_runs (batch frame runs with generated frame counts and queue status) or update the semantic story context note on a map_run.',
                'is_enabled' => true,
                'config' => [
                    'class' => 'App\\Service\\QueueEngine',
                    'method' => 'manageMapRuns',
                    'pass_mode' => 'named_params',
                ],
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'operation' => ['type' => 'string', 'enum' => ['list', 'get', 'update_note'], 'default' => 'list'],
                        'map_run_id' => ['type' => 'integer', 'description' => 'Target map_runs.id (required for get and update_note)'],
                        'entity_type' => ['type' => 'string', 'description' => 'Optional entity_type filter for list'],
                        'search' => ['type' => 'string', 'description' => 'Optional search keyword on note, entity_type, or numeric map_run_id'],
                        'note' => ['type' => 'string', 'description' => 'Semantic context note for update_note'],
                        'page' => ['type' => 'integer', 'default' => 1],
                        'per_page' => ['type' => 'integer', 'default' => 20],
                    ],
                ],
            ],
        ];
    }
}
