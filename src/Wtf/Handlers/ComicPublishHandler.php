<?php
// src/Wtf/Handlers/ComicPublishHandler.php
// ─────────────────────────────────────────────────────────────────────────────
// WTF — Work The Flow
// Handler: 'comic_publish'. Deterministic post-frames comic book publisher:
//   Stage 0: Precondition gate (MAX(frame_id) across frames UNION frames_2_sketches)
//   Stage 1: Auto-separate cover (RULE 0) & create narrative_sequence (NarseqEngine)
//   Stage 2: Assign sequence to Cinemagic with explicit MAX(sort_order)+1 & cover (CinemagicEngine)
//   Stage 3: Resolve/create cinemagic_series with house defaults (anime_bleed, A4_auto, no texts/fuki)
//   Stage 4: Non-blocking Magazine PDF compile & poll (MagazineEngine) -> canonical PDF paths
// ─────────────────────────────────────────────────────────────────────────────
namespace App\Wtf\Handlers;

use App\Wtf\StepHandlerInterface;
use App\Service\NarseqEngine;
use App\Service\CinemagicEngine;
use App\Service\MagazineEngine;
use PDO;
use Exception;

class ComicPublishHandler implements StepHandlerInterface
{
    private PDO $pdo;
    private string $projectRoot;

    public function __construct()
    {
        global $spw;
        $this->pdo = $spw->getPDO();
        $this->projectRoot = rtrim($spw->getProjectPath() ?: dirname(__DIR__, 3), '/');
    }

