<?php
// src/Service/Tools/StudioToolProvider.php
namespace App\Service\Tools;

class StudioToolProvider implements ToolProviderInterface
{
    public function getDefinitions(): array
    {
        return [
            [
                'name' => 'studio_generate_style_previews',
                'category' => 'studio',
                'autoload' => 'on_demand',
                'tool_type' => 'php_service',
                'description' => 'Generate 1 to 4 visual style reference preview images in the real frames/map_runs system and return an interactive gallery card for the user. Use this whenever the user picks a style direction or asks to see sample artwork.',
                'is_enabled' => true,
                'config' => [
                    'class' => 'App\\Service\\StudioHelperService',
                    'method' => 'generateStylePreviews',
                    'pass_mode' => 'named_params',
                ],
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'prompts' => [
                            'type' => 'array',
                            'description' => 'Array of 2-3 self-contained comic/anime illustration prompts (14+ safe) demonstrating the style across varied shots (character close-up, wide environment, action beat).',
                            'items' => ['type' => 'string'],
                        ],
                        'title' => [
                            'type' => 'string',
                            'description' => 'Short descriptive label for this preview batch (e.g. "90s OVA Cel-Shaded Nocturne").',
                        ],
                        'negative_prompt' => [
                            'type' => 'string',
                            'description' => 'Optional negative prompt directives.',
                        ],
                        'image_model' => [
                            'type' => 'string',
                            'description' => 'Optional image model override (leave omitted to use studio default).',
                        ],
                        'width' => [
                            'type' => 'integer',
                            'description' => 'Optional image width override.',
                        ],
                        'height' => [
                            'type' => 'integer',
                            'description' => 'Optional image height override.',
                        ],
                        'label' => [
                            'type' => 'string',
                            'description' => 'Optional gallery card header label.',
                        ],
                    ],
                    'required' => ['prompts'],
                ],
            ],
            [
                'name' => 'studio_propose_order_text',
                'category' => 'studio',
                'autoload' => 'on_demand',
                'tool_type' => 'php_service',
                'description' => 'Present one finalized draft card (via "value") OR multiple contrasting idea/style cards (via "proposals" array), each with its own Listen (🔊) and one-tap "Use in Order Form" button.',
                'is_enabled' => true,
                'config' => [
                    'class' => 'App\\Service\\StudioHelperService',
                    'method' => 'proposeOrderText',
                    'pass_mode' => 'named_params',
                ],
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'target_field' => [
                            'type' => 'string',
                            'enum' => ['style_vibe', 'story_idea'],
                            'description' => 'Target Kickstarter order form field key ("style_vibe" or "story_idea").',
                        ],
                        'title' => [
                            'type' => 'string',
                            'description' => 'Short friendly card title for single draft mode.',
                        ],
                        'value' => [
                            'type' => 'string',
                            'description' => 'Single ready-to-inject draft text (no conversational filler). Omit if passing "proposals".',
                        ],
                        'notes' => [
                            'type' => 'string',
                            'description' => 'Optional one-line tip or Inspiration Atlas note for single draft mode.',
                        ],
                        'proposals' => [
                            'type' => 'array',
                            'description' => 'Array of 2-4 distinct proposals so each option gets its own individual Listen (🔊) and Use in Order Form button.',
                            'items' => [
                                'type' => 'object',
                                'properties' => [
                                    'title' => ['type' => 'string', 'description' => 'Memorable working title'],
                                    'genre' => ['type' => 'string', 'description' => 'Distinct genre / visual tag'],
                                    'value' => ['type' => 'string', 'description' => 'Complete clean Show DNA / style text ready for the order form'],
                                    'notes' => ['type' => 'string', 'description' => 'Brief Inspiration Atlas mechanisms or style notes'],
                                ],
                                'required' => ['title', 'value'],
                            ],
                        ],
                    ],
                    'required' => ['target_field'],
                ],
            ],
        ];
    }
}