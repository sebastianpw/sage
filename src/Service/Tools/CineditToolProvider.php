<?php
// src/Service/Tools/CineditToolProvider.php
namespace App\Service\Tools;

class CineditToolProvider implements ToolProviderInterface
{
    public function getDefinitions(): array
    {
        return [
            [
                'name' => 'cinedit_get_overlays',
                'category' => 'cinedit',
                'autoload' => 'on_demand',
                'tool_type' => 'php_service',
                'description' => 'Inspect narrative overlay text blocks (sketch_overlay_texts), sequence title/synopsis overlays (sequence_overlay_texts), fuki speech bubbles (fuki_texts), and system_languages for a sequence_id or sketch_ids.',
                'is_enabled' => true,
                'config' => [
                    'class' => 'App\\Service\\CineditEngine',
                    'method' => 'getSequenceOverlays',
                    'pass_mode' => 'named_params',
                ],
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'sequence_id' => ['type' => 'integer', 'description' => 'Narrative sequence ID to inspect (provide this OR sketch_ids)'],
                        'sketch_ids' => [
                            'type' => 'array',
                            'description' => 'Explicit list of sketch IDs to inspect (alternative to sequence_id)',
                            'items' => ['type' => 'integer'],
                        ],
                        'lang' => ['type' => 'string', 'description' => '2-letter target language code alongside en (default "en")', 'default' => 'en'],
                        'include_fuki' => ['type' => 'boolean', 'description' => 'Include fuki speech bubbles per sketch (default true)', 'default' => true],
                        'include_languages' => ['type' => 'boolean', 'description' => 'Include available system_languages list (default false)', 'default' => false],
                        'offset' => ['type' => 'integer', 'description' => '0-based sketch pagination offset', 'default' => 0],
                        'limit' => ['type' => 'integer', 'description' => 'Max sketches to return (default 50, max 150)', 'default' => 50],
                    ],
                ],
            ],
            [
                'name' => 'cinedit_save_sketch_overlays',
                'category' => 'cinedit',
                'autoload' => 'on_demand',
                'tool_type' => 'php_service',
                'description' => 'Write, translate, replace, append, reorder, or delete narrative caption blocks in sketch_overlay_texts for one sketch or a batch of sketches ("entries"). Supports Markdown (**bold**, *italic*, - bullets).',
                'is_enabled' => true,
                'config' => [
                    'class' => 'App\\Service\\CineditEngine',
                    'method' => 'saveSketchOverlays',
                    'pass_mode' => 'named_params',
                ],
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'mode' => [
                            'type' => 'string',
                            'enum' => ['upsert', 'replace', 'append', 'delete_block', 'reorder'],
                            'description' => '"upsert" updates/inserts specific display_order blocks; "replace" overwrites all blocks for that language on each sketch; "append" adds blocks at end; "delete_block" removes a block; "reorder" reorders English overlay_ids.',
                            'default' => 'upsert',
                        ],
                        'lang' => ['type' => 'string', 'description' => '2-letter language code (default "en")', 'default' => 'en'],
                        'sketch_id' => ['type' => 'integer', 'description' => 'Single target sketch ID (when not using batch "entries")'],
                        'texts' => [
                            'type' => 'array',
                            'description' => 'Array of text strings for single sketch_id (mapped to display_order 0, 1, 2...)',
                            'items' => ['type' => 'string'],
                        ],
                        'blocks' => [
                            'type' => 'array',
                            'description' => 'Explicit blocks [{display_order, text}] for single sketch_id',
                            'items' => [
                                'type' => 'object',
                                'properties' => [
                                    'display_order' => ['type' => 'integer'],
                                    'text' => ['type' => 'string'],
                                ],
                                'required' => ['display_order', 'text'],
                            ],
                        ],
                        'entries' => [
                            'type' => 'array',
                            'description' => 'Batch array for updating many sketches in one turn: [{sketch_id, texts:[...]} or {sketch_id, blocks:[{display_order, text}]}]',
                            'items' => [
                                'type' => 'object',
                                'properties' => [
                                    'sketch_id' => ['type' => 'integer'],
                                    'texts' => ['type' => 'array', 'items' => ['type' => 'string']],
                                    'blocks' => [
                                        'type' => 'array',
                                        'items' => [
                                            'type' => 'object',
                                            'properties' => [
                                                'display_order' => ['type' => 'integer'],
                                                'text' => ['type' => 'string'],
                                            ],
                                            'required' => ['display_order', 'text'],
                                        ],
                                    ],
                                ],
                                'required' => ['sketch_id'],
                            ],
                        ],
                        'overlay_id' => ['type' => 'integer', 'description' => 'Target overlay ID for delete_block'],
                        'display_order' => ['type' => 'integer', 'description' => '0-based display_order for delete_block'],
                        'order' => [
                            'type' => 'array',
                            'description' => 'Ordered array of existing English overlay_ids for mode="reorder"',
                            'items' => ['type' => 'integer'],
                        ],
                        'overwrite' => ['type' => 'boolean', 'description' => 'When mode="replace", set false to skip sketches that already have overlays in this language (default true)', 'default' => true],
                    ],
                ],
            ],
            [
                'name' => 'cinedit_save_sequence_overlay',
                'category' => 'cinedit',
                'autoload' => 'on_demand',
                'tool_type' => 'php_service',
                'description' => 'Create or update the localized sequence title (name_overlay) and synopsis (description_overlay) in sequence_overlay_texts.',
                'is_enabled' => true,
                'config' => [
                    'class' => 'App\\Service\\CineditEngine',
                    'method' => 'saveSequenceOverlay',
                    'pass_mode' => 'named_params',
                ],
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'sequence_id' => ['type' => 'integer', 'description' => 'Target narrative_sequences.id'],
                        'lang' => ['type' => 'string', 'description' => '2-letter language code (e.g. "en", "de", "pt")', 'default' => 'en'],
                        'name_overlay' => ['type' => 'string', 'description' => 'Localized episode/sequence title'],
                        'description_overlay' => ['type' => 'string', 'description' => 'Localized episode/sequence description'],
                    ],
                    'required' => ['sequence_id', 'lang'],
                ],
            ],
            [
                'name' => 'cinedit_manage_fuki',
                'category' => 'cinedit',
                'autoload' => 'on_demand',
                'tool_type' => 'php_service',
                'description' => 'List, create/update (single or batch "bubbles"), or delete positioned comic speech bubbles (fuki_texts) in a sequence. Non-English upserts inherit layout/font from the matching "en" element_uid automatically if omitted.',
                'is_enabled' => true,
                'config' => [
                    'class' => 'App\\Service\\CineditEngine',
                    'method' => 'manageFuki',
                    'pass_mode' => 'named_params',
                ],
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'operation' => ['type' => 'string', 'enum' => ['list', 'upsert', 'delete']],
                        'sequence_id' => ['type' => 'integer', 'description' => 'Target narrative_sequences.id'],
                        'sketch_id' => ['type' => 'integer', 'description' => 'Target sketch_id (required for single upsert/delete, optional filter for list)'],
                        'lang' => ['type' => 'string', 'description' => '2-letter language code (default "en")', 'default' => 'en'],
                        'element_uid' => ['type' => 'string', 'description' => 'Bubble UID linking translations across languages (auto-generated on new en bubble if omitted)'],
                        'text_content' => ['type' => 'string', 'description' => 'Speech bubble text'],
                        'x' => ['type' => 'number', 'description' => 'X coordinate on native image pixels'],
                        'y' => ['type' => 'number', 'description' => 'Y coordinate on native image pixels'],
                        'width' => ['type' => 'number', 'description' => 'Text box width in pixels (default 200)'],
                        'rotation' => ['type' => 'number', 'description' => 'Rotation degrees (default 0)'],
                        'font_family' => ['type' => 'string', 'description' => 'Bangers, Permanent Marker, Oswald, Space Mono, Cinzel, or Lora'],
                        'font_size' => ['type' => 'number', 'description' => 'Font size in px (default 24)'],
                        'fill_color' => ['type' => 'string', 'description' => 'Hex text color (default "#111111")'],
                        'text_align' => ['type' => 'string', 'enum' => ['left', 'center', 'right']],
                        'is_bold' => ['type' => 'integer', 'enum' => [0, 1]],
                        'is_italic' => ['type' => 'integer', 'enum' => [0, 1]],
                        'is_underline' => ['type' => 'integer', 'enum' => [0, 1]],
                        'id' => ['type' => 'integer', 'description' => 'Row id for delete'],
                        'bubbles' => [
                            'type' => 'array',
                            'description' => 'Batch array of bubble objects for upsert: [{sketch_id, element_uid, text_content, x, y, width, font_family, font_size, fill_color, ...}]',
                            'items' => [
                                'type' => 'object',
                                'properties' => [
                                    'sketch_id' => ['type' => 'integer'],
                                    'element_uid' => ['type' => 'string'],
                                    'text_content' => ['type' => 'string'],
                                    'x' => ['type' => 'number'],
                                    'y' => ['type' => 'number'],
                                    'width' => ['type' => 'number'],
                                    'rotation' => ['type' => 'number'],
                                    'font_family' => ['type' => 'string'],
                                    'font_size' => ['type' => 'number'],
                                    'fill_color' => ['type' => 'string'],
                                    'text_align' => ['type' => 'string', 'enum' => ['left', 'center', 'right']],
                                    'is_bold' => ['type' => 'integer', 'enum' => [0, 1]],
                                    'is_italic' => ['type' => 'integer', 'enum' => [0, 1]],
                                    'is_underline' => ['type' => 'integer', 'enum' => [0, 1]],
                                ],
                                'required' => ['sketch_id', 'text_content'],
                            ],
                        ],
                    ],
                    'required' => ['operation', 'sequence_id'],
                ],
            ],
            [
                'name' => 'cinedit_languages',
                'category' => 'cinedit',
                'autoload' => 'on_demand',
                'tool_type' => 'php_service',
                'description' => 'List, create/update, or delete supported 2-letter languages in system_languages.',
                'is_enabled' => true,
                'config' => [
                    'class' => 'App\\Service\\CineditEngine',
                    'method' => 'manageLanguages',
                    'pass_mode' => 'named_params',
                ],
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'operation' => ['type' => 'string', 'enum' => ['list', 'save', 'delete']],
                        'code' => ['type' => 'string', 'description' => '2-letter ISO code (e.g. "de", "pt", "ja")'],
                        'name' => ['type' => 'string', 'description' => 'Display name (e.g. "German", "Portuguese")'],
                    ],
                    'required' => ['operation'],
                ],
            ],
        ];
    }
}
