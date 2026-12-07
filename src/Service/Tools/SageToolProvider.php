<?php
// src/Service/Tools/SageToolProvider.php
namespace App\Service\Tools;

class SageToolProvider implements ToolProviderInterface
{
    public function getDefinitions(): array
    {
        return [
            [
                'name' => 'sage_list_profiles',
                'category' => 'sage',
                'autoload' => 'on_demand',
                'tool_type' => 'php_service',
                'description' => 'List SAGE dashboard profiles (sage_settings) with shortcut & Control Deck wrapper counts, or inspect a specific profile_name.',
                'is_enabled' => true,
                'config' => [
                    'class' => 'App\\Service\\SchedulerEngine',
                    'method' => 'listSageProfiles',
                    'pass_mode' => 'named_params',
                ],
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'profile_name' => ['type' => 'string', 'description' => 'Optional profile name to inspect in detail'],
                        'include_settings' => ['type' => 'boolean', 'default' => false],
                    ],
                ],
            ],
            [
                'name' => 'sage_manage_profile',
                'category' => 'sage',
                'autoload' => 'on_demand',
                'tool_type' => 'php_service',
                'description' => 'Create, update, or delete SAGE dashboard profiles; copy wrappers or shortcuts between profiles; or upsert/remove dashboard shortcuts.',
                'is_enabled' => true,
                'config' => [
                    'class' => 'App\\Service\\SchedulerEngine',
                    'method' => 'manageSageProfile',
                    'pass_mode' => 'named_params',
                ],
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'operation' => ['type' => 'string', 'enum' => ['create', 'update', 'delete', 'copy_wrappers', 'copy_shortcuts', 'upsert_shortcut', 'remove_shortcut']],
                        'profile_name' => ['type' => 'string', 'default' => 'Default'],
                        'source_profile' => ['type' => 'string', 'description' => 'Source profile for create (clone), copy_wrappers, or copy_shortcuts'],
                        'cb_area' => ['type' => 'string', 'description' => 'Clipboard view_area for this profile'],
                        'shortcut_cols' => ['type' => 'integer', 'description' => 'Grid columns (3..6)'],
                        'shortcut_label' => ['type' => 'string'],
                        'shortcut_icon' => ['type' => 'string'],
                        'shortcut_url' => ['type' => 'string'],
                        'shortcut_modal' => ['type' => 'boolean'],
                        'shortcut_fullscreen' => ['type' => 'boolean'],
                        'shortcut_visible' => ['type' => 'boolean'],
                        'creatives_visibility' => ['type' => 'object', 'description' => 'Map of creative/entity key => boolean'],
                    ],
                    'required' => ['operation'],
                ],
            ],
            [
                'name' => 'sage_list_wrappers',
                'category' => 'sage',
                'autoload' => 'on_demand',
                'tool_type' => 'php_service',
                'description' => 'List SAGE Control Deck task presets/wrappers (sage_task_wrappers) across all profiles or for a specific profile_name, with fixed_args and linked scheduled_tasks metadata.',
                'is_enabled' => true,
                'config' => [
                    'class' => 'App\\Service\\SchedulerEngine',
                    'method' => 'listSageWrappers',
                    'pass_mode' => 'named_params',
                ],
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'profile_name' => ['type' => 'string', 'description' => 'Optional profile filter (e.g. "Default")'],
                        'search' => ['type' => 'string', 'description' => 'Optional keyword filter on wrapper name, summary, or fixed_args'],
                        'active_only' => ['type' => 'boolean', 'default' => false],
                    ],
                ],
            ],
            [
                'name' => 'sage_run_wrapper',
                'category' => 'sage',
                'autoload' => 'on_demand',
                'tool_type' => 'php_service',
                'description' => 'Trigger a SAGE Control Deck task wrapper preset by wrapper_id OR name (in profile_name). Applies fixed_args (or args_override) to the target scheduled_tasks row and sets run_now=1.',
                'is_enabled' => true,
                'config' => [
                    'class' => 'App\\Service\\SchedulerEngine',
                    'method' => 'runSageWrapper',
                    'pass_mode' => 'named_params',
                ],
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'wrapper_id' => ['type' => 'integer', 'description' => 'sage_task_wrappers.id (provide this OR name)'],
                        'name' => ['type' => 'string', 'description' => 'Preset name e.g. "QUEUE WORKER FRAMES" or "ENQ SKETCHES"'],
                        'profile_name' => ['type' => 'string', 'default' => 'Default'],
                        'args_override' => ['type' => 'string', 'description' => 'Optional one-off args override (does not alter saved preset fixed_args)'],
                        'wait_seconds' => ['type' => 'integer', 'description' => 'Optional seconds (0..30) to wait for execution & return logs', 'default' => 0],
                    ],
                ],
            ],
            [
                'name' => 'sage_manage_wrapper',
                'category' => 'sage',
                'autoload' => 'on_demand',
                'tool_type' => 'php_service',
                'description' => 'Create, edit (partial-safe), delete, or reorder Control Deck task wrappers in sage_task_wrappers for any SAGE profile.',
                'is_enabled' => true,
                'config' => [
                    'class' => 'App\\Service\\SchedulerEngine',
                    'method' => 'manageSageWrapper',
                    'pass_mode' => 'named_params',
                ],
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'operation' => ['type' => 'string', 'enum' => ['create', 'edit', 'delete', 'reorder']],
                        'wrapper_id' => ['type' => 'integer', 'description' => 'Target sage_task_wrappers.id (required for edit, delete)'],
                        'profile_name' => ['type' => 'string', 'default' => 'Default'],
                        'task_id' => ['type' => 'integer', 'description' => 'Target scheduled_tasks.id (required for create)'],
                        'name' => ['type' => 'string', 'description' => 'Button name (required for create)'],
                        'summary' => ['type' => 'string'],
                        'fixed_args' => ['type' => 'string'],
                        'icon' => ['type' => 'string'],
                        'display_order' => ['type' => 'integer'],
                        'active' => ['type' => 'boolean'],
                        'order_ids' => [
                            'type' => 'array',
                            'description' => 'Ordered array of wrapper IDs for operation="reorder"',
                            'items' => ['type' => 'integer'],
                        ],
                    ],
                    'required' => ['operation'],
                ],
            ],
        ];
    }
}
