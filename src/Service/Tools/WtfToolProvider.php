<?php
// src/Service/Tools/WtfToolProvider.php
namespace App\Service\Tools;

class WtfToolProvider implements ToolProviderInterface
{
    public function getDefinitions(): array
    {
        return [
            [
                'name' => 'wtf_list_workflows',
                'category' => 'wtf',
                'tool_type' => 'php_service',
                'autoload' => 'always',
                'is_builtin' => false,
                'description' => 'List saved WTF workflow templates (with step keys/handlers) and all registered WTF step handler types.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'limit' => ['type' => 'integer', 'description' => 'Max workflows to return (default 30)'],
                    ],
                ],
                'config' => [
                    'class' => 'App\\Service\\WtfAgentService',
                    'method' => 'listWorkflows',
                ],
            ],
            [
                'name' => 'wtf_get_workflow',
                'category' => 'wtf',
                'tool_type' => 'php_service',
                'autoload' => 'on_demand',
                'is_builtin' => false,
                'description' => 'Get full step configs (context keys, template IDs, mappings) for a specific WTF workflow template.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'workflow_id' => ['type' => 'integer', 'description' => 'wtf_workflows.id'],
                    ],
                    'required' => ['workflow_id'],
                ],
                'config' => [
                    'class' => 'App\\Service\\WtfAgentService',
                    'method' => 'getWorkflow',
                ],
            ],
            [
                'name' => 'wtf_save_workflow',
                'category' => 'wtf',
                'tool_type' => 'php_service',
                'autoload' => 'on_demand',
                'is_builtin' => false,
                'description' => 'Create or update a reusable WTF workflow template from a JSON array of step definitions.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'title' => ['type' => 'string', 'description' => 'Workflow title'],
                        'steps_json' => ['type' => 'string', 'description' => 'JSON array: [{"key":"...","label":"...","handler_key":"wrish_run|swarmish_run|splash_run|agentish_run|sqlish_run|continuity_ingest|scheduler_task|sub_workflow|manual|noop_delay","config":{...}}]'],
                        'description' => ['type' => 'string', 'description' => 'Optional workflow description'],
                        'workflow_id' => ['type' => 'integer', 'description' => 'Existing workflow ID to update (omit to create new)'],
                    ],
                    'required' => ['title', 'steps_json'],
                ],
                'config' => [
                    'class' => 'App\\Service\\WtfAgentService',
                    'method' => 'saveWorkflow',
                ],
            ],
            [
                'name' => 'wtf_list_module_templates',
                'category' => 'wtf',
                'tool_type' => 'php_service',
                'autoload' => 'on_demand',
                'is_builtin' => false,
                'description' => 'List available pluggable module templates/sessions (Splash, Swarmish, Agentish, Sqlish, Wrish, Scheduler, Superfish) for building or inspecting WTF workflows.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'module' => ['type' => 'string', 'description' => 'all | splash | swarmish | agentish | sqlish | wrish | scheduler | superfish'],
                    ],
                ],
                'config' => [
                    'class' => 'App\\Service\\WtfAgentService',
                    'method' => 'listModuleTemplates',
                ],
            ],
            [
                'name' => 'wtf_list_runs',
                'category' => 'wtf',
                'tool_type' => 'php_service',
                'autoload' => 'on_demand',
                'is_builtin' => false,
                'description' => 'List recent WTF workflow runs with status and active step info.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'limit' => ['type' => 'integer', 'description' => 'Max runs (default 15)'],
                        'status' => ['type' => 'string', 'description' => 'Optional filter: pending|running|paused|done|failed|cancelled'],
                    ],
                ],
                'config' => [
                    'class' => 'App\\Service\\WtfAgentService',
                    'method' => 'listRuns',
                ],
            ],
            [
                'name' => 'wtf_start_run',
                'category' => 'wtf',
                'tool_type' => 'php_service',
                'autoload' => 'always',
                'is_builtin' => false,
                'description' => 'Start a WTF workflow run immediately. Pass the user\'s full verbatim story/instructions in "prompt" (automatically populates context.prompt & context.user_prompt without double-escaping) or pass structured keys in initial_context_json.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'workflow_id' => ['type' => 'integer', 'description' => 'wtf_workflows.id'],
                        'title' => ['type' => 'string', 'description' => 'Optional run title'],
                        'prompt' => ['type' => 'string', 'description' => 'Full verbatim story/prompt text to inject into the run (never summarize or truncate)'],
                        'initial_context_json' => ['type' => 'string', 'description' => 'Optional JSON object of additional initial context variables'],
                        'context_files_json' => ['type' => 'string', 'description' => 'Optional JSON object mapping context_key => relative_file_path to load files directly into context'],
                        'auto_advance' => ['type' => 'boolean', 'description' => 'If true (default), scheduler heartbeat advances steps automatically', 'default' => true],
                    ],
                    'required' => ['workflow_id'],
                ],
                'config' => [
                    'class' => 'App\\Service\\WtfAgentService',
                    'method' => 'startRun',
                ],
            ],
            [
                'name' => 'wtf_get_run_plan',
                'category' => 'wtf',
                'tool_type' => 'php_service',
                'autoload' => 'on_demand',
                'is_builtin' => false,
                'description' => 'Get the full ordered plan for a WTF run (workflow title/description, every step handler/config/status/error/summary, and context keys) in one call.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'run_id' => ['type' => 'integer', 'description' => 'wtf_runs.id'],
                    ],
                    'required' => ['run_id'],
                ],
                'config' => [
                    'class' => 'App\\Service\\WtfAgentService',
                    'method' => 'getRunPlan',
                ],
            ],
            [
                'name' => 'wtf_get_run_status',
                'category' => 'wtf',
                'tool_type' => 'php_service',
                'autoload' => 'always',
                'is_builtin' => false,
                'description' => 'Get compact status, step progress, recent events, and context key sizes for a WTF run. Optionally waits up to 45s for progress before returning.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'run_id' => ['type' => 'integer', 'description' => 'wtf_runs.id'],
                        'wait_seconds' => ['type' => 'integer', 'description' => 'Optional 0-45s poll wait until step/status changes'],
                        'include_context_keys' => ['type' => 'boolean', 'description' => 'Include context key sizes/previews (default true)'],
                    ],
                    'required' => ['run_id'],
                ],
                'config' => [
                    'class' => 'App\\Service\\WtfAgentService',
                    'method' => 'getRunStatus',
                ],
            ],
            [
                'name' => 'wtf_read_run_context',
                'category' => 'wtf',
                'tool_type' => 'php_service',
                'autoload' => 'on_demand',
                'is_builtin' => false,
                'description' => 'Read a specific context key from a WTF run (sliced safely via offset/limit, or exported directly to a file via save_to_file).',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'run_id' => ['type' => 'integer', 'description' => 'wtf_runs.id'],
                        'context_key' => ['type' => 'string', 'description' => 'Key inside wtf_runs.context_json (omit to list keys)'],
                        'offset' => ['type' => 'integer', 'description' => 'Character offset (default 0)'],
                        'limit' => ['type' => 'integer', 'description' => 'Max chars to return (default 12000, max 20000)'],
                        'save_to_file' => ['type' => 'string', 'description' => 'Optional relative file path (e.g. temp/wtf_out.txt) to write the full value to disk instead of returning text'],
                    ],
                    'required' => ['run_id'],
                ],
                'config' => [
                    'class' => 'App\\Service\\WtfAgentService',
                    'method' => 'readRunContext',
                ],
            ],
            [
                'name' => 'wtf_control_run',
                'category' => 'wtf',
                'tool_type' => 'php_service',
                'autoload' => 'on_demand',
                'is_builtin' => false,
                'description' => 'Control a WTF run: advance (manual runs), pause, resume, cancel, retry_step, skip_step, complete_step (human gate), or add_note.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'run_id' => ['type' => 'integer', 'description' => 'wtf_runs.id'],
                        'action' => ['type' => 'string', 'description' => 'advance | pause | resume | cancel | retry_step | skip_step | complete_step | add_note'],
                        'step_id' => ['type' => 'integer', 'description' => 'Optional wtf_run_steps.id (defaults to active/failed step)'],
                        'note_or_reason' => ['type' => 'string', 'description' => 'Optional note/reason for complete_step, skip_step, or add_note'],
                    ],
                    'required' => ['run_id', 'action'],
                ],
                'config' => [
                    'class' => 'App\\Service\\WtfAgentService',
                    'method' => 'controlRun',
                ],
            ],
        ];
    }
}
