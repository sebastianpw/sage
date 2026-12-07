<?php
// src/Service/Tools/CinemagicToolProvider.php
namespace App\Service\Tools;

class CinemagicToolProvider implements ToolProviderInterface
{
    public function getDefinitions(): array
    {
        return [
            [
                'name' => 'cinemagic_list_collections',
                'category' => 'cinemagic',
                'autoload' => 'on_demand',
                'tool_type' => 'php_service',
                'description' => 'List, search, and paginate Cinemagic collections/seasons (with episode counts; optionally filter by sequence_id or series_id).',
                'is_enabled' => true,
                'config' => [
                    'class' => 'App\\Service\\CinemagicEngine',
                    'method' => 'listCollections',
                    'pass_mode' => 'named_params',
                ],
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'search' => ['type' => 'string', 'description' => 'Optional search keyword or numeric cinemagic_id'],
                        'sequence_id' => ['type' => 'integer', 'description' => 'Optional filter: only collections containing this sequence_id'],
                        'series_id' => ['type' => 'integer', 'description' => 'Optional filter: only collections attached to this magazine series_id'],
                        'page' => ['type' => 'integer', 'default' => 1],
                        'per_page' => ['type' => 'integer', 'default' => 30],
                    ],
                ],
            ],
            [
                'name' => 'cinemagic_get_collection',
                'category' => 'cinemagic',
                'autoload' => 'on_demand',
                'tool_type' => 'php_service',
                'description' => 'Inspect a Cinemagic collection: returns its metadata, series memberships, and ordered episodes (sequence_id, chapter_label, sort_order, cover_image_url, SEO, social_links, item_count).',
                'is_enabled' => true,
                'config' => [
                    'class' => 'App\\Service\\CinemagicEngine',
                    'method' => 'getCollectionDetails',
                    'pass_mode' => 'named_params',
                ],
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'cinemagic_id' => ['type' => 'integer', 'description' => 'Target cinemagics.id'],
                    ],
                    'required' => ['cinemagic_id'],
                ],
            ],
            [
                'name' => 'cinemagic_manage_collection',
                'category' => 'cinemagic',
                'autoload' => 'on_demand',
                'tool_type' => 'php_service',
                'description' => 'Create, edit/rename, or delete a Cinemagic collection/season. On "create", optionally attach a single sequence_id or batch "episodes" array.',
                'is_enabled' => true,
                'config' => [
                    'class' => 'App\\Service\\CinemagicEngine',
                    'method' => 'manageCollection',
                    'pass_mode' => 'named_params',
                ],
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'operation' => ['type' => 'string', 'enum' => ['create', 'edit', 'delete']],
                        'cinemagic_id' => ['type' => 'integer', 'description' => 'Target cinemagic_id (required for edit, delete)'],
                        'name' => ['type' => 'string', 'description' => 'Collection name (required for create)'],
                        'description' => ['type' => 'string', 'description' => 'Optional collection description'],
                        'sequence_id' => ['type' => 'integer', 'description' => 'Optional single sequence_id to attach on create'],
                        'chapter_label' => ['type' => 'string', 'description' => 'Optional chapter label for sequence_id on create'],
                        'episodes' => [
                            'type' => 'array',
                            'description' => 'Optional episodes to attach on create: [{sequence_id, chapter_label, sort_order, cover_frame_id, ...}]',
                            'items' => [
                                'type' => 'object',
                                'properties' => [
                                    'sequence_id' => ['type' => 'integer'],
                                    'chapter_label' => ['type' => 'string'],
                                    'sort_order' => ['type' => 'integer'],
                                    'cover_frame_id' => ['type' => 'integer'],
                                    'cover_image_url' => ['type' => 'string'],
                                ],
                                'required' => ['sequence_id'],
                            ],
                        ],
                    ],
                    'required' => ['operation'],
                ],
            ],
            [
                'name' => 'cinemagic_manage_episodes',
                'category' => 'cinemagic',
                'autoload' => 'on_demand',
                'tool_type' => 'php_service',
                'description' => 'Manage episodes inside a Cinemagic collection: "assign" (attach single or batch "episodes" with chapter_label/cover_frame_id), "remove" (detach sequence_id or sequence_ids), "reorder" (ordered array of all attached sequence_ids), or "update_meta" (update chapter_label, cover_image_url/cover_frame_id, seo_keywords, seo_description, social_links).',
                'is_enabled' => true,
                'config' => [
                    'class' => 'App\\Service\\CinemagicEngine',
                    'method' => 'manageEpisodes',
                    'pass_mode' => 'named_params',
                ],
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'cinemagic_id' => ['type' => 'integer', 'description' => 'Target cinemagics.id'],
                        'operation' => ['type' => 'string', 'enum' => ['assign', 'remove', 'reorder', 'update_meta']],
                        'sequence_id' => ['type' => 'integer', 'description' => 'Target narrative_sequences.id'],
                        'sequence_ids' => [
                            'type' => 'array',
                            'description' => 'Array of sequence_ids for batch remove',
                            'items' => ['type' => 'integer'],
                        ],
                        'chapter_label' => ['type' => 'string', 'description' => 'Optional episode/chapter label (e.g. "Episode 1: Weight Before Wings")'],
                        'sort_order' => ['type' => 'integer', 'description' => 'Optional explicit sort_order (auto-appends if omitted on assign)'],
                        'cover_frame_id' => ['type' => 'integer', 'description' => 'Optional frame_id to resolve and set as cover_image_url'],
                        'cover_image_url' => ['type' => 'string', 'description' => 'Explicit cover image path/URL'],
                        'seo_keywords' => ['type' => 'string', 'description' => 'Comma-separated SEO keywords'],
                        'seo_description' => ['type' => 'string', 'description' => 'SEO meta description'],
                        'social_links' => [
                            'type' => 'array',
                            'description' => 'Array of {type, url} objects (e.g. [{"type":"instagram","url":"https://..."}])',
                            'items' => [
                                'type' => 'object',
                                'properties' => [
                                    'type' => ['type' => 'string', 'enum' => ['instagram', 'youtube', 'facebook', 'twitter', 'newsletter']],
                                    'url' => ['type' => 'string'],
                                ],
                                'required' => ['type', 'url'],
                            ],
                        ],
                        'episodes' => [
                            'type' => 'array',
                            'description' => 'Batch array for assign or update_meta: [{sequence_id, chapter_label, sort_order, cover_frame_id, cover_image_url, seo_keywords, seo_description, social_links}]',
                            'items' => [
                                'type' => 'object',
                                'properties' => [
                                    'sequence_id' => ['type' => 'integer'],
                                    'chapter_label' => ['type' => 'string'],
                                    'sort_order' => ['type' => 'integer'],
                                    'cover_frame_id' => ['type' => 'integer'],
                                    'cover_image_url' => ['type' => 'string'],
                                    'seo_keywords' => ['type' => 'string'],
                                    'seo_description' => ['type' => 'string'],
                                    'social_links' => ['type' => 'array'],
                                ],
                                'required' => ['sequence_id'],
                            ],
                        ],
                        'order' => [
                            'type' => 'array',
                            'description' => 'All attached sequence_ids in desired new order for operation="reorder"',
                            'items' => ['type' => 'integer'],
                        ],
                    ],
                    'required' => ['cinemagic_id', 'operation'],
                ],
            ],
        ];
    }
}
