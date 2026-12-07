<?php
// src/Service/Tools/RecipeToolProvider.php
namespace App\Service\Tools;

class RecipeToolProvider implements ToolProviderInterface
{
    public function getDefinitions(): array
    {
        return [
            [
                'name' => 'search_recipes',
                'category' => 'core',
                'autoload' => 'always',
                'tool_type' => 'php_service',
                'is_builtin' => true,
                'description' => 'Search available workflow recipes/playbooks by keyword or category before calling load_recipe.',
                'is_enabled' => true,
                'config' => [
                    'class' => 'App\\Service\\RecipeEngine',
                    'method' => 'searchRecipes',
                    'pass_mode' => 'named_params',
                ],
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'query' => ['type' => 'string', 'description' => 'Optional keyword to match recipe slug, title, or description'],
                        'category' => ['type' => 'string', 'description' => 'Optional category filter (e.g. production, kg, queue)'],
                    ],
                ],
            ],
            [
                'name' => 'load_recipe',
                'category' => 'core',
                'autoload' => 'always',
                'tool_type' => 'php_service',
                'is_builtin' => true,
                'description' => 'Load an authoritative workflow recipe by exact slug. Automatically activates all required module tools for that workflow and returns the exact step-by-step playbook.',
                'is_enabled' => true,
                'config' => [
                    'class' => 'App\\Service\\RecipeEngine',
                    'method' => 'loadRecipe',
                    'pass_mode' => 'named_params',
                ],
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'slug' => ['type' => 'string', 'description' => 'Exact recipe slug (e.g. "comic_book_production", "kg_project_curation", "frame_batch_pipeline")'],
                    ],
                    'required' => ['slug'],
                ],
            ],
            [
                'name' => 'recipe_get_generator_passes',
                'category' => 'recipes',
                'autoload' => 'on_demand',
                'tool_type' => 'php_service',
                'description' => 'Read full generator_config pass definitions (title, model, system_role, and complete instructions array without SQL index truncation). Defaults to comic pass chain IDs 149-163 if no filter is given.',
                'is_enabled' => true,
                'config' => [
                    'class' => 'App\\Service\\RecipeEngine',
                    'method' => 'getGeneratorPasses',
                    'pass_mode' => 'named_params',
                ],
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'ids' => [
                            'type' => 'array',
                            'description' => 'Optional generator_config.id list (e.g. [149,154,155,156,159,163])',
                            'items' => ['type' => 'integer'],
                        ],
                        'config_ids' => [
                            'type' => 'array',
                            'description' => 'Optional generator_config.config_id list',
                            'items' => ['type' => 'string'],
                        ],
                        'prefix' => ['type' => 'string', 'description' => 'Optional config_id prefix filter (e.g. "splash_")'],
                        'include_system_role' => ['type' => 'boolean', 'default' => true],
                    ],
                ],
            ],
        ];
    }
}
