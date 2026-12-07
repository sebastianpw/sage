<?php
// src/Service/RecipeEngine.php
// ─────────────────────────────────────────────────────────────────────────────
// AGENT RECIPES & PASS-RULE READER ENGINE
// Provides just-in-time, progressive-disclosure playbooks ("Recipes") with
// auto-loaded required_tools, optional forbidden_tools sandboxing, optional
// documentations.id linking, and clean generator_config pass inspection.
// Follows the project singleton pattern (global $spw -> $spw->getPDO()).
// ─────────────────────────────────────────────────────────────────────────────
namespace App\Service;

use PDO;
use Exception;

class RecipeEngine
{
    private PDO $pdo;
    private $spw;
    private static bool $schemaReady = false;
    private static bool $defaultsSynced = false;

    public const ALLOWED_PROFILES = ['auto', 'full', 'production', 'kg', 'readonly'];

    public function __construct()
    {
        global $spw;
        $this->spw = $spw;
        $this->pdo = $spw->getPDO();
        $this->ensureSchema();
        $this->syncSystemRecipes();
    }

    public function ensureSchema(): void
    {
        if (self::$schemaReady) return;

        $this->pdo->exec("
            CREATE TABLE IF NOT EXISTS `agent_recipes` (
                `id` INT(11) NOT NULL AUTO_INCREMENT,
                `user_id` INT(11) NOT NULL DEFAULT 0,
                `slug` VARCHAR(80) NOT NULL,
                `title` VARCHAR(255) NOT NULL,
                `description` TEXT NOT NULL,
                `category` VARCHAR(64) NOT NULL DEFAULT 'general',
                `tool_profile` VARCHAR(32) NOT NULL DEFAULT 'auto',
                `required_tools_json` LONGTEXT DEFAULT NULL,
                `forbidden_tools_json` LONGTEXT DEFAULT NULL,
                `doc_id` INT(11) DEFAULT NULL,
                `body_md` LONGTEXT DEFAULT NULL,
                `is_enabled` TINYINT(1) NOT NULL DEFAULT 1,
                `is_system` TINYINT(1) NOT NULL DEFAULT 0,
                `schema_hash` VARCHAR(32) DEFAULT NULL,
                `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP(),
                `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP() ON UPDATE CURRENT_TIMESTAMP(),
                PRIMARY KEY (`id`),
                UNIQUE KEY `uniq_recipe_user_slug` (`user_id`, `slug`),
                KEY `idx_recipe_enabled` (`user_id`, `is_enabled`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
        ");

        self::$schemaReady = true;
    }

    private function getActiveUserId(?int $explicitUserId = null): int
    {
        if ($explicitUserId !== null && $explicitUserId >= 0) {
            return $explicitUserId;
        }
        if (!empty($GLOBALS['spw_active_user_id'])) {
            return (int)$GLOBALS['spw_active_user_id'];
        }
        if (session_status() === PHP_SESSION_ACTIVE && !empty($_SESSION['user_id'])) {
            return (int)$_SESSION['user_id'];
        }
        return 0;
    }

    public function syncSystemRecipes(bool $force = false): void
    {
        if (self::$defaultsSynced && !$force) return;

        $defaults = $this->getDefaultRecipes();
        $stmt = $this->pdo->query("SELECT id, slug, schema_hash FROM agent_recipes WHERE user_id = 0");
        $existing = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $existing[$r['slug']] = $r;
        }

        $ins = $this->pdo->prepare("
            INSERT INTO agent_recipes
            (user_id, slug, title, description, category, tool_profile, required_tools_json, forbidden_tools_json, doc_id, body_md, is_enabled, is_system, schema_hash)
            VALUES (0, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, 1, ?)
        ");
        $upd = $this->pdo->prepare("
            UPDATE agent_recipes
            SET title = ?, description = ?, category = ?, tool_profile = ?, required_tools_json = ?, forbidden_tools_json = ?, doc_id = ?, body_md = ?, schema_hash = ?
            WHERE id = ? AND user_id = 0
        ");

        foreach ($defaults as $rec) {
            $reqJson = json_encode($rec['required_tools'] ?? [], JSON_UNESCAPED_UNICODE);
            $forbJson = json_encode($rec['forbidden_tools'] ?? [], JSON_UNESCAPED_UNICODE);
            $hash = md5($rec['title'] . '|' . $rec['description'] . '|' . $rec['category'] . '|' . $rec['tool_profile'] . '|' . $reqJson . '|' . $forbJson . '|' . ($rec['doc_id'] ?? '') . '|' . $rec['body_md']);

            if (!isset($existing[$rec['slug']])) {
                $ins->execute([
                    $rec['slug'],
                    $rec['title'],
                    $rec['description'],
                    $rec['category'],
                    $rec['tool_profile'],
                    $reqJson,
                    $forbJson,
                    $rec['doc_id'] ?? null,
                    $rec['body_md'],
                    $hash,
                ]);
            } else {
                $curHash = $existing[$rec['slug']]['schema_hash'] ?? null;
                if ($curHash !== 'custom' && $curHash !== $hash) {
                    $upd->execute([
                        $rec['title'],
                        $rec['description'],
                        $rec['category'],
                        $rec['tool_profile'],
                        $reqJson,
                        $forbJson,
                        $rec['doc_id'] ?? null,
                        $rec['body_md'],
                        $hash,
                        (int)$existing[$rec['slug']]['id'],
                    ]);
                }
            }
        }

        self::$defaultsSynced = true;
    }

    // ── Agent-Facing Tool Methods ────────────────────────────────────────────

    public function searchRecipes(?string $query = null, ?string $category = null, ?int $userId = null): array
    {
        $uid = $this->getActiveUserId($userId);
        $q = strtolower(trim((string)($query ?? '')));
        $cat = strtolower(trim((string)($category ?? '')));

        $rows = $this->getMergedRecipes($uid, true);
        $matches = [];
        foreach ($rows as $r) {
            if ($cat !== '' && strtolower((string)$r['category']) !== $cat) continue;
            if ($q !== '') {
                $hay = strtolower($r['slug'] . ' ' . $r['title'] . ' ' . $r['category'] . ' ' . $r['description']);
                if (!str_contains($hay, $q)) continue;
            }
            $matches[] = [
                'slug' => $r['slug'],
                'title' => $r['title'],
                'category' => $r['category'],
                'tool_profile' => $r['tool_profile'],
                'description' => $r['description'],
                'required_tools' => $r['required_tools'],
            ];
        }

        return [
            'ok' => true,
            'count' => count($matches),
            'recipes' => $matches,
        ];
    }

    public function loadRecipe(string $slug, ?int $userId = null): array
    {
        $uid = $this->getActiveUserId($userId);
        $cleanSlug = trim($slug);
        if ($cleanSlug === '') {
            throw new Exception("'slug' is required.");
        }

        $merged = $this->getMergedRecipes($uid, true);
        $found = null;
        foreach ($merged as $r) {
            if (strcasecmp($r['slug'], $cleanSlug) === 0) {
                $found = $r;
                break;
            }
        }

        if (!$found) {
            throw new Exception("Enabled recipe '{$cleanSlug}' not found. Call search_recipes to see available slugs.");
        }

        $body = (string)($found['body_md'] ?? '');
        if (!empty($found['doc_id'])) {
            $dStmt = $this->pdo->prepare("SELECT name, content FROM documentations WHERE id = ? AND is_active = 1 LIMIT 1");
            $dStmt->execute([(int)$found['doc_id']]);
            $docRow = $dStmt->fetch(PDO::FETCH_ASSOC);
            if ($docRow && !empty($docRow['content'])) {
                $docText = (string)$docRow['content'];
                if (trim($body) === '') {
                    $body = $docText;
                } else {
                    $body .= "\n\n---\n### Linked Manual: {$docRow['name']} (doc #{$found['doc_id']})\n" . $docText;
                }
            }
        }

        $out = [
            'ok' => true,
            'slug' => $found['slug'],
            'title' => $found['title'],
            'category' => $found['category'],
            'tool_profile' => $found['tool_profile'],
            'required_tools' => $found['required_tools'],
            'forbidden_tools' => $found['forbidden_tools'],
            'instructions_md' => $body,
        ];

        if (!empty($found['required_tools'])) {
            $out['load_tool_names'] = $found['required_tools'];
        }
        if (!empty($found['forbidden_tools'])) {
            $out['apply_forbidden_tools'] = $found['forbidden_tools'];
        }

        return $out;
    }

    // ── Trap 3 Fix: Clean generator_config Pass Rules Reader ─────────────────

    public function getGeneratorPasses(
        ?array $ids = null,
        ?array $configIds = null,
        ?string $prefix = null,
        bool $includeSystemRole = true
    ): array {
        $where = ["active = 1"];
        $params = [];

        if (!empty($ids)) {
            $cleanIds = array_values(array_unique(array_filter(array_map('intval', $ids), fn($v) => $v > 0)));
            if (!empty($cleanIds)) {
                $ph = implode(',', array_fill(0, count($cleanIds), '?'));
                $where[] = "id IN ({$ph})";
                $params = array_merge($params, $cleanIds);
            }
        } elseif (!empty($configIds)) {
            $cleanCids = array_values(array_unique(array_filter(array_map(fn($v) => trim((string)$v), $configIds))));
            if (!empty($cleanCids)) {
                $ph = implode(',', array_fill(0, count($cleanCids), '?'));
                $where[] = "config_id IN ({$ph})";
                $params = array_merge($params, $cleanCids);
            }
        } elseif ($prefix !== null && trim($prefix) !== '') {
            $where[] = "config_id LIKE ?";
            $params[] = trim($prefix) . '%';
        } else {
            // Default: comic pass chain 149..163
            $where[] = "id BETWEEN 149 AND 163";
        }

        $cols = $includeSystemRole
            ? "id, config_id, title, model, system_role, instructions"
            : "id, config_id, title, model, instructions";

        $stmt = $this->pdo->prepare("SELECT {$cols} FROM generator_config WHERE " . implode(' AND ', $where) . " ORDER BY id ASC LIMIT 40");
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($rows as &$r) {
            $r['id'] = (int)$r['id'];
            $instr = json_decode((string)($r['instructions'] ?? '[]'), true);
            $r['instructions'] = is_array($instr) ? $instr : [];
            $r['rule_count'] = count($r['instructions']);
        }
        unset($r);

        return [
            'ok' => true,
            'count' => count($rows),
            'passes' => $rows,
        ];
    }

    // ── UI / API CRUD Methods ────────────────────────────────────────────────

    public function listRecipes(int $userId, bool $onlyEnabled = false): array
    {
        return $this->getMergedRecipes($userId, $onlyEnabled);
    }

    public function getRecipe(int $userId, int $recipeId): ?array
    {
        $stmt = $this->pdo->prepare("SELECT * FROM agent_recipes WHERE id = ? AND user_id IN (0, ?)");
        $stmt->execute([$recipeId, $userId]);
        $r = $stmt->fetch(PDO::FETCH_ASSOC);
        return $r ? $this->hydrateRecipeRow($r) : null;
    }

    public function saveRecipe(int $userId, array $data): array
    {
        $id = isset($data['id']) ? (int)$data['id'] : 0;
        $slug = preg_replace('/[^a-zA-Z0-9_-]/', '_', strtolower(trim((string)($data['slug'] ?? ''))));
        $title = trim((string)($data['title'] ?? ''));
        $description = trim((string)($data['description'] ?? ''));
        $category = preg_replace('/[^a-zA-Z0-9_-]/', '_', strtolower(trim((string)($data['category'] ?? 'general')))) ?: 'general';
        $profile = strtolower(trim((string)($data['tool_profile'] ?? 'auto')));
        if (!in_array($profile, self::ALLOWED_PROFILES, true)) $profile = 'auto';

        if ($slug === '' || $title === '' || $description === '') {
            throw new Exception("Recipe 'slug', 'title', and 'description' are required.");
        }

        $req = $data['required_tools'] ?? [];
        if (is_string($req)) {
            $req = array_values(array_filter(array_map('trim', explode(',', $req))));
        }
        $forb = $data['forbidden_tools'] ?? [];
        if (is_string($forb)) {
            $forb = array_values(array_filter(array_map('trim', explode(',', $forb))));
        }

        $reqJson = json_encode(array_values(array_unique(array_map('strval', (array)$req))), JSON_UNESCAPED_UNICODE);
        $forbJson = json_encode(array_values(array_unique(array_map('strval', (array)$forb))), JSON_UNESCAPED_UNICODE);
        $docId = !empty($data['doc_id']) ? (int)$data['doc_id'] : null;
        $bodyMd = (string)($data['body_md'] ?? '');
        $isEnabled = isset($data['is_enabled']) ? ((bool)$data['is_enabled'] ? 1 : 0) : 1;

        if ($id > 0) {
            $ex = $this->getRecipe($userId, $id);
            if (!$ex) throw new Exception("Recipe #{$id} not found.");
            // If editing a global (user_id=0) system recipe, clone as user override OR update directly if user_id matches
            if ((int)$ex['user_id'] === 0 && $userId > 0) {
                $stmt = $this->pdo->prepare("
                    INSERT INTO agent_recipes
                    (user_id, slug, title, description, category, tool_profile, required_tools_json, forbidden_tools_json, doc_id, body_md, is_enabled, is_system, schema_hash)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, 'custom')
                    ON DUPLICATE KEY UPDATE
                        title=VALUES(title), description=VALUES(description), category=VALUES(category),
                        tool_profile=VALUES(tool_profile), required_tools_json=VALUES(required_tools_json),
                        forbidden_tools_json=VALUES(forbidden_tools_json), doc_id=VALUES(doc_id),
                        body_md=VALUES(body_md), is_enabled=VALUES(is_enabled), schema_hash='custom'
                ");
                $stmt->execute([$userId, $slug, $title, $description, $category, $profile, $reqJson, $forbJson, $docId, $bodyMd, $isEnabled]);
                $newId = (int)$this->pdo->lastInsertId() ?: $id;
                return $this->getRecipe($userId, $newId);
            }

            $stmt = $this->pdo->prepare("
                UPDATE agent_recipes
                SET slug = ?, title = ?, description = ?, category = ?, tool_profile = ?,
                    required_tools_json = ?, forbidden_tools_json = ?, doc_id = ?, body_md = ?,
                    is_enabled = ?, schema_hash = 'custom'
                WHERE id = ? AND user_id = ?
            ");
            $stmt->execute([$slug, $title, $description, $category, $profile, $reqJson, $forbJson, $docId, $bodyMd, $isEnabled, $id, $userId]);
            return $this->getRecipe($userId, $id);
        }

        $stmt = $this->pdo->prepare("
            INSERT INTO agent_recipes
            (user_id, slug, title, description, category, tool_profile, required_tools_json, forbidden_tools_json, doc_id, body_md, is_enabled, is_system, schema_hash)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, 'custom')
        ");
        $stmt->execute([$userId, $slug, $title, $description, $category, $profile, $reqJson, $forbJson, $docId, $bodyMd, $isEnabled]);
        return $this->getRecipe($userId, (int)$this->pdo->lastInsertId());
    }

    public function toggleRecipe(int $userId, int $recipeId): ?array
    {
        $ex = $this->getRecipe($userId, $recipeId);
        if (!$ex) return null;

        if ((int)$ex['user_id'] === 0 && $userId > 0) {
            // Create a per-user override toggling visibility without affecting other users
            return $this->saveRecipe($userId, array_merge($ex, [
                'id' => $recipeId,
                'is_enabled' => !$ex['is_enabled'],
            ]));
        }

        $this->pdo->prepare("UPDATE agent_recipes SET is_enabled = NOT is_enabled WHERE id = ? AND user_id = ?")
            ->execute([$recipeId, $userId]);
        return $this->getRecipe($userId, $recipeId);
    }

    public function deleteRecipe(int $userId, int $recipeId): bool
    {
        $stmt = $this->pdo->prepare("DELETE FROM agent_recipes WHERE id = ? AND user_id = ?");
        $stmt->execute([$recipeId, $userId]);
        return $stmt->rowCount() > 0;
    }

    // ── Private Helpers ──────────────────────────────────────────────────────

    private function getMergedRecipes(int $userId, bool $onlyEnabled): array
    {
        $stmt = $this->pdo->prepare("SELECT * FROM agent_recipes WHERE user_id IN (0, ?) ORDER BY user_id ASC, category ASC, title ASC");
        $stmt->execute([$userId]);
        $bySlug = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            // user_id > 0 overrides user_id = 0 for the same slug
            $bySlug[$r['slug']] = $this->hydrateRecipeRow($r);
        }

        $out = [];
        foreach ($bySlug as $rec) {
            if ($onlyEnabled && empty($rec['is_enabled'])) continue;
            $out[] = $rec;
        }
        return $out;
    }

    private function hydrateRecipeRow(array $r): array
    {
        $r['id'] = (int)$r['id'];
        $r['user_id'] = (int)$r['user_id'];
        $r['doc_id'] = $r['doc_id'] !== null ? (int)$r['doc_id'] : null;
        $r['is_enabled'] = (bool)$r['is_enabled'];
        $r['is_system'] = (bool)$r['is_system'];
        $r['required_tools'] = json_decode($r['required_tools_json'] ?? '[]', true) ?: [];
        $r['forbidden_tools'] = json_decode($r['forbidden_tools_json'] ?? '[]', true) ?: [];
        return $r;
    }

    private function getDefaultRecipes(): array
    {
        return [
            [
                'slug' => 'wtf_orchestration',
                'title' => 'WTF Deterministic Workflow Orchestration',
                'description' => 'Discover, compose, launch, monitor, and export deterministic WTF workflows (Wrish, Splash, Swarmish, Agentish, Sqlish, ContinuityIngest, SchedulerTask, Superfish).',
                'category' => 'production',
                'tool_profile' => 'production',
                'required_tools' => [
                    'wtf_list_workflows', 'wtf_get_workflow', 'wtf_save_workflow',
                    'wtf_list_module_templates', 'wtf_list_runs', 'wtf_start_run',
                    'wtf_get_run_status', 'wtf_read_run_context', 'wtf_control_run',
                    'read_file', 'write_file', 'serve_file_download',
                ],
                'forbidden_tools' => ['run_shell', 'query_db'],
                'doc_id' => null,
                'body_md' => <<<'MD'
# WTF DETERMINISTIC WORKFLOW ORCHESTRATION RECIPE

## Hard Rules
- **NEVER use `run_shell` or raw SQL** to run, mutate, or simulate WTF, Wrish, Splash, or Swarmish state. Use the `wtf_*` tools exclusively.
- **Avoid copying huge documents into tool arguments.** Use `context_files_json` on `wtf_start_run` and `save_to_file` on `wtf_read_run_context`.

## Step 1 — Discover Workflows & Module Building Blocks
1. Call `wtf_list_workflows()` to see existing workflows and valid handler keys.
2. Call `wtf_get_workflow(workflow_id)` to inspect a workflow's exact `source_text_context_key` / `writeback_context_key` inputs before starting it.
3. If building or modifying a workflow, call `wtf_list_module_templates(module: "all")` first so you only reference real template/session/task IDs, then save via `wtf_save_workflow(...)`.

## Step 2 — Launch Cleanly
- Start via `wtf_start_run(workflow_id: ..., title: ..., initial_context_json: ..., context_files_json: ..., auto_advance: true)`.
- If feeding an existing file from disk (e.g. lore or JSON), pass `context_files_json: "{\"worldbuilding_lore\": \"out/lore.md\"}"` instead of pasting it inline.

## Step 3 — Monitor Without Busy-Looping
- Poll using `wtf_get_run_status(run_id: <id>, wait_seconds: 30)` so PHP waits cleanly for step transitions instead of burning agent steps.
- If a step shows `status: "rescuing"`, **Superfish** is actively diagnosing/repairing it—wait cleanly with `wtf_get_run_status(run_id, wait_seconds: 30)`.
- If a run is `paused` on a `manual` human-gate step, either ask the user or (if explicitly instructed) advance via `wtf_control_run(run_id, action: "complete_step")`.
- If a step is `failed`, inspect `error_text` and retry via `wtf_control_run(run_id, action: "retry_step")`.

## Step 4 — Read / Export Outputs
- Check `context_keys` sizes in `wtf_get_run_status`.
- For large outputs, save directly to disk via `wtf_read_run_context(run_id, context_key: "...", save_to_file: "temp/wtf_result.txt")` and present a download card using `serve_file_download`.
MD,
            ],
            [
                'slug' => 'comic_book_production',
                'title' => 'Comic Book Production Pipeline (v2.1)',
                'description' => 'End-to-end comic book episode creation from planning phases 1-6 and pass chain 149-163 through continuity validation/ingest, parallel queue frames, narseq, cinemagic, and Magazine PDF download.',
                'category' => 'production',
                'tool_profile' => 'production',
                'required_tools' => [
                    'query_db_readonly', 'write_file', 'read_file', 'list_files',
                    'recipe_get_generator_passes',
                    'continuity_save_tag', 'continuity_search_tags', 'continuity_expand_text',
                    'continuity_validate_and_ingest_file', 'continuity_export_sketches',
                    'cruzz_save_entity_field', 'cruzz_manage_entity',
                    'queue_enqueue', 'queue_run_worker', 'queue_get_status', 'queue_provider_config',
                    'narseq_manage_sequence', 'narseq_edit_items',
                    'cinemagic_manage_episodes', 'magazine_compile', 'magazine_get_series',
                    'serve_file_download',
                ],
                'forbidden_tools' => ['run_shell', 'query_db'],
                'doc_id' => null,
                'body_md' => <<<'MD'
# COMIC BOOK PRODUCTION RECIPE (v2.1 — Tool-Native)

## Hard Rules
- **NEVER use `run_shell` or raw SQL writes.** Every validation, ingestion, queue, sequence, and PDF action has a dedicated tool.
- **No tool-probing turns.** All required tools are auto-loaded by this recipe.
- **Work in narrow sequential passes**, never 25 finished pages in one dump.

## Step 1 — Pre-Flight & Pass Rules
1. Query `sketches` and `continuity_entities` via `query_db_readonly` to verify the 3-char `PREFIX` is free (or inspect existing tags) and freeze exact episode count + exact page count per episode.
2. Read the creative pass definitions cleanly with:
   `recipe_get_generator_passes(ids: [149,150,151,153,154,155,156,157,158,159,160,161,162,163])`

## Step 2 — Planning Phases 1–6 & Style Charter (Prose Only)
- Complete Scope, Cast, World, Narrative Shape, Style Charter (thesis, 12+ tells, line grammar, unique vocabulary, spatial tension, Valve cap), and Entertainment Audit.
- Register style tags **before** ingestion via `continuity_save_tag` with `entity_type: "style"` (`PREFIX_STYLE_BASE`, `PREFIX_STYLE_SUBJECT`/`NOTE`, `PREFIX_STYLE_DISTORTION`). Note: `continuity_tags_new` in JSON hardcodes `'character'`.
- Write style tags **positively** (no negative enemy words inside tag descriptions). Locations and artifacts are NEVER tags—describe them fresh in prose on every page.

## Step 3 — Sequential Pass Chain per Episode
Run in order: `163 (slot map == configured page count) -> 154 (outline, no prose) -> 150 -> 151 -> 153 -> 156 (page writer, dialogue-led!) -> 155 (dialogue editor) -> 157 (report) -> 158 (integrator) -> 159 (JSON compiler)`.
- **Dialogue Trap:** Pass 155 only edits existing speech. Ensure Pass 156 writes speech on 60%+ (target 90%+) of scene pages (~1.5–2.5 lines/page). Count lines after 155.
- **One sketch per page block** (`PREFIX EPxx SCN01_...`..`SCNN`, plus `PREFIX COVER_EPxx` last at index N).
- **Anatomy:** `[PREFIX] -> [Panel count & layout] -> [Environment] -> [Figures & action with ({PFX_TAG}) on first mention] -> [Text/SFX] -> [Quoted dialogue with named speaker] -> [{PFX_STYLE_*}]`.
- `DISTORTION` replaces `STYLE_BASE` (never stack both) and never fires on the final scene page. `STYLE_SUBJECT`/`STYLE_NOTE` may follow or precede `STYLE_BASE`.

## Step 4 — Write, Validate & Ingest (Zero Shell)
1. Save the episode JSON payload to disk using `write_file(path: "out/PFX_EPxx_payload.json", content: ...)`.
2. Validate and ingest directly via:
   `continuity_validate_and_ingest_file(path: "out/PFX_EPxx_payload.json", prefix: "PFX", episode: "EPxx", expected_scene_count: N, validate: true, ingest: true)`
   - Fix any reported errors and re-run (`sketches.name` is UNIQUE with `ON DUPLICATE KEY UPDATE`, so re-ingestion patches cleanly).
3. Verify `description_raw` device counts and 0 leftover `{` in `description` via `query_db_readonly`.

## Step 5 — Frame Generation (Defaults Only + Parallel Workers)
1. Verify `id_range` contains no foreign rows via `query_db_readonly`, then flag:
   `cruzz_manage_entity(entity: "sketches", operation: "regenerate", id_range: {start: a, end: b})`
2. Enqueue **with defaults only** (NEVER pass per-job `model`, `width`, `height`, `no_styles`, or `add_to_prompt` overrides):
   `queue_enqueue(entity_type: "sketches", note: "PFX EPxx — full episode")`
3. Launch parallel workers cleanly:
   `queue_run_worker(worker_type: "genworker", scope: "global", limit: 6, parallel_workers: 4, wait_seconds: 30)`
4. Monitor with `queue_get_status(map_run_id: ...)` until `pending: 0, processing: 0, failed: 0`, and confirm frames exist in `frames`.

## Step 6 — Sequences, Cinemagic & Magazine PDF
1. **RULE 0:** Episode sequences hold **scenes only** (no cover). Create via:
   `narseq_manage_sequence(operation: "create", name: "SHOW EPxx", category_id: 0, items: [{"sketch_id": ...}, ...])` (omit `frame_id`; server resolves latest frame).
2. Insert the cover into `NUCOVERS` at index 0:
   `narseq_edit_items(sequence_id: <NUCOVERS_ID>, operation: "insert", sketch_id: <cover_sketch_id>, frame_id: <cover_frame_id>, insert_index: 0)`
3. Assign episode to Cinemagic:
   `cinemagic_manage_episodes(cinemagic_id: <id>, operation: "assign", sequence_id: <seq_id>, chapter_label: "Episode N: Title", cover_frame_id: <cover_frame_id>)`
   Verify `cinemagics_2_sequences` `sort_order` afterwards.
4. Compile PDF:
   `magazine_compile(operation: "submit_pdf", series_id: <id>, sequence_id: <seq_id>, languages: "en", wait_seconds: 60)`
   Confirm `images_sent == items + 1`.
5. Deliver download card:
   `serve_file_download(source_type: "file_path", path: "media/magazines/series_<id>/magazine_seq<seq_id>_en.pdf", label: "Episode PDF")`
MD,
            ],
            [
                'slug' => 'scene_kitchen_v3',
                'title' => 'Scene Kitchen v3 — KG Continuity & Autopilot Studio',
                'description' => 'Compose, pre-validate, cook, inspect, repair, discard, export, and batch-autopilot Continuity-native scenes anchored to KG endurants, AniVoc/Directing tags, and project reservations.',
                'category' => 'production',
                'tool_profile' => 'production',
                'required_tools' => [
                    'sceki3_project_profile', 'sceki3_browse', 'sceki3_validate_scene',
                    'sceki3_cook_scene', 'sceki3_inspect_sketch', 'sceki3_sketch_ops',
                    'sceki3_audit', 'sceki3_manage_bindings', 'sceki3_manage_vocab',
                    'sceki3_manage_recipes', 'sceki3_export_sketch', 'sceki3_run_autopilot',
                    'continuity_save_tag', 'query_db_readonly',
                ],
                'forbidden_tools' => ['run_shell', 'query_db'],
                'doc_id' => null,
                'body_md' => <<<'MD'
# SCENE KITCHEN v3 RECIPE (KG + Continuity + Autopilot)

## Hard Rules
- **NEVER use `run_shell` or raw SQL writes.** Every Scene Kitchen discovery, validation, cook, inspect, repair, discard, binding, recipe, and autopilot step has a dedicated `sceki3_*` tool.
- **Keep the Knowledge Graph curated:** The KG (`kg_nodes` / `kg_node_items`) is a deliberate source of truth, NOT a dumping ground for tests or brainstorming. Keep `link_to_kg: false` (default) for tests, drafts, and autopilot runs — review tests via `sceki3_browse(mode: "batches")` or `sceki3_browse(mode: "history")`, and clean up unwanted batches with `sceki3_sketch_ops(operation: "discard_batch", batch_key: "...")`. Only set `link_to_kg: true` or call `link_sketch` when the user explicitly promotes a scene to canon.
- **Keep tool calls focused:** use `limit`/`offset` pagination in `sceki3_browse` instead of pulling huge dumps.

## Step 1 — Project Discovery & Binding Audit
1. Call `sceki3_project_profile(project_name: ...)` (or omit params to list all reserved projects) to get the territory `prefix`, `reservations`, registered `style_tags`, `categories`, and `cast_and_locations` in one call.
2. If `health.unbound_tags_count > 0` or `health.missing_frames_count > 0`, run `sceki3_audit(prefix: ..., mode: "bindings")` / `mode: "frame_coverage"`. Wire unambiguous matches in one step via `sceki3_manage_bindings(operation: "auto_bind_matches", prefix: "PFX", dry_run: true)` -> `dry_run: false`, or individually with `bind_tag`.
3. If a project needs a missing style tag, register it first via `continuity_save_tag(tag_name: "PFX_STYLE_BASE", entity_type: "style", description: "...")`.

## Step 2 — Browse Locations & Vocabulary
- Search locations/cast by name OR description: `sceki3_browse(mode: "kg_endurants", node_type: "location", query: "...")`.
- Discover vocabulary racks: `sceki3_browse(mode: "vocab_catalog")` or search across all racks at once with `sceki3_browse(mode: "vocab_search", query: "...", project_prefix: "PFX")`.

## Step 3 — Validate Before Cooking
- Always run `sceki3_validate_scene(...)` before `sceki3_cook_scene(...)` on new compositions to catch missing `{STYLE_*}` tags, unbound tags, valve conflicts (`STYLE_BASE` + `STYLE_DISTORTION`), or missing reference frames.

## Step 4 — Cook & Verify
- Cook via `sceki3_cook_scene(...)` (`inherit_frames: true`, `auto_tag_prefix: "PFX"`, and `link_to_kg: false` unless promoting to KG).
- Confirm stored lengths, `leftover_placeholders`, `sketch_frames`, and `kg_links` via `sceki3_inspect_sketch(sketch_id: <id>)`.

## Step 5 — Repair, Discard, Reuse, or Autopilot
- **Late tag fix:** `sceki3_sketch_ops(operation: "repair", sketch_id: <id>, re_inherit_frames: true, link_missing_kg_nodes: true)`.
- **Wrong cook cleanup:** `sceki3_sketch_ops(operation: "discard", sketch_id: <id>)` removes the sketch, `sketch_frames`, `sketch_ingredients`, and `kg_node_items` links atomically. Never delete `kg_node_items` by guessing IDs!
- **Save as reusable pot:** `sceki3_manage_recipes(operation: "save_from_sketch", sketch_id: <id>, name: "...")`.
- **Brainstorming batch:** `sceki3_run_autopilot(amount: 3, project_name: "...", recipe_id: ...)` for one-pass Continuity-native batches.
MD,
            ],
            [
                'slug' => 'kg_project_curation',
                'title' => 'Knowledge Graph Multi-Project Curation (3-Tier ID Reservations)',
                'description' => 'Authoritative workflow for creating, organizing, and linking KG categories, nodes, and edges while strictly honoring live project ID reservations in kg_id_reservations.',
                'category' => 'kg',
                'tool_profile' => 'kg',
                'required_tools' => [
                    'query_db_readonly',
                    'kg_list_nodes', 'kg_get_node', 'kg_manage_node', 'kg_manage_edges',
                    'kg_traverse_graph', 'kg_manage_categories', 'kg_continuity_matrix',
                    'kg_narrative_bundle', 'kg_serve_mini_graph',
                ],
                'forbidden_tools' => ['run_shell', 'write_file', 'query_db'],
                'doc_id' => null,
                'body_md' => <<<'MD'
# KG MULTI-PROJECT CURATION RECIPE (3-Tier ID Reservations)

## Authoritative Contract
`kg_categories`, `kg_nodes`, and `kg_node_items` are **shared across five live projects**, each with its own independent primary-key ID space:
1. **Identify the project AND the target table** before writing ANY new row.
2. Read the live reservation blocks and `current_id` ("next free") via `query_db_readonly`:
   `SELECT project_name, target_table, start_id, end_id, current_id FROM kg_id_reservations ORDER BY FIELD(target_table,'kg_categories','kg_nodes','kg_node_items'), start_id`
3. **NEVER omit the explicit ID** on creation—MariaDB's `AUTO_INCREMENT` points into whichever project sits at the frontier (currently THE BIRD IS A NERD) and will corrupt project boundaries!
   - New node -> `kg_manage_node(operation: "create", node_id: <next_free_in_kg_nodes>, ...)`
   - New category -> `kg_manage_categories(operation: "create", category_id: <next_free_in_kg_categories>, ...)`
   - New edge/link -> `kg_manage_edges(operation: "add", edge_id: <next_free_in_kg_node_items>, ...)` (or `edges: [{id: ..., ...}]`)
   (`KgEngine` automatically bumps `kg_id_reservations.current_id` when you pass an explicit ID inside a reserved block.)
4. Always judge project ownership by the full `start_id..end_id` range, never by bare leading digit alone.
5. Cross-project edges belong in the **source node's (`node_id`)** `kg_node_items` block; `item_id` may point to any project.
6. Use `kg_serve_mini_graph` whenever the user wants to visually inspect a node's neighborhood.
MD,
            ],
            [
                'slug' => 'frame_batch_pipeline',
                'title' => 'Queue & Scheduler Frame Batch Pipeline',
                'description' => 'Flag entities, inspect/update image worker defaults, enqueue map runs cleanly, launch parallel workers, and inspect scheduler/worker logs.',
                'category' => 'queue',
                'tool_profile' => 'production',
                'required_tools' => [
                    'cruzz_fetch_entities', 'cruzz_manage_entity',
                    'queue_enqueue', 'queue_run_worker', 'queue_get_status',
                    'queue_manage_items', 'queue_provider_config', 'queue_manage_map_runs',
                    'scheduler_get_status', 'scheduler_get_logs',
                ],
                'forbidden_tools' => ['run_shell', 'query_db'],
                'doc_id' => null,
                'body_md' => <<<'MD'
# FRAME BATCH PIPELINE RECIPE

1. **Check defaults & health first (optional if switching model):**
   - `scheduler_get_status()` to verify scheduler heartbeat is alive.
   - `queue_provider_config(operation: "get")` to verify current `global` / `manual` endpoint & model defaults. If changing models, update the scope default with `queue_provider_config(operation: "set_default", ...)`.
2. **Flag entities:**
   - `cruzz_manage_entity(entity: "<table_name>", operation: "regenerate", ids: [...] or id_range: {start, end})`
3. **Enqueue without per-job provider overrides:**
   - `queue_enqueue(entity_type: "<table_name>", note: "Semantic batch context")`
   - Avoid passing per-job `model`/`width`/`height`/`add_to_prompt` overrides unless explicitly requested, as scope defaults are safest.
4. **Execute parallel workers:**
   - `queue_run_worker(worker_type: "genworker", scope: "global", limit: 6, parallel_workers: 4, wait_seconds: 30)`
5. **Verify & recover:**
   - `queue_get_status(map_run_id: <id>)` until `pending: 0, processing: 0`.
   - If any items failed, inspect `scheduler_get_logs(task_id: 63)` or `queue_get_status(status: "failed", map_run_id: <id>)`, fix or reset with `queue_manage_items(operation: "reset_failed", map_run_id: <id>)`.
MD,
            ],
        ];
    }
}
