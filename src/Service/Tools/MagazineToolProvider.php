<?php
// src/Service/Tools/MagazineToolProvider.php
namespace App\Service\Tools;

class MagazineToolProvider implements ToolProviderInterface
{
    public function getDefinitions(): array
    {
        return [
            [
                'name' => 'magazine_list_series',
                'category' => 'magazine',
                'autoload' => 'on_demand',
                'tool_type' => 'php_service',
                'description' => 'List, search, and paginate Magazine Series (cinemagic_series) with layout settings, languages, and attached Cinemagic/episode counts.',
                'is_enabled' => true,
                'config' => [
                    'class' => 'App\\Service\\MagazineEngine',
                    'method' => 'listSeries',
                    'pass_mode' => 'named_params',
                ],
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'search' => ['type' => 'string', 'description' => 'Optional search keyword or numeric series_id'],
                        'status' => ['type' => 'string', 'enum' => ['draft', 'published', 'archived'], 'description' => 'Optional status filter'],
                        'page' => ['type' => 'integer', 'default' => 1],
                        'per_page' => ['type' => 'integer', 'default' => 30],
                    ],
                ],
            ],
            [
                'name' => 'magazine_get_series',
                'category' => 'magazine',
                'autoload' => 'on_demand',
                'tool_type' => 'php_service',
                'description' => 'Inspect a Magazine Series: returns full series configuration, attached Seasons/Cinemagics, episodes, generated PDF files on disk, and recent PDF/MP4 jobs.',
                'is_enabled' => true,
                'config' => [
                    'class' => 'App\\Service\\MagazineEngine',
                    'method' => 'getSeriesDetails',
                    'pass_mode' => 'named_params',
                ],
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'series_id' => ['type' => 'integer', 'description' => 'Target cinemagic_series.id'],
                        'include_jobs' => ['type' => 'boolean', 'description' => 'Include recent PDF & MP4 jobs (default true)', 'default' => true],
                        'include_pdfs' => ['type' => 'boolean', 'description' => 'Include generated PDF files on disk (default true)', 'default' => true],
                    ],
                    'required' => ['series_id'],
                ],
            ],
            [
                'name' => 'magazine_manage_series',
                'category' => 'magazine',
                'autoload' => 'on_demand',
                'tool_type' => 'php_service',
                'description' => 'Create, edit, or delete Magazine Series; manage Season grouping ("add_season", "rename_season", "delete_season"); attach/detach Cinemagic collections ("assign_cinemagic", "remove_cinemagic"); or set a Cinemagic cover ("set_cinemagic_cover"). Supports cover_frame_id.',
                'is_enabled' => true,
                'config' => [
                    'class' => 'App\\Service\\MagazineEngine',
                    'method' => 'manageSeries',
                    'pass_mode' => 'named_params',
                ],
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'operation' => [
                            'type' => 'string',
                            'enum' => ['create', 'edit', 'delete', 'add_season', 'rename_season', 'delete_season', 'assign_cinemagic', 'remove_cinemagic', 'set_cinemagic_cover'],
                        ],
                        'series_id' => ['type' => 'integer', 'description' => 'Target cinemagic_series.id (required for all operations except create)'],
                        'title' => ['type' => 'string', 'description' => 'Series title (required for create)'],
                        'description' => ['type' => 'string'],
                        'status' => ['type' => 'string', 'enum' => ['draft', 'published', 'archived']],
                        'sort_order' => ['type' => 'integer'],
                        'cover_frame_id' => ['type' => 'integer', 'description' => 'Optional frame_id to resolve and set as cover_image_url'],
                        'cover_image_url' => ['type' => 'string', 'description' => 'Explicit cover image path/URL'],
                        'template' => ['type' => 'string', 'enum' => ['default', 'hero_backdrop']],
                        'supported_languages' => ['type' => 'string', 'description' => 'Comma-separated 2-letter language codes e.g. "en,de,pt"'],
                        'asset_url_prefix' => ['type' => 'string'],
                        'landing_page_script' => ['type' => 'string'],
                        'seo_keywords' => ['type' => 'string'],
                        'seo_description' => ['type' => 'string'],
                        'has_seasons' => ['type' => 'boolean', 'description' => 'Enable Season grouping layer above Cinemagics'],
                        'pdf_layout' => ['type' => 'string', 'enum' => ['sgtac', 'light_minimal', 'manga_classic', 'anime_bleed']],
                        'pdf_page_size' => ['type' => 'string', 'enum' => ['A4', 'A4_landscape', 'A4_auto', 'square']],
                        'pdf_full_upright' => ['type' => 'boolean'],
                        'pdf_full_landscape' => ['type' => 'boolean'],
                        'pdf_disable_texts' => ['type' => 'boolean'],
                        'pdf_disable_fuki' => ['type' => 'boolean'],
                        'web_disable_texts' => ['type' => 'boolean'],
                        'web_disable_fuki' => ['type' => 'boolean'],
                        'is_adult_18_plus' => ['type' => 'boolean'],
                        'season_id' => ['type' => 'integer', 'description' => 'Season ID for rename_season, delete_season, or assign_cinemagic'],
                        'season_title' => ['type' => 'string', 'description' => 'Season title for add_season or rename_season'],
                        'cinemagic_id' => ['type' => 'integer', 'description' => 'Cinemagic ID for assign_cinemagic, remove_cinemagic, set_cinemagic_cover, or create'],
                        'cinemagic_ids' => [
                            'type' => 'array',
                            'description' => 'Multiple cinemagic_ids to attach on create or assign_cinemagic',
                            'items' => ['type' => 'integer'],
                        ],
                    ],
                    'required' => ['operation'],
                ],
            ],
            [
                'name' => 'magazine_compile',
                'category' => 'magazine',
                'autoload' => 'on_demand',
                'tool_type' => 'php_service',
                'description' => 'Compile and manage Magazine exports via PyAPI: "submit_pdf" (and optionally wait_seconds up to 60s), "poll_pdf", "list_pdfs", "submit_mp4", "poll_mp4", "list_mp4_jobs", "delete_mp4", or "export_zip" (standalone offline HTML+assets ZIP).',
                'is_enabled' => true,
                'config' => [
                    'class' => 'App\\Service\\MagazineEngine',
                    'method' => 'compile',
                    'pass_mode' => 'named_params',
                ],
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'operation' => [
                            'type' => 'string',
                            'enum' => ['submit_pdf', 'poll_pdf', 'list_pdfs', 'submit_mp4', 'poll_mp4', 'list_mp4_jobs', 'delete_mp4', 'export_zip'],
                        ],
                        'series_id' => ['type' => 'integer', 'description' => 'Target cinemagic_series.id'],
                        'sequence_id' => ['type' => 'integer', 'description' => 'Target episode narrative_sequences.id (for submit_pdf or submit_mp4)'],
                        'languages' => ['type' => 'string', 'description' => 'Comma-separated language codes for submit_pdf (defaults to series supported_languages)'],
                        'job_db_id' => ['type' => 'integer', 'description' => 'DB job ID returned by submit_pdf/submit_mp4 (for poll_pdf, poll_mp4, delete_mp4)'],
                        'wait_seconds' => ['type' => 'integer', 'description' => 'Optional seconds (0..60) to poll automatically after submit_pdf or submit_mp4 before returning', 'default' => 0],
                        'exclude_assets' => ['type' => 'boolean', 'description' => 'For export_zip: true exports lightweight HTML/JS only', 'default' => false],
                        'pyapi_url' => ['type' => 'string', 'description' => 'Optional PyAPI override (defaults to http://127.0.0.1:8009)'],
                    ],
                    'required' => ['operation', 'series_id'],
                ],
            ],
        ];
    }
}
