<?php
// src/Service/WtfAgentService.php
// ─────────────────────────────────────────────────────────────────────────────
// Compact, LLM-safe facade over App\Wtf\WorkflowExecutor and all WTF pluggable
// sub-modules (Wrish, Splash, Swarmish, Agentish, Sqlish, Scheduler, Superfish).
// Prevents giant context_json blobs from blowing up Chatty's tool results and
// ensures every WTF handler class is loaded cleanly inside CLI agent runners.
// ─────────────────────────────────────────────────────────────────────────────
namespace App\Service;

use PDO;
use Exception;
use App\Wtf\WorkflowExecutor;
use App\Wtf\HandlerRegistry;

require_once dirname(__DIR__) . '/Wtf/StepHandlerInterface.php';
require_once dirname(__DIR__) . '/Wtf/Handlers/ManualHandler.php';
require_once dirname(__DIR__) . '/Wtf/Handlers/NoopDelayHandler.php';
require_once dirname(__DIR__) . '/Wtf/Handlers/SchedulerTaskHandler.php';
require_once dirname(__DIR__) . '/Wtf/Handlers/WrishRunHandler.php';
require_once dirname(__DIR__) . '/Wtf/Handlers/SqlishRunHandler.php';
require_once dirname(__DIR__) . '/Wtf/Handlers/SplashRunHandler.php';
require_once dirname(__DIR__) . '/Wtf/Handlers/SubWorkflowHandler.php';
require_once dirname(__DIR__) . '/Wtf/Handlers/ContinuityIngestHandler.php';
require_once dirname(__DIR__) . '/Wtf/Handlers/SwarmishRunHandler.php';
require_once dirname(__DIR__) . '/Wtf/Handlers/AgentishRunHandler.php';
require_once dirname(__DIR__) . '/Wtf/Handlers/MdDocHandler.php';
require_once dirname(__DIR__) . '/Wtf/Handlers/FrameBatchHandler.php';
require_once dirname(__DIR__) . '/Wtf/Handlers/ComicPublishHandler.php';
require_once dirname(__DIR__) . '/Wtf/HandlerRegistry.php';
require_once dirname(__DIR__) . '/Wtf/WorkflowExecutor.php';

class WtfAgentService
{
    private PDO $pdo;
    private $spw;
    private string $projectRoot;
    private WorkflowExecutor $executor;

    public function __construct()
    {
        global $spw;
        $this->spw = $spw;
        $this->pdo = $spw->getPDO();
        $this->projectRoot = rtrim($spw->getProjectPath() ?: dirname(__DIR__, 2), '/');
        $this->executor = new WorkflowExecutor();
    }

    private function resolveUserId(): int
    {
        $uid = (int)($GLOBALS['spw_active_user_id'] ?? ($_SESSION['user_id'] ?? 1));
        return $uid > 0 ? $uid : 1;
    }

    public function listWorkflows(int $limit = 30): array
    {
        $userId = $this->resolveUserId();
        $limit = max(1, min(100, $limit));
        $page = $this->executor->listWorkflowsPaged($userId, 1, $limit);
        $out = [];
        foreach ($page['workflows'] as $w) {
            $stepsSummary = [];
            foreach ($w['steps'] ?? [] as $i => $s) {
                $stepsSummary[] = [
                    'order' => $i + 1,
                    'key' => $s['key'] ?? null,
                    'label' => $s['label'] ?? ('Step ' . ($i + 1)),
                    'handler_key' => $s['handler_key'] ?? '',
                ];
            }
            $out[] = [
                'id' => (int)$w['id'],
                'title' => $w['title'],
                'description' => $w['description'],
                'step_count' => count($stepsSummary),
                'steps' => $stepsSummary,
                'updated_at' => $w['updated_at'] ?? null,
            ];
        }
        return [
            'total' => $page['total'],
            'workflows' => $out,
            'available_handlers' => (new HandlerRegistry())->availableKeys(),
        ];
    }

    public function getWorkflow(int $workflowId): array
    {
        $userId = $this->resolveUserId();
        $wf = $this->executor->getWorkflow($userId, $workflowId);
        if (!$wf) {
            throw new Exception("Workflow #{$workflowId} not found.");
        }
        return $wf;
    }

