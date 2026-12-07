<?php
// src/Service/Tools/MediaToolProvider.php
namespace App\Service\Tools;

class MediaToolProvider implements ToolProviderInterface
{
    public function getDefinitions(): array
    {
        return [
            [
                'name' => 'serve_map_run_gallery',
                'category' => 'media',
                'autoload' => 'always',
                'tool_type' => 'php_service',
                'description' => 'Present an interactive, lazy-loading horizontal Map Run image gallery card in Chatty for a specific map_run_id (or the latest run for an entity_type), with full view_map_runs.php frame tools (GearMenu, ImageEditor, PhotoSwipe, Ingredients, Analysis, Regenerate, Note).',
                'is_enabled' => true,
                'config' => [
                    'class' => 'App\\Service\\MediaServeEngine',
                    'method' => 'serveMapRunGallery',
                    'pass_mode' => 'named_params',
                ],
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'map_run_id' => ['type' => 'integer', 'description' => 'Target map_runs.id (if omitted, uses the most recent map run)'],
                        'entity_type' => ['type' => 'string', 'description' => 'Optional entity_type filter when map_run_id is omitted (e.g. sketches, characters, locations)'],
                        'label' => ['type' => 'string', 'description' => 'Optional friendly display title on the gallery card'],
                    ],
                ],
            ],
        ];
    }
}
