<?php
// src/Service/Tools/CruzzToolProvider.php
namespace App\Service\Tools;

class CruzzToolProvider implements ToolProviderInterface
{
    public function getDefinitions(): array
    {
        return [
            [
                'name' => 'cruzz_list_entity_types',
                'category' => 'entities',
                'autoload' => 'on_demand',
                'tool_type' => 'php_service',
                'description' => 'List all supported database entity types (e.g. sketches, characters, locations, factions, artifacts) and their schema capabilities.',
                'is_enabled' => true,
                'config' => [
                    'class' => 'App\\Service\\CruzzEngine',
                    'method' => 'getAllowedEntities',
                    'pass_mode' => 'named_params',
                ],
                'parameters' => [
                    'type' => 'object',
                    'properties' => new \stdClass(),
                ],
            ],
            [
                'name' => 'cruzz_fetch_entities',
                'category' => 'entities',
                'autoload' => 'on_demand',
                'tool_type' => 'php_service',
                'description' => 'Search, filter, and paginate entity records from any creative table (sketches, characters, locations, etc.).',
                'is_enabled' => true,
                'config' => [
                    'class' => 'App\\Service\\CruzzEngine',
                    'method' => 'fetchRows',
                    'pass_mode' => 'named_params',
                ],
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'entity' => ['type' => 'string', 'description' => 'Entity table name (e.g. sketches, characters, locations)'],
                        'search' => ['type' => 'string', 'description' => 'Optional search keyword or numeric ID'],
                        'map_run_id' => ['type' => 'integer', 'description' => 'Optional Map Run ID to filter entities with frames in that run'],
                        'page' => ['type' => 'integer', 'default' => 1],
                        'limit' => ['type' => 'integer', 'default' => 10],
                    ],
                    'required' => ['entity'],
                ],
            ],
            [
                'name' => 'cruzz_save_entity_field',
                'category' => 'entities',
                'autoload' => 'on_demand',
                'tool_type' => 'php_service',
                'description' => 'Update a specific field (e.g. name, description, mood, prompt_negative) on a single entity or across multiple entities (via explicit "ids" array or inclusive "id_range").',
                'is_enabled' => true,
                'config' => [
                    'class' => 'App\\Service\\CruzzEngine',
                    'method' => 'updateField',
                    'pass_mode' => 'named_params',
                ],
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'entity' => ['type' => 'string', 'description' => 'Entity table name (e.g. sketches, characters, locations)'],
                        'field' => ['type' => 'string', 'description' => 'Column name to update (e.g. description, mood, prompt_negative, name)'],
                        'value' => ['type' => 'string', 'description' => 'New value to assign'],
                        'id' => ['type' => 'integer', 'description' => 'Single entity row ID (use this OR "ids" OR "id_range")'],
                        'ids' => [
                            'type' => 'array',
                            'description' => 'Explicit array of entity IDs to update in bulk',
                            'items' => ['type' => 'integer'],
                        ],
                        'id_range' => [
                            'type' => 'object',
                            'description' => 'Inclusive ID range {start, end} to update in bulk',
                            'properties' => [
                                'start' => ['type' => 'integer', 'description' => 'Starting ID'],
                                'end' => ['type' => 'integer', 'description' => 'Ending ID'],
                            ],
                            'required' => ['start', 'end'],
                        ],
                    ],
                    'required' => ['entity', 'field', 'value'],
                ],
            ],
            [
                'name' => 'cruzz_manage_entity',
                'category' => 'entities',
                'autoload' => 'on_demand',
                'tool_type' => 'php_service',
                'description' => 'Perform operations on entity rows: "copy" (single or explicit ids), "delete" (STRICTLY requires an explicit id or ids array; ranges are forbidden), or "regenerate" (supports id, explicit ids, id_range, or map_run_id).',
                'is_enabled' => true,
                'config' => [
                    'class' => 'App\\Service\\CruzzEngine',
                    'method' => 'manageEntity',
                    'pass_mode' => 'named_params',
                ],
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'entity' => ['type' => 'string', 'description' => 'Entity table name (e.g. sketches, characters, locations)'],
                        'operation' => [
                            'type' => 'string',
                            'enum' => ['copy', 'delete', 'regenerate'],
                            'description' => 'Action to perform. Notice: "delete" strictly requires an explicit "id" or "ids" array (ranges are forbidden for delete).',
                        ],
                        'id' => ['type' => 'integer', 'description' => 'Single target entity ID'],
                        'ids' => [
                            'type' => 'array',
                            'description' => 'Explicit array of entity IDs for batch copy, delete, or regenerate',
                            'items' => ['type' => 'integer'],
                        ],
                        'id_range' => [
                            'type' => 'object',
                            'description' => 'Inclusive ID range {start, end} for batch regenerate (strictly forbidden for delete)',
                            'properties' => [
                                'start' => ['type' => 'integer', 'description' => 'Starting ID'],
                                'end' => ['type' => 'integer', 'description' => 'Ending ID'],
                            ],
                            'required' => ['start', 'end'],
                        ],
                        'map_run_id' => [
                            'type' => 'integer',
                            'description' => 'Optional Map Run ID to batch-regenerate all entities associated with that run (regenerate only)',
                        ],
                    ],
                    'required' => ['entity', 'operation'],
                ],
            ],
        ];
    }
}
