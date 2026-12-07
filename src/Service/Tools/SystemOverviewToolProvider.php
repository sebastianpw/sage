<?php
// src/Service/Tools/SystemOverviewToolProvider.php
namespace App\Service\Tools;

class SystemOverviewToolProvider implements ToolProviderInterface
{
    public function getDefinitions(): array
    {
        return [
            [
                'name' => 'sage_system_overview',
                'description' => 'Get a live, up-to-date overview of the studio capabilities, available Kickstarters, workflows, and pipeline stages without scanning files or running shell commands. Pass audience="creator" for friendly non-technical summaries or audience="admin" for full technical specs.',
                'tool_type' => 'php_service',
                'category' => 'core',
                'autoload' => 'always',
                'is_enabled' => true,
                'is_builtin' => true,
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'audience' => [
                            'type' => 'string',
                            'enum' => ['creator', 'admin'],
                            'description' => 'Optional: "creator" for plain-language explanations or "admin" for technical handlers/keys/tables. Defaults to active session audience level.',
                        ],
                        'focus' => [
                            'type' => 'string',
                            'enum' => ['all', 'workflows', 'kickstarters', 'handlers', 'recipes'],
                            'description' => 'Optional section filter (default: "all").',
                        ],
                    ],
                ],
                'config' => [
                    'class' => 'App\\Service\\SystemOverviewService',
                    'method' => 'getOverview',
                    'pass_mode' => 'named_params',
                ],
            ],
            [
                'name' => 'set_audience_level',
                'description' => 'Update the user explanation style between "creator" (plain, friendly, less technical) and "admin" (more technical internals, tables, configs, and diagnostics). Meant to make explanations less or more technical—never restricts any tool or capability.',
                'tool_type' => 'php_service',
                'category' => 'core',
                'autoload' => 'always',
                'is_enabled' => true,
                'is_builtin' => true,
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'level' => [
                            'type' => 'string',
                            'enum' => ['creator', 'admin'],
                            'description' => '"creator" for plain accessible explanations, "admin" for detailed technical insights.',
                        ],
                        'reason' => [
                            'type' => 'string',
                            'description' => 'Optional brief note explaining why the explanation level was switched.',
                        ],
                    ],
                    'required' => ['level'],
                ],
                'config' => [
                    'class' => 'App\\Service\\SystemOverviewService',
                    'method' => 'setAudienceLevel',
                    'pass_mode' => 'named_params',
                ],
            ],
        ];
    }
}