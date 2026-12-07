<?php
// src/Wtf/Handlers/NarseqPdfHandler.php
// ─────────────────────────────────────────────────────────────────────────────
// WTF — Work The Flow
// Handler: 'narseq_pdf'. Ephemeral Full-Bleed A4-Auto PDF Export (no stored PDFs,
// no cinemagic_series creation). Accepts runtime inputs from run context or
// upstream steps (narrative_sequence ID, map_run ID, frame_ids, or sketch_ids).
// Never expects IDs to be hardcoded inside the workflow step plugin config.
// ─────────────────────────────────────────────────────────────────────────────
namespace App\Wtf\Handlers;

use App\Wtf\StepHandlerInterface;
use App\Service\NarseqEngine;
use PDO;
use Exception;

class NarseqPdfHandler implements StepHandlerInterface
{
    private PDO $pdo;
    private string $projectRoot;
    private string $publicPathAbs;

    public function __construct()
    {
        global $spw;
        $this->pdo = $spw->getPDO();
        $this->projectRoot = rtrim($spw->getProjectPath() ?: dirname(__DIR__, 3), '/');
        $this->publicPathAbs = rtrim((string)($spw->getPublicPath() ?: ($this->projectRoot . '/public')), '/');
    }

    public function execute(array $step, array $context): array
    {
        $config       = $step['config'] ?? [];
        $sourceKey    = trim((string)($config['source_text_context_key'] ?? ''));
        $writebackKey = trim((string)($config['writeback_context_key'] ?? ''));
        $inputMode    = strtolower(trim((string)($config['input_mode'] ?? 'auto')));
        if (!in_array($inputMode, ['auto', 'sequence', 'map_run'], true)) {
            $inputMode = 'auto';
        }
        $pyapiUrl = trim((string)($config['pyapi_url'] ?? ''));
        if ($pyapiUrl === '') {
            $pyapiUrl = (string)($GLOBALS['WORDNET_PYAPI_URL'] ?? 'http://127.0.0.1:8009');
        }

        $pollState = is_array($step['result'] ?? null) ? $step['result'] : [];

        require_once $this->projectRoot . '/src/Service/NarseqEngine.php';
        $narseq = new NarseqEngine();

        try {
            // ── POLLING PHASE ────────────────────────────────────────────────
            $pyJobId = trim((string)($pollState['pyapi_job_id'] ?? ''));
            if ($pyJobId !== '' && empty($step['is_retry'])) {
                $pollPyUrl = (string)($pollState['pyapi_url'] ?: $pyapiUrl);
                $poll = $narseq->pollEphemeralPdfJob($pyJobId, $pollPyUrl);
                $status = (string)($poll['status'] ?? 'pending');

                if ($status === 'error') {
                    return [
                        'success' => false,
                        'error'   => "Ephemeral PDF failed (PyAPI job {$pyJobId}): " . ($poll['error_message'] ?? 'Unknown error'),
                        'data'    => $pollState,
                    ];
                }
                if ($status !== 'done') {
                    return [
                        'in_progress' => true,
                        'summary'     => "Rendering ephemeral PDF ({$pollState['source_title']}, {$pollState['frames_count']} page(s): {$status})...",
                        'data'        => $pollState,
                    ];
                }

                return $this->finalizeSuccess($pollState, $writebackKey);
            }

            // ── SUBMISSION PHASE (first tick or retry) ───────────────────────
            $resolved = $this->resolveRuntimeFrames($narseq, $config, $context, $sourceKey, $inputMode);
            $options = [
                'pdf_full_upright'   => !isset($config['pdf_full_upright'])   || !empty($config['pdf_full_upright']),
                'pdf_full_landscape' => !isset($config['pdf_full_landscape']) || !empty($config['pdf_full_landscape']),
                'pdf_disable_texts'  => !isset($config['pdf_disable_texts'])  || !empty($config['pdf_disable_texts']),
                'pdf_disable_fuki'   => !isset($config['pdf_disable_fuki'])   || !empty($config['pdf_disable_fuki']),
                'pdf_layout'         => trim((string)($config['pdf_layout'] ?? ''))    ?: 'anime_bleed',
                'pdf_page_size'      => trim((string)($config['pdf_page_size'] ?? '')) ?: 'A4_auto',
                'ttl_seconds'        => 86400, // Keep temp PDF on PyAPI up to 24h for async runs; never stored in public/
            ];

            $seqIdForMeta = ($resolved['source_type'] === 'sequence') ? (int)$resolved['source_id'] : 0;
            $sub = $narseq->submitEphemeralPdfFromFrames(
                $resolved['title'],
                $seqIdForMeta,
                $resolved['frames'],
                $pyapiUrl,
                $this->publicPathAbs,
                $options
            );

            $stateData = [
                'pyapi_job_id'  => $sub['pyapi_job_id'],
                'pyapi_url'     => $sub['pyapi_url'],
                'source_type'   => $resolved['source_type'],
                'source_id'     => $resolved['source_id'],
                'source_title'  => $resolved['title'],
                'frames_count'  => $sub['frames_count'],
                'images_sent'   => $sub['images_sent'],
                'missing_files' => $sub['missing_files'],
            ];

            return [
                'in_progress' => true,
                'summary'     => "Submitted ephemeral PDF job for {$resolved['title']} ({$sub['images_sent']} image(s))...",
                'data'        => $stateData,
            ];
        } catch (Exception $e) {
            return [
                'success' => false,
                'error'   => 'narseq_pdf error: ' . $e->getMessage(),
                'data'    => $pollState,
            ];
        }
    }

