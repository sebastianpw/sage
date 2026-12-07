<?php
// src/Service/Tools/ContinuityToolProvider.php
namespace App\Service\Tools;

class ContinuityToolProvider implements ToolProviderInterface
{
    public function getDefinitions(): array
    {
        return [
            [
                'name' => 'continuity_expand_text',
                'category' => 'continuity',
                'autoload' => 'on_demand',
                'tool_type' => 'http_webhook',
                'description' => 'Expand {TAG} placeholders in text using active continuity entities and optional per-request overrides.',
                'is_enabled' => true,
                'config' => [
                    'method' => 'POST',
                    'url' => 'http://127.0.0.1:8009/continuity/process',
                    'headers' => ['Content-Type' => 'application/json'],
                ],
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'payload' => ['type' => 'string', 'description' => 'Text containing {TAG} placeholders to expand'],
                        'overrides' => ['type' => 'object', 'description' => 'Optional map of TAG_NAME -> override description'],
                    ],
                    'required' => ['payload'],
                ],
            ],
            [
                'name' => 'continuity_export_sketches',
                'category' => 'continuity',
                'autoload' => 'on_demand',
                'tool_type' => 'php_service',
                'description' => 'Reverse-export sketches preserving unexpanded {TAGS} and returning all referenced used_entities definitions.',
                'is_enabled' => true,
                'config' => [
                    'class' => 'App\\Service\\ContinuityEngine',
                    'method' => 'exportSketches',
                    'pass_mode' => 'named_params',
                ],
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'sketch_ids' => [
                            'type' => 'array',
                            'description' => 'Array of sketch IDs to export',
                            'items' => ['type' => 'integer'],
                        ],
                        'ranges' => [
                            'type' => 'array',
                            'description' => 'Array of inclusive sketch ID ranges {start, end}',
                            'items' => [
                                'type' => 'object',
                                'properties' => [
                                    'start' => ['type' => 'integer'],
                                    'end' => ['type' => 'integer'],
                                ],
                                'required' => ['start', 'end'],
                            ],
                        ],
                        'map_run_ids' => [
                            'type' => 'array',
                            'description' => 'Array of map_runs IDs (entity_type=sketches) to export',
                            'items' => ['type' => 'integer'],
                        ],
                        'sequence_ids' => [
                            'type' => 'array',
                            'description' => 'Array of narrative_sequences IDs to export',
                            'items' => ['type' => 'integer'],
                        ],
                    ],
                ],
            ],
            [
                'name' => 'continuity_ingest_sketches',
                'category' => 'continuity',
                'autoload' => 'on_demand',
                'tool_type' => 'php_service',
                'description' => 'Ingest AI sketches payload (optionally including continuity_tags_new and sketches[]), expand {TAG} placeholders via PyAPI Continuity Engine, inherit sketch_frames, and insert into sketches.',
                'is_enabled' => true,
                'config' => [
                    'class' => 'App\\Service\\ContinuityEngine',
                    'method' => 'ingestPayload',
                    'pass_mode' => 'named_params',
                ],
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'data' => [
                            'type' => 'object',
                            'description' => 'AI sketches payload with optional continuity_tags_new object and sketches array of {name, description, overrides, hard_override, img2img_frame_id}',
                            'properties' => [
                                'continuity_tags_new' => [
                                    'type' => 'object',
                                    'description' => 'Optional map of TAG_NAME -> description string or {description, img2img_frame_id}',
                                ],
                                'sketches' => [
                                    'type' => 'array',
                                    'description' => 'Array of sketch objects to expand and insert',
                                    'items' => [
                                        'type' => 'object',
                                        'properties' => [
                                            'name' => ['type' => 'string'],
                                            'description' => ['type' => 'string'],
                                            'overrides' => ['type' => 'object'],
                                            'hard_override' => ['type' => 'boolean'],
                                            'img2img_frame_id' => ['type' => 'integer'],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                        'inherit_frames' => [
                            'type' => 'boolean',
                            'description' => 'Whether to inherit img2img_frame_id references from {TAGS} into sketch_frames (default true)',
                            'default' => true,
                        ],
                    ],
                    'required' => ['data'],
                ],
            ],
            [
                'name' => 'continuity_validate_and_ingest_file',
                'category' => 'continuity',
                'autoload' => 'on_demand',
                'tool_type' => 'php_service',
                'description' => 'Read a large continuity/comic JSON payload file from disk (e.g. out/PFX_EP01_payload.json), run full deterministic validation (scene count, sequential naming, {TAG} braces & DB resolution, panel counts, dialogue density, style tag placement including STYLE_BASE/STYLE_NOTE/DISTORTION), and ingest directly into sketches without needing run_shell.',
                'is_enabled' => true,
                'config' => [
                    'class' => 'App\\Service\\ContinuityEngine',
                    'method' => 'validateAndIngestFile',
                    'pass_mode' => 'named_params',
                ],
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'path' => ['type' => 'string', 'description' => 'Relative JSON file path inside project root (e.g. "out/PFX_EP01_payload.json")'],
                        'validate' => ['type' => 'boolean', 'default' => true],
                        'ingest' => ['type' => 'boolean', 'description' => 'Set false to run validation-only dry check', 'default' => true],
                        'inherit_frames' => ['type' => 'boolean', 'default' => true],
                        'prefix' => ['type' => 'string', 'description' => 'Optional 3-letter series prefix e.g. "LBC"'],
                        'episode' => ['type' => 'string', 'description' => 'Optional episode token e.g. "EP01"'],
                        'expected_scene_count' => ['type' => 'integer', 'description' => 'Expected number of scene pages (excluding cover)'],
                        'page_prefix' => ['type' => 'string', 'description' => 'Expected opening string on scene descriptions'],
                        'cover_prefix' => ['type' => 'string', 'description' => 'Expected opening string on cover description'],
                        'extra_style_tags' => [
                            'type' => 'array',
                            'description' => 'Additional allowed trailing {STYLE_*} tag names',
                            'items' => ['type' => 'string'],
                        ],
                        'overrules' => [
                            'type' => 'object',
                            'description' => 'Optional flags {page_prefix:true, cover_prefix:true, style_suffix:true, dialogue_density:true}',
                        ],
                    ],
                    'required' => ['path'],
                ],
            ],
            [
                'name' => 'continuity_save_tag',
                'category' => 'continuity',
                'autoload' => 'on_demand',
                'tool_type' => 'http_webhook',
                'description' => 'Create or update a continuity entity tag in continuity_entities.',
                'is_enabled' => true,
                'config' => [
                    'method' => 'POST',
                    'url' => 'http://127.0.0.1:8009/continuity/tags',
                    'headers' => ['Content-Type' => 'application/json'],
                ],
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'tag_name' => ['type' => 'string', 'description' => 'Uppercase tag name (e.g. DP2_HERO)'],
                        'entity_type' => [
                            'type' => 'string',
                            'enum' => ['character', 'location', 'style', 'artifact', 'vehicle'],
                            'description' => 'Continuity entity category',
                        ],
                        'description' => ['type' => 'string', 'description' => 'Canonical visual or entity description'],
                        'active' => ['type' => 'boolean', 'description' => 'Whether the continuity entity is active (default true)'],
                    ],
                    'required' => ['tag_name', 'entity_type', 'description'],
                ],
            ],
            [
                'name' => 'continuity_search_tags',
                'category' => 'continuity',
                'autoload' => 'on_demand',
                'tool_type' => 'sql_query',
                'description' => 'Search active continuity entity tags by tag name, canonical name, or description (returns max 25 matches).',
                'is_enabled' => true,
                'config' => [
                    'sql' => "SELECT id, tag_name, canonical_name, entity_type, description, img2img_frame_id FROM continuity_entities WHERE active = 1 AND (tag_name LIKE CONCAT('%', :query, '%') OR canonical_name LIKE CONCAT('%', :query, '%') OR description LIKE CONCAT('%', :query, '%')) ORDER BY id DESC LIMIT 25",
                    'allow_write' => false,
                ],
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'query' => ['type' => 'string', 'description' => 'Search keyword or prefix (e.g. DP2, CB1, or character/location name)'],
                    ],
                    'required' => ['query'],
                ],
            ],
            [
                'name' => 'sketch_rewrite_prompt',
                'category' => 'continuity',
                'autoload' => 'on_demand',
                'tool_type' => 'php_service',
                'description' => 'Audit and rewrite a failed or ambiguous image-generation prompt on a `sketches` row using the Prompt Rewrite Instruction Document v2.1 (preserving age, identity, verbatim text, and original description_raw), optionally re-queueing failed map_run_queue items for that sketch.',
                'is_enabled' => true,
                'config' => [
                    'class' => 'App\\Service\\SketchPromptRewriter',
                    'method' => 'rewriteSketchPrompt',
                    'pass_mode' => 'named_params',
                ],
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'sketch_id' => ['type' => 'integer', 'description' => 'Target sketches.id whose prompt failed or needs wording clarification'],
                        'error_reason' => ['type' => 'string', 'description' => 'Optional worker error message or refusal reason'],
                        'model_override' => ['type' => 'string', 'description' => 'Optional AI model override for rewriting'],
                        'save_to_db' => ['type' => 'boolean', 'description' => 'Whether to update sketches.description (default true, preserves description_raw)', 'default' => true],
                        'requeue_map_run_id' => ['type' => 'integer', 'description' => 'Optional map_run_id to reset failed queue rows for this sketch back to pending'],
                    ],
                    'required' => ['sketch_id'],
                ],
            ],
        ];
    }
}