    public function saveWorkflow(string $title, string $stepsJson, string $description = '', ?int $workflowId = null): array
    {
        $userId = $this->resolveUserId();
        $steps = json_decode($stepsJson, true);
        if (json_last_error() !== JSON_ERROR_NONE || !is_array($steps) || empty($steps)) {
            throw new Exception("steps_json must be a non-empty JSON array of step definitions: " . json_last_error_msg());
        }

        $payload = [
            'id' => $workflowId ?: null,
            'title' => trim($title),
            'description' => $description,
            'steps' => $steps,
        ];
        return $this->executor->saveWorkflow($userId, $payload);
    }

    public function listModuleTemplates(string $module = 'all'): array
    {
        $userId = $this->resolveUserId();
        $mod = strtolower(trim($module)) ?: 'all';
        $res = [];

        if ($mod === 'all' || $mod === 'splash') {
            $st = $this->pdo->prepare("SELECT id, name, description, global_model_override, auto_advance FROM splash_templates WHERE user_id = ? AND is_active = 1 ORDER BY id DESC LIMIT 50");
            $st->execute([$userId]);
            $res['splash_templates'] = $st->fetchAll(PDO::FETCH_ASSOC);
        }
        if ($mod === 'all' || $mod === 'swarmish') {
            try {
                new SwarmishEngine();
                $st = $this->pdo->prepare("SELECT id, name, split_mode, target_type, target_id, max_concurrency, merge_mode FROM swarmish_templates WHERE user_id = ? AND is_active = 1 ORDER BY id DESC LIMIT 50");
                $st->execute([$userId]);
                $res['swarmish_templates'] = $st->fetchAll(PDO::FETCH_ASSOC);
            } catch (\Throwable $e) { $res['swarmish_templates'] = []; }
        }
        if ($mod === 'all' || $mod === 'agentish') {
            try {
                new AgentishEngine();
                $st = $this->pdo->prepare("SELECT id, name, model, recipe_slug, tool_profile, max_steps, output_mode FROM agentish_templates WHERE user_id = ? AND is_active = 1 ORDER BY id DESC LIMIT 50");
                $st->execute([$userId]);
                $res['agentish_templates'] = $st->fetchAll(PDO::FETCH_ASSOC);
            } catch (\Throwable $e) { $res['agentish_templates'] = []; }
        }
        if ($mod === 'all' || $mod === 'sqlish') {
            $st = $this->pdo->prepare("SELECT id, name, target_table, operation_type, writeback_context_key FROM sqlish_op_templates WHERE user_id = ? AND is_active = 1 ORDER BY id DESC LIMIT 50");
            $st->execute([$userId]);
            $res['sqlish_templates'] = $st->fetchAll(PDO::FETCH_ASSOC);
        }
        if ($mod === 'all' || $mod === 'wrish') {
            $st = $this->pdo->prepare("SELECT session_id, title, updated_at FROM wrish_chat_sessions WHERE user_id = ? ORDER BY updated_at DESC LIMIT 30");
            $st->execute([$userId]);
            $res['wrish_sessions'] = $st->fetchAll(PDO::FETCH_ASSOC);
        }
        if ($mod === 'all' || $mod === 'scheduler') {
            $res['scheduled_tasks'] = $this->pdo->query("SELECT id, name, script_path, args, active FROM scheduled_tasks ORDER BY id ASC LIMIT 80")->fetchAll(PDO::FETCH_ASSOC);
        }
        if ($mod === 'all' || $mod === 'superfish') {
            try {
                $sf = new SuperfishEngine();
                $res['superfish_global_enabled'] = $sf->isGlobalEnabled($userId);
                $res['superfish_policies'] = array_map(fn($p) => [
                    'module_key' => $p['module_key'],
                    'trigger_mode' => $p['trigger_mode'],
                    'model' => $p['model'],
                ], $sf->listPolicies($userId));
            } catch (\Throwable $e) {}
        }

        return $res;
    }

    public function listRuns(int $limit = 15, ?string $status = null): array
    {
        $userId = $this->resolveUserId();
        $limit = max(1, min(50, $limit));
        $sql = "SELECT r.id, r.workflow_id, w.title AS workflow_title, r.title, r.status, r.current_step_id, r.auto_advance, r.created_at, r.updated_at, r.finished_at
                FROM wtf_runs r
                JOIN wtf_workflows w ON w.id = r.workflow_id
                WHERE r.user_id = ?";
        $params = [$userId];
        if ($status !== null && trim($status) !== '') {
            $sql .= " AND r.status = ?";
            $params[] = trim($status);
        }
        $sql .= " ORDER BY r.id DESC LIMIT {$limit}";
        $st = $this->pdo->prepare($sql);
        $st->execute($params);
        return ['runs' => $st->fetchAll(PDO::FETCH_ASSOC)];
    }