    private function finalizeSuccess(array $state, string $writebackKey): array
    {
        $seqId = (($state['source_type'] ?? '') === 'sequence') ? (int)($state['source_id'] ?? 0) : 0;
        $dlParams = [
            'action'       => 'download_ephemeral_pdf',
            'pyapi_job_id' => $state['pyapi_job_id'],
            'pyapi_url'    => $state['pyapi_url'],
        ];
        if ($seqId > 0) {
            $dlParams['sequence_id'] = $seqId;
        } else {
            $dlParams['title'] = (string)($state['source_title'] ?? 'narseq_pdf');
        }
        $downloadUrl = '/narseq_api.php?' . http_build_query($dlParams);

        $outData = $state + [
            'ok'           => true,
            'download_url' => $downloadUrl,
            'pdf_urls'     => [$downloadUrl],
        ];

        $res = [
            'success' => true,
            'summary' => "Ephemeral PDF ready ({$state['source_title']}, {$state['frames_count']} page(s)): {$downloadUrl}",
            'data'    => $outData,
        ];

        if ($writebackKey !== '') {
            $res['context_patch'] = [$writebackKey => $outData];
        }
        return $res;
    }

    private function resolveRuntimeFrames(
        NarseqEngine $narseq,
        array $config,
        array $context,
        string $sourceKey,
        string $inputMode
    ): array {
        $candidates = [];

        // 1. Check explicitly wired source_text_context_key (+ extra_source_keys)
        $keys = array_values(array_unique(array_filter(array_map('trim', explode(',', $sourceKey)), fn($k) => $k !== '')));
        if (!empty($config['extra_source_keys']) && is_array($config['extra_source_keys'])) {
            foreach ($config['extra_source_keys'] as $ek) {
                $k = trim(is_array($ek) ? (string)($ek['key'] ?? '') : (string)$ek);
                if ($k !== '' && !in_array($k, $keys, true)) $keys[] = $k;
            }
        }
        foreach ($keys as $k) {
            if (isset($context[$k])) {
                $candidates[] = ['key' => $k, 'val' => $context[$k]];
            }
        }

        // 2. Fallback to standard runtime context keys (Start Run modal / ad-hoc JSON)
        if (empty($candidates)) {
            $stdKeys = match ($inputMode) {
                'sequence' => ['sequence_id', 'sequence_ids', 'source_text', 'prompt'],
                'map_run'  => ['map_run_id', 'map_run_ids', 'frame_ids', 'source_text', 'prompt'],
                default    => ['sequence_id', 'sequence_ids', 'map_run_id', 'map_run_ids', 'frame_ids', 'sketch_ids', 'ids', 'source_text', 'prompt'],
            };
            foreach ($stdKeys as $sk) {
                if (isset($context[$sk]) && $context[$sk] !== '' && $context[$sk] !== []) {
                    $candidates[] = ['key' => $sk, 'val' => $context[$sk]];
                }
            }
        }

        if (empty($candidates)) {
            throw new Exception("No runtime PDF input found in context. Pass sequence_id, map_run_id, frame_ids, or wire an upstream step (like frame_batch / continuity_ingest).");
        }

        $allFrames = [];
        $titles    = [];
        $srcTypes  = [];
        $srcIds    = [];

        foreach ($candidates as $c) {
            $parsed = $this->parseCandidate($narseq, $c['key'], $c['val'], $inputMode);
            if (!empty($parsed['frames'])) {
                foreach ($parsed['frames'] as $f) $allFrames[] = $f;
                if (!empty($parsed['title'])) $titles[] = $parsed['title'];
                $srcTypes[] = $parsed['source_type'];
                if (!empty($parsed['source_id'])) $srcIds[] = (int)$parsed['source_id'];
            }
        }

        if (empty($allFrames)) {
            throw new Exception('Resolved runtime input contained 0 valid frames.');
        }

        $uniqueTypes = array_values(array_unique($srcTypes));
        return [
            'source_type' => count($uniqueTypes) === 1 ? $uniqueTypes[0] : 'mixed',
            'source_id'   => count($srcIds) === 1 ? $srcIds[0] : 0,
            'title'       => count($titles) === 1 ? $titles[0] : implode(' + ', array_slice(array_unique($titles), 0, 3)),
            'frames'      => $allFrames,
        ];
    }

