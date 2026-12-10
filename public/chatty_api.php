<?php
// public/chatty_api.php
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/env_locals.php';
require_once dirname(__DIR__) . '/src/Service/AgentToolService.php';
require_once dirname(__DIR__) . '/src/Service/RecipeEngine.php';
require_once dirname(__DIR__) . '/src/Service/StudioHelperService.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$userId = $_SESSION['user_id'] ?? null;
if (!$userId) {
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

global $spw;
$pdo = $spw->getPDO();

// Zero-touch database schema provisioning
$pdo->exec("CREATE TABLE IF NOT EXISTS `chatty_chat_sessions` (
  `session_id` varchar(50) NOT NULL,
  `user_id` int(11) NOT NULL,
  `title` varchar(255) DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`session_id`),
  KEY `idx_chatty_chats_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

$pdo->exec("CREATE TABLE IF NOT EXISTS `chatty_conversation` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `session_id` varchar(50) DEFAULT 'default',
  `role` varchar(50) DEFAULT NULL,
  `content` mediumtext DEFAULT NULL,
  `ts` bigint(20) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_chatty_conversation_user` (`user_id`),
  KEY `idx_chatty_conv_session` (`session_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

$pdo->exec("CREATE TABLE IF NOT EXISTS `chatty_settings` (
  `user_id` int(11) NOT NULL,
  `model` varchar(100) DEFAULT 'openai',
  `system_prompt` longtext DEFAULT NULL,
  PRIMARY KEY (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

$pdo->exec("CREATE TABLE IF NOT EXISTS `chatty_session_settings` (
  `session_id` varchar(50) NOT NULL,
  `user_id` int(11) NOT NULL,
  `model` varchar(100) DEFAULT 'openai',
  `system_prompt` longtext DEFAULT NULL,
  PRIMARY KEY (`session_id`),
  KEY `idx_chatty_session_settings_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

// Zero-touch migrations for notification, generation tracking, agent tool-calling, and tool profiles
try { $pdo->exec("ALTER TABLE chatty_settings ADD COLUMN mute_notifications TINYINT(1) DEFAULT 0"); } catch (\Exception $e) {}
try { $pdo->exec("ALTER TABLE chatty_settings ADD COLUMN last_read_msg_id INT(11) DEFAULT 0"); } catch (\Exception $e) {}
try { $pdo->exec("ALTER TABLE chatty_settings ADD COLUMN agent_mode TINYINT(1) DEFAULT 0"); } catch (\Exception $e) {}
try { $pdo->exec("ALTER TABLE chatty_settings ADD COLUMN tool_protocol VARCHAR(20) DEFAULT 'auto'"); } catch (\Exception $e) {}
try { $pdo->exec("ALTER TABLE chatty_settings ADD COLUMN tool_profile VARCHAR(32) DEFAULT 'full'"); } catch (\Exception $e) {}
try { $pdo->exec("ALTER TABLE chatty_settings ADD COLUMN tool_loading VARCHAR(20) DEFAULT 'manifest'"); } catch (\Exception $e) {}
try { $pdo->exec("ALTER TABLE chatty_settings ADD COLUMN max_steps INT(11) DEFAULT 15"); } catch (\Exception $e) {}
try { $pdo->exec("ALTER TABLE chatty_settings ADD COLUMN max_seconds INT(11) DEFAULT 300"); } catch (\Exception $e) {}
try { $pdo->exec("ALTER TABLE chatty_settings ADD COLUMN audience_level VARCHAR(20) DEFAULT 'creator'"); } catch (\Exception $e) {}
try { $pdo->exec("ALTER TABLE chatty_settings ADD COLUMN landing_mode VARCHAR(20) DEFAULT NULL"); } catch (\Exception $e) {}

try { $pdo->exec("ALTER TABLE chatty_session_settings ADD COLUMN agent_mode TINYINT(1) DEFAULT 0"); } catch (\Exception $e) {}
try { $pdo->exec("ALTER TABLE chatty_session_settings ADD COLUMN tool_protocol VARCHAR(20) DEFAULT 'auto'"); } catch (\Exception $e) {}
try { $pdo->exec("ALTER TABLE chatty_session_settings ADD COLUMN tool_profile VARCHAR(32) DEFAULT 'full'"); } catch (\Exception $e) {}
try { $pdo->exec("ALTER TABLE chatty_session_settings ADD COLUMN tool_loading VARCHAR(20) DEFAULT 'manifest'"); } catch (\Exception $e) {}
try { $pdo->exec("ALTER TABLE chatty_session_settings ADD COLUMN max_steps INT(11) DEFAULT 15"); } catch (\Exception $e) {}
try { $pdo->exec("ALTER TABLE chatty_session_settings ADD COLUMN max_seconds INT(11) DEFAULT 300"); } catch (\Exception $e) {}
try { $pdo->exec("ALTER TABLE chatty_session_settings ADD COLUMN audience_level VARCHAR(20) DEFAULT 'creator'"); } catch (\Exception $e) {}
try { $pdo->exec("ALTER TABLE chatty_settings ADD COLUMN fallback_model VARCHAR(100) DEFAULT NULL"); } catch (\Exception $e) {}
try { $pdo->exec("ALTER TABLE chatty_session_settings ADD COLUMN fallback_model VARCHAR(100) DEFAULT NULL"); } catch (\Exception $e) {}

try { $pdo->exec("ALTER TABLE chatty_chat_sessions ADD COLUMN is_generating TINYINT(1) DEFAULT 0"); } catch (\Exception $e) {}
try { $pdo->exec("ALTER TABLE chatty_chat_sessions ADD COLUMN plan_json MEDIUMTEXT DEFAULT NULL"); } catch (\Exception $e) {}
try { $pdo->exec("ALTER TABLE chatty_chat_sessions ADD COLUMN session_kind VARCHAR(32) NOT NULL DEFAULT 'chat'"); } catch (\Exception $e) {}
try { $pdo->exec("ALTER TABLE chatty_session_settings ADD COLUMN generator_config_id VARCHAR(255) DEFAULT NULL"); } catch (\Exception $e) {}

try { $pdo->exec("ALTER TABLE chatty_conversation ADD COLUMN tool_calls_json MEDIUMTEXT DEFAULT NULL"); } catch (\Exception $e) {}
try { $pdo->exec("ALTER TABLE chatty_conversation ADD COLUMN tool_call_id VARCHAR(100) DEFAULT NULL"); } catch (\Exception $e) {}
try { $pdo->exec("ALTER TABLE chatty_conversation ADD COLUMN tool_name VARCHAR(100) DEFAULT NULL"); } catch (\Exception $e) {}

$data = json_decode(file_get_contents('php://input'), true) ?: [];
$action = $_GET['action'] ?? $data['action'] ?? '';

function chattyExtractMapRunIdsForSession(PDO $pdo, int $userId, string $sessionId): array {
    $ids = [];
    try {
        $st = $pdo->prepare("SELECT content FROM chatty_conversation WHERE user_id = ? AND session_id = ? AND role = 'tool' AND content LIKE '%map_run_id%'");
        $st->execute([$userId, $sessionId]);
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $raw) {
            if (preg_match_all('/"map_run_id"\s*:\s*(\d+)/', (string)$raw, $m)) {
                foreach ($m[1] as $idStr) {
                    $v = (int)$idStr;
                    if ($v > 0) $ids[$v] = $v;
                }
            }
        }
    } catch (\Throwable $e) {}
    return array_values($ids);
}
function formatConversationRow(array $row): array {
    return [
        'id' => (int)$row['id'],
        'role' => $row['role'],
        'content' => $row['content'] ?? '',
        'tool_calls' => !empty($row['tool_calls_json']) ? (json_decode($row['tool_calls_json'], true) ?: []) : [],
        'tool_call_id' => $row['tool_call_id'] ?? null,
        'tool_name' => $row['tool_name'] ?? null,
        'ts' => (int)$row['ts'],
    ];
}

function normalizeToolProtocol($val): string {
    $v = strtolower(trim((string)$val));
    return in_array($v, ['auto', 'native', 'prompt'], true) ? $v : 'auto';
}

function normalizeToolProfile($val): string {
    $v = strtolower(trim((string)$val));
    return in_array($v, ['full', 'production', 'kg', 'readonly'], true) ? $v : 'full';
}

function normalizeToolLoading($val): string {
    $v = strtolower(trim((string)$val));
    return in_array($v, ['manifest', 'all'], true) ? $v : 'manifest';
}

function normalizeAudienceLevel($val): string {
    $v = strtolower(trim((string)$val));
    return in_array($v, ['creator', 'admin'], true) ? $v : 'creator';
}

function normalizeLandingMode($val): string {
    $v = strtolower(trim((string)$val));
    if ($v === 'dashboard') $v = 'legacy';
    return in_array($v, ['studio', 'chatty', 'sage', 'legacy'], true) ? $v : 'studio';
}

function resolveLandingMode(PDO $pdo, int $userId): string {
    try {
        $st = $pdo->prepare("SELECT landing_mode FROM chatty_settings WHERE user_id = ? LIMIT 1");
        $st->execute([$userId]);
        $lm = strtolower(trim((string)($st->fetchColumn() ?: '')));
        if ($lm === 'dashboard') $lm = 'legacy';
        if (in_array($lm, ['studio', 'chatty', 'sage', 'legacy'], true)) {
            return $lm;
        }
    } catch (\Throwable $e) {}

    if (!empty($_COOKIE['sage_landing_mode'])) {
        $cm = strtolower(trim((string)$_COOKIE['sage_landing_mode']));
        if ($cm === 'dashboard') $cm = 'legacy';
        if (in_array($cm, ['studio', 'chatty', 'sage', 'legacy'], true)) {
            return $cm;
        }
    }

    try {
        $st = $pdo->prepare("SELECT settings_json FROM sage_settings WHERE profile_name = 'Default' LIMIT 1");
        $st->execute();
        $json = $st->fetchColumn();
        if ($json) {
            $arr = json_decode((string)$json, true);
            $sm = strtolower(trim((string)($arr['landing_mode'] ?? '')));
            if ($sm === 'dashboard') $sm = 'legacy';
            if (in_array($sm, ['studio', 'chatty', 'sage', 'legacy'], true)) {
                return $sm;
            }
        }
    } catch (\Throwable $e) {}

    return 'studio';
}

function persistLandingMode(PDO $pdo, int $userId, string $mode): string {
    $mode = normalizeLandingMode($mode);
    try {
        $pdo->prepare("
            INSERT INTO chatty_settings (user_id, landing_mode)
            VALUES (?, ?)
            ON DUPLICATE KEY UPDATE landing_mode = VALUES(landing_mode)
        ")->execute([$userId, $mode]);
    } catch (\Throwable $e) {}

    try {
        $st = $pdo->prepare("SELECT settings_json FROM sage_settings WHERE profile_name = 'Default' LIMIT 1");
        $st->execute();
        $raw = $st->fetchColumn();
        if ($raw) {
            $arr = json_decode((string)$raw, true);
            if (is_array($arr)) {
                $arr['landing_mode'] = $mode;
                $pdo->prepare("UPDATE sage_settings SET settings_json = ? WHERE profile_name = 'Default'")
                    ->execute([json_encode($arr, JSON_UNESCAPED_UNICODE)]);
            }
        }
    } catch (\Throwable $e) {}

    @setcookie('sage_landing_mode', $mode, time() + (86400 * 365), '/');
    return $mode;
}

// ── TOOL CRUD ENDPOINTS (Shared AgentToolService) ────────────────────────
if (in_array($action, ['list_tools', 'save_tool', 'toggle_tool', 'delete_tool', 'seed_tools', 'list_generator_configs'], true)) {
    try {
        $toolService = new \App\Service\AgentToolService();

        if ($action === 'list_tools') {
            $tools = $toolService->listTools((int)$userId, false);
            echo json_encode(['success' => true, 'tools' => $tools]);
            exit;
        }
        if ($action === 'save_tool') {
            $tool = $toolService->saveTool((int)$userId, $data['tool'] ?? []);
            echo json_encode(['success' => true, 'tool' => $tool]);
            exit;
        }
        if ($action === 'toggle_tool') {
            $tool = $toolService->toggleTool((int)$userId, (int)($data['id'] ?? 0));
            echo json_encode(['success' => true, 'tool' => $tool]);
            exit;
        }
        if ($action === 'delete_tool') {
            $ok = $toolService->deleteTool((int)$userId, (int)($data['id'] ?? 0));
            echo json_encode(['success' => $ok]);
            exit;
        }
        if ($action === 'seed_tools') {
            $count = $toolService->seedDefaultTools((int)$userId, false);
            $tools = $toolService->listTools((int)$userId, false);
            echo json_encode(['success' => true, 'added' => $count, 'tools' => $tools]);
            exit;
        }
        if ($action === 'list_generator_configs') {
            $stmt = $pdo->prepare("SELECT config_id, title, model FROM generator_config WHERE active = 1 AND (user_id = ? OR is_public = 1) ORDER BY title ASC");
            $stmt->execute([$userId]);
            echo json_encode(['success' => true, 'configs' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
            exit;
        }
    } catch (\Throwable $e) {
        echo json_encode(['error' => $e->getMessage()]);
        exit;
    }
}

$pdo->exec("CREATE TABLE IF NOT EXISTS `chatty_kickstarters` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `slug` varchar(64) NOT NULL,
  `title` varchar(255) NOT NULL,
  `description` text DEFAULT NULL,
  `fields_json` longtext NOT NULL,
  `prompt_template` longtext NOT NULL,
  `requires_agent_mode` tinyint(1) NOT NULL DEFAULT 1,
  `is_default` tinyint(1) NOT NULL DEFAULT 0,
  `is_enabled` tinyint(1) NOT NULL DEFAULT 1,
  `is_system` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_kickstarter_user_slug` (`user_id`,`slug`),
  KEY `idx_kickstarter_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");
try { $pdo->exec("ALTER TABLE chatty_kickstarters ADD COLUMN i18n_json LONGTEXT DEFAULT NULL"); } catch (\Exception $e) {}

function chattyFetchSystemLanguages(PDO $pdo): array {
    try {
        $st = $pdo->query("SELECT code, name, is_main FROM system_languages ORDER BY is_main DESC, code ASC");
        if ($st) {
            $rows = $st->fetchAll(PDO::FETCH_ASSOC);
            if (!empty($rows)) {
                return array_map(fn($r) => [
                    'code' => strtolower((string)$r['code']),
                    'name' => (string)$r['name'],
                    'is_main' => (int)$r['is_main'],
                ], $rows);
            }
        }
    } catch (\Throwable $e) {}
    return [
        ['code' => 'en', 'name' => 'English', 'is_main' => 1],
        ['code' => 'de', 'name' => 'Deutsch', 'is_main' => 0],
        ['code' => 'pt', 'name' => 'Portugues', 'is_main' => 0],
    ];
}

function chattySeedDefaultKickstarters(PDO $pdo, int $userId, bool $force = false): int {
    $existingSlugs = [];
    $sSt = $pdo->prepare("SELECT slug FROM chatty_kickstarters WHERE user_id = ?");
    $sSt->execute([$userId]);
    foreach ($sSt->fetchAll(PDO::FETCH_COLUMN) as $sl) {
        $existingSlugs[(string)$sl] = true;
    }

    $hasDefSt = $pdo->prepare("SELECT COUNT(*) FROM chatty_kickstarters WHERE user_id = ? AND is_default = 1");
    $hasDefSt->execute([$userId]);
    $makeDef = ((int)$hasDefSt->fetchColumn() === 0) ? 1 : 0;

    $presets = [
        [
            'slug' => 'comic_book_wtf',
            'title' => 'Comic Book WTF Production',
            'description' => 'Quick-launch a full comic book production workflow from a story idea.',
            'fields' => [
                ['key' => 'workflow', 'label' => 'Production Workflow (WTF)', 'type' => 'wtf_workflow_select', 'required' => true, 'default' => '', 'placeholder' => ''],
                ['key' => 'comic_language', 'label' => 'Comic Book Language', 'type' => 'select', 'required' => true, 'default' => 'en', 'options' => ['en', 'de', 'pt'], 'placeholder' => ''],
                ['key' => 'episodes', 'label' => 'Number of Episodes', 'type' => 'number', 'required' => true, 'default' => '1', 'placeholder' => '1 for one-shot, or e.g. 4 for a season'],
                ['key' => 'pages_per_episode', 'label' => 'Pages per Episode', 'type' => 'number', 'required' => true, 'default' => '35', 'placeholder' => 'e.g. 35'],
                ['key' => 'style_vibe', 'label' => 'Visual Style / Vibe (Optional)', 'type' => 'textarea', 'required' => false, 'default' => '', 'helper_preset' => 'style_mastermind', 'placeholder' => 'Describe visual style, palette, medium...'],
                ['key' => 'story_idea', 'label' => 'Story Idea / Preparation', 'type' => 'textarea', 'required' => true, 'default' => '', 'helper_preset' => 'franchise_oracle', 'placeholder' => 'Paste or describe your story idea here, or attach a .md / .txt / .json file...'],
            ],
            'prompt_template' => "Please start a new wtf workflow_id {{workflow_id}} (\"{{workflow_title}}\") with this prompt:\n\n"
                . "Please let us do a {{episodes}}-episode ({{pages_per_episode}} pages per episode) comic book{{#if comic_language}} in language \"{{comic_language}}\"{{/if}} with truly iconic style.\n\n"
                . "{{#if style_vibe}}{{style_vibe}}\n\n{{/if}}"
                . "HERE IS THE STORY PREPARATION SO FAR:\n\n"
                . "{{story_idea}}",
            'i18n' => [
                'de' => [
                    'title' => 'Comic-Buch Produktion (WTF)',
                    'description' => 'Starte schnell eine komplette Comic-Produktion aus deiner Story-Idee.',
                    'fields' => [
                        'workflow' => ['label' => 'Produktions-Workflow (WTF)'],
                        'comic_language' => ['label' => 'Sprache des Comics'],
                        'episodes' => ['label' => 'Anzahl der Episoden', 'placeholder' => '1 für Einzelband, z. B. 4 für eine Staffel'],
                        'pages_per_episode' => ['label' => 'Seiten pro Episode', 'placeholder' => 'z. B. 35'],
                        'style_vibe' => ['label' => 'Visueller Stil / Atmosphäre (Optional)', 'placeholder' => 'Beschreibe Stil, Farbpalette, Medium...'],
                        'story_idea' => ['label' => 'Story-Idee / Vorbereitung', 'placeholder' => 'Beschreibe hier deine Story-Idee oder hänge eine .md / .txt / .json Datei an...'],
                    ],
                ],
                'pt' => [
                    'title' => 'Produção de Quadrinho (WTF)',
                    'description' => 'Inicie rapidamente um fluxo completo de produção de quadrinho a partir da sua ideia de história.',
                    'fields' => [
                        'workflow' => ['label' => 'Fluxo de Produção (WTF)'],
                        'comic_language' => ['label' => 'Idioma do Quadrinho'],
                        'episodes' => ['label' => 'Número de Episódios', 'placeholder' => '1 para volume único, ou ex. 4 para uma temporada'],
                        'pages_per_episode' => ['label' => 'Páginas por Episódio', 'placeholder' => 'ex. 35'],
                        'style_vibe' => ['label' => 'Estilo Visual / Atmosfera (Opcional)', 'placeholder' => 'Descreva estilo visual, paleta, traço...'],
                        'story_idea' => ['label' => 'Ideia da História / Preparação', 'placeholder' => 'Cole ou descreva aqui sua ideia de história, ou anexe um arquivo .md / .txt / .json...'],
                    ],
                ],
            ],
            'default_if_none' => $makeDef,
        ],
        [
            'slug' => 'continuity_json_wtf',
            'title' => 'Continuity JSON → WTF Workflow',
            'description' => 'Render an external Continuity JSON (or .json/.txt upload) into a finished comic PDF.',
            'fields' => [
                ['key' => 'workflow', 'label' => 'Production Workflow (WTF)', 'type' => 'wtf_workflow_select', 'required' => true, 'default' => '', 'placeholder' => ''],
                ['key' => 'run_title', 'label' => 'Project Title (Optional)', 'type' => 'text', 'required' => false, 'default' => '', 'placeholder' => 'Optional custom project title'],
                ['key' => 'payload_json', 'label' => 'Continuity JSON / Episode Payload', 'type' => 'textarea', 'required' => true, 'default' => '', 'placeholder' => 'Paste Continuity JSON here, or tap Attach File (.json / .txt)...'],
            ],
            'prompt_template' => "Please start WTF workflow_id {{workflow_id}} (\"{{workflow_title}}\") with auto_advance: true.\n"
                . "{{#if run_title}}Run title: \"{{run_title}}\"\n{{/if}}"
                . "{{#if payload_json_file}}The payload has been staged at relative file path `{{payload_json_file}}`. Call `wtf_start_run` immediately with `context_files_json` mapping Step 1's `source_text_context_key` to `{{payload_json_file}}` and `auto_advance: true` — do NOT read or copy the file contents inline.\n{{/if}}"
                . "{{#if payload_json}}HERE IS THE CONTINUITY JSON PAYLOAD:\n\n{{payload_json}}{{/if}}",
            'i18n' => [
                'de' => [
                    'title' => 'Continuity-JSON → WTF-Workflow',
                    'description' => 'Rendere ein externes Continuity-JSON (oder eine .json/.txt-Datei) direkt in ein fertiges Comic-PDF.',
                    'fields' => [
                        'workflow' => ['label' => 'Produktions-Workflow (WTF)'],
                        'run_title' => ['label' => 'Projekttitel (Optional)', 'placeholder' => 'Optionaler eigener Projekttitel'],
                        'payload_json' => ['label' => 'Continuity-JSON / Episoden-Daten', 'placeholder' => 'Continuity-JSON hier einfügen oder Datei anhängen (.json / .txt)...'],
                    ],
                ],
                'pt' => [
                    'title' => 'JSON de Continuidade → Fluxo WTF',
                    'description' => 'Renderize um JSON de Continuidade externo (ou arquivo .json/.txt) diretamente em um PDF de quadrinho finalizado.',
                    'fields' => [
                        'workflow' => ['label' => 'Fluxo de Produção (WTF)'],
                        'run_title' => ['label' => 'Título do Projeto (Opcional)', 'placeholder' => 'Título personalizado opcional do projeto'],
                        'payload_json' => ['label' => 'JSON de Continuidade / Dados do Episódio', 'placeholder' => 'Cole o JSON de Continuidade aqui ou anexe um arquivo (.json / .txt)...'],
                    ],
                ],
            ],
            'default_if_none' => 0,
        ],
    ];

    $ins = $pdo->prepare("
        INSERT INTO chatty_kickstarters (user_id, slug, title, description, fields_json, prompt_template, i18n_json, requires_agent_mode, is_default, is_enabled, is_system)
        VALUES (?, ?, ?, ?, ?, ?, ?, 1, ?, 1, 1)
        ON DUPLICATE KEY UPDATE
            title = VALUES(title),
            description = VALUES(description),
            fields_json = VALUES(fields_json),
            prompt_template = VALUES(prompt_template),
            i18n_json = VALUES(i18n_json)
    ");

    $seeded = 0;
    foreach ($presets as $p) {
        if (!$force && isset($existingSlugs[$p['slug']])) {
            // Non-destructive upgrade for existing system presets: backfill i18n_json and comic_language field if missing
            try {
                $curSt = $pdo->prepare("SELECT id, fields_json, prompt_template, i18n_json, is_system FROM chatty_kickstarters WHERE user_id = ? AND slug = ? LIMIT 1");
                $curSt->execute([$userId, $p['slug']]);
                $curRow = $curSt->fetch(PDO::FETCH_ASSOC);
                if ($curRow && !empty($curRow['is_system'])) {
                    $sets = [];
                    $vals = [];
                    if (empty($curRow['i18n_json'])) {
                        $sets[] = 'i18n_json = ?';
                        $vals[] = json_encode($p['i18n'], JSON_UNESCAPED_UNICODE);
                    }
                    if ($p['slug'] === 'comic_book_wtf') {
                        $curFields = json_decode((string)($curRow['fields_json'] ?? '[]'), true) ?: [];
                        $fieldsDirty = false;
                        $hasLang = false;
                        foreach ($curFields as &$cf) {
                            if (($cf['key'] ?? '') === 'comic_language') {
                                $hasLang = true;
                            }
                            if (($cf['key'] ?? '') === 'style_vibe' && ($cf['default'] ?? '') === 'I WISH TO USE AN ANIME STYLE THAT HAS A UNIQUE AND ICONIC VIBE.') {
                                $cf['default'] = '';
                                $fieldsDirty = true;
                            }
                            if (($cf['key'] ?? '') === 'style_vibe' && !isset($cf['helper_preset'])) {
                                $cf['helper_preset'] = 'style_mastermind';
                                $fieldsDirty = true;
                            }
                            if (($cf['key'] ?? '') === 'story_idea' && !isset($cf['helper_preset'])) {
                                $cf['helper_preset'] = 'franchise_oracle';
                                $fieldsDirty = true;
                            }
                        }
                        unset($cf);
                        if (!$hasLang) {
                            $newFields = [];
                            $inserted = false;
                            foreach ($curFields as $cf) {
                                $newFields[] = $cf;
                                if (($cf['key'] ?? '') === 'workflow') {
                                    $newFields[] = ['key' => 'comic_language', 'label' => 'Comic Book Language', 'type' => 'select', 'required' => true, 'default' => 'en', 'options' => ['en', 'de', 'pt'], 'placeholder' => ''];
                                    $inserted = true;
                                }
                            }
                            if (!$inserted) {
                                array_unshift($newFields, ['key' => 'comic_language', 'label' => 'Comic Book Language', 'type' => 'select', 'required' => true, 'default' => 'en', 'options' => ['en', 'de', 'pt'], 'placeholder' => '']);
                            }
                            $curFields = $newFields;
                            $fieldsDirty = true;
                        }
                        if ($fieldsDirty) {
                            $sets[] = 'fields_json = ?';
                            $vals[] = json_encode($curFields, JSON_UNESCAPED_UNICODE);
                        }
                        $curTpl = (string)($curRow['prompt_template'] ?? '');
                        if (strpos($curTpl, '{{comic_language}}') === false) {
                            $curTpl = str_replace('comic book with truly iconic style.', 'comic book{{#if comic_language}} in language "{{comic_language}}"{{/if}} with truly iconic style.', $curTpl);
                            if (strpos($curTpl, '{{comic_language}}') === false) {
                                $curTpl .= "\n\n{{#if comic_language}}Comic Book Language: {{comic_language}}{{/if}}";
                            }
                            $sets[] = 'prompt_template = ?';
                            $vals[] = $curTpl;
                        }
                    } elseif ($p['slug'] === 'continuity_json_wtf') {
                        $curFields = json_decode((string)($curRow['fields_json'] ?? '[]'), true) ?: [];
                        $cleanedFields = array_values(array_filter(
                            $curFields,
                            fn($cf) => !in_array(($cf['key'] ?? ''), ['context_key', 'extra_notes'], true)
                        ));
                        if (count($cleanedFields) !== count($curFields)) {
                            $sets[] = 'fields_json = ?';
                            $vals[] = json_encode($cleanedFields, JSON_UNESCAPED_UNICODE);
                            $sets[] = 'prompt_template = ?';
                            $vals[] = $p['prompt_template'];
                            $sets[] = 'i18n_json = ?';
                            $vals[] = json_encode($p['i18n'], JSON_UNESCAPED_UNICODE);
                        }
                    }
                    if (!empty($sets)) {
                        $vals[] = (int)$curRow['id'];
                        $pdo->prepare("UPDATE chatty_kickstarters SET " . implode(', ', $sets) . " WHERE id = ?")->execute($vals);
                    }
                }
            } catch (\Throwable $e) {}
            continue;
        }
        $ins->execute([
            $userId,
            $p['slug'],
            $p['title'],
            $p['description'],
            json_encode($p['fields'], JSON_UNESCAPED_UNICODE),
            $p['prompt_template'],
            json_encode($p['i18n'], JSON_UNESCAPED_UNICODE),
            $p['default_if_none'],
        ]);
        $seeded++;
    }
    return $seeded;
}

function chattyFetchKickstarters(PDO $pdo, int $userId): array {
    chattySeedDefaultKickstarters($pdo, $userId, false);
    $st = $pdo->prepare("SELECT * FROM chatty_kickstarters WHERE user_id = ? ORDER BY is_default DESC, id ASC");
    $st->execute([$userId]);
    $rows = $st->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as &$r) {
        $r['id'] = (int)$r['id'];
        $r['requires_agent_mode'] = (bool)$r['requires_agent_mode'];
        $r['is_default'] = (bool)$r['is_default'];
        $r['is_enabled'] = (bool)$r['is_enabled'];
        $r['is_system'] = (bool)$r['is_system'];
        $r['fields'] = json_decode((string)($r['fields_json'] ?? '[]'), true) ?: [];
        $decI18n = json_decode((string)($r['i18n_json'] ?? '{}'), true);
        $r['i18n'] = (is_array($decI18n) && !empty($decI18n)) ? $decI18n : (object)[];
    }
    unset($r);
    return $rows;
}

// ── KICKSTARTER CRUD ENDPOINTS ───────────────────────────────────────────
if (in_array($action, ['list_kickstarters', 'save_kickstarter', 'toggle_kickstarter', 'set_default_kickstarter', 'delete_kickstarter', 'seed_kickstarters', 'stage_kickstart_payload'], true)) {
    if ($action === 'stage_kickstart_payload') {
        try {
            $content = (string)($data['content'] ?? '');
            if (trim($content) === '') throw new Exception('Payload content is empty.');
            if (strlen($content) > 5 * 1024 * 1024) throw new Exception('Payload exceeds 5MB limit.');

            $rawExt = strtolower(preg_replace('/[^a-z0-9]/', '', (string)($data['ext'] ?? '')));
            $allowedExt = ['json', 'txt', 'md', 'csv', 'xml', 'sql', 'log'];
            if (!in_array($rawExt, $allowedExt, true)) {
                $dec = json_decode(trim($content), true);
                $rawExt = (json_last_error() === JSON_ERROR_NONE && is_array($dec)) ? 'json' : 'txt';
            }

            $relDir = 'temp/kickstart_uploads';
            $absDir = dirname(__DIR__) . '/' . $relDir;
            if (!is_dir($absDir) && !@mkdir($absDir, 0775, true)) {
                throw new Exception('Could not create temp/kickstart_uploads directory.');
            }
            $fname = 'ks_u' . (int)$userId . '_' . gmdate('Ymd_His') . '_' . bin2hex(random_bytes(3)) . '.' . $rawExt;
            $absPath = $absDir . '/' . $fname;
            if (@file_put_contents($absPath, $content) === false) {
                throw new Exception('Failed to write staged payload file.');
            }
            echo json_encode([
                'success' => true,
                'rel_path' => $relDir . '/' . $fname,
                'bytes' => strlen($content),
            ]);
        } catch (\Throwable $e) {
            echo json_encode(['error' => $e->getMessage()]);
        }
        exit;
    }
    try {
        if ($action === 'list_kickstarters') {
            echo json_encode([
                'success' => true,
                'kickstarters' => chattyFetchKickstarters($pdo, (int)$userId),
                'languages' => chattyFetchSystemLanguages($pdo),
            ]);
            exit;
        }
        if ($action === 'seed_kickstarters') {
            chattySeedDefaultKickstarters($pdo, (int)$userId, true);
            echo json_encode([
                'success' => true,
                'kickstarters' => chattyFetchKickstarters($pdo, (int)$userId),
                'languages' => chattyFetchSystemLanguages($pdo),
            ]);
            exit;
        }
        if ($action === 'save_kickstarter') {
            $ks = $data['kickstarter'] ?? [];
            $id = (int)($ks['id'] ?? 0);
            $title = trim((string)($ks['title'] ?? ''));
            $slug = preg_replace('/[^a-z0-9_-]/', '_', strtolower(trim((string)($ks['slug'] ?? ''))));
            if ($slug === '' && $title !== '') $slug = preg_replace('/[^a-z0-9_-]+/', '_', strtolower($title));
            $slug = trim($slug, '_') ?: ('kickstarter_' . time());
            $desc = trim((string)($ks['description'] ?? ''));
            $fields = is_array($ks['fields'] ?? null) ? $ks['fields'] : (json_decode((string)($ks['fields_json'] ?? '[]'), true) ?: []);
            $promptTpl = (string)($ks['prompt_template'] ?? '');
            $reqAgent = !isset($ks['requires_agent_mode']) || !empty($ks['requires_agent_mode']) ? 1 : 0;
            $isDefault = !empty($ks['is_default']) ? 1 : 0;
            $isEnabled = !isset($ks['is_enabled']) || !empty($ks['is_enabled']) ? 1 : 0;

            $i18nArr = null;
            if (isset($ks['i18n']) && is_array($ks['i18n'])) {
                $i18nArr = $ks['i18n'];
            } elseif (isset($ks['i18n_json']) && is_string($ks['i18n_json']) && trim($ks['i18n_json']) !== '') {
                $decI18n = json_decode($ks['i18n_json'], true);
                if (is_array($decI18n)) $i18nArr = $decI18n;
            }
            $i18nJson = ($i18nArr !== null && !empty($i18nArr)) ? json_encode($i18nArr, JSON_UNESCAPED_UNICODE) : null;

            if ($title === '') throw new Exception('Title is required.');
            if (trim($promptTpl) === '') throw new Exception('Prompt template is required.');

            if ($isDefault) {
                $pdo->prepare("UPDATE chatty_kickstarters SET is_default = 0 WHERE user_id = ?")->execute([$userId]);
            }

            $fieldsJson = json_encode(array_values($fields), JSON_UNESCAPED_UNICODE);
            if ($id > 0) {
                $pdo->prepare("
                    UPDATE chatty_kickstarters
                    SET slug=?, title=?, description=?, fields_json=?, prompt_template=?, i18n_json=?, requires_agent_mode=?, is_default=?, is_enabled=?
                    WHERE id=? AND user_id=?
                ")->execute([$slug, $title, $desc, $fieldsJson, $promptTpl, $i18nJson, $reqAgent, $isDefault, $isEnabled, $id, $userId]);
            } else {
                $pdo->prepare("
                    INSERT INTO chatty_kickstarters (user_id, slug, title, description, fields_json, prompt_template, i18n_json, requires_agent_mode, is_default, is_enabled, is_system)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0)
                ")->execute([$userId, $slug, $title, $desc, $fieldsJson, $promptTpl, $i18nJson, $reqAgent, $isDefault, $isEnabled]);
            }
            echo json_encode([
                'success' => true,
                'kickstarters' => chattyFetchKickstarters($pdo, (int)$userId),
                'languages' => chattyFetchSystemLanguages($pdo),
            ]);
            exit;
        }
        if ($action === 'toggle_kickstarter') {
            $id = (int)($data['id'] ?? 0);
            $pdo->prepare("UPDATE chatty_kickstarters SET is_enabled = NOT is_enabled WHERE id = ? AND user_id = ?")->execute([$id, $userId]);
            echo json_encode(['success' => true, 'kickstarters' => chattyFetchKickstarters($pdo, (int)$userId)]);
            exit;
        }
        if ($action === 'set_default_kickstarter') {
            $id = (int)($data['id'] ?? 0);
            $pdo->prepare("UPDATE chatty_kickstarters SET is_default = 0 WHERE user_id = ?")->execute([$userId]);
            $pdo->prepare("UPDATE chatty_kickstarters SET is_default = 1, is_enabled = 1 WHERE id = ? AND user_id = ?")->execute([$id, $userId]);
            echo json_encode(['success' => true, 'kickstarters' => chattyFetchKickstarters($pdo, (int)$userId)]);
            exit;
        }
        if ($action === 'delete_kickstarter') {
            $id = (int)($data['id'] ?? 0);
            $pdo->prepare("DELETE FROM chatty_kickstarters WHERE id = ? AND user_id = ?")->execute([$id, $userId]);
            echo json_encode(['success' => true, 'kickstarters' => chattyFetchKickstarters($pdo, (int)$userId)]);
            exit;
        }
    } catch (\Throwable $e) {
        echo json_encode(['error' => $e->getMessage()]);
        exit;
    }
}

// ── RECIPE CRUD ENDPOINTS (Shared RecipeEngine) ──────────────────────────
if (in_array($action, ['list_recipes', 'save_recipe', 'toggle_recipe', 'delete_recipe', 'sync_recipes'], true)) {
    try {
        $recipeEngine = new \App\Service\RecipeEngine();

        if ($action === 'list_recipes') {
            $recipes = $recipeEngine->listRecipes((int)$userId, false);
            echo json_encode(['success' => true, 'recipes' => $recipes]);
            exit;
        }
        if ($action === 'save_recipe') {
            $recipe = $recipeEngine->saveRecipe((int)$userId, $data['recipe'] ?? []);
            echo json_encode(['success' => true, 'recipe' => $recipe]);
            exit;
        }
        if ($action === 'toggle_recipe') {
            $recipe = $recipeEngine->toggleRecipe((int)$userId, (int)($data['id'] ?? 0));
            echo json_encode(['success' => true, 'recipe' => $recipe]);
            exit;
        }
        if ($action === 'delete_recipe') {
            $ok = $recipeEngine->deleteRecipe((int)$userId, (int)($data['id'] ?? 0));
            echo json_encode(['success' => $ok]);
            exit;
        }
        if ($action === 'sync_recipes') {
            $recipeEngine->syncSystemRecipes(true);
            $recipes = $recipeEngine->listRecipes((int)$userId, false);
            echo json_encode(['success' => true, 'recipes' => $recipes]);
            exit;
        }
    } catch (\Throwable $e) {
        echo json_encode(['error' => $e->getMessage()]);
        exit;
    }
}

// ── POLLINATIONS SPLIT BALANCE (QUEST VS PAID) ─────────────────────────────
if ($action === 'polli_balance') {
    $token = \App\Core\PollinationsAuthManager::readSavedToken();
    if ($token === '') {
        echo json_encode([
            'success' => true,
            'connected' => false,
            'reason' => 'missing_token',
        ]);
        exit;
    }

    $ch = curl_init('https://gen.pollinations.ai/account/balance');
    curl_setopt_array($ch, [
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . $token,
            'Accept: application/json',
        ],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 6,
        CURLOPT_CONNECTTIMEOUT => 4,
    ]);
    $raw = curl_exec($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr = curl_error($ch);
    curl_close($ch);

    if ($raw === false) {
        echo json_encode([
            'success' => false,
            'transient_error' => true,
            'error' => 'Balance check failed: ' . $curlErr,
        ]);
        exit;
    }

    if ($httpCode === 401 || $httpCode === 403) {
        echo json_encode([
            'success' => true,
            'connected' => false,
            'reason' => 'invalid_token',
            'http_code' => $httpCode,
        ]);
        exit;
    }

    $json = json_decode($raw, true);
    if ($httpCode < 200 || $httpCode >= 300 || !is_array($json)) {
        echo json_encode([
            'success' => false,
            'transient_error' => true,
            'error' => "Unexpected HTTP {$httpCode} from balance endpoint",
        ]);
        exit;
    }

    $keyBalance = (isset($json['balance']) && is_numeric($json['balance'])) ? (float)$json['balance'] : null;
    $ab = (isset($json['accountBalance']) && is_array($json['accountBalance'])) ? $json['accountBalance'] : null;
    $paid = ($ab && isset($ab['paid']) && is_numeric($ab['paid'])) ? (float)$ab['paid'] : null;
    $tier = ($ab && isset($ab['tier']) && is_numeric($ab['tier'])) ? (float)$ab['tier'] : null;
    $total = ($ab && isset($ab['total']) && is_numeric($ab['total'])) ? (float)$ab['total'] : null;

    // Best-effort /account/key lookup for pollenBudget / expiresAt
    $keyInfo = null;
    $chKey = curl_init('https://gen.pollinations.ai/account/key');
    curl_setopt_array($chKey, [
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . $token,
            'Accept: application/json',
        ],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 4,
        CURLOPT_CONNECTTIMEOUT => 3,
    ]);
    $rawKey = curl_exec($chKey);
    $keyHttp = (int)curl_getinfo($chKey, CURLINFO_HTTP_CODE);
    curl_close($chKey);
    if ($rawKey !== false && $keyHttp >= 200 && $keyHttp < 300) {
        $kj = json_decode($rawKey, true);
        if (is_array($kj)) {
            $rawBudget = $kj['pollenBudget'] ?? $kj['budget'] ?? $kj['remainingBudget'] ?? null;
            $keyInfo = [
                'pollen_budget' => is_numeric($rawBudget) ? (float)$rawBudget : null,
                'expires_at' => $kj['expiresAt'] ?? null,
                'type' => $kj['type'] ?? null,
            ];
        }
    }

    $effectivePaid = $paid;
    if ($keyBalance !== null) {
        $effectivePaid = ($effectivePaid !== null) ? min($effectivePaid, $keyBalance) : $keyBalance;
    }
    $isKeyCapped = ($keyBalance !== null && $total !== null && $keyBalance < ($total - 0.0001))
        || (!empty($keyInfo) && $keyInfo['pollen_budget'] !== null);

    echo json_encode([
        'success' => true,
        'connected' => true,
        'key_balance' => $keyBalance,
        'effective_paid' => $effectivePaid,
        'is_key_capped' => $isKeyCapped,
        'key_info' => $keyInfo,
        'has_account_breakdown' => ($ab !== null),
        'account_balance' => $ab !== null ? [
            'total' => $total,
            'tier'  => $tier,
            'paid'  => $paid,
        ] : null,
        'paid_available' => ($effectivePaid === null || $effectivePaid > 0),
    ]);
    exit;
}

// ── SET LANDING MODE ───────────────────────────────────────────────────────
if ($action === 'set_landing_mode') {
    $mode = persistLandingMode($pdo, (int)$userId, (string)($data['landing_mode'] ?? 'studio'));
    echo json_encode(['success' => true, 'landing_mode' => $mode]);
    exit;
}

// ── RECORD DIRECT KICKSTART LAUNCH ─────────────────────────────────────────
if ($action === 'record_kickstart_launch') {
    $sessionId = trim((string)($data['chat_session_id'] ?? ''));
    $runId     = (int)($data['run_id'] ?? 0);
    $wfId      = (int)($data['workflow_id'] ?? 0);
    $wfTitle   = trim((string)($data['workflow_title'] ?? ''));
    $runTitle  = trim((string)($data['run_title'] ?? ''));
    $ksTitle   = trim((string)($data['kickstarter_title'] ?? 'Kickstart'));

    if ($sessionId === '' || $runId <= 0) {
        echo json_encode(['error' => 'Missing session_id or run_id']);
        exit;
    }

    $defaultSessTitle = mb_substr("Run #{$runId}: " . ($wfTitle !== '' ? $wfTitle : ($runTitle !== '' ? $runTitle : "Workflow #{$wfId}")), 0, 80);

    $stCheck = $pdo->prepare("SELECT title FROM chatty_chat_sessions WHERE session_id = ? AND user_id = ?");
    $stCheck->execute([$sessionId, $userId]);
    $existingTitle = $stCheck->fetchColumn();

    if ($existingTitle === false) {
        $pdo->prepare("
            INSERT INTO chatty_chat_sessions (session_id, user_id, title, updated_at, is_generating)
            VALUES (?, ?, ?, NOW(), 0)
        ")->execute([$sessionId, $userId, $defaultSessTitle]);
    } else {
        $pdo->prepare("UPDATE chatty_chat_sessions SET updated_at = NOW() WHERE session_id = ? AND user_id = ?")
            ->execute([$sessionId, $userId]);
    }

    $summary = "🚀 **Workflow Started (Direct Launch)**\n\n"
        . "• **Preset:** {$ksTitle}\n"
        . "• **Workflow:** #{$wfId}" . ($wfTitle !== '' ? " — {$wfTitle}" : '') . "\n"
        . "• **Project Run:** #{$runId}" . ($runTitle !== '' ? " — {$runTitle}" : '') . "\n"
        . "• **Auto-Advance:** ON (driven by scheduler heartbeat)\n\n"
        . "Live progress is open in the **⚙ WTF** monitor above, and you can ask me about Run #{$runId} anytime.";

    $nowMs = (int)round(microtime(true) * 1000);
    $ins = $pdo->prepare("INSERT INTO chatty_conversation (user_id, session_id, role, content, ts) VALUES (?, ?, 'assistant', ?, ?)");
    $ins->execute([$userId, $sessionId, $summary, $nowMs]);
    $msgId = (int)$pdo->lastInsertId();

    echo json_encode([
        'success' => true,
        'session_title' => $existingTitle !== false ? $existingTitle : $defaultSessTitle,
        'is_new_session' => ($existingTitle === false),
        'message' => [
            'id' => $msgId,
            'role' => 'assistant',
            'content' => $summary,
            'tool_calls' => [],
            'tool_call_id' => null,
            'tool_name' => null,
            'ts' => $nowMs,
        ],
    ]);
    exit;
}

// ── LOAD STATE ─────────────────────────────────────────────────────────────
if ($action === 'load_state') {
    $stmt = $pdo->prepare("SELECT * FROM chatty_settings WHERE user_id = ?");
    $stmt->execute([$userId]);
    $globalSettings = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    
    $sessionKind = trim((string)($_GET['session_kind'] ?? $data['session_kind'] ?? 'chat'));
    if (!in_array($sessionKind, ['chat', 'studio_style', 'studio_story'], true)) $sessionKind = 'chat';
    $stmt = $pdo->prepare("SELECT session_id as id, title, updated_at FROM chatty_chat_sessions WHERE user_id = ? AND COALESCE(session_kind, 'chat') = ? ORDER BY updated_at DESC");
    $stmt->execute([$userId, $sessionKind]);
    $chatSessions = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    $currentSessionId = $chatSessions[0]['id'] ?? null;
    
    $sessSettingsRow = [];
    $isGenerating = false;
    $plan = null;
    if ($currentSessionId) {
        $stmt = $pdo->prepare("SELECT * FROM chatty_session_settings WHERE user_id = ? AND session_id = ?");
        $stmt->execute([$userId, $currentSessionId]);
        $sessSettingsRow = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

        $stmt = $pdo->prepare("SELECT is_generating, plan_json FROM chatty_chat_sessions WHERE session_id = ? AND user_id = ?");
        $stmt->execute([$currentSessionId, $userId]);
        $sessRow = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
        $isGenerating = (bool)($sessRow['is_generating'] ?? false);
        $plan = !empty($sessRow['plan_json']) ? (json_decode($sessRow['plan_json'], true) ?: null) : null;
    }
    
    $settings = [
        'model' => $sessSettingsRow['model'] ?? $globalSettings['model'] ?? 'openai',
        'fallback_model' => $sessSettingsRow['fallback_model'] ?? $globalSettings['fallback_model'] ?? '',
        'system_prompt' => $sessSettingsRow['system_prompt'] ?? $globalSettings['system_prompt'] ?? '',
        'mute_notifications' => (bool)($globalSettings['mute_notifications'] ?? false),
        'agent_mode' => (bool)($sessSettingsRow['agent_mode'] ?? $globalSettings['agent_mode'] ?? false),
        'tool_protocol' => $sessSettingsRow['tool_protocol'] ?? $globalSettings['tool_protocol'] ?? 'auto',
        'tool_profile' => $sessSettingsRow['tool_profile'] ?? $globalSettings['tool_profile'] ?? 'full',
        'tool_loading' => $sessSettingsRow['tool_loading'] ?? $globalSettings['tool_loading'] ?? 'manifest',
        'max_steps' => (int)($sessSettingsRow['max_steps'] ?? $globalSettings['max_steps'] ?? 15),
        'max_seconds' => (int)($sessSettingsRow['max_seconds'] ?? $globalSettings['max_seconds'] ?? 300),
        'audience_level' => normalizeAudienceLevel($sessSettingsRow['audience_level'] ?? $globalSettings['audience_level'] ?? 'creator'),
        'landing_mode' => resolveLandingMode($pdo, (int)$userId),
    ];
    
    $conversation = [];
    if ($currentSessionId) {
        $stmt = $pdo->prepare("SELECT * FROM chatty_conversation WHERE user_id = ? AND session_id = ? ORDER BY id ASC");
        $stmt->execute([$userId, $currentSessionId]);
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $conversation[] = formatConversationRow($row);
        }
    }

    echo json_encode([
        'success' => true,
        'state' => [
            'settings' => $settings,
            'chat_sessions' => $chatSessions,
            'chat_session_id' => $currentSessionId,
            'conversation' => $conversation,
            'plan' => $plan,
            'is_generating' => $isGenerating
        ]
    ]);
    exit;
}

// ── UNREAD NOTIFICATIONS ────────────────────────────────────────────────
if ($action === 'check_unread') {
    $stmt = $pdo->prepare("SELECT last_read_msg_id, mute_notifications FROM chatty_settings WHERE user_id = ?");
    $stmt->execute([$userId]);
    $set = $stmt->fetch(PDO::FETCH_ASSOC);
    
    $lastRead = (int)($set['last_read_msg_id'] ?? 0);
    $mute = (int)($set['mute_notifications'] ?? 0);

    if ($mute) {
        echo json_encode(['success' => true, 'unread' => 0]);
        exit;
    }
    
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM chatty_conversation WHERE user_id = ? AND role = 'assistant' AND id > ?");
    $stmt->execute([$userId, $lastRead]);
    $unreadCount = (int)$stmt->fetchColumn();

    echo json_encode(['success' => true, 'unread' => $unreadCount]);
    exit;
}

if ($action === 'mark_read') {
    $stmt = $pdo->prepare("SELECT MAX(id) FROM chatty_conversation WHERE user_id = ?");
    $stmt->execute([$userId]);
    $maxId = (int)$stmt->fetchColumn();
    
    if ($maxId > 0) {
        $stmt = $pdo->prepare("UPDATE chatty_settings SET last_read_msg_id = ? WHERE user_id = ?");
        $stmt->execute([$maxId, $userId]);
    }
    
    echo json_encode(['success' => true]);
    exit;
}

// ── LIST CHAT SESSIONS ──────────────────────────────────────────────────
if ($action === 'list_chat_sessions') {
    $page = max(1, (int)($_GET['page'] ?? $data['page'] ?? 1));
    $limit = max(1, (int)($_GET['limit'] ?? $data['limit'] ?? 20));
    $offset = ($page - 1) * $limit;

    $sessionKind = trim((string)($_GET['session_kind'] ?? $data['session_kind'] ?? 'chat'));
    if (!in_array($sessionKind, ['chat', 'studio_style', 'studio_story'], true)) $sessionKind = 'chat';
    $countStmt = $pdo->prepare("SELECT COUNT(*) FROM chatty_chat_sessions WHERE user_id = ? AND COALESCE(session_kind, 'chat') = ?");
    $countStmt->execute([$userId, $sessionKind]);
    $total = (int)$countStmt->fetchColumn();

    $stmt = $pdo->prepare("SELECT session_id as id, title, updated_at FROM chatty_chat_sessions WHERE user_id = ? AND COALESCE(session_kind, 'chat') = ? ORDER BY updated_at DESC LIMIT ? OFFSET ?");
    $stmt->bindValue(1, $userId, PDO::PARAM_INT);
    $stmt->bindValue(2, $sessionKind, PDO::PARAM_STR);
    $stmt->bindValue(3, $limit, PDO::PARAM_INT);
    $stmt->bindValue(4, $offset, PDO::PARAM_INT);
    $stmt->execute();
    $chatSessions = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode([
        'success' => true,
        'chat_sessions' => $chatSessions,
        'page' => $page,
        'limit' => $limit,
        'total' => $total,
        'total_pages' => max(1, (int)ceil($total / $limit)),
    ]);
    exit;
}

// ── LOAD SPECIFIC CHAT ──────────────────────────────────────────────────
if ($action === 'load_chat') {
    $sessionId = $_GET['session_id'] ?? '';
    
    $stmt = $pdo->prepare("SELECT * FROM chatty_conversation WHERE user_id = ? AND session_id = ? ORDER BY id ASC");
    $stmt->execute([$userId, $sessionId]);
    $conversation = [];
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $conversation[] = formatConversationRow($row);
    }
    
    $stmt = $pdo->prepare("SELECT * FROM chatty_session_settings WHERE user_id = ? AND session_id = ?");
    $stmt->execute([$userId, $sessionId]);
    $sessSettingsRow = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    
    $stmt = $pdo->prepare("SELECT * FROM chatty_settings WHERE user_id = ?");
    $stmt->execute([$userId]);
    $globalSettings = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    
    $settings = [
        'model' => $sessSettingsRow['model'] ?? $globalSettings['model'] ?? 'openai',
        'fallback_model' => $sessSettingsRow['fallback_model'] ?? $globalSettings['fallback_model'] ?? '',
        'system_prompt' => $sessSettingsRow['system_prompt'] ?? $globalSettings['system_prompt'] ?? '',
        'agent_mode' => (bool)($sessSettingsRow['agent_mode'] ?? $globalSettings['agent_mode'] ?? false),
        'tool_protocol' => $sessSettingsRow['tool_protocol'] ?? $globalSettings['tool_protocol'] ?? 'auto',
        'tool_profile' => $sessSettingsRow['tool_profile'] ?? $globalSettings['tool_profile'] ?? 'full',
        'tool_loading' => $sessSettingsRow['tool_loading'] ?? $globalSettings['tool_loading'] ?? 'manifest',
        'max_steps' => (int)($sessSettingsRow['max_steps'] ?? $globalSettings['max_steps'] ?? 15),
        'max_seconds' => (int)($sessSettingsRow['max_seconds'] ?? $globalSettings['max_seconds'] ?? 300),
        'audience_level' => normalizeAudienceLevel($sessSettingsRow['audience_level'] ?? $globalSettings['audience_level'] ?? 'creator'),
        'generator_config_id' => $sessSettingsRow['generator_config_id'] ?? null,
    ];

    $stmt = $pdo->prepare("SELECT is_generating, plan_json FROM chatty_chat_sessions WHERE session_id = ? AND user_id = ?");
    $stmt->execute([$sessionId, $userId]);
    $sessRow = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    $isGenerating = (bool)($sessRow['is_generating'] ?? false);
    $plan = !empty($sessRow['plan_json']) ? (json_decode($sessRow['plan_json'], true) ?: null) : null;

    $polliPayload = null;
    if (!empty($_GET['include_polli']) && $sessionId !== '') {
        try {
            require_once dirname(__DIR__) . '/src/Service/PolliTelemetry.php';
            $tel = \App\Service\PolliTelemetry::getInstance();
            $tel->syncIfStale(20);
            $mrIds = chattyExtractMapRunIdsForSession($pdo, (int)$userId, (string)$sessionId);
            $polliPayload = $tel->getChatSessionBreakdown((string)$sessionId, $mrIds);
        } catch (\Throwable $e) {}
    }

    echo json_encode([
        'success' => true,
        'conversation' => $conversation,
        'settings' => $settings,
        'plan' => $plan,
        'is_generating' => $isGenerating,
        'polli' => $polliPayload,
    ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

// ── STOP WAITING / CANCEL GENERATION ────────────────────────────────────
if ($action === 'stop_waiting') {
    $sessionId = $data['chat_session_id'] ?? $_GET['chat_session_id'] ?? '';
    if ($sessionId) {
        $pdo->prepare("UPDATE chatty_chat_sessions SET is_generating = 0 WHERE session_id = ? AND user_id = ?")
            ->execute([$sessionId, $userId]);
    }
    echo json_encode(['success' => true]);
    exit;
}

// ── SAVE SETTINGS ───────────────────────────────────────────────────────
if ($action === 'save_settings') {
    $s = $data['settings'] ?? [];
    $sessionId = $data['chat_session_id'] ?? '';
    $agentMode = !empty($s['agent_mode']) ? 1 : 0;
    $toolProtocol = normalizeToolProtocol($s['tool_protocol'] ?? 'auto');
    $toolProfile = normalizeToolProfile($s['tool_profile'] ?? 'full');
    $toolLoading = normalizeToolLoading($s['tool_loading'] ?? 'manifest');
    $maxSteps = max(1, min(200, (int)($s['max_steps'] ?? 15)));
    $maxSeconds = max(10, min(3600, (int)($s['max_seconds'] ?? 300)));
    $audienceLevel = normalizeAudienceLevel($s['audience_level'] ?? 'creator');
    $fallbackModel = trim((string)($s['fallback_model'] ?? ''));
    
    if ($sessionId) {
        $stmt = $pdo->prepare("
            INSERT INTO chatty_session_settings (session_id, user_id, model, fallback_model, system_prompt, agent_mode, tool_protocol, tool_profile, tool_loading, max_steps, max_seconds, audience_level)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE 
            model=VALUES(model), fallback_model=VALUES(fallback_model), system_prompt=VALUES(system_prompt),
            agent_mode=VALUES(agent_mode), tool_protocol=VALUES(tool_protocol), tool_profile=VALUES(tool_profile), tool_loading=VALUES(tool_loading),
            max_steps=VALUES(max_steps), max_seconds=VALUES(max_seconds), audience_level=VALUES(audience_level)
        ");
        $stmt->execute([
            $sessionId, $userId, $s['model'] ?? 'openai', $fallbackModel, $s['system_prompt'] ?? '',
            $agentMode, $toolProtocol, $toolProfile, $toolLoading, $maxSteps, $maxSeconds, $audienceLevel
        ]);
    }
    
    $stmt = $pdo->prepare("
        INSERT INTO chatty_settings (user_id, model, fallback_model, system_prompt, mute_notifications, agent_mode, tool_protocol, tool_profile, tool_loading, max_steps, max_seconds, audience_level)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE 
        model=VALUES(model), fallback_model=VALUES(fallback_model), system_prompt=VALUES(system_prompt), mute_notifications=VALUES(mute_notifications),
        agent_mode=VALUES(agent_mode), tool_protocol=VALUES(tool_protocol), tool_profile=VALUES(tool_profile), tool_loading=VALUES(tool_loading),
        max_steps=VALUES(max_steps), max_seconds=VALUES(max_seconds), audience_level=VALUES(audience_level)
    ");
    $stmt->execute([
        $userId, $s['model'] ?? 'openai', $fallbackModel, $s['system_prompt'] ?? '', (int)($s['mute_notifications'] ?? 0),
        $agentMode, $toolProtocol, $toolProfile, $toolLoading, $maxSteps, $maxSeconds, $audienceLevel
    ]);
    if (!empty($s['landing_mode'])) {
        persistLandingMode($pdo, (int)$userId, (string)$s['landing_mode']);
    }
    echo json_encode(['success' => true]);
    exit;
}

// ── RENAME CHAT ─────────────────────────────────────────────────────────
if ($action === 'rename_chat') {
    $sessionId = $data['session_id'] ?? '';
    $title = $data['title'] ?? '';
    if ($sessionId && $title) {
        $pdo->prepare("UPDATE chatty_chat_sessions SET title = ? WHERE session_id = ? AND user_id = ?")
            ->execute([$title, $sessionId, $userId]);
    }
    echo json_encode(['success' => true]);
    exit;
}

// ── DELETE CHAT ─────────────────────────────────────────────────────────
if ($action === 'delete_chat') {
    $sessionId = $data['session_id'] ?? '';
    $pdo->prepare("DELETE FROM chatty_chat_sessions WHERE user_id = ? AND session_id = ?")->execute([$userId, $sessionId]);
    $pdo->prepare("DELETE FROM chatty_conversation WHERE user_id = ? AND session_id = ?")->execute([$userId, $sessionId]);
    $pdo->prepare("DELETE FROM chatty_session_settings WHERE user_id = ? AND session_id = ?")->execute([$userId, $sessionId]);
    echo json_encode(['success' => true]);
    exit;
}

// ── BRANCH CHAT ─────────────────────────────────────────────────────────
if ($action === 'branch_chat') {
    $oldSessionId = $data['old_session_id'] ?? '';
    $newSessionId = $data['new_session_id'] ?? '';
    $msgId = $data['msg_id'] ?? 0;
    
    if (!$oldSessionId || !$newSessionId || !$msgId) {
        echo json_encode(['error' => 'Missing parameters']);
        exit;
    }
    
    $stmt = $pdo->prepare("SELECT title, plan_json FROM chatty_chat_sessions WHERE session_id = ? AND user_id = ?");
    $stmt->execute([$oldSessionId, $userId]);
    $oldSess = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    $title = ($oldSess['title'] ?? 'Branched Chat') . ' (Branch)';
    
    $stmt = $pdo->prepare("INSERT INTO chatty_chat_sessions (session_id, user_id, title, plan_json, updated_at, is_generating) VALUES (?, ?, ?, ?, NOW(), 0)");
    $stmt->execute([$newSessionId, $userId, $title, $oldSess['plan_json'] ?? null]);
    
    $stmt = $pdo->prepare("INSERT INTO chatty_conversation (user_id, session_id, role, content, tool_calls_json, tool_call_id, tool_name, ts) SELECT user_id, ?, role, content, tool_calls_json, tool_call_id, tool_name, ts FROM chatty_conversation WHERE session_id = ? AND user_id = ? AND id <= ? ORDER BY id ASC");
    $stmt->execute([$newSessionId, $oldSessionId, $userId, $msgId]);
    
    $stmt = $pdo->prepare("INSERT INTO chatty_session_settings (session_id, user_id, model, system_prompt, agent_mode, tool_protocol, tool_profile, tool_loading, max_steps, max_seconds, audience_level) SELECT ?, user_id, model, system_prompt, agent_mode, tool_protocol, tool_profile, tool_loading, max_steps, max_seconds, audience_level FROM chatty_session_settings WHERE session_id = ? AND user_id = ?");
    $stmt->execute([$newSessionId, $oldSessionId, $userId]);
    
    echo json_encode(['success' => true]);
    exit;
}

// ── DELETE MESSAGE ──────────────────────────────────────────────────────
if ($action === 'delete_msg') {
    $msgId = $data['msg_id'] ?? 0;
    $sessionId = $data['chat_session_id'] ?? '';
    
    if (!$msgId || !$sessionId) {
        echo json_encode(['error' => 'Missing parameters']);
        exit;
    }
    
    $pdo->prepare("DELETE FROM chatty_conversation WHERE id = ? AND session_id = ? AND user_id = ?")->execute([$msgId, $sessionId, $userId]);
    $pdo->prepare("UPDATE chatty_chat_sessions SET is_generating = 0 WHERE session_id = ? AND user_id = ?")->execute([$sessionId, $userId]);
    
    echo json_encode(['success' => true]);
    exit;
}

// ── RETRY MESSAGE ───────────────────────────────────────────────────────
if ($action === 'retry_message') {
    $sessionId = $data['chat_session_id'] ?? '';
    $msgId = (int)($data['msg_id'] ?? 0);

    if (!$sessionId || !$msgId) {
        echo json_encode(['error' => 'Missing session or message id']);
        exit;
    }

    $pdo->prepare("DELETE FROM chatty_conversation WHERE session_id = ? AND user_id = ? AND id > ?")->execute([$sessionId, $userId, $msgId]);
    $pdo->prepare("UPDATE chatty_chat_sessions SET is_generating = 1, updated_at = NOW() WHERE session_id = ? AND user_id = ?")
        ->execute([$sessionId, $userId]);

    $pyapiUrl = rtrim($GLOBALS['WORDNET_PYAPI_URL'] ?? 'http://127.0.0.1:8009', '/');
    $ch = curl_init($pyapiUrl . '/aiprovider/chatty_bg');
    curl_setopt($ch, CURLOPT_POST, 1);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode([
        'session_id' => $sessionId,
        'user_id' => $userId
    ]));
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 5);
    curl_exec($ch);
    curl_close($ch);

    echo json_encode(['success' => true, 'status' => 'processing']);
    exit;
}

// ── EXPORT CHAT ─────────────────────────────────────────────────────────
if ($action === 'export_chat') {
    $sessionId = $_GET['chat_session_id'] ?? $data['chat_session_id'] ?? '';
    if (!$sessionId) {
        echo json_encode(['error' => 'Missing chat_session_id']);
        exit;
    }

    $stmt = $pdo->prepare("SELECT title FROM chatty_chat_sessions WHERE session_id = ? AND user_id = ?");
    $stmt->execute([$sessionId, $userId]);
    $title = $stmt->fetchColumn() ?: 'Untitled Chat';

    $output = "CHATTY EXPORT\n";
    $output .= "Session ID: " . $sessionId . "\n";
    $output .= "Title: " . $title . "\n\n";
    $output .= "--- CONVERSATION LOG ---\n\n";

    $stmt = $pdo->prepare("SELECT role, content, tool_calls_json, tool_name FROM chatty_conversation WHERE user_id = ? AND session_id = ? ORDER BY id ASC");
    $stmt->execute([$userId, $sessionId]);
    
    while ($msg = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $role = strtoupper($msg['role']);
        if ($role === 'TOOL') {
            $role = 'TOOL:' . strtoupper((string)($msg['tool_name'] ?? 'unknown'));
        }
        $text = (string)($msg['content'] ?? '');
        if (!empty($msg['tool_calls_json'])) {
            $text .= ($text !== '' ? "\n" : '') . "[TOOL_CALLS]: " . $msg['tool_calls_json'];
        }
        $output .= "[{$role}]:\n{$text}\n\n";
    }

    echo json_encode(['success' => true, 'export_text' => $output]);
    exit;
}

// ── SEND MESSAGE (DYNAMIC MODEL CHAT) ───────────────────────────────────
if ($action === 'send_message') {
    $sessionId = $data['chat_session_id'] ?? '';
    $message = $data['message'] ?? '';
    $settings = $data['settings'] ?? [];
    
    if (!$sessionId || trim($message) === '') {
        echo json_encode(['error' => 'Missing session or message']);
        exit;
    }

    $nowMs = (int)round(microtime(true) * 1000);
    
    $stmt = $pdo->prepare("INSERT INTO chatty_conversation (user_id, session_id, role, content, ts) VALUES (?, ?, 'user', ?, ?)");
    $stmt->execute([$userId, $sessionId, $message, $nowMs]);
    $userMsgId = $pdo->lastInsertId();
    
    $agentMode = !empty($settings['agent_mode']) ? 1 : 0;
    $toolProtocol = normalizeToolProtocol($settings['tool_protocol'] ?? 'auto');
    $toolProfile = normalizeToolProfile($settings['tool_profile'] ?? 'full');
    $toolLoading = normalizeToolLoading($settings['tool_loading'] ?? 'manifest');
    $maxSteps = max(1, min(200, (int)($settings['max_steps'] ?? 15)));
    $maxSeconds = max(10, min(3600, (int)($settings['max_seconds'] ?? 300)));
    $audienceLevel = normalizeAudienceLevel($settings['audience_level'] ?? 'creator');
    $fallbackModel = trim((string)($settings['fallback_model'] ?? ''));
    $generatorConfigId = trim((string)($settings['generator_config_id'] ?? ''));
    if ($generatorConfigId !== '') {
        \App\Service\StudioHelperService::ensureDefaultGeneratorConfigs($pdo);
    }
    $sessionKind = trim((string)($data['session_kind'] ?? $settings['session_kind'] ?? 'chat'));
    if (!in_array($sessionKind, ['chat', 'studio_style', 'studio_story'], true)) {
        $sessionKind = 'chat';
    }

    $stmt = $pdo->prepare("
        INSERT INTO chatty_session_settings (session_id, user_id, model, fallback_model, system_prompt, generator_config_id, agent_mode, tool_protocol, tool_profile, tool_loading, max_steps, max_seconds, audience_level)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE 
        model=VALUES(model), fallback_model=VALUES(fallback_model), system_prompt=VALUES(system_prompt),
        generator_config_id=COALESCE(VALUES(generator_config_id), generator_config_id),
        agent_mode=VALUES(agent_mode), tool_protocol=VALUES(tool_protocol), tool_profile=VALUES(tool_profile), tool_loading=VALUES(tool_loading),
        max_steps=VALUES(max_steps), max_seconds=VALUES(max_seconds), audience_level=VALUES(audience_level)
    ");
    $stmt->execute([
        $sessionId, $userId, $settings['model'] ?? 'openai', $fallbackModel, $settings['system_prompt'] ?? '',
        $generatorConfigId !== '' ? $generatorConfigId : null,
        $agentMode, $toolProtocol, $toolProfile, $toolLoading, $maxSteps, $maxSeconds, $audienceLevel
    ]);

    $stmt = $pdo->prepare("SELECT COUNT(*) FROM chatty_conversation WHERE user_id = ? AND session_id = ?");
    $stmt->execute([$userId, $sessionId]);
    if ($stmt->fetchColumn() == 1) {
        $titleRaw = preg_replace('/=== FILE:.*?===.*?====================/s', '', $message);
        $titleRaw = trim($titleRaw);
        if ($titleRaw === '') $titleRaw = 'File Upload';
        $title = mb_substr($titleRaw, 0, 40);
        
        $stmt = $pdo->prepare("
            INSERT INTO chatty_chat_sessions (session_id, user_id, title, session_kind, updated_at, is_generating)
            VALUES (?, ?, ?, ?, NOW(), 1)
            ON DUPLICATE KEY UPDATE title=VALUES(title), session_kind=VALUES(session_kind), is_generating=1
        ");
        $stmt->execute([$sessionId, $userId, $title, $sessionKind]);
    } else {
        $pdo->prepare("UPDATE chatty_chat_sessions SET updated_at = NOW(), is_generating = 1 WHERE session_id = ? AND user_id = ?")
            ->execute([$sessionId, $userId]);
    }

    $pyapiUrl = rtrim($GLOBALS['WORDNET_PYAPI_URL'] ?? 'http://127.0.0.1:8009', '/');
    $ch = curl_init($pyapiUrl . '/aiprovider/chatty_bg');
    curl_setopt($ch, CURLOPT_POST, 1);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode([
        'session_id' => $sessionId,
        'user_id' => $userId
    ]));
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    curl_setopt($ch, CURLOPT_IPRESOLVE, CURL_IPRESOLVE_V4);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 8);
    $pyResp = curl_exec($ch);
    $pyCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $pyErr = curl_error($ch);
    curl_close($ch);

    if ($pyResp === false || $pyCode < 200 || $pyCode >= 300) {
        $pdo->prepare("UPDATE chatty_chat_sessions SET is_generating = 0 WHERE session_id = ? AND user_id = ?")->execute([$sessionId, $userId]);
        echo json_encode(['error' => 'Failed to reach PyAPI background service: ' . ($pyErr ?: "HTTP {$pyCode}")]);
        exit;
    }

    echo json_encode([
        'success' => true,
        'user_msg_id' => $userMsgId,
        'status' => 'processing'
    ]);
    exit;
}

// ── STUDIO POLLINATIONS TTS (ASYNC VIA PYAPI + TEMP MP3 GC) ─────────────
if ($action === 'tts_request') {
    try {
        $rawText = (string)($data['text'] ?? '');
        $ttsChatSessionId = trim((string)($data['chat_session_id'] ?? ''));
        $lang = strtolower(substr(trim((string)($data['lang'] ?? 'en')), 0, 2)) ?: 'en';
        $rawVoice = preg_replace('/[^a-zA-Z0-9_-]/', '', strtolower(trim((string)($data['voice'] ?? 'auto')))) ?: 'auto';
        $rawModel = trim((string)($data['model'] ?? 'auto')) ?: 'auto';

        $cleanText = \App\Service\StudioHelperService::cleanTextForSpeech($rawText);
        if ($cleanText === '') {
            echo json_encode(['error' => 'No speakable text found.']);
            exit;
        }

        $svc = new \App\Service\StudioHelperService($pdo);
        $svc->gcTtsCache();
        $target = $svc->resolveTtsTarget($lang, $rawModel, $rawVoice);
        $model = $target['model'];
        $voice = $target['voice'];

        $cacheKey = $svc->computeTtsCacheKey($cleanText, $voice, $model, $lang);
        if ($svc->getCachedTtsPath($cacheKey) !== null) {
            echo json_encode([
                'success' => true,
                'status' => 'done',
                'cached' => true,
                'cache_key' => $cacheKey,
                'model' => $model,
                'voice' => $voice,
                'audio_url' => '/chatty_api.php?action=tts_audio&key=' . $cacheKey,
            ]);
            exit;
        }

        $jobKey = bin2hex(random_bytes(12));
        $jobFile = $svc->getTtsCacheDir() . "/job_{$jobKey}.json";
        @file_put_contents($jobFile, json_encode([
            'job_key' => $jobKey,
            'user_id' => (int)$userId,
            'status' => 'running',
            'text' => $cleanText,
            'chat_session_id' => $ttsChatSessionId,
            'lang' => $lang,
            'voice' => $voice,
            'model' => $model,
            'created_at' => time(),
        ], JSON_UNESCAPED_UNICODE));

        $pyapiUrl = rtrim($GLOBALS['WORDNET_PYAPI_URL'] ?? 'http://127.0.0.1:8009', '/');
        $ch = curl_init($pyapiUrl . '/aiprovider/tts_bg');
        curl_setopt($ch, CURLOPT_POST, 1);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode(['job_key' => $jobKey, 'user_id' => (int)$userId]));
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
        curl_setopt($ch, CURLOPT_IPRESOLVE, CURL_IPRESOLVE_V4);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 6);
        $pyResp = curl_exec($ch);
        $pyCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($pyResp === false || $pyCode < 200 || $pyCode >= 300) {
            // Resilient async fallback if PyAPI hasn't auto-reloaded yet
            $runner = dirname(__DIR__) . '/bash/studio_tts_bg_runner.php';
            $phpBin = (defined('PHP_BINDIR') && is_executable(PHP_BINDIR . '/php')) ? (PHP_BINDIR . '/php') : 'php';
            $ttsLog = dirname(__DIR__) . '/temp/studio_tts.log';
            $cmd = 'nohup ' . escapeshellarg($phpBin) . ' ' . escapeshellarg($runner) . ' ' . escapeshellarg($jobKey) . ' ' . (int)$userId . ' >> ' . escapeshellarg($ttsLog) . ' 2>&1 < /dev/null &';
            @shell_exec($cmd);
        }

        echo json_encode([
            'success' => true,
            'status' => 'processing',
            'job_key' => $jobKey,
        ]);
    } catch (\Throwable $e) {
        echo json_encode(['error' => $e->getMessage()]);
    }
    exit;
}

if ($action === 'tts_poll') {
    $jobKey = preg_replace('/[^a-f0-9]/', '', (string)($_GET['job_key'] ?? $data['job_key'] ?? ''));
    if ($jobKey === '') {
        echo json_encode(['error' => 'Missing job_key']);
        exit;
    }
    $svc = new \App\Service\StudioHelperService($pdo);
    $jobFile = $svc->getTtsCacheDir() . "/job_{$jobKey}.json";
    if (!is_file($jobFile)) {
        echo json_encode(['error' => 'TTS job not found or expired.']);
        exit;
    }
    $job = json_decode((string)@file_get_contents($jobFile), true);
    if (!is_array($job) || (int)($job['user_id'] ?? 0) !== (int)$userId) {
        echo json_encode(['error' => 'Unauthorized TTS job.']);
        exit;
    }
    $status = (string)($job['status'] ?? 'running');
    $createdAt = (int)($job['created_at'] ?? 0);
    if ($status === 'running' && $createdAt > 0 && (time() - $createdAt) > 65) {
        $status = 'failed';
        $job['status'] = 'failed';
        $job['error'] = 'TTS worker timed out or did not start (check temp/studio_tts.log).';
        @file_put_contents($jobFile, json_encode($job, JSON_UNESCAPED_UNICODE));
    }
    $out = ['success' => true, 'status' => $status];
    if ($status === 'done' && !empty($job['cache_key'])) {
        $out['cache_key'] = $job['cache_key'];
        $out['audio_url'] = '/chatty_api.php?action=tts_audio&key=' . $job['cache_key'];
    } elseif ($status === 'failed') {
        $out['error'] = $job['error'] ?? 'TTS failed';
    }
    echo json_encode($out);
    exit;
}

if ($action === 'tts_audio') {
    $key = preg_replace('/[^a-f0-9]/', '', (string)($_GET['key'] ?? ''));
    $svc = new \App\Service\StudioHelperService($pdo);
    $path = $svc->getCachedTtsPath($key);
    if (!$path) {
        http_response_code(404);
        header('Content-Type: application/json');
        echo json_encode(['error' => 'Audio file expired or not found']);
        exit;
    }
    $size = filesize($path);
    header('Content-Type: audio/mpeg');
    header('Content-Length: ' . $size);
    header('Accept-Ranges: bytes');
    header('Cache-Control: private, max-age=300');
    readfile($path);
    exit;
}

if ($action === 'tts_gc') {
    $svc = new \App\Service\StudioHelperService($pdo);
    $deleted = $svc->gcTtsCache();
    echo json_encode(['success' => true, 'deleted' => $deleted]);
    exit;
}

if ($action === 'get_session_polli_requests') {
    $sessionId = trim((string)($_GET['session_id'] ?? $data['session_id'] ?? ''));
    require_once dirname(__DIR__) . '/src/Service/PolliTelemetry.php';
    $tel = \App\Service\PolliTelemetry::getInstance();
    if (!empty($_GET['sync']) || !empty($data['sync'])) {
        $tel->syncIfStale(15);
    }
    $mrIds = $sessionId !== '' ? chattyExtractMapRunIdsForSession($pdo, (int)$userId, $sessionId) : [];
    echo json_encode(['success' => true] + $tel->getChatSessionBreakdown($sessionId, $mrIds), JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

if ($action === 'sync_polli_usage') {
    require_once dirname(__DIR__) . '/src/Service/PolliTelemetry.php';
    $tel = \App\Service\PolliTelemetry::getInstance();
    $syncRes = $tel->syncUsage(true, 500);
    $sessionId = trim((string)($_GET['session_id'] ?? $data['session_id'] ?? ''));
    $mrIds = $sessionId !== '' ? chattyExtractMapRunIdsForSession($pdo, (int)$userId, $sessionId) : [];
    $breakdown = $sessionId !== '' ? $tel->getChatSessionBreakdown($sessionId, $mrIds) : null;
    echo json_encode(['success' => true, 'sync' => $syncRes, 'breakdown' => $breakdown], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

echo json_encode(['error' => 'Unknown action']);