    public function startRun(
        int $workflowId,
        ?string $title = null,
        ?string $prompt = null,
        ?string $initialContextJson = null,
        ?string $contextFilesJson = null,
        bool $autoAdvance = true
    ): array {
        $userId = $this->resolveUserId();
        $context = [];

        if ($initialContextJson !== null && trim($initialContextJson) !== '') {
            $dec = json_decode($initialContextJson, true);
            if (json_last_error() !== JSON_ERROR_NONE || !is_array($dec)) {
                throw new Exception("initial_context_json is invalid JSON: " . json_last_error_msg());
            }
            $context = $dec;
        }

        $wfDef = $this->executor->getWorkflow($userId, $workflowId);
        $step0 = $wfDef['steps'][0] ?? null;
        $sKeyRaw = trim((string)($step0['config']['source_text_context_key'] ?? ''));
        $firstKey = $sKeyRaw !== '' ? trim((string)explode(',', $sKeyRaw)[0]) : '';

        if ($prompt !== null && trim($prompt) !== '') {
            if ($firstKey === 'source_text') {
                if (!isset($context['source_text'])) $context['source_text'] = $prompt;
            } else {
                if (!isset($context['prompt'])) $context['prompt'] = $prompt;
            }
        }

        if ($contextFilesJson !== null && trim($contextFilesJson) !== '') {
            $fileMap = json_decode($contextFilesJson, true);
            if (json_last_error() !== JSON_ERROR_NONE || !is_array($fileMap)) {
                throw new Exception("context_files_json must be a JSON object mapping context_key => relative_file_path.");
            }
            foreach ($fileMap as $ctxKey => $relPath) {
                $abs = $this->resolveSafePath((string)$relPath, true);
                if (!is_file($abs) || !is_readable($abs)) {
                    throw new Exception("File not readable for context key '{$ctxKey}': {$relPath}");
                }
                $raw = (string)file_get_contents($abs);
                $maybeJson = json_decode($raw, true);
                $val = (json_last_error() === JSON_ERROR_NONE && is_array($maybeJson)) ? $maybeJson : $raw;
                $context[(string)$ctxKey] = $val;
                // Studio/Chatty put "[Staged payload file: <path>]" into the prompt.
                // Swap that placeholder for the real file content.
                $ph = '[Staged payload file: ' . $relPath . ']';
                foreach (['prompt', 'source_text'] as $pk) {
                    if (isset($context[$pk]) && is_string($context[$pk]) && str_contains($context[$pk], $ph)) {
                        $context[$pk] = str_replace($ph, $raw, $context[$pk]);
                    }
                }


                
                
            }
        }

        if ($step0 && in_array($step0['handler_key'] ?? '', ['wrish_run', 'continuity_ingest', 'sqlish_run', 'splash_run', 'swarmish_run', 'agentish_run', 'md_doc'], true)) {
            if ($firstKey !== '' && $firstKey !== 'prompt' && $firstKey !== 'source_text' && !isset($context[$firstKey])) {
                if (isset($context['prompt'])) $context[$firstKey] = $context['prompt'];
                elseif (isset($context['source_text'])) $context[$firstKey] = $context['source_text'];
                elseif (count($context) === 1) $context[$firstKey] = reset($context);
            }
        }

        $run = $this->executor->startRun($userId, $workflowId, $title ?: null, $context, $autoAdvance);
        return $this->summarizeRun($userId, $run, true);
    }

    public function getRunPlan(int $runId): array
    {
        $userId = $this->resolveUserId();
        $run = $this->executor->getRun($userId, $runId);
        if (!$run) {
            throw new Exception("WTF Run #{$runId} not found.");
        }
        $wf = $this->executor->getWorkflow($userId, (int)$run['workflow_id']);
        $stepsPlan = [];
        foreach ($run['steps'] ?? [] as $s) {
            $stepsPlan[] = [
                'step_id' => (int)$s['id'],
                'order' => (int)$s['sort_order'] + 1,
                'step_key' => $s['step_key'],
                'label' => $s['label'],
                'handler_key' => $s['handler_key'],
                'config' => $s['config'] ?? [],
                'status' => $s['status'],
                'attempts' => (int)$s['attempts'],
                'result_summary' => $s['result_summary'],
                'error_text' => $s['error_text'],
            ];
        }
        return [
            'run_id' => (int)$run['id'],
            'title' => $run['title'],
            'status' => $run['status'],
            'auto_advance' => (bool)$run['auto_advance'],
            'current_step_id' => $run['current_step_id'] ? (int)$run['current_step_id'] : null,
            'workflow' => $wf ? [
                'id' => (int)$wf['id'],
                'title' => $wf['title'],
                'description' => $wf['description'],
            ] : null,
            'plan_steps' => $stepsPlan,
            'context_keys' => $this->describeContextKeys($run['context'] ?? []),
        ];
    }

    public function getRunStatus(int $runId, int $waitSeconds = 0, bool $includeContextKeys = true): array
    {
        $userId = $this->resolveUserId();
        $run = $this->executor->getRun($userId, $runId);
        if (!$run) {
            throw new Exception("WTF Run #{$runId} not found.");
        }

        $waitSeconds = max(0, min(45, $waitSeconds));
        if ($waitSeconds > 0 && in_array($run['status'], ['running', 'pending'], true)) {
            $initSig = $this->runProgressSig($run);
            $deadline = microtime(true) + $waitSeconds;
            while (microtime(true) < $deadline) {
                sleep(2);
                $fresh = $this->executor->getRun($userId, $runId);
                if (!$fresh) break;
                $run = $fresh;
                if (!in_array($run['status'], ['running', 'pending'], true) || $this->runProgressSig($run) !== $initSig) {
                    break;
                }
            }
        }

        return $this->summarizeRun($userId, $run, $includeContextKeys);
    }

    public function readRunContext(
        int $runId,
        ?string $contextKey = null,
        int $offset = 0,
        int $limit = 12000,
        ?string $saveToFile = null
    ): array {
        $userId = $this->resolveUserId();
        $run = $this->executor->getRun($userId, $runId);
        if (!$run) {
            throw new Exception("WTF Run #{$runId} not found.");
        }

        $ctx = $run['context'] ?? [];
        if ($contextKey === null || trim($contextKey) === '') {
            return [
                'run_id' => $runId,
                'keys' => $this->describeContextKeys($ctx),
            ];
        }

        $key = trim($contextKey);
        if (!array_key_exists($key, $ctx)) {
            throw new Exception("Context key '{$key}' not found on WTF Run #{$runId}. Available keys: " . implode(', ', array_keys($ctx)));
        }

        $val = $ctx[$key];
        $str = is_string($val) ? $val : json_encode($val, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);

        if ($saveToFile !== null && trim($saveToFile) !== '') {
            $abs = $this->resolveSafePath($saveToFile, false);
            $dir = dirname($abs);
            if (!is_dir($dir)) @mkdir($dir, 0775, true);
            $bytes = file_put_contents($abs, $str);
            return [
                'run_id' => $runId,
                'context_key' => $key,
                'saved_to' => $saveToFile,
                'bytes_written' => $bytes,
            ];
        }

        $totalLen = mb_strlen($str, 'UTF-8');
        $offset = max(0, $offset);
        $limit = max(100, min(20000, $limit));
        $slice = mb_substr($str, $offset, $limit, 'UTF-8');

        return [
            'run_id' => $runId,
            'context_key' => $key,
            'total_chars' => $totalLen,
            'offset' => $offset,
            'returned_chars' => mb_strlen($slice, 'UTF-8'),
            'has_more' => ($offset + $limit) < $totalLen,
            'content' => $slice,
        ];
    }