    private function parseCandidate(NarseqEngine $narseq, string $key, mixed $val, string $inputMode): array
    {
        if (is_string($val)) {
            $trim = trim($val);
            if ($trim !== '' && ($trim[0] === '{' || $trim[0] === '[')) {
                $dec = json_decode($trim, true);
                if (is_array($dec)) {
                    $val = $dec;
                }
            }
        }

        // Structured associative object (e.g. frame_batch_result, continuity_ingest, runtime JSON)
        if (is_array($val)) {
            if ($inputMode !== 'map_run' && !empty($val['sequence_id']) && is_numeric($val['sequence_id'])) {
                $sid = (int)$val['sequence_id'];
                $res = $narseq->resolveSequenceFramesForPdf($sid);
                return [
                    'source_type' => 'sequence',
                    'source_id'   => $sid,
                    'title'       => (string)($res['sequence']['name'] ?: "Sequence #{$sid}"),
                    'frames'      => $res['frames'],
                ];
            }
            if ($inputMode !== 'sequence' && !empty($val['map_run_id']) && is_numeric($val['map_run_id'])) {
                $mrid = (int)$val['map_run_id'];
                $res  = $narseq->resolveMapRunFramesForPdf($mrid);
                return [
                    'source_type' => 'map_run',
                    'source_id'   => $mrid,
                    'title'       => $res['title'],
                    'frames'      => $res['frames'],
                ];
            }
            if (!empty($val['sequence_ids']) && is_array($val['sequence_ids'])) {
                return $this->mergeSequences($narseq, $val['sequence_ids']);
            }
            if (!empty($val['map_run_ids']) && is_array($val['map_run_ids'])) {
                return $this->mergeMapRuns($narseq, $val['map_run_ids']);
            }
            if (!empty($val['frame_ids']) && is_array($val['frame_ids'])) {
                $frames = $narseq->resolveFrameIdsForPdf($val['frame_ids']);
                return [
                    'source_type' => 'frames',
                    'source_id'   => 0,
                    'title'       => 'Frames (' . count($frames) . ')',
                    'frames'      => $frames,
                ];
            }
            $sIds = $val['sketch_ids'] ?? $val['ids'] ?? null;
            if (is_array($sIds) && !empty($sIds)) {
                $frames = $narseq->resolveSketchIdsFramesForPdf($sIds);
                return [
                    'source_type' => 'sketches',
                    'source_id'   => 0,
                    'title'       => 'Sketches (' . count($frames) . ')',
                    'frames'      => $frames,
                ];
            }
            // Sequential array of numeric IDs
            $numIds = array_values(array_filter(array_map('intval', $val), fn($v) => $v > 0));
            if (!empty($numIds)) {
                return $this->resolveIdListByHint($narseq, $key, $numIds, $inputMode);
            }
            throw new Exception("Context key '{$key}' array contains no recognizable sequence_id, map_run_id, frame_ids, or sketch_ids.");
        }

        // Scalar / CSV IDs
        $parts = preg_split('/[\s,]+/', trim((string)$val), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $numIds = array_values(array_filter(array_map('intval', $parts), fn($v) => $v > 0));
        if (empty($numIds)) {
            throw new Exception("Context key '{$key}' contains no valid IDs.");
        }
        return $this->resolveIdListByHint($narseq, $key, $numIds, $inputMode);
    }

    private function resolveIdListByHint(NarseqEngine $narseq, string $key, array $numIds, string $inputMode): array
    {
        $kLow = strtolower($key);
        if ($kLow === 'frame_ids' || $kLow === 'frame_id') {
            $frames = $narseq->resolveFrameIdsForPdf($numIds);
            return ['source_type' => 'frames', 'source_id' => 0, 'title' => 'Frames (' . count($frames) . ')', 'frames' => $frames];
        }
        if ($kLow === 'sketch_ids' || $kLow === 'ids') {
            $frames = $narseq->resolveSketchIdsFramesForPdf($numIds);
            return ['source_type' => 'sketches', 'source_id' => 0, 'title' => 'Sketches (' . count($frames) . ')', 'frames' => $frames];
        }
        if ($inputMode === 'map_run' || str_contains($kLow, 'map_run')) {
            return $this->mergeMapRuns($narseq, $numIds);
        }
        if ($inputMode === 'sequence' || str_contains($kLow, 'seq')) {
            return $this->mergeSequences($narseq, $numIds);
        }

        // Auto-detect single/first ID against narrative_sequences vs map_runs
        $first = (int)$numIds[0];
        $stSeq = $this->pdo->prepare("SELECT 1 FROM narrative_sequences WHERE id = ?");
        $stSeq->execute([$first]);
        if ($stSeq->fetchColumn()) {
            return $this->mergeSequences($narseq, $numIds);
        }
        $stMr = $this->pdo->prepare("SELECT 1 FROM map_runs WHERE id = ?");
        $stMr->execute([$first]);
        if ($stMr->fetchColumn()) {
            return $this->mergeMapRuns($narseq, $numIds);
        }
        throw new Exception("Could not match ID #{$first} in '{$key}' to a narrative_sequence or map_run.");
    }

    private function mergeSequences(NarseqEngine $narseq, array $seqIds): array
    {
        $clean = array_values(array_filter(array_map('intval', $seqIds), fn($v) => $v > 0));
        $frames = [];
        $names  = [];
        foreach ($clean as $sid) {
            $res = $narseq->resolveSequenceFramesForPdf($sid);
            foreach ($res['frames'] as $f) $frames[] = $f;
            $names[] = (string)($res['sequence']['name'] ?: "Sequence #{$sid}");
        }
        return [
            'source_type' => 'sequence',
            'source_id'   => count($clean) === 1 ? $clean[0] : 0,
            'title'       => implode(' + ', $names),
            'frames'      => $frames,
        ];
    }

    private function mergeMapRuns(NarseqEngine $narseq, array $mrIds): array
    {
        $clean = array_values(array_filter(array_map('intval', $mrIds), fn($v) => $v > 0));
        $frames = [];
        $names  = [];
        foreach ($clean as $mrid) {
            $res = $narseq->resolveMapRunFramesForPdf($mrid);
            foreach ($res['frames'] as $f) $frames[] = $f;
            $names[] = $res['title'];
        }
        return [
            'source_type' => 'map_run',
            'source_id'   => count($clean) === 1 ? $clean[0] : 0,
            'title'       => implode(' + ', $names),
            'frames'      => $frames,
        ];
    }
}