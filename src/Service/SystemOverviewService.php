<?php
// src/Service/SystemOverviewService.php
// ─────────────────────────────────────────────────────────────────────────────
// Live System Introspection & Audience Level Service.
// Reflects live HandlerRegistry, wtf_workflows, chatty_kickstarters, and
// agent_recipes at call time so AI agents never rely on stale static docs or
// resort to scanning the filesystem with run_shell.
// ─────────────────────────────────────────────────────────────────────────────
namespace App\Service;

use PDO;
use App\Wtf\HandlerRegistry;

class SystemOverviewService
{
    private PDO $pdo;
    private string $projectRoot;

    public function __construct()
    {
        global $spw;
        $this->pdo = $spw->getPDO();
        $this->projectRoot = rtrim($spw->getProjectPath() ?: dirname(__DIR__, 2), '/');
    }

    private function resolveUserId(): int
    {
        $uid = (int)($GLOBALS['spw_active_user_id'] ?? ($_SESSION['user_id'] ?? 1));
        return $uid > 0 ? $uid : 1;
    }

    public function setAudienceLevel(string $level, string $reason = ''): array
    {
        $clean = strtolower(trim($level));
        if (!in_array($clean, ['creator', 'admin'], true)) {
            return [
                'ok' => false,
                'error' => "Invalid level '{$level}'. Allowed: 'creator' or 'admin'.",
            ];
        }

        return [
            'ok' => true,
            'audience_level' => $clean,
            'audience_level_update' => $clean,
            'reason' => trim($reason),
            'message' => $clean === 'admin'
                ? 'Switched to Admin explanation style (technical internals, configs, tables, and diagnostics enabled).'
                : 'Switched to Creator explanation style (plain, friendly, non-technical explanations).',
        ];
    }

    public function getOverview(?string $audience = null, string $focus = 'all'): array
    {
        $userId = $this->resolveUserId();
        $aud = strtolower(trim((string)($audience ?? ($GLOBALS['spw_active_audience_level'] ?? 'creator'))));
        if (!in_array($aud, ['creator', 'admin'], true)) {
            $aud = 'creator';
        }
        $foc = strtolower(trim($focus ?: 'all'));
        if (!in_array($foc, ['all', 'workflows', 'kickstarters', 'handlers', 'recipes'], true)) {
            $foc = 'all';
        }

        $isAdmin = ($aud === 'admin');
        $out = [
            'ok' => true,
            'audience' => $aud,
            'focus' => $foc,
            'overview' => $isAdmin
                ? 'SAGE/Chatty/WTF Pipeline: Kickstarters (chatty_kickstarters) compile guided user inputs into Chatty Agent or Agentish prompts. WTF (WorkflowExecutor) orchestrates ordered step handlers (Wrish, Splash, Swarmish, Agentish, Sqlish, ContinuityIngest, FrameBatch, ComicPublish, MdDoc, SubWorkflow, SchedulerTask) driven by TaskRunnerScheduler heartbeat.'
                : 'This studio turns your story ideas or prepared scripts into complete illustrated comic books and PDFs. You can use the Kickstart / Studio order form to start a workflow in one click, track each creative and drawing stage live, and download your finished PDF when ready.',
        ];

        if ($foc === 'all' || $foc === 'handlers') {
            $out['step_capabilities'] = $this->describeLiveHandlers($isAdmin);
        }

        if ($foc === 'all' || $foc === 'kickstarters') {
            $out['kickstarters'] = $this->describeLiveKickstarters($userId, $isAdmin);
        }

        if ($foc === 'all' || $foc === 'workflows') {
            $out['workflows'] = $this->describeLiveWorkflows($userId, $isAdmin);
        }

        if ($isAdmin && ($foc === 'all' || $foc === 'recipes')) {
            $out['recipes'] = $this->describeLiveRecipes($userId);
        }

        return $out;
    }

    private function describeLiveHandlers(bool $isAdmin): array
    {
        $keys = [];
        try {
            $files = [
                '/src/Wtf/StepHandlerInterface.php',
                '/src/Wtf/Handlers/ManualHandler.php',
                '/src/Wtf/Handlers/NoopDelayHandler.php',
                '/src/Wtf/Handlers/SchedulerTaskHandler.php',
                '/src/Service/GeneratorRepository.php',
                '/src/Service/WrishEngine.php',
                '/src/Wtf/Handlers/WrishRunHandler.php',
                '/src/Service/SqlishEngine.php',
                '/src/Wtf/Handlers/SqlishRunHandler.php',
                '/src/Service/SplashEngine.php',
                '/src/Wtf/Handlers/SplashRunHandler.php',
                '/src/Wtf/Handlers/SubWorkflowHandler.php',
                '/src/Service/ContinuityEngine.php',
                '/src/Wtf/Handlers/ContinuityIngestHandler.php',
                '/src/Service/SwarmishEngine.php',
                '/src/Wtf/Handlers/SwarmishRunHandler.php',
                '/src/Service/AgentishEngine.php',
                '/src/Wtf/Handlers/AgentishRunHandler.php',
                '/src/Wtf/Handlers/MdDocHandler.php',
                '/src/Wtf/Handlers/FrameBatchHandler.php',
                '/src/Wtf/Handlers/ComicPublishHandler.php',
                '/src/Wtf/HandlerRegistry.php',
            ];
            foreach ($files as $rel) {
                $abs = $this->projectRoot . $rel;
                if (is_file($abs)) require_once $abs;
            }
            if (class_exists('\App\Wtf\HandlerRegistry')) {
                $keys = (new HandlerRegistry())->availableKeys();
            }
        } catch (\Throwable $e) {}

        $catalog = [
            'wrish_run' => [
                'label' => 'Story Invention (Wrish)',
                'creator' => 'Invents the world, characters, visual style, and episode outlines step by step.',
                'admin' => 'Multi-turn battle-plan showrunner (WrishEngine). Reads prompt / source_text_context_key, writes writeback_context_key.',
            ],
            'swarmish_run' => [
                'label' => 'Parallel Episode Fan-Out (Swarmish)',
                'creator' => 'Splits a multi-episode story into separate episodes and produces them in parallel, then merges the results.',
                'admin' => 'Split -> parallel fan-out -> merge (SwarmishEngine -> Splash/WTF/Generator). Uses source_text_context_key, shared_text_context_key, writeback_context_key.',
            ],
            'splash_run' => [
                'label' => 'Writers Room Script Polish (Splash)',
                'creator' => 'Passes your story through specialized AI writers, editors, and compilers to produce the finished page-by-page script.',
                'admin' => 'Linear/wired role chain (SplashEngine, splash_templates.wiring_json). Respects per-role receive_source & model_override.',
            ],
            'agentish_run' => [
                'label' => 'Bounded AI Specialist (Agentish)',
                'creator' => 'Runs a focused AI specialist step using a saved playbook or Kickstarter template.',
                'admin' => 'Bounded AgentLoopEngine step (AgentishEngine) with Recipe, Tool Profile, step/time caps, optional kickstarter_id, and text/json output.',
            ],
            'continuity_ingest' => [
                'label' => 'Character & Scene Preparation',
                'creator' => 'Saves character appearances and page-by-page visual descriptions so artwork stays consistent.',
                'admin' => 'Parses JSON payloads (ContinuityEngine::ingestPayload) into continuity_entities + sketches, outputting {ids, min_id, max_id, count}.',
            ],
            'frame_batch' => [
                'label' => 'Illustration Drawing Batch',
                'creator' => 'Draws all comic page and cover illustrations in parallel and automatically fixes prompts if any image fails.',
                'admin' => 'Isolated map_runs + map_run_queue batch with parallel genworker_queue.sh workers and Tier-1 SketchPromptRewriter passes.',
            ],
            'comic_publish' => [
                'label' => 'Magazine & PDF Publishing',
                'creator' => 'Assembles your finished pages and cover into a downloadable comic book PDF.',
                'admin' => 'Deterministic Narseq -> Cinemagic -> cinemagic_series (anime_bleed/A4_auto) -> MagazineEngine PDF job -> canonical PDF URLs.',
            ],
            'sqlish_run' => [
                'label' => 'Structured Data Extraction',
                'creator' => 'Extracts structured fields from story text.',
                'admin' => 'SqlishEngine schema-guided extraction & DB insert/update.',
            ],
            'md_doc' => [
                'label' => 'Document Load / Save',
                'creator' => 'Reads from or saves to your saved markdown library.',
                'admin' => 'Reads/writes/appends documentations table rows into/from WTF context.',
            ],
            'sub_workflow' => [
                'label' => 'Nested Workflow',
                'creator' => 'Runs another saved workflow inside this step.',
                'admin' => 'Spawns child wtf_runs via SubWorkflowHandler with input_mapping/output_mapping.',
            ],
            'scheduler_task' => [
                'label' => 'Background Task',
                'creator' => 'Runs a background system job and waits for it to finish.',
                'admin' => 'Triggers/watches scheduled_tasks + task_runs.',
            ],
            'manual' => [
                'label' => 'Human Review Checkpoint',
                'creator' => 'Pauses so you can review and approve before continuing.',
                'admin' => 'Human-gated step pausing wtf_runs until complete_step.',
            ],
            'noop_delay' => [
                'label' => 'Placeholder',
                'creator' => 'Passes straight through.',
                'admin' => 'Auto-completes immediately.',
            ],
        ];

        $items = [];
        foreach ($keys as $k) {
            $meta = $catalog[$k] ?? [
                'label' => ucwords(str_replace('_', ' ', $k)),
                'creator' => 'Workflow processing step.',
                'admin' => 'Registered handler in HandlerRegistry.',
            ];
            if ($isAdmin) {
                $items[] = [
                    'handler_key' => $k,
                    'label' => $meta['label'],
                    'description' => $meta['admin'],
                ];
            } else {
                if ($k === 'noop_delay') continue;
                $items[] = [
                    'capability' => $meta['label'],
                    'description' => $meta['creator'],
                ];
            }
        }
        return $items;
    }