    public function execute(array $step, array $context): array
    {
        $config = $step['config'] ?? [];
        $sourceKey = trim((string)($config['source_text_context_key'] ?? ''));
        $writebackKey = trim((string)($config['writeback_context_key'] ?? ''));
        $pollState = is_array($step['result'] ?? null) ? $step['result'] : [];

        require_once $this->projectRoot . '/src/Service/NarseqEngine.php';
        require_once $this->projectRoot . '/src/Service/CinemagicEngine.php';
        require_once $this->projectRoot . '/src/Service/MagazineEngine.php';

        $narseq = new NarseqEngine();
        $cinemagic = new CinemagicEngine();
        $magazine = new MagazineEngine();

        try {
            // ── POLLING PHASE: Check an already-submitted PDF job ─────────────
            $jobDbId = (int)($pollState['pdf_job_db_id'] ?? 0);
            if ($jobDbId > 0 && empty($step['is_retry'])) {
                $poll = $magazine->pollPdfJob($jobDbId);
                $status = $poll['status'] ?? 'pending';
                if ($status === 'error') {
                    return [
                        'success' => false,
                        'error' => "PDF compilation failed (job #{$jobDbId}): " . ($poll['error_message'] ?? 'Unknown error'),
                        'data' => $pollState,
                    ];
                }
                if ($status !== 'done') {
                    return [
                        'in_progress' => true,
                        'summary' => "Compiling PDF (job #{$jobDbId}: {$status})...",
                        'data' => $pollState,
                    ];
                }
                return $this->finalizeSuccess($pollState, $magazine, $writebackKey);
            }

            // ── RETRY PHASE: Re-submit PDF if sequence/series already exist ──
            $stepId = (int)($step['id'] ?? 0);
            $wtfRunId = (int)($step['run_id'] ?? 0);
            $stepTag = $stepId > 0 ? "[wtf_step:{$stepId}]" : '';

            $seriesId = (int)($pollState['series_id'] ?? 0);
            $cinemagicId = (int)($pollState['cinemagic_id'] ?? 0);
            $sequenceId = (int)($pollState['sequence_id'] ?? 0);
            $sortOrder = (int)($pollState['sort_order'] ?? 0);
            $coverFrameId = (int)($pollState['cover_frame_id'] ?? 0);
            $expectedImagesSent = (int)($pollState['expected_images_sent'] ?? 0);

            // Recover IDs tagged to this step even if pollState was empty or cleared
            if ($stepTag !== '') {
                if ($seriesId <= 0) {
                    $st = $this->pdo->prepare("SELECT id FROM cinemagic_series WHERE description LIKE ? ORDER BY id DESC LIMIT 1");
                    $st->execute(["%{$stepTag}%"]);
                    $seriesId = (int)($st->fetchColumn() ?: 0);
                }
                if ($cinemagicId <= 0) {
                    $st = $this->pdo->prepare("SELECT id FROM cinemagics WHERE description LIKE ? ORDER BY id DESC LIMIT 1");
                    $st->execute(["%{$stepTag}%"]);
                    $cinemagicId = (int)($st->fetchColumn() ?: 0);
                }
                if ($sequenceId <= 0) {
                    $st = $this->pdo->prepare("SELECT id FROM narrative_sequences WHERE description LIKE ? ORDER BY id DESC LIMIT 1");
                    $st->execute(["%{$stepTag}%"]);
                    $sequenceId = (int)($st->fetchColumn() ?: 0);
                }
            }

            if ($seriesId <= 0 || $sequenceId <= 0 || $cinemagicId <= 0) {
                $keys = array_values(array_unique(array_filter(array_map('trim', explode(',', $sourceKey)), fn($k) => $k !== '')));
                if (!empty($config['extra_source_keys']) && is_array($config['extra_source_keys'])) {
                    foreach ($config['extra_source_keys'] as $ek) {
                        $k = trim(is_array($ek) ? (string)($ek['key'] ?? '') : (string)$ek);
                        if ($k !== '' && !in_array($k, $keys, true)) $keys[] = $k;
                    }
                }
                $allSketchIds = [];
                foreach ($keys as $k) {
                    if (isset($context[$k])) {
                        foreach ($this->resolveSketchIds($context[$k]) as $sid) $allSketchIds[] = $sid;
                    }
                }
                $allSketchIds = array_values(array_unique($allSketchIds));
                if (empty($allSketchIds)) {
                    return ['success' => false, 'error' => "No sketch IDs found at context['{$sourceKey}'] for comic_publish.", 'data' => $pollState];
                }

                // Stage 0: Precondition gate — verify EVERY sketch has MAX(frame_id) > 0
                $frameMap = $this->resolveLatestFrames($allSketchIds);
                $missingFrames = [];
                foreach ($allSketchIds as $sid) {
                    if (empty($frameMap[$sid])) $missingFrames[] = $sid;
                }
                if (!empty($missingFrames)) {
                    return [
                        'success' => false,
                        'error' => "Precondition gate failed: sketch(es) [" . implode(', ', $missingFrames) . "] have no generated frame in frames/frames_2_sketches.",
                        'data' => $pollState,
                    ];
                }

                // Separate cover vs scenes (RULE 0: cover is never in sequence_data)
                $coverMode = (string)($config['cover_mode'] ?? 'auto_cover_name');
                [$sceneIds, $coverSketchId] = $this->splitScenesAndCover($allSketchIds, $coverMode, (int)($config['cover_sketch_id'] ?? 0));
                if (empty($sceneIds)) {
                    return ['success' => false, 'error' => "No scene sketches remain after cover separation.", 'data' => $pollState];
                }
                $coverFrameId = ($coverSketchId > 0) ? (int)($frameMap[$coverSketchId] ?? 0) : 0;

                // Resolve / auto-create Series with explicit House Defaults
                if ($seriesId <= 0) {
                    $seriesId = (int)($config['series_id'] ?? 0);
                }
                $enforceHouse = !isset($config['enforce_house_defaults']) || !empty($config['enforce_house_defaults']);
                $rawTitle = $this->interpolate((string)($config['series_title'] ?? ''), $context);
                if ($rawTitle === '') {
                    $rawTitle = $this->deriveEpisodeTitle($sceneIds, $context, 'WTF Comic Issue #' . ($wtfRunId ?: date('Ymd-Hi')));
                }

                $langsRaw = trim((string)($config['languages'] ?? 'en')) ?: 'en';
                $langsArr = array_values(array_filter(array_map('strtolower', array_map('trim', explode(',', $langsRaw))))) ?: ['en'];

                // Check if an auto-published Series with the exact same title already exists
                if ($seriesId <= 0 && $rawTitle !== '') {
                    $stSer = $this->pdo->prepare("SELECT id FROM cinemagic_series WHERE title = ? ORDER BY id DESC LIMIT 1");
                    $stSer->execute([$rawTitle]);
                    $seriesId = (int)($stSer->fetchColumn() ?: 0);
                }

                if ($seriesId <= 0) {
                    $createdSeries = $magazine->manageSeries(
                        operation: 'create',
                        title: $rawTitle,
                        description: trim("Auto-published via WTF Run #{$wtfRunId} {$stepTag}"),
                        status: 'published',
                        coverFrameId: $coverFrameId > 0 ? $coverFrameId : null,
                        supportedLanguages: $langsArr,
                        pdfFullUpright: true,
                        pdfFullLandscape: true,
                        pdfDisableTexts: true,
                        pdfDisableFuki: true,
                        pdfLayout: 'anime_bleed',
                        pdfPageSize: 'A4_auto'
                    );
                    $seriesId = (int)$createdSeries['series_id'];
                } elseif ($enforceHouse) {
                    $magazine->manageSeries(
                        operation: 'edit',
                        seriesId: $seriesId,
                        pdfFullUpright: true,
                        pdfFullLandscape: true,
                        pdfDisableTexts: true,
                        pdfDisableFuki: true,
                        pdfLayout: 'anime_bleed',
                        pdfPageSize: 'A4_auto'
                    );
                }

                $pollState['series_id'] = $seriesId;
                $pollState['cover_frame_id'] = $coverFrameId;
                $this->persistStepCheckpoint($stepId, $pollState);

                // Resolve / auto-create Cinemagic Collection & link to Series
                if ($cinemagicId <= 0) {
                    $cinemagicId = (int)($config['cinemagic_id'] ?? 0);
                }
                if ($cinemagicId <= 0) {
                    $stCm = $this->pdo->prepare("SELECT cinemagic_id FROM cinemagic_series_2_cinemagics WHERE series_id = ? ORDER BY sort_order ASC LIMIT 1");
                    $stCm->execute([$seriesId]);
                    $cinemagicId = (int)($stCm->fetchColumn() ?: 0);
                }
                $cmTitle = $this->interpolate((string)($config['cinemagic_title'] ?? ''), $context) ?: $rawTitle;
                if ($cinemagicId <= 0 && $cmTitle !== '') {
                    $stCmName = $this->pdo->prepare("SELECT id FROM cinemagics WHERE name = ? AND description LIKE 'Published by WTF%' ORDER BY id DESC LIMIT 1");
                    $stCmName->execute([$cmTitle]);
                    $cinemagicId = (int)($stCmName->fetchColumn() ?: 0);
                }
                if ($cinemagicId <= 0) {
                    $cmRes = $cinemagic->createCinemagic($cmTitle, trim("Published by WTF {$stepTag}"));
                    $cinemagicId = (int)$cmRes['cinemagic_id'];
                    $magazine->manageSeries(operation: 'assign_cinemagic', seriesId: $seriesId, cinemagicId: $cinemagicId);
                } else {
                    $chkLink = $this->pdo->prepare("SELECT 1 FROM cinemagic_series_2_cinemagics WHERE series_id = ? AND cinemagic_id = ?");
                    $chkLink->execute([$seriesId, $cinemagicId]);
                    if (!$chkLink->fetchColumn()) {
                        $magazine->manageSeries(operation: 'assign_cinemagic', seriesId: $seriesId, cinemagicId: $cinemagicId);
                    }
                }

                $pollState['cinemagic_id'] = $cinemagicId;
                $this->persistStepCheckpoint($stepId, $pollState);

                // Stage 1: Reuse existing Narrative Sequence if exact same sketches or step tag already exists
                $seqCategoryId = (int)($config['category_id'] ?? 0);
                $epTitle = $this->interpolate((string)($config['episode_title'] ?? ''), $context);
                if ($epTitle === '') {
                    $epTitle = $this->deriveEpisodeTitle($sceneIds, $context, $rawTitle);
                }

                if ($sequenceId <= 0 && $cinemagicId > 0) {
                    $exSeqSt = $this->pdo->prepare("
                        SELECT ns.id, ns.sequence_data
                        FROM cinemagics_2_sequences cs
                        JOIN narrative_sequences ns ON ns.id = cs.sequence_id
                        WHERE cs.cinemagic_id = ?
                        ORDER BY ns.id DESC
                    ");
                    $exSeqSt->execute([$cinemagicId]);
                    foreach ($exSeqSt->fetchAll(PDO::FETCH_ASSOC) as $exRow) {
                        $exData = json_decode((string)($exRow['sequence_data'] ?? '[]'), true) ?: [];
                        $exSids = array_map(fn($it) => is_array($it) ? (int)($it['sketch_id'] ?? 0) : (int)$it, $exData);
                        if ($exSids === array_values($sceneIds)) {
                            $sequenceId = (int)$exRow['id'];
                            break;
                        }
                    }
                }

                if ($sequenceId > 0) {
                    // Refresh pinned frame_ids on reused sequence in case frames were regenerated
                    $updates = [];
                    foreach (array_values($sceneIds) as $idx => $sid) {
                        if (!empty($frameMap[$sid])) {
                            $updates[] = ['index' => $idx, 'frame_id' => (int)$frameMap[$sid]];
                        }
                    }
                    if (!empty($updates)) {
                        $narseq->updateItemFramesBatch($sequenceId, $updates);
                    }
                } else {
                    $seqItems = array_map(fn($sid) => ['sketch_id' => $sid], $sceneIds);
                    $seqRes = $narseq->createSequence(
                        name: $epTitle,
                        categoryId: $seqCategoryId,
                        description: trim("WTF Run #{$wtfRunId} {$stepTag}"),
                        initialItems: $seqItems
                    );
                    if (!empty($seqRes['unresolved_sketch_ids'])) {
                        return [
                            'success' => false,
                            'error' => "Narseq unresolved sketches: [" . implode(', ', $seqRes['unresolved_sketch_ids']) . "]",
                            'data' => $pollState,
                        ];
                    }
                    $sequenceId = (int)$seqRes['new_sequence_id'];
                }

                $pollState['sequence_id'] = $sequenceId;
                $this->persistStepCheckpoint($stepId, $pollState);

                // Optional: insert cover into NUCOVERS (category_id = 7) at index 0 (only if not already present)
                if (!empty($config['add_cover_to_nucovers']) && $coverSketchId > 0) {
                    $ncRow = $this->pdo->query("SELECT id, sequence_data FROM narrative_sequences WHERE category_id = 7 ORDER BY id ASC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
                    if ($ncRow) {
                        $ncItems = json_decode((string)($ncRow['sequence_data'] ?? '[]'), true) ?: [];
                        $alreadyInNc = false;
                        foreach ($ncItems as $nci) {
                            if ((int)($nci['sketch_id'] ?? 0) === $coverSketchId) {
                                $alreadyInNc = true;
                                break;
                            }
                        }
                        if (!$alreadyInNc) {
                            $narseq->insertSequenceItem((int)$ncRow['id'], $coverSketchId, $coverFrameId, 0);
                        }
                    }
                }

                // Stage 2: Assign to Cinemagic (reuse existing sort_order if already attached, else MAX(sort_order)+1)
                $existingAssignSt = $this->pdo->prepare("SELECT sort_order FROM cinemagics_2_sequences WHERE cinemagic_id = ? AND sequence_id = ?");
                $existingAssignSt->execute([$cinemagicId, $sequenceId]);
                $existingSort = $existingAssignSt->fetchColumn();

                if ($existingSort !== false) {
                    $sortOrder = (int)$existingSort;
                } else {
                    $maxSortSt = $this->pdo->prepare("SELECT COALESCE(MAX(sort_order), -1) FROM cinemagics_2_sequences WHERE cinemagic_id = ?");
                    $maxSortSt->execute([$cinemagicId]);
                    $sortOrder = (int)$maxSortSt->fetchColumn() + 1;
                }

                $chapterLabel = $this->interpolate((string)($config['chapter_label'] ?? ''), $context) ?: $epTitle;
                $cinemagic->manageEpisodes(
                    cinemagicId: $cinemagicId,
                    operation: 'assign',
                    sequenceId: $sequenceId,
                    chapterLabel: $chapterLabel,
                    sortOrder: $sortOrder,
                    coverFrameId: $coverFrameId > 0 ? $coverFrameId : null
                );

                // Post-assign verification
                $verSt = $this->pdo->prepare("SELECT sort_order FROM cinemagics_2_sequences WHERE cinemagic_id = ? AND sequence_id = ?");
                $verSt->execute([$cinemagicId, $sequenceId]);
                $verifiedSort = $verSt->fetchColumn();
                if ($verifiedSort === false || (int)$verifiedSort !== $sortOrder) {
                    return ['success' => false, 'error' => "Post-assign verification failed for cinemagic={$cinemagicId}, sequence={$sequenceId}.", 'data' => $pollState];
                }

                $expectedImagesSent = count($sceneIds) + ($coverFrameId > 0 ? 1 : 0);
                $pollState['sort_order'] = $sortOrder;
                $pollState['expected_images_sent'] = $expectedImagesSent;
                $pollState['languages'] = $langsArr;
                $this->persistStepCheckpoint($stepId, $pollState);
            } else {
                $langsRaw = trim((string)($config['languages'] ?? 'en')) ?: 'en';
                $langsArr = array_values(array_filter(array_map('strtolower', array_map('trim', explode(',', $langsRaw))))) ?: ['en'];
            }

            // Stage 4: Submit PDF compilation non-blocking (wait_seconds = 0)
            $sub = $magazine->compile(
                operation: 'submit_pdf',
                seriesId: $seriesId,
                sequenceId: $sequenceId,
                languages: $langsArr,
                waitSeconds: 0
            );
            $jobDbId = (int)($sub['job_db_id'] ?? 0);
            $actualImagesSent = (int)($sub['images_sent'] ?? 0);
            if ($expectedImagesSent > 0 && $actualImagesSent !== $expectedImagesSent) {
                return [
                    'success' => false,
                    'error' => "PDF upload image count mismatch: expected {$expectedImagesSent} (scenes + cover), sent {$actualImagesSent}.",
                ];
            }

            $stateData = [
                'series_id' => $seriesId,
                'cinemagic_id' => $cinemagicId,
                'sequence_id' => $sequenceId,
                'sort_order' => $sortOrder,
                'cover_frame_id' => $coverFrameId,
                'expected_images_sent' => $expectedImagesSent,
                'languages' => $langsArr,
                'pdf_job_db_id' => $jobDbId,
            ];

            return [
                'in_progress' => true,
                'summary' => "Submitted PDF Job #{$jobDbId} (Series #{$seriesId}, Seq #{$sequenceId}, {$actualImagesSent} images)...",
                'data' => $stateData,
            ];
        } catch (Exception $e) {
            return [
                'success' => false,
                'error' => 'comic_publish error: ' . $e->getMessage(),
                'data' => $pollState,
            ];
        }
    }

    private function persistStepCheckpoint(int $stepId, array $data): void
    {
        if ($stepId <= 0 || empty($data)) return;
        try {
            $this->pdo->prepare("UPDATE wtf_run_steps SET result_json = ? WHERE id = ?")
                ->execute([json_encode($data, JSON_UNESCAPED_UNICODE), $stepId]);
        } catch (\Throwable $e) {}
    }

    private function finalizeSuccess(array $state, MagazineEngine $magazine, string $writebackKey): array
    {
        $seriesId = (int)$state['series_id'];
        $sequenceId = (int)$state['sequence_id'];
        $langs = (array)($state['languages'] ?? ['en']);
        $warnings = [];

        $pdfPaths = [];
        $pdfUrls = [];
        foreach ($langs as $lang) {
            $rel = "media/magazines/series_{$seriesId}/magazine_seq{$sequenceId}_{$lang}.pdf";
            $abs = $this->projectRoot . '/public/' . $rel;
            if (is_file($abs)) {
                $pdfPaths[] = 'public/' . $rel;
                $pdfUrls[] = '/' . $rel;
            }
        }

        // Fallback check via MagazineEngine list_pdfs in case filename convention varied
        if (empty($pdfPaths)) {
            $listed = $magazine->compile(operation: 'list_pdfs', seriesId: $seriesId);
            foreach ($listed['pdfs'] ?? [] as $p) {
                if ((int)($p['sequence_id'] ?? 0) === $sequenceId && !empty($p['url'])) {
                    $pdfUrls[] = $p['url'];
                    $pdfPaths[] = 'public/' . ltrim((string)$p['url'], '/');
                }
            }
        }

        if (empty($pdfPaths)) {
            return [
                'success' => false,
                'error' => "PDF Job #{$state['pdf_job_db_id']} reported done, but canonical PDF file was not found under public/media/magazines/series_{$seriesId}/.",
                'data' => $state,
            ];
        }

        $outData = $state + [
            'ok' => true,
            'pdf_paths' => $pdfPaths,
            'pdf_urls' => $pdfUrls,
            'warnings' => $warnings,
        ];

        $res = [
            'success' => true,
            'summary' => "Published Magazine PDF(s) for Series #{$seriesId} / Seq #{$sequenceId}: " . implode(', ', $pdfUrls),
            'data' => $outData,
        ];

        if ($writebackKey !== '') {
            $res['context_patch'] = [$writebackKey => $outData];
        }
        return $res;
    }

    private function resolveSketchIds($raw): array
    {
        $ids = [];
        if (is_array($raw)) {
            if (!empty($raw['ids']) && is_array($raw['ids'])) {
                $ids = $raw['ids'];
            } elseif (!empty($raw['sketch_ids']) && is_array($raw['sketch_ids'])) {
                $ids = $raw['sketch_ids'];
            } elseif (!empty($raw['map_run_id'])) {
                $st = $this->pdo->prepare("SELECT entity_id FROM map_run_queue WHERE map_run_id = ? AND entity_type = 'sketches' ORDER BY id ASC");
                $st->execute([(int)$raw['map_run_id']]);
                $ids = $st->fetchAll(PDO::FETCH_COLUMN);
            } else {
                foreach ($raw as $v) {
                    if (is_numeric($v)) $ids[] = (int)$v;
                }
            }
        } elseif (is_string($raw)) {
            $dec = json_decode($raw, true);
            if (is_array($dec)) return $this->resolveSketchIds($dec);
            foreach (preg_split('/[\s,]+/', trim($raw), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $p) {
                if (is_numeric($p)) $ids[] = (int)$p;
            }
        } elseif (is_numeric($raw)) {
            $ids[] = (int)$raw;
        }
        return array_values(array_unique(array_filter(array_map('intval', $ids), fn($id) => $id > 0)));
    }

    private function resolveLatestFrames(array $sketchIds): array
    {
        $in = implode(',', array_fill(0, count($sketchIds), '?'));
        $stmt = $this->pdo->prepare("
            SELECT sketch_id, MAX(frame_id) AS latest_frame_id
            FROM (
                SELECT entity_id AS sketch_id, id AS frame_id
                FROM frames
                WHERE entity_type = 'sketches' AND entity_id IN ({$in})
                UNION ALL
                SELECT to_id AS sketch_id, from_id AS frame_id
                FROM frames_2_sketches
                WHERE to_id IN ({$in})
            ) t
            GROUP BY sketch_id
        ");
        $stmt->execute(array_merge($sketchIds, $sketchIds));
        $map = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $map[(int)$row['sketch_id']] = (int)$row['latest_frame_id'];
        }
        return $map;
    }

    private function splitScenesAndCover(array $allIds, string $mode, int $explicitCoverId): array
    {
        if ($explicitCoverId > 0) {
            $scenes = array_values(array_filter($allIds, fn($id) => $id !== $explicitCoverId));
            return [$scenes, $explicitCoverId];
        }
        if ($mode === 'all_scenes') {
            return [$allIds, 0];
        }
        if ($mode === 'last_is_cover' && count($allIds) > 1) {
            $cover = (int)end($allIds);
            return [array_slice($allIds, 0, -1), $cover];
        }

        // auto_cover_name: look up sketch names and extract COVER_ row
        $in = implode(',', array_fill(0, count($allIds), '?'));
        $st = $this->pdo->prepare("SELECT id, name FROM sketches WHERE id IN ({$in})");
        $st->execute($allIds);
        $names = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $names[(int)$r['id']] = (string)$r['name'];
        }

        $scenes = [];
        $coverId = 0;
        foreach ($allIds as $sid) {
            $nm = strtoupper($names[$sid] ?? '');
            if (str_contains($nm, 'COVER_') || preg_match('/\bCOVER\b/', $nm)) {
                $coverId = $sid;
            } else {
                $scenes[] = $sid;
            }
        }
        return [$scenes, $coverId];
    }

    private function deriveEpisodeTitle(array $sceneIds, array $context, string $fallback): string
    {
        if (!empty($context['prompt']) && is_string($context['prompt'])) {
            $firstLine = trim(strtok(trim($context['prompt']), "\r\n"));
            if ($firstLine !== '' && mb_strlen($firstLine) <= 80) {
                return preg_replace('/^[#\s*]+/', '', $firstLine);
            }
        }
        if (!empty($sceneIds)) {
            $st = $this->pdo->prepare("SELECT name FROM sketches WHERE id = ?");
            $st->execute([(int)$sceneIds[0]]);
            $nm = (string)$st->fetchColumn();
            if ($nm !== '' && preg_match('/^([A-Z0-9]+\s+EP\d+)/i', $nm, $m)) {
                return strtoupper($m[1]);
            }
        }
        return $fallback;
    }

    private function interpolate(string $text, array $context): string
    {
        return trim(preg_replace_callback('/\{\{([^}]+)\}\}/', function ($m) use ($context) {
            $val = $context;
            foreach (explode('.', trim($m[1])) as $k) {
                if (is_array($val) && array_key_exists($k, $val)) $val = $val[$k];
                else return '';
            }
            return is_array($val) ? json_encode($val, JSON_UNESCAPED_UNICODE) : (string)$val;
        }, $text));
    }
}
