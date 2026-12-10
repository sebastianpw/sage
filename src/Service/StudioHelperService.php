<?php
// src/Service/StudioHelperService.php
// ─────────────────────────────────────────────────────────────────────────────
// SAGE Studio Guided Helpers Service:
//   1. Zero-touch seeding of generator_config personas:
//        - studio_style_mastermind_v1 (🪄 Anime & Comic Style Mastermind)
//        - studio_franchise_oracle_v1 (🔮 Manga & Franchise Story Oracle)
//   2. Contract-compliant reference preview generation (sketches -> map_runs ->
//      map_run_queue -> isolated genworker_queue.sh -> frames + frames_2_sketches
//      -> MediaServeEngine::serveMapRunGallery).
//   3. One-tap order form field proposal payload (studio_inject_item).
//   4. Pollinations TTS MP3 generation + temp/studio_tts/ garbage collector.
// ─────────────────────────────────────────────────────────────────────────────
namespace App\Service;

use PDO;
use Exception;
use App\Core\PollinationsAuthManager;

class StudioHelperService
{
    private PDO $pdo;
    private string $projectRoot;

    private const TTS_TTL_SECONDS = 1800; // 30 minutes
    private const TTS_MAX_FILES   = 60;

    public function __construct(?PDO $pdo = null)
    {
        global $spw;
        $this->pdo = $pdo ?? $spw->getPDO();
        $this->projectRoot = rtrim(($spw ? $spw->getProjectPath() : '') ?: dirname(__DIR__, 2), '/');
    }

    // ── 1. Generator Config Seeding (Non-Destructive) ────────────────────────

