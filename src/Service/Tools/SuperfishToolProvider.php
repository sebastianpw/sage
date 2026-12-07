<?php
// src/Service/Tools/SuperfishToolProvider.php
namespace App\Service\Tools;

class SuperfishToolProvider implements ToolProviderInterface
{
    public function getDefinitions(): array
    {
        return [
            [
                'name' => 'superfish_inspect_incident',
                'category' => 'superfish',
                'tool_type' => 'php_service',
                'autoload' => 'on_demand',
                'is_builtin' => false,
                'description' => 'Load the full Superfish incident dossier, target run/steps/roles, error details, and recent logs.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'incident_id' => ['type' => 'integer', 'description' => 'Superfish incident ID'],
                    ],
                    'required' => ['incident_id'],
                ],
                'config' => [
                    'class' => 'App\\Service\\SuperfishEngine',
                    'method' => 'inspectIncidentDossier',
                ],
            ],
            [
                'name' => 'superfish_commit_splash_role',
                'category' => 'superfish',
                'tool_type' => 'php_service',
                'autoload' => 'on_demand',
                'is_builtin' => false,
                'description' => 'Commit repaired/completed output into a Splash role (splash_run_roles) and resume/complete the Splash run.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'run_id' => ['type' => 'integer', 'description' => 'splash_runs.id'],
                        'sort_order' => ['type' => 'integer', 'description' => '0-based role index (splash_run_roles.sort_order)'],
                        'output_text' => ['type' => 'string', 'description' => 'Complete repaired output text for this role'],
                    ],
                    'required' => ['run_id', 'sort_order', 'output_text'],
                ],
                'config' => [
                    'class' => 'App\\Service\\SuperfishEngine',
                    'method' => 'commitSplashRole',
                ],
            ],
            [
                'name' => 'superfish_commit_wrish_step',
                'category' => 'superfish',
                'tool_type' => 'php_service',
                'autoload' => 'on_demand',
                'is_builtin' => false,
                'description' => 'Commit repaired/completed output into a Wrish plan step and conversation, advancing the Wrish run.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'session_id' => ['type' => 'string', 'description' => 'Wrish session UUID'],
                        'step_order' => ['type' => 'integer', 'description' => '1-based wrish_plan_steps.step_order'],
                        'output_text' => ['type' => 'string', 'description' => 'Complete repaired output text for this Wrish step'],
                    ],
                    'required' => ['session_id', 'step_order', 'output_text'],
                ],
                'config' => [
                    'class' => 'App\\Service\\SuperfishEngine',
                    'method' => 'commitWrishStep',
                ],
            ],
            [
                'name' => 'superfish_commit_swarmish_item',
                'category' => 'superfish',
                'tool_type' => 'php_service',
                'autoload' => 'on_demand',
                'is_builtin' => false,
                'description' => 'Commit repaired output directly onto a Swarmish run item (marking it done so Swarmish can merge).',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'item_id' => ['type' => 'integer', 'description' => 'swarmish_run_items.id'],
                        'output_text' => ['type' => 'string', 'description' => 'Complete repaired output text for this item'],
                    ],
                    'required' => ['item_id', 'output_text'],
                ],
                'config' => [
                    'class' => 'App\\Service\\SuperfishEngine',
                    'method' => 'commitSwarmishItem',
                ],
            ],
            [
                'name' => 'superfish_commit_wtf_step',
                'category' => 'superfish',
                'tool_type' => 'php_service',
                'autoload' => 'on_demand',
                'is_builtin' => false,
                'description' => 'Mark a failed WTF step done with repaired summary and optional JSON context_patch, promoting the next step.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'run_id' => ['type' => 'integer', 'description' => 'wtf_runs.id'],
                        'step_id' => ['type' => 'integer', 'description' => 'wtf_run_steps.id'],
                        'summary' => ['type' => 'string', 'description' => 'Human-readable completion summary'],
                        'context_patch_json' => ['type' => 'string', 'description' => 'Optional JSON object string to merge into wtf_runs.context_json'],
                    ],
                    'required' => ['run_id', 'step_id', 'summary'],
                ],
                'config' => [
                    'class' => 'App\\Service\\SuperfishEngine',
                    'method' => 'commitWtfStep',
                ],
            ],
            [
                'name' => 'superfish_escalate_to_human',
                'category' => 'superfish',
                'tool_type' => 'php_service',
                'autoload' => 'on_demand',
                'is_builtin' => false,
                'description' => 'Escalate an unrecoverable incident to the end user with a plain-English explanation and suggested action.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'incident_id' => ['type' => 'integer', 'description' => 'Superfish incident ID'],
                        'plain_english_reason' => ['type' => 'string', 'description' => 'Clear, non-technical explanation for the user'],
                    ],
                    'required' => ['incident_id', 'plain_english_reason'],
                ],
                'config' => [
                    'class' => 'App\\Service\\SuperfishEngine',
                    'method' => 'escalateToHuman',
                ],
            ],
        ];
    }
}
