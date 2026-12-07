<?php
// src/Service/Tools/NarseqToolProvider.php
namespace App\Service\Tools;

class NarseqToolProvider implements ToolProviderInterface
{
    public function getDefinitions(): array
    {
        return [
            [
                'name' => 'narseq_list_sequences',
                'category' => 'narseq',
                'autoload' => 'on_demand',
                'tool_type' => 'php_service',
                'description' => 'List, search, and paginate narrative sequences (with item counts and optional sequence categories).',
                'is_enabled' => true,
                'config' => [
                    'class' => 'App\\Service\\NarseqEngine',
                    'method' => 'listSequences',
                    'pass_mode' => 'named_params',
                ],
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'search' => ['type' => 'string', 'description' => 'Optional search keyword or numeric sequence ID'],
                        'category_id' => ['type' => 'integer', 'description' => 'Optional narrative_sequence_categories ID filter'],
                        'page' => ['type' => 'integer', 'default' => 1],
                        'per_page' => ['type' => 'integer', 'default' => 30],
                        'include_categories' => ['type' => 'boolean', 'description' => 'Include available sequence categories in response', 'default' => false],
                    ],
                ],
            ],
            [
                'name' => 'narseq_get_sequence',
                'category' => 'narseq',
                'autoload' => 'on_demand',
                'tool_type' => 'php_service',
                'description' => 'Inspect a narrative sequence: metadata and ordered timeline items (0-based index, sketch_id, frame_id, sketch_name, plus optional sketch descriptions and available frame IDs).',
                'is_enabled' => true,
                'config' => [
                    'class' => 'App\\Service\\NarseqEngine',
                    'method' => 'getSequenceDetails',
                    'pass_mode' => 'named_params',
                ],
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'sequence_id' => ['type' => 'integer', 'description' => 'Target narrative_sequences.id'],
                        'include_descriptions' => ['type' => 'boolean', 'description' => 'Include full sketch prompt descriptions (default false)', 'default' => false],
                        'include_available_frames' => ['type' => 'boolean', 'description' => 'Include all candidate frame_ids for each sketch (default false)', 'default' => false],
                        'offset' => ['type' => 'integer', 'description' => '0-based item offset for pagination', 'default' => 0],
                        'limit' => ['type' => 'integer', 'description' => 'Max items to return (default 100, max 200)', 'default' => 100],
                    ],
                    'required' => ['sequence_id'],
                ],
            ],
            [
                'name' => 'narseq_manage_sequence',
                'category' => 'narseq',
                'autoload' => 'on_demand',
                'tool_type' => 'php_service',
                'description' => 'Create, edit/rename, copy, split, or delete a narrative sequence. On "create", you can pass an initial "items" array of sketch IDs or {sketch_id, frame_id} objects.',
                'is_enabled' => true,
                'config' => [
                    'class' => 'App\\Service\\NarseqEngine',
                    'method' => 'manageSequence',
                    'pass_mode' => 'named_params',
                ],
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'operation' => ['type' => 'string', 'enum' => ['create', 'edit', 'copy', 'split', 'delete']],
                        'sequence_id' => ['type' => 'integer', 'description' => 'Target sequence ID (required for edit, copy, split, delete)'],
                        'name' => ['type' => 'string', 'description' => 'Sequence name (required for create, edit)'],
                        'description' => ['type' => 'string', 'description' => 'Optional sequence description'],
                        'category_id' => ['type' => 'integer', 'description' => 'Optional category ID (0 to clear)'],
                        'split_index' => ['type' => 'integer', 'description' => '1-based item count to keep in Part 1 when splitting (items from split_index onward move to Part 2)'],
                        'new_name' => ['type' => 'string', 'description' => 'Name for the newly created sequence on copy or split'],
                        'items' => [
                            'type' => 'array',
                            'description' => 'Optional initial items on create: array of {sketch_id, frame_id} objects or sketch_id integers',
                            'items' => [
                                'type' => 'object',
                                'properties' => [
                                    'sketch_id' => ['type' => 'integer'],
                                    'frame_id' => ['type' => 'integer'],
                                ],
                                'required' => ['sketch_id'],
                            ],
                        ],
                    ],
                    'required' => ['operation'],
                ],
            ],
            [
                'name' => 'narseq_edit_items',
                'category' => 'narseq',
                'autoload' => 'on_demand',
                'tool_type' => 'php_service',
                'description' => 'Modify timeline items inside a narrative sequence: "insert" (single sketch_id/frame_id or batch "items" array), "insert_map_run" (bulk-append all frames from a map_run_id), "update_frame" (pin frame_id at item_index or batch "frame_updates"), "reorder" (new array of old 0-based indices), "remove" (single item_index or "indices" array), or "copy_or_move" (to target_sequence_id).',
                'is_enabled' => true,
                'config' => [
                    'class' => 'App\\Service\\NarseqEngine',
                    'method' => 'editSequenceItems',
                    'pass_mode' => 'named_params',
                ],
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'sequence_id' => ['type' => 'integer', 'description' => 'Source/target narrative_sequences.id'],
                        'operation' => ['type' => 'string', 'enum' => ['insert', 'insert_map_run', 'update_frame', 'reorder', 'remove', 'copy_or_move']],
                        'sketch_id' => ['type' => 'integer', 'description' => 'Sketch ID for single insert'],
                        'frame_id' => ['type' => 'integer', 'description' => 'Pinned frame ID for insert or update_frame'],
                        'insert_index' => ['type' => 'integer', 'description' => '0-based insert position (-1 appends to end)', 'default' => -1],
                        'items' => [
                            'type' => 'array',
                            'description' => 'Batch items array for insert: [{sketch_id, frame_id}, ...]',
                            'items' => [
                                'type' => 'object',
                                'properties' => [
                                    'sketch_id' => ['type' => 'integer'],
                                    'frame_id' => ['type' => 'integer'],
                                ],
                                'required' => ['sketch_id'],
                            ],
                        ],
                        'map_run_id' => ['type' => 'integer', 'description' => 'Map Run ID for insert_map_run'],
                        'item_index' => ['type' => 'integer', 'description' => '0-based item index for single update_frame or remove'],
                        'frame_updates' => [
                            'type' => 'array',
                            'description' => 'Batch frame pin updates for update_frame: [{index, frame_id}, ...]',
                            'items' => [
                                'type' => 'object',
                                'properties' => [
                                    'index' => ['type' => 'integer'],
                                    'frame_id' => ['type' => 'integer'],
                                ],
                                'required' => ['index', 'frame_id'],
                            ],
                        ],
                        'order' => [
                            'type' => 'array',
                            'description' => 'Array of all existing 0-based item indices in their desired new order (e.g. [2, 0, 1])',
                            'items' => ['type' => 'integer'],
                        ],
                        'indices' => [
                            'type' => 'array',
                            'description' => 'Array of 0-based item indices for batch remove or copy_or_move',
                            'items' => ['type' => 'integer'],
                        ],
                        'target_sequence_id' => ['type' => 'integer', 'description' => 'Destination sequence ID for copy_or_move'],
                        'offset' => ['type' => 'integer', 'description' => '0-based insertion offset in target sequence for copy_or_move', 'default' => 0],
                        'is_move' => ['type' => 'boolean', 'description' => 'Set true to move instead of copy during copy_or_move', 'default' => false],
                    ],
                    'required' => ['sequence_id', 'operation'],
                ],
            ],
        ];
    }
}