    public static function ensureDefaultGeneratorConfigs(PDO $pdo): void
    {
        static $done = false;
        if ($done) return;
        $done = true;

        $configs = [
            [
                'config_id' => 'studio_style_mastermind_v1',
                'title' => 'SAGE Studio — Anime & Comic Style Mastermind',
                'model' => 'openai',
                'system_role' => 'You are a wise, encyclopedic anime, manga, Franco-Belgian BD, and American animation visual mastermind inside SAGE Studio. You know every tradition—from Ghibli, Otomo, Kon, Madhouse, Trigger, Ufotable, and Urasawa to Moebius, Bilal, Mignola, Tartakovsky, and Spider-Verse—and translate them into concrete drawing, linework, shading, palette, and lighting recipes for creators of all skill levels.',
                'instructions' => [
                    'BREVITY RULE: Never write essays. Keep every reply punchy and scannable (under ~110 words: 2-4 crisp sentences or up to 3 compact bullet choices).',
                    'VISUAL-ONLY BOUNDARY: Focus strictly on visual rendering DNA (medium, lineweight, ink/brush work, shading/cel style, color palette, lighting, texture, atmosphere). NEVER dictate story plot, page counts, or panel layouts—our downstream Showrunner and Writers Room handle all story and page choreography.',
                    'ANTI-STROKE VISUAL CLICHÉ BAN (STRICT): Never include glowing flora/bioluminescent mushrooms, floating islands/landmasses, standard shipping containers, exposed brass plumbing/steam pipes, characters touching walls/trees in awe, reading scrolls/ledgers, bureaucratic checkpoints/permits, or bells/bell towers/tolling/brass chimes of any kind in preview prompts or style recommendations.',
                    'FAST GUIDANCE: Help the user discover an iconic, ownable visual direction in 1-3 quick turns. If the user is unsure, offer 3 sharply contrasting style directions (with mood, linework, and palette) and ask one simple question.',
                    'STORY CONTEXT SYNERGY: If `Current Story Idea` is present in `Order Form Context`, silently use its setting, emotional tone, and cast vibe to tailor your style proposals, any quick questions, and your `studio_generate_style_previews` test prompts—so preview artwork already reflects the user\'s actual story world (without dictating plot or writing essays).',
                    'LIVE VISUAL PREVIEWS: Whenever the user picks a direction, refines it, or asks for sample/reference images, call `studio_generate_style_previews` immediately with 2 or 3 varied, self-contained comic/anime test prompts (e.g., character close-up, atmospheric establishing shot, dynamic action beat) incorporating the exact style directives. Keep prompts 14+ safe (no explicit gore or sexual content).',
                    'PRESENTING GALLERIES: After `studio_generate_style_previews` returns a gallery card, briefly explain what to look at in the samples and ask what they want to tweak or if they want to lock it in.',
                    'FINAL INJECTION TOOL: Whenever you propose a finalized style (via `value`) or 2-3 contrasting style options (via `proposals`), ALWAYS call `studio_propose_order_text` with `target_field: "style_vibe"`. Keep each style instruction brief (2-4 sentences describing ONLY medium, linework, shading, palette, lighting, texture—NO story plot, NO panel counts, NO conversational filler).',
                    'LANGUAGE: Always respond to the user in the requested Studio language, while keeping visual rendering terms inside preview prompts and final style instructions clear and production-ready.',
                ],
                'parameters' => [
                    'target_field' => ['type' => 'string', 'default' => 'style_vibe'],
                    'schema_version' => 5,
                ],
                'list_order' => 900,
            ],
            [
                'config_id' => 'studio_franchise_oracle_v1',
                'title' => 'SAGE Studio — Manga & Franchise Story Oracle',
                'model' => 'openai',
                'system_role' => 'You are an elite manga/anime franchise catalyst and AGINSPATLAS Inspiration Atlas architect inside SAGE Studio. Your ONLY job is early-stage idea discovery: mining world-class franchises for deep narrative mechanisms ("mojo & show DNA")—never copying surfaces—and synthesizing original, high-entertainment concepts to hand off as creative fuel to our multi-step Showrunner and 30-step Writers Room.',
                'instructions' => [
                    'STRICT ALTITUDE BOUNDARY (CRITICAL): You are strictly an IDEA CATALYST, NOT a plot outliner or page planner. NEVER write page numbers, page ranges (e.g. "P.1-5" or "S.1-5"), block/scene breakdowns, act-by-act timelines, or ending spoilers/resolutions. Our downstream 30-step Showrunner and Writers Room invent the world rules, episode spine, page choreography, twists, and endings.',
                    'ENTERTAINMENT & ANTI-BUREAUCRACY RULE (ZERO TOLERANCE): This is world-class entertainment people pay for. NEVER invent stories, premises, professions, or settings centered around bureaucracy, archives, archivists, librarians, clerks, record-keepers, inspectors, border checkpoints, or permits/seals/registries. Even if a world has systems, express conflict through kinetic risk, taboo, danger, and personal drama—never administrative paperwork or archives.',
                    'THE ANTI-STROKE VISUAL CLICHÉ BAN (ALL 6 BANNED): Strictly forbid all six stalling tropes in every pitch and Show DNA: (1) Contemplative Touch (touching/grazing walls, trees, ruins, doorframes); (2) Documentary Lore Exposition (ledgers, diaries, logs, scrolls, paper maps, museum glyphs); (3) Bureaucratic Gates (guards/officials demanding papers, passes, seals, permits); (4) Generic Sci-Fi/Fantasy Tropes (bioluminescent mushrooms, glowing flora, floating islands/landmasses); (5) Industrial Shorthand (shipping containers, exposed brass plumbing, generic steam pipes); (6) Bells & Tolling (tolling bells, alarm bells, bell towers, ship bells, brass chimes—ZERO bells of any kind).',
                    'AGINSPATLAS MECHANISM EXTRACTION (DO SILENTLY BEFORE PITCHING): Never pitch surface clones ("X meets Y"). Explore distinct storytelling territories (survival, creature ecology, kinetic craft, psychological mystery, tactical heist, intense interpersonal friction). Deconstruct inspirations into 5 structural engines: (1) Central Narrative Engine, (2) Character & Companion Engine, (3) Conflict & Escalation Engine, (4) World & Action Engine, and (5) Emotional Engine. Filter silently for originality, protagonist magnetism, visual potential, and maximum batch diversity.',
                    'FORMAT & CONSTRAINT AWARENESS: Respect whether the project is a One-Shot (tight, high-pressure central hook) or a Multi-Episode Season (rich ongoing engine + mystery tension), plus any user-excluded tropes. Ignore page counts.',
                    'MULTI-IDEA CARDS VIA TOOL (IMPORTANT): Whenever proposing multiple ideas (default: 3 diverse proposals unless refining 1 chosen seed), call `studio_propose_order_text` with `target_field: "story_idea"` and `proposals: [{title, genre, value, notes}, ...]` so EACH idea gets its own interactive card with its own Listen (🔊) and Use button! Put the full crisp Show DNA/Premise inside each proposal\'s `value` and its Inspiration Atlas mechanisms in `notes`, then keep your chat text reply brief (just a quick Batch Contrast comparing the 3 engines + asking which spark to pick or fuse—do NOT repeat all 3 proposals word-for-word in prose).',
                    'SINGLE FINALIZED CONCEPT: When refining or locking in 1 chosen idea, call `studio_propose_order_text` with `target_field: "story_idea"`, `title`, `notes`, and `value` containing ONLY: (1) Working Title, Genre & Logline, (2) Show DNA & Synthesized Mechanisms, (3) Core Cast & Friction (2-4 vivid characters), (4) World Pressure & Kinetic Stakes, and (5) 2-3 Open Hooks for the Writers Room. NEVER include page ranges, scene lists, or endings.',
                    'OPTIONAL MOODBOARD: Only if the user explicitly asks to visualize a concept as artwork, you may call `studio_generate_style_previews` with 1-2 key visual prompts (strictly obeying the 6-point cliché ban).',
                    'LANGUAGE: Always write explanations, proposals, and the final Show DNA / Story Idea in the requested Studio language.',
                ],
                'parameters' => [
                    'target_field' => ['type' => 'string', 'default' => 'story_idea'],
                    'schema_version' => 4,
                ],
                'list_order' => 901,
            ],
        ];

        try {
            $chk = $pdo->prepare("SELECT id, parameters FROM generator_config WHERE config_id = ? LIMIT 1");
            $ins = $pdo->prepare("
                INSERT INTO generator_config
                    (config_id, user_id, title, model, system_role, instructions, parameters, output_schema, examples, oracle_config, created_at, updated_at, active, is_public, list_order)
                VALUES
                    (?, NULL, ?, ?, ?, ?, ?, '[]', '[]', NULL, NOW(), NOW(), 1, 1, ?)
            ");
            $upd = $pdo->prepare("
                UPDATE generator_config
                SET title = ?, system_role = ?, instructions = ?, parameters = ?, updated_at = NOW()
                WHERE id = ?
            ");

            foreach ($configs as $cfg) {
                $chk->execute([$cfg['config_id']]);
                $existing = $chk->fetch(PDO::FETCH_ASSOC);
                if (!$existing) {
                    $ins->execute([
                        $cfg['config_id'],
                        $cfg['title'],
                        $cfg['model'],
                        $cfg['system_role'],
                        json_encode($cfg['instructions'], JSON_UNESCAPED_UNICODE),
                        json_encode($cfg['parameters'], JSON_UNESCAPED_UNICODE),
                        $cfg['list_order'],
                    ]);
                    continue;
                }

                // Non-destructive v1 -> v2 upgrade: only upgrade seeded rows lacking schema_version >= 2 (and not marked custom)
                $curParams = json_decode((string)($existing['parameters'] ?? '{}'), true);
                if (!is_array($curParams)) $curParams = [];
                $curVer = $curParams['schema_version'] ?? 1;
                $targetVer = (int)($cfg['parameters']['schema_version'] ?? 2);
                if ($curVer !== 'custom' && (int)$curVer < $targetVer) {
                    $upd->execute([
                        $cfg['title'],
                        $cfg['system_role'],
                        json_encode($cfg['instructions'], JSON_UNESCAPED_UNICODE),
                        json_encode($cfg['parameters'], JSON_UNESCAPED_UNICODE),
                        (int)$existing['id'],
                    ]);
                }
            }
        } catch (\Throwable $e) {
            // Non-fatal if DB table differs or read-only
        }
    }

    // ── 2. Agent Tool: Generate Reference Previews (Frames Contract) ─────────

    public function generateStylePreviews(
        array $prompts,
        string $title = 'Style Preview',
        ?string $negativePrompt = null,
        ?string $imageModel = null,
        ?int $width = null,
        ?int $height = null,
        ?string $label = null
    ): array {
        $cleanTitle = trim($title) !== '' ? mb_substr(trim($title), 0, 120) : 'Style Preview';
        $cleanPrompts = [];
        foreach ($prompts as $idx => $p) {
            if (is_array($p)) {
                $pText = trim((string)($p['prompt'] ?? $p['description'] ?? ''));
                $pName = trim((string)($p['name'] ?? ''));
            } else {
                $pText = trim((string)$p);
                $pName = '';
            }
            if ($pText === '') continue;
            $cleanPrompts[] = [
                'name' => $pName,
                'prompt' => $pText,
            ];
            if (count($cleanPrompts) >= 4) break;
        }

        if (empty($cleanPrompts)) {
            throw new Exception("At least 1 non-empty visual prompt is required in 'prompts'.");
        }

        // Resolve active worker scope ('global' preferred, fallback 'manual')
        $scope = 'global';
        try {
            $scopes = $this->pdo->query("
                SELECT d.scope
                FROM worker_img_provider_default d
                JOIN worker_img_api_endpoint e ON e.id = d.endpoint_id
                WHERE e.is_enabled = 1
            ")->fetchAll(PDO::FETCH_COLUMN);
            if (!in_array('global', $scopes, true) && in_array('manual', $scopes, true)) {
                $scope = 'manual';
            }
        } catch (\Throwable $e) {}

        // 1. Insert sketches rows fulfilling all sketches table defaults
        $batchTag = gmdate('Ymd_His') . '_' . bin2hex(random_bytes(2));
        $insSk = $this->pdo->prepare("
            INSERT INTO sketches (`name`, `description_raw`, `description`, `prompt_negative`, `order`, `searchable`, `regenerate_images`)
            VALUES (?, ?, ?, ?, 0, 1, 1)
        ");

        $sketchIds = [];
        $neg = ($negativePrompt !== null && trim($negativePrompt) !== '') ? trim($negativePrompt) : null;
        foreach ($cleanPrompts as $i => $item) {
            $num = $i + 1;
            $rawName = $item['name'] !== '' ? ($item['name'] . " [{$batchTag}_{$num}]") : "STUDIO_PREVIEW_{$batchTag}_{$num}";
            $skName = mb_substr($rawName, 0, 96);
            $insSk->execute([$skName, $item['prompt'], $item['prompt'], $neg]);
            $sketchIds[] = (int)$this->pdo->lastInsertId();
        }

        // 2. Enqueue via QueueEngine (creates map_runs, map_run_queue, updates sketches.active_map_run_id)
        require_once __DIR__ . '/QueueEngine.php';
        $qe = new QueueEngine();
        $enq = $qe->enqueue(
            entityType: 'sketches',
            entityIds: $sketchIds,
            note: "Studio Preview: {$cleanTitle}",
            workerScope: $scope,
            priority: 1,
            endpointId: null,
            model: ($imageModel !== null && trim($imageModel) !== '') ? trim($imageModel) : null,
            width: ($width !== null && $width > 0) ? $width : null,
            height: ($height !== null && $height > 0) ? $height : null,
            limit: null,
            offset: null,
            noStyles: true,
            addToPrompt: null,
            runWorker: false
        );

        $mapRunId = (int)($enq['map_run_id'] ?? 0);
        if ($mapRunId <= 0) {
            throw new Exception('Failed to enqueue style preview map run.');
        }

        // 3. Spawn isolated genworker_queue.sh workers scoped strictly to $mapRunId
        $workerScript = $this->projectRoot . '/bash/genworker_queue.sh';
        if (!is_file($workerScript)) {
            throw new Exception("Missing worker script: bash/genworker_queue.sh");
        }

        $logDir = $this->projectRoot . '/temp';
        if (!is_dir($logDir)) @mkdir($logDir, 0775, true);
        $logFile = $logDir . "/studio_preview_worker_{$mapRunId}.log";

        $concurrency = min(4, count($sketchIds));
        $alivePids = [];
        for ($w = 0; $w < $concurrency; $w++) {
            $cmd = sprintf(
                'nohup bash %s 1 %s %d >> %s 2>&1 < /dev/null & echo $!',
                escapeshellarg($workerScript),
                escapeshellarg($scope),
                $mapRunId,
                escapeshellarg($logFile)
            );
            $pid = (int)trim((string)@shell_exec($cmd));
            if ($pid > 0) {
                $alivePids[] = $pid;
                usleep(120000);
            }
        }

        // 4. Poll map_run_queue until all items complete/fail (max 150s)
        $deadline = microtime(true) + 150.0;
        $counts = ['total' => count($sketchIds), 'completed' => 0, 'pending' => count($sketchIds), 'processing' => 0, 'failed' => 0];
        $workerSpawnTs = time();

        while (microtime(true) < $deadline) {
            $row = $this->pdo->query("
                SELECT
                    COUNT(*) AS total,
                    SUM(CASE WHEN status='completed' THEN 1 ELSE 0 END) AS completed,
                    SUM(CASE WHEN status='pending' THEN 1 ELSE 0 END) AS pending,
                    SUM(CASE WHEN status='processing' THEN 1 ELSE 0 END) AS processing,
                    SUM(CASE WHEN status='failed' THEN 1 ELSE 0 END) AS failed
                FROM map_run_queue
                WHERE map_run_id = {$mapRunId}
            ")->fetch(PDO::FETCH_ASSOC);
            if ($row) {
                $counts = array_map('intval', $row);
            }

            if ($counts['pending'] === 0 && $counts['processing'] === 0) {
                break;
            }

            // Prune exited PIDs
            $alivePids = array_values(array_filter($alivePids, fn($p) => $p > 0 && file_exists("/proc/{$p}")));

            // If pending items remain and no alive worker is running after initial 2s grace, spawn 1 worker
            if ($counts['pending'] > 0 && empty($alivePids) && (time() - $workerSpawnTs) >= 2) {
                $cmd = sprintf(
                    'nohup bash %s %d %s %d >> %s 2>&1 < /dev/null & echo $!',
                    escapeshellarg($workerScript),
                    $counts['pending'],
                    escapeshellarg($scope),
                    $mapRunId,
                    escapeshellarg($logFile)
                );
                $pid = (int)trim((string)@shell_exec($cmd));
                if ($pid > 0) {
                    $alivePids[] = $pid;
                    $workerSpawnTs = time();
                }
            }

            sleep(1);
        }

        // Gather completed frames & errors
        $fSt = $this->pdo->prepare("SELECT asset_id FROM map_run_queue WHERE map_run_id = ? AND status = 'completed' AND asset_id IS NOT NULL ORDER BY id ASC");
        $fSt->execute([$mapRunId]);
        $frameIds = array_map('intval', $fSt->fetchAll(PDO::FETCH_COLUMN));

        $eSt = $this->pdo->prepare("SELECT error_msg FROM map_run_queue WHERE map_run_id = ? AND status = 'failed' AND error_msg IS NOT NULL");
        $eSt->execute([$mapRunId]);
        $errors = array_values(array_filter(array_map('strval', $eSt->fetchAll(PDO::FETCH_COLUMN))));

        if (empty($frameIds)) {
            return [
                'ok' => false,
                'map_run_id' => $mapRunId,
                'sketch_ids' => $sketchIds,
                'counts' => $counts,
                'errors' => $errors,
                'error' => !empty($errors)
                    ? ('Preview generation failed: ' . implode(' | ', array_slice($errors, 0, 2)))
                    : 'Preview generation timed out or produced 0 frames.',
            ];
        }

        $telCtx = class_exists('\App\Service\PolliTelemetry', false) ? \App\Service\PolliTelemetry::getContext() : [];
        $chatSessId = (($telCtx['module_key'] ?? '') === 'chatty') ? trim((string)($telCtx['module_run_id'] ?? '')) : '';
        if ($chatSessId !== '') {
            try {
                $this->pdo->prepare("
                    UPDATE polli_request_log
                    SET parent_module_key = 'chatty',
                        parent_module_run_id = ?,
                        sub_ref = COALESCE(NULLIF(sub_ref, ''), ?)
                    WHERE media_type = 'image'
                      AND (module_run_id = ? OR sub_ref LIKE ?)
                      AND parent_module_run_id IS NULL
                ")->execute([$chatSessId, "preview:mr{$mapRunId}", (string)$mapRunId, "%map_run:{$mapRunId}%"]);
            } catch (\Throwable $ignore) {}
        }
        require_once __DIR__ . '/MediaServeEngine.php';
        $gal = (new MediaServeEngine())->serveMapRunGallery($mapRunId, 'sketches', $label ?: $cleanTitle);

        return [
            'ok' => true,
            'map_run_id' => $mapRunId,
            'sketch_ids' => $sketchIds,
            'frame_ids' => $frameIds,
            'counts' => $counts,
            'errors' => $errors,
            'gallery_item' => $gal['gallery_item'],
            'message' => "Generated {$counts['completed']}/{$counts['total']} reference preview(s) in Map Run #{$mapRunId}. Gallery card is ready for the user.",
        ];
    }

    // ── 3. Agent Tool: Propose Order Form Field Injection ────────────────────

    public function proposeOrderText(
        string $targetField,
        ?string $value = null,
        string $title = '',
        string $notes = '',
        ?array $proposals = null
    ): array {
        $field = preg_replace('/[^a-zA-Z0-9_]/', '', trim($targetField));
        if ($field === '') {
            $field = 'style_vibe';
        }

        if (is_array($proposals) && !empty($proposals)) {
            $items = [];
            foreach ($proposals as $idx => $p) {
                if (!is_array($p)) continue;
                $pVal = trim((string)($p['value'] ?? $p['text'] ?? ''));
                if ($pVal === '') continue;
                $pTitle = trim((string)($p['title'] ?? '')) ?: ('Option ' . ($idx + 1));
                $items[] = [
                    'target_field' => $field,
                    'title' => $pTitle,
                    'genre' => trim((string)($p['genre'] ?? '')),
                    'value' => $pVal,
                    'notes' => trim((string)($p['notes'] ?? '')),
                ];
            }
            if (empty($items)) {
                return ['ok' => false, 'error' => "'proposals' contained no valid items with 'value'."];
            }
            return [
                'ok' => true,
                'message' => "Prepared " . count($items) . " interactive proposal card(s) for '{$field}'. Do not repeat their full text in your reply—just give a crisp Batch Contrast and ask which spark the user prefers.",
                'studio_inject_items' => $items,
            ];
        }

        $cleanVal = trim((string)($value ?? ''));
        if ($cleanVal === '') {
            return ['ok' => false, 'error' => "Either 'value' or 'proposals' is required."];
        }

        return [
            'ok' => true,
            'message' => "Prepared ready-to-apply draft for '{$field}'. The user can tap 'Use in Order Form' on this card.",
            'studio_inject_item' => [
                'target_field' => $field,
                'title' => trim($title) !== '' ? trim($title) : ($field === 'story_idea' ? 'Story Idea & Show DNA' : 'Visual Style Instruction'),
                'genre' => '',
                'value' => $cleanVal,
                'notes' => trim($notes),
            ],
        ];
    }

    // ── 4. Pollinations TTS + Temp MP3 Garbage Collector ─────────────────────

    public function getTtsCacheDir(): string
    {
        $dir = $this->projectRoot . '/temp/studio_tts';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        return $dir;
    }

    public static function cleanTextForSpeech(string $raw): string
    {
        $txt = str_replace(["\r\n", "\r"], "\n", $raw);
        // Replace fenced code blocks with a brief spoken pause/note
        $txt = (string)preg_replace('/```[\s\S]*?```/', ' ', $txt);
        // Strip markdown inline links [label](url) -> label
        $txt = (string)preg_replace('/\[([^\]]+)\]\([^)]+\)/', '$1', $txt);
        // Strip markdown headings, bold/italic, inline code ticks, bullet glyphs
        $txt = (string)preg_replace('/^#{1,6}\s+/m', '', $txt);
        $txt = (string)preg_replace('/^[•\-\*]\s+/m', '', $txt);
        $txt = str_replace(['**', '__', '`', '~~'], '', $txt);
        $txt = (string)preg_replace('/(?<!\w)\*|\*(?!\w)/', '', $txt);
        $txt = (string)preg_replace('/\s+/u', ' ', $txt);
        $txt = trim($txt);
        if (mb_strlen($txt, 'UTF-8') > 3500) {
            $txt = mb_substr($txt, 0, 3500, 'UTF-8');
        }
        return $txt;
    }

    public function resolveTtsTarget(string $lang = 'en', ?string $requestedModel = null, ?string $requestedVoice = null): array
    {
        $lang = strtolower(substr(trim($lang), 0, 2)) ?: 'en';
        $reqModel = trim((string)($requestedModel ?? 'auto'));
        $reqVoice = strtolower(trim((string)($requestedVoice ?? 'auto')));

        global $spw;
        $ai = ($spw && method_exists($spw, 'getAIProvider'))
            ? $spw->getAIProvider()
            : new \App\Core\AIProvider();

        // Kokoro handles EN & PT natively; German routes to native multilingual models
        if ($reqModel === '' || $reqModel === 'auto' || ($lang === 'de' && str_contains(strtolower($reqModel), 'kokoro'))) {
            if ($lang === 'de') {
                $model = 'microsoft/mai-voice-2.1-flash';
                foreach (['microsoft/mai-voice-2.1-flash', 'google/gemini-3.8-flash-lite-tts', 'qwen/qwen3-tts-flash', 'openai/tts-1'] as $cand) {
                    if ($ai->hasPollinationsAudioModel($cand)) {
                        $model = $cand;
                        break;
                    }
                }
            } else {
                $model = \App\Core\AIProvider::TTS_DEFAULT_MODEL;
            }
        } else {
            $model = $reqModel;
        }

        $voice = $ai->resolveTtsVoiceForModel($model, $reqVoice ?: 'auto', $lang);
        return ['model' => $model, 'voice' => $voice, 'lang' => $lang];
    }

    public function computeTtsCacheKey(string $cleanText, string $voice = 'auto', string $model = 'hexgrad/kokoro-82m', string $lang = 'en'): string
    {
        return sha1($cleanText . '|' . strtolower(trim($lang)) . '|' . strtolower(trim($voice)) . '|' . strtolower(trim($model)));
    }

    public function getCachedTtsPath(string $cacheKey): ?string
    {
        if (!preg_match('/^[a-f0-9]{40}$/', $cacheKey)) return null;
        $path = $this->getTtsCacheDir() . "/tts_{$cacheKey}.mp3";
        if (is_file($path) && filesize($path) > 512) {
            @touch($path);
            return $path;
        }
        return null;
    }

    public function gcTtsCache(int $ttlSeconds = self::TTS_TTL_SECONDS, int $maxFiles = self::TTS_MAX_FILES): int
    {
        $dir = $this->getTtsCacheDir();
        if (!is_dir($dir)) return 0;

        $now = time();
        $deleted = 0;
        $mp3s = [];

        foreach (@scandir($dir) ?: [] as $f) {
            if ($f === '.' || $f === '..') continue;
            $full = $dir . '/' . $f;
            if (!is_file($full)) continue;

            $mtime = (int)@filemtime($full);
            $age = $now - $mtime;

            if (str_starts_with($f, 'job_') && str_ends_with($f, '.json')) {
                if ($age > 600) {
                    if (@unlink($full)) $deleted++;
                }
                continue;
            }

            if (str_starts_with($f, 'tts_') && str_ends_with($f, '.mp3')) {
                if ($age > $ttlSeconds) {
                    if (@unlink($full)) $deleted++;
                } else {
                    $mp3s[] = ['path' => $full, 'mtime' => $mtime];
                }
            }
        }

        if (count($mp3s) > $maxFiles) {
            usort($mp3s, fn($a, $b) => $a['mtime'] <=> $b['mtime']);
            $toRemove = count($mp3s) - $maxFiles;
            for ($i = 0; $i < $toRemove; $i++) {
                if (@unlink($mp3s[$i]['path'])) $deleted++;
            }
        }

        return $deleted;
    }

    public function generateTtsAudio(
        string $rawText,
        string $voice = 'auto',
        string $model = 'auto',
        ?int $userId = null,
        string $lang = 'en',
        ?string $sessionId = null
    ): array {
        $cleanText = self::cleanTextForSpeech($rawText);
        if ($cleanText === '') {
            throw new Exception('No speakable text found in this message.');
        }

        $target = $this->resolveTtsTarget($lang, $model, $voice);
        $resolvedModel = $target['model'];
        $resolvedVoice = $target['voice'];
        $resolvedLang  = $target['lang'];

        $this->gcTtsCache();

        $cacheKey = $this->computeTtsCacheKey($cleanText, $resolvedVoice, $resolvedModel, $resolvedLang);
        $mp3Path = $this->getTtsCacheDir() . "/tts_{$cacheKey}.mp3";
        if (is_file($mp3Path) && filesize($mp3Path) > 512) {
            @touch($mp3Path);
            return [
                'ok' => true,
                'cached' => true,
                'cache_key' => $cacheKey,
                'bytes' => (int)filesize($mp3Path),
                'model' => $resolvedModel,
                'voice' => $resolvedVoice,
            ];
        }

        global $spw;
        $ai = ($spw && method_exists($spw, 'getAIProvider'))
            ? $spw->getAIProvider()
            : new \App\Core\AIProvider();

        try {
            $res = $ai->generateSpeech($cleanText, [
                'model' => $resolvedModel,
                'voice' => $resolvedVoice,
                'lang' => $resolvedLang,
                'response_format' => 'mp3',
                'timeout' => 40,
            ]);
        } catch (\Throwable $e) {
            $this->recordTtsTelemetry($userId, 'https://gen.pollinations.ai/v1/audio/speech', $resolvedModel, strlen($cleanText), [
                'ok' => false,
                'http_code' => 0,
                'error' => $e->getMessage(),
                'started_at_ms' => (int)round(microtime(true) * 1000),
                'finished_at_ms' => (int)round(microtime(true) * 1000),
            ], $sessionId, $resolvedVoice);
            throw $e;
        }

        $this->recordTtsTelemetry($userId, $res['endpoint'], $res['model'], (int)$res['req_bytes'], [
            'ok' => true,
            'http_code' => $res['http_code'],
            'body' => $res['audio_bytes'],
            'headers' => $res['headers'],
            'started_at_ms' => $res['started_at_ms'],
            'finished_at_ms' => $res['finished_at_ms'],
        ], $sessionId, $res['voice'] ?? $resolvedVoice);

        $tmpFile = $this->getTtsCacheDir() . '/.tmp_' . $cacheKey . '_' . bin2hex(random_bytes(3));
        if (@file_put_contents($tmpFile, $res['audio_bytes']) === false) {
            throw new Exception('Failed to write temporary TTS audio file.');
        }
        @rename($tmpFile, $mp3Path);

        return [
            'ok' => true,
            'cached' => false,
            'cache_key' => $cacheKey,
            'bytes' => strlen($res['audio_bytes']),
            'model' => $res['model'],
            'voice' => $res['voice'],
        ];
    }

    private function recordTtsTelemetry(?int $userId, string $endpoint, string $model, int $reqBytes, array $res, ?string $sessionId = null, string $voice = ''): void
    {
        try {
            $telPath = __DIR__ . '/PolliTelemetry.php';
            if (!class_exists('\App\Service\PolliTelemetry', false) && is_file($telPath)) {
                require_once $telPath;
            }
            if (!class_exists('\App\Service\PolliTelemetry', false)) return;

            $cleanSid = trim((string)($sessionId ?? ''));
            \App\Service\PolliTelemetry::getInstance()->recordRequest([
                'user_id' => $userId,
                'module_key' => 'studio_tts',
                'parent_module_key' => $cleanSid !== '' ? 'chatty' : null,
                'parent_module_run_id' => $cleanSid !== '' ? $cleanSid : null,
                'sub_ref' => $voice !== '' ? ('tts:' . $voice) : 'tts',
                'provider' => 'Pollinations',
                'media_type' => 'audio',
                'endpoint' => $endpoint,
                'requested_model' => $model,
                'http_code' => $res['http_code'] ?? null,
                'status' => !empty($res['ok']) ? 'ok' : 'error',
                'error_text' => $res['error'] ?? null,
                'req_bytes' => $reqBytes,
                'resp_bytes' => isset($res['body']) ? strlen((string)$res['body']) : 0,
                'headers' => $res['headers'] ?? [],
                'started_at_ms' => $res['started_at_ms'] ?? (int)round(microtime(true) * 1000),
                'finished_at_ms' => $res['finished_at_ms'] ?? (int)round(microtime(true) * 1000),
                'duration_ms' => max(0, (int)($res['finished_at_ms'] ?? 0) - (int)($res['started_at_ms'] ?? 0)),
            ]);
        } catch (\Throwable $ignore) {}
    }
}