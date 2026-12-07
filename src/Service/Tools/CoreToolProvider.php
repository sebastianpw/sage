<?php
// src/Service/Tools/CoreToolProvider.php
namespace App\Service\Tools;

class CoreToolProvider implements ToolProviderInterface
{
    public function getDefinitions(): array
    {
        return [
            [
                'name' => 'search_tools',
                'category' => 'core',
                'autoload' => 'always',
                'tool_type' => 'builtin',
                'is_builtin' => true,
                'description' => 'Search available enabled tools (including on-demand module tools) by keyword or category before calling load_tools.',
                'is_enabled' => true,
                'config' => ['builtin_key' => 'search_tools'],
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'query' => ['type' => 'string', 'description' => 'Optional keyword to match tool name, category, or description'],
                        'category' => ['type' => 'string', 'description' => 'Optional exact category filter (e.g. continuity, entities, narseq, cinedit, cinemagic, magazine, markdown, scheduler, sage, queue, kg)'],
                        'only_on_demand' => ['type' => 'boolean', 'description' => 'Set true to only list on-demand tools not yet autoloaded'],
                    ],
                ],
            ],
            [
                'name' => 'load_tools',
                'category' => 'core',
                'autoload' => 'always',
                'tool_type' => 'builtin',
                'is_builtin' => true,
                'description' => 'Load one or more on-demand tools by name so their full parameter schemas become active for calling in subsequent steps.',
                'is_enabled' => true,
                'config' => ['builtin_key' => 'load_tools'],
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'names' => [
                            'type' => 'array',
                            'description' => 'Exact tool names to load (e.g. ["md_list_docs"])',
                            'items' => ['type' => 'string'],
                        ],
                    ],
                    'required' => ['names'],
                ],
            ],
            [
                'name' => 'serve_file_download',
                'category' => 'core',
                'autoload' => 'always',
                'tool_type' => 'php_service',
                'is_builtin' => false,
                'description' => 'Present a clickable Download Card in Chatty for ANY persisted file (magazine PDF/MP4/ZIP via "path", "frame_id", "video_id", or "doc_audio") OR stream a Markdown/text document as an on-the-fly PDF/file without saving extra files to disk.',
                'is_enabled' => true,
                'config' => [
                    'class' => 'App\\Service\\FileServeEngine',
                    'method' => 'prepareDownload',
                    'pass_mode' => 'named_params',
                ],
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'source_type' => [
                            'type' => 'string',
                            'enum' => ['auto', 'file_path', 'md_pdf', 'md_raw', 'frame', 'video', 'doc_audio', 'raw_pdf', 'raw_text'],
                            'description' => 'auto infers from provided params. Use md_pdf/md_raw for documentations.id, raw_pdf/raw_text for unsaved content, file_path for persisted paths, frame/video/doc_audio for entity IDs.',
                            'default' => 'auto',
                        ],
                        'path' => ['type' => 'string', 'description' => 'Persisted file path e.g. "media/magazines/series_72/magazine_seq166_en.pdf" or "temp/export.json"'],
                        'doc_id' => ['type' => 'integer', 'description' => 'Markdown documentations.id (for md_pdf, md_raw, or doc_audio)'],
                        'frame_id' => ['type' => 'integer', 'description' => 'Frame ID to offer as image download'],
                        'video_id' => ['type' => 'integer', 'description' => 'Video ID to offer as video download'],
                        'markdown_text' => ['type' => 'string', 'description' => 'Unsaved Markdown string to stream on-the-fly as PDF (raw_pdf)'],
                        'content' => ['type' => 'string', 'description' => 'Unsaved text/JSON string to stream on-the-fly (raw_text)'],
                        'filename' => ['type' => 'string', 'description' => 'Optional download filename (used for raw_pdf / raw_text)'],
                        'title' => ['type' => 'string', 'description' => 'Optional PDF document title'],
                        'page_size' => ['type' => 'string', 'enum' => ['A4'], 'default' => 'A4'],
                        'orientation' => ['type' => 'string', 'enum' => ['portrait', 'landscape'], 'default' => 'portrait'],
                        'font_family' => ['type' => 'string', 'enum' => ['Helvetica', 'Lora', 'Cinzel', 'Bangers', 'Times-Roman', 'Courier'], 'default' => 'Helvetica'],
                        'font_size' => ['type' => 'integer', 'default' => 12],
                        'label' => ['type' => 'string', 'description' => 'Optional friendly display label on the Chatty download card'],
                    ],
                ],
            ],
            [
                'name' => 'manage_plan',
                'category' => 'core',
                'autoload' => 'always',
                'tool_type' => 'builtin',
                'is_builtin' => true,
                'description' => 'Create or update the dynamic multi-step execution plan for the current task. Call this early for multi-step goals, and call it again whenever steps complete, fail, or need to be revised/inserted.',
                'is_enabled' => true,
                'config' => ['builtin_key' => 'manage_plan'],
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'title' => ['type' => 'string', 'description' => 'Short title for the plan'],
                        'steps' => [
                            'type' => 'array',
                            'description' => 'Ordered list of steps',
                            'items' => [
                                'type' => 'object',
                                'properties' => [
                                    'id' => ['type' => 'string', 'description' => 'Step id e.g. s1'],
                                    'title' => ['type' => 'string', 'description' => 'Concise step description'],
                                    'status' => ['type' => 'string', 'enum' => ['pending', 'active', 'done', 'failed', 'skipped']],
                                    'notes' => ['type' => 'string', 'description' => 'Optional brief note'],
                                ],
                                'required' => ['id', 'title', 'status'],
                            ],
                        ],
                    ],
                    'required' => ['steps'],
                ],
            ],
            [
                'name' => 'ask_human',
                'category' => 'core',
                'autoload' => 'always',
                'tool_type' => 'builtin',
                'is_builtin' => true,
                'description' => 'Pause autonomous execution and ask the human user a clarifying question, request confirmation, or report a blocker that needs human judgment.',
                'is_enabled' => true,
                'config' => ['builtin_key' => 'ask_human'],
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'question' => ['type' => 'string', 'description' => 'Question or decision prompt for the user'],
                    ],
                    'required' => ['question'],
                ],
            ],
            [
                'name' => 'list_files',
                'category' => 'workspace',
                'autoload' => 'always',
                'tool_type' => 'builtin',
                'is_builtin' => true,
                'description' => 'List files and directories relative to the project root.',
                'is_enabled' => true,
                'config' => ['builtin_key' => 'list_files'],
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'path' => ['type' => 'string', 'description' => 'Relative directory path (empty for root)'],
                        'max_entries' => ['type' => 'integer', 'description' => 'Max entries to return (default 100)'],
                    ],
                ],
            ],
            [
                'name' => 'read_file',
                'category' => 'workspace',
                'autoload' => 'always',
                'tool_type' => 'builtin',
                'is_builtin' => true,
                'description' => 'Read text content from a file inside the project root.',
                'is_enabled' => true,
                'config' => ['builtin_key' => 'read_file'],
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'path' => ['type' => 'string', 'description' => 'Relative file path'],
                        'start_line' => ['type' => 'integer', 'description' => '1-based starting line'],
                        'max_lines' => ['type' => 'integer', 'description' => 'Max lines to read (default 200)'],
                    ],
                    'required' => ['path'],
                ],
            ],
            [
                'name' => 'write_file',
                'category' => 'workspace',
                'autoload' => 'always',
                'tool_type' => 'builtin',
                'is_builtin' => true,
                'description' => 'Write or append text to a file inside the project root.',
                'is_enabled' => true,
                'config' => ['builtin_key' => 'write_file'],
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'path' => ['type' => 'string', 'description' => 'Relative file path'],
                        'content' => ['type' => 'string', 'description' => 'File content to write'],
                        'mode' => ['type' => 'string', 'enum' => ['overwrite', 'append']],
                    ],
                    'required' => ['path', 'content'],
                ],
            ],
            [
                'name' => 'run_shell',
                'category' => 'workspace',
                'autoload' => 'on_demand',
                'tool_type' => 'builtin',
                'is_builtin' => true,
                'description' => 'Run a shell command in the project root directory and inspect exit code, stdout, and stderr.',
                'is_enabled' => true,
                'config' => ['builtin_key' => 'run_shell', 'max_timeout' => 120],
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'command' => ['type' => 'string', 'description' => 'Shell command to execute'],
                        'timeout_seconds' => ['type' => 'integer', 'description' => 'Timeout in seconds (default 30, max 120)'],
                    ],
                    'required' => ['command'],
                ],
            ],
            [
                'name' => 'query_db',
                'category' => 'db',
                'autoload' => 'on_demand',
                'tool_type' => 'builtin',
                'is_builtin' => true,
                'description' => 'Full-profile read+write SQL query tool (SELECT/INSERT/UPDATE/DELETE; blocks DDL & multi-statements). Blocked in production/kg/readonly profiles.',
                'is_enabled' => true,
                'config' => ['builtin_key' => 'query_db'],
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'sql' => ['type' => 'string', 'description' => 'Single SQL statement (SELECT, INSERT, UPDATE, or DELETE)'],
                        'write_reason' => ['type' => 'string', 'description' => 'Brief explanation of why direct SQL is needed instead of a domain tool'],
                        'limit' => ['type' => 'integer', 'description' => 'Max rows to return for SELECT (default 50, max 200)'],
                    ],
                    'required' => ['sql', 'write_reason'],
                ],
            ],
            [
                'name' => 'query_db_readonly',
                'category' => 'db',
                'autoload' => 'always',
                'tool_type' => 'builtin',
                'is_builtin' => true,
                'description' => 'Run a read-only SQL query (SELECT, SHOW, DESCRIBE, EXPLAIN) against the MariaDB database.',
                'is_enabled' => true,
                'config' => ['builtin_key' => 'query_db_readonly'],
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'sql' => ['type' => 'string', 'description' => 'Read-only SQL query'],
                        'limit' => ['type' => 'integer', 'description' => 'Max rows to return (default 50)'],
                    ],
                    'required' => ['sql'],
                ],
            ],
            [
                'name' => 'http_fetch',
                'category' => 'web',
                'autoload' => 'always',
                'tool_type' => 'builtin',
                'is_builtin' => true,
                'description' => 'Make an HTTP GET or POST request to a URL (e.g. local PyAPI or external endpoint).',
                'is_enabled' => true,
                'config' => ['builtin_key' => 'http_fetch', 'timeout' => 30],
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'url' => ['type' => 'string', 'description' => 'Full http:// or https:// URL'],
                        'method' => ['type' => 'string', 'enum' => ['GET', 'POST']],
                        'headers' => ['type' => 'object', 'description' => 'Optional headers map'],
                        'body' => ['type' => 'string', 'description' => 'Optional request body for POST'],
                    ],
                    'required' => ['url'],
                ],
            ],
        ];
    }
}
