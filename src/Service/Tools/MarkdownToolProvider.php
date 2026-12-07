<?php
// src/Service/Tools/MarkdownToolProvider.php
namespace App\Service\Tools;

class MarkdownToolProvider implements ToolProviderInterface
{
    public function getDefinitions(): array
    {
        return [
            [
                'name' => 'md_list_docs',
                'category' => 'markdown',
                'autoload' => 'on_demand',
                'tool_type' => 'php_service',
                'description' => 'List, search, and paginate Markdown documents (documentations) with optional category filter and categories list.',
                'is_enabled' => true,
                'config' => [
                    'class' => 'App\\Service\\MarkdownEngine',
                    'method' => 'listDocs',
                    'pass_mode' => 'named_params',
                ],
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'search' => ['type' => 'string', 'description' => 'Keyword to search in title, content, description, keywords, or numeric doc_id'],
                        'category_id' => ['type' => 'integer', 'description' => 'Optional documentation_categories.id (0 for Uncategorized)'],
                        'sort' => ['type' => 'string', 'enum' => ['created_desc', 'created_asc', 'updated_desc', 'name_asc', 'name_desc'], 'default' => 'created_desc'],
                        'page' => ['type' => 'integer', 'default' => 1],
                        'per_page' => ['type' => 'integer', 'default' => 30],
                        'include_categories' => ['type' => 'boolean', 'default' => false],
                    ],
                ],
            ],
            [
                'name' => 'md_get_doc',
                'category' => 'markdown',
                'autoload' => 'on_demand',
                'tool_type' => 'php_service',
                'description' => 'Read a Markdown document by doc_id: returns full content, metadata, category, regenerate_audios flag, and latest linked audio file if any.',
                'is_enabled' => true,
                'config' => [
                    'class' => 'App\\Service\\MarkdownEngine',
                    'method' => 'getDoc',
                    'pass_mode' => 'named_params',
                ],
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'doc_id' => ['type' => 'integer', 'description' => 'Target documentations.id'],
                        'include_content' => ['type' => 'boolean', 'default' => true],
                    ],
                    'required' => ['doc_id'],
                ],
            ],
            [
                'name' => 'md_save_doc',
                'category' => 'markdown',
                'autoload' => 'on_demand',
                'tool_type' => 'php_service',
                'description' => 'Create, update (partial-safe), or soft-delete a Markdown document, or create a documentation category.',
                'is_enabled' => true,
                'config' => [
                    'class' => 'App\\Service\\MarkdownEngine',
                    'method' => 'saveDoc',
                    'pass_mode' => 'named_params',
                ],
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'operation' => ['type' => 'string', 'enum' => ['save', 'create', 'edit', 'delete', 'create_category'], 'default' => 'save'],
                        'doc_id' => ['type' => 'integer', 'description' => 'Target documentations.id for edit or delete (omit to create new)'],
                        'name' => ['type' => 'string', 'description' => 'Document title'],
                        'content' => ['type' => 'string', 'description' => 'Full Markdown body'],
                        'description' => ['type' => 'string', 'description' => 'Summary / description in Markdown'],
                        'desc_short' => ['type' => 'string', 'description' => 'Brief summary'],
                        'keywords' => ['type' => 'string', 'description' => 'Comma-separated keywords'],
                        'category_id' => ['type' => 'integer', 'description' => 'documentation_categories.id'],
                        'target_collection' => ['type' => 'string', 'description' => 'Optional Chroma collection name'],
                        'category_name' => ['type' => 'string', 'description' => 'Category name for operation="create_category"'],
                    ],
                ],
            ],
            [
                'name' => 'md_audio_trigger',
                'category' => 'markdown',
                'autoload' => 'on_demand',
                'tool_type' => 'php_service',
                'description' => 'Flag one or more Markdown documents for TTS audio regeneration (regenerate_audios=1) and optionally trigger TTS scheduler task #40.',
                'is_enabled' => true,
                'config' => [
                    'class' => 'App\\Service\\MarkdownEngine',
                    'method' => 'triggerAudio',
                    'pass_mode' => 'named_params',
                ],
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'doc_id' => ['type' => 'integer', 'description' => 'Single documentations.id'],
                        'doc_ids' => [
                            'type' => 'array',
                            'description' => 'Batch array of documentations.id values',
                            'items' => ['type' => 'integer'],
                        ],
                        'state' => ['type' => 'integer', 'enum' => [0, 1], 'default' => 1],
                        'run_scheduler' => ['type' => 'boolean', 'description' => 'Also mark scheduled_tasks #40 to run immediately (default false)', 'default' => false],
                        'scheduler_task_id' => ['type' => 'integer', 'default' => 40],
                    ],
                ],
            ],
        ];
    }
}