    public function controlRun(int $runId, string $action, ?int $stepId = null, string $noteOrReason = ''): array
    {
        $userId = $this->resolveUserId();
        $act = strtolower(trim($action));

        if ($act === 'add_note') {
            $this->executor->addNote($userId, $runId, $noteOrReason, $stepId);
            $run = $this->executor->getRun($userId, $runId);
            return $this->summarizeRun($userId, $run, false);
        }

        if (in_array($act, ['complete_step', 'skip_step', 'retry_step'], true) && empty($stepId)) {
            $curRun = $this->executor->getRun($userId, $runId);
            if (!$curRun) throw new Exception("WTF Run #{$runId} not found.");
            $stepId = (int)($curRun['current_step_id'] ?? 0);
            if ($stepId <= 0) {
                foreach ($curRun['steps'] as $s) {
                    if (in_array($s['status'], ['active', 'failed', 'rescuing'], true)) {
                        $stepId = (int)$s['id'];
                        break;
                    }
                }
            }
            if ($stepId <= 0) throw new Exception("No active or failed step found; pass step_id explicitly.");
        }

        $run = match ($act) {
            'advance'       => $this->executor->advance($userId, $runId),
            'pause'         => $this->executor->pauseRun($userId, $runId),
            'resume'        => $this->executor->resumeRun($userId, $runId),
            'cancel'        => $this->executor->cancelRun($userId, $runId),
            'retry_step'    => $this->executor->retryStep($userId, $runId, (int)$stepId),
            'skip_step'     => $this->executor->skipStep($userId, $runId, (int)$stepId, $noteOrReason),
            'complete_step' => $this->executor->completeStepManually($userId, $runId, (int)$stepId, $noteOrReason),
            default         => throw new Exception("Unknown action '{$action}'. Allowed: advance, pause, resume, cancel, retry_step, skip_step, complete_step, add_note."),
        };

        return $this->summarizeRun($userId, $run, true);
    }

    // ── PRIVATE HELPERS ──────────────────────────────────────────────────────

    private function runProgressSig(array $run): string
    {
        $stepsSig = implode('|', array_map(fn($s) => $s['id'] . ':' . $s['status'] . ':' . ($s['result_summary'] ?? ''), $run['steps'] ?? []));
        return $run['status'] . '#' . ($run['current_step_id'] ?? '') . '#' . $stepsSig;
    }

    private function summarizeRun(int $userId, array $run, bool $includeContextKeys): array
    {
        $stepsOut = [];
        foreach ($run['steps'] ?? [] as $s) {
            $stepsOut[] = [
                'id' => (int)$s['id'],
                'order' => (int)$s['sort_order'] + 1,
                'step_key' => $s['step_key'],
                'label' => $s['label'],
                'handler_key' => $s['handler_key'],
                'status' => $s['status'],
                'attempts' => (int)$s['attempts'],
                'result_summary' => $s['result_summary'],
                'error_text' => $s['error_text'],
            ];
        }

        $events = $this->executor->getRunEvents($userId, (int)$run['id'], 200);
        $recentEvents = array_map(fn($ev) => [
            'type' => $ev['event_type'],
            'step_id' => $ev['step_id'],
            'message' => $ev['message'],
        ], array_slice($events, -15));

        $out = [
            'id' => (int)$run['id'],
            'workflow_id' => (int)$run['workflow_id'],
            'title' => $run['title'],
            'status' => $run['status'],
            'auto_advance' => (bool)$run['auto_advance'],
            'current_step_id' => $run['current_step_id'] ? (int)$run['current_step_id'] : null,
            'steps' => $stepsOut,
            'recent_events' => $recentEvents,
            'created_at' => $run['created_at'],
            'updated_at' => $run['updated_at'],
            'finished_at' => $run['finished_at'],
        ];
        if ($includeContextKeys) {
            $out['context_keys'] = $this->describeContextKeys($run['context'] ?? []);
        }
        return $out;
    }

    private function describeContextKeys(array $ctx): array
    {
        $out = [];
        foreach ($ctx as $k => $v) {
            $str = is_string($v) ? $v : json_encode($v, JSON_UNESCAPED_UNICODE);
            $len = strlen((string)$str);
            $out[] = [
                'key' => $k,
                'type' => is_array($v) ? 'json' : gettype($v),
                'bytes' => $len,
                'preview' => mb_substr(preg_replace('/\s+/', ' ', (string)$str), 0, 140, 'UTF-8'),
            ];
        }
        return $out;
    }

    private function resolveSafePath(string $relPath, bool $mustExist): string
    {
        $rel = ltrim(str_replace("\0", '', $relPath), '/');
        if ($rel === '' || preg_match('#(^|/)\.\.(/|$)#', $rel)) {
            throw new Exception("Invalid relative path '{$relPath}'.");
        }
        if ($rel === 'token' || str_starts_with($rel, 'token/') || preg_match('#(^|/)\.env#', $rel)) {
            throw new Exception("Access to credential paths is blocked.");
        }
        $candidate = $this->projectRoot . '/' . $rel;
        if ($mustExist) {
            $real = realpath($candidate);
            if ($real === false || ($real !== $this->projectRoot && !str_starts_with($real, $this->projectRoot . '/'))) {
                throw new Exception("Path does not exist or escapes project root: {$relPath}");
            }
            return $real;
        }
        return $candidate;
    }
}