    private function describeLiveKickstarters(int $userId, bool $isAdmin): array
    {
        $out = [];
        try {
            $st = $this->pdo->prepare("SELECT id, slug, title, description, fields_json, is_default FROM chatty_kickstarters WHERE user_id = ? AND is_enabled = 1 ORDER BY is_default DESC, id ASC");
            $st->execute([$userId]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $fields = json_decode((string)($r['fields_json'] ?? '[]'), true) ?: [];
                $fieldLabels = array_values(array_filter(array_map(fn($f) => $f['label'] ?? null, $fields)));
                $row = [
                    'title' => $r['title'],
                    'description' => $r['description'],
                    'is_default' => (bool)$r['is_default'],
                    'inputs' => $fieldLabels,
                ];
                if ($isAdmin) {
                    $row['id'] = (int)$r['id'];
                    $row['slug'] = $r['slug'];
                }
                $out[] = $row;
            }
        } catch (\Throwable $e) {}
        return $out;
    }

    private function describeLiveWorkflows(int $userId, bool $isAdmin): array
    {
        $out = [];
        try {
            $st = $this->pdo->prepare("SELECT id, title, description, steps_json FROM wtf_workflows WHERE user_id = ? AND is_active = 1 ORDER BY updated_at DESC LIMIT 30");
            $st->execute([$userId]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $w) {
                $steps = json_decode((string)($w['steps_json'] ?? '[]'), true) ?: [];
                if ($isAdmin) {
                    $out[] = [
                        'id' => (int)$w['id'],
                        'title' => $w['title'],
                        'description' => $w['description'],
                        'steps' => array_map(fn($s, $i) => [
                            'order' => $i + 1,
                            'label' => $s['label'] ?? '',
                            'handler_key' => $s['handler_key'] ?? '',
                            'source_key' => $s['config']['source_text_context_key'] ?? null,
                            'writeback_key' => $s['config']['writeback_context_key'] ?? null,
                            'template_id' => $s['config']['template_id'] ?? null,
                        ], $steps, array_keys($steps)),
                    ];
                } else {
                    $out[] = [
                        'id' => (int)$w['id'],
                        'title' => $w['title'],
                        'description' => $w['description'],
                        'stages' => array_map(fn($s) => $s['label'] ?? 'Step', $steps),
                    ];
                }
            }
        } catch (\Throwable $e) {}
        return $out;
    }

    private function describeLiveRecipes(int $userId): array
    {
        try {
            require_once __DIR__ . '/RecipeEngine.php';
            $re = new RecipeEngine();
            $res = $re->searchRecipes(null, null, $userId);
            return array_map(fn($r) => [
                'slug' => $r['slug'],
                'title' => $r['title'],
                'tool_profile' => $r['tool_profile'],
                'description' => $r['description'],
            ], $res['recipes'] ?? []);
        } catch (\Throwable $e) {
            return [];
        }
    }
}