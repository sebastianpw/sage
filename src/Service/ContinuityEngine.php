<?php
namespace App\Service;

use PDO;
use Exception;

class ContinuityEngine
{
    private PDO $pdo;
    private string $projectRoot;

    public function __construct()
    {
        global $spw;
        $this->pdo = $spw->getPDO();
        $this->projectRoot = rtrim($spw->getProjectPath() ?: dirname(__DIR__, 2), '/');
    }

    private function getPyApiUrl(): string
    {
        return rtrim((string)($GLOBALS['WORDNET_PYAPI_URL'] ?? 'http://127.0.0.1:8009'), '/');
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Pre-Ingest Validation & File Ingestion (Replaces validate_*.py + run_shell)
    // ─────────────────────────────────────────────────────────────────────────

    public function validatePayload(array $data, array $options = []): array
    {
        $sketches = [];
        if (isset($data['sketches']) && is_array($data['sketches'])) {
            $sketches = $data['sketches'];
        } elseif (isset($data['name']) || isset($data['description'])) {
            $sketches = [$data];
        }

        if (empty($sketches)) {
            return [
                'ok' => false,
                'all_pass' => false,
                'checks' => [['name' => 'sketches_non_empty', 'actual' => 0, 'pass' => false]],
                'errors' => ['Payload contains no sketches array.'],
                'warnings' => [],
                'stats' => ['total_items' => 0],
            ];
        }

        $prefix = isset($options['prefix']) && trim((string)$options['prefix']) !== ''
            ? strtoupper(trim((string)$options['prefix']))
            : null;
        $episode = isset($options['episode']) && trim((string)$options['episode']) !== ''
            ? strtoupper(trim((string)$options['episode']))
            : null;
        $expectedSceneCount = isset($options['expected_scene_count']) && (int)$options['expected_scene_count'] > 0
            ? (int)$options['expected_scene_count']
            : null;

        $pagePrefix = $options['page_prefix'] ?? 'Hand-inked comic page';
        $coverPrefix = $options['cover_prefix'] ?? 'Hand-inked comic cover art';
        $overrules = is_array($options['overrules'] ?? null) ? $options['overrules'] : [];
        $extraStyleTags = is_array($options['extra_style_tags'] ?? null) ? $options['extra_style_tags'] : [];

        // Banned-word concept removed: a global prose word blocklist destroys legitimate
        // production language (e.g. 'blood', 'glow' for a vampire series). Style-tell and
        // content-rating concerns are handled by the Style Charter and the 14+ register.

        $newTagsMap = [];
        $rawNewTags = $data['continuity_tags_new'] ?? $data['continuity_tags'] ?? $data['new_tags'] ?? [];
        if (is_array($rawNewTags)) {
            foreach (array_keys($rawNewTags) as $tk) {
                $newTagsMap[strtoupper(trim((string)$tk))] = true;
            }
        }

        $activeDbTags = [];
        foreach ($this->pdo->query("SELECT UPPER(tag_name) FROM continuity_entities WHERE active = 1")->fetchAll(PDO::FETCH_COLUMN) as $tn) {
            $activeDbTags[(string)$tn] = true;
        }

        $lastSketch = end($sketches);
        $lastName = (string)($lastSketch['name'] ?? '');
        $hasCover = ($prefix && $episode)
            ? ($lastName === "{$prefix} {$episode}" || $lastName === "{$prefix} COVER_{$episode}" || str_contains($lastName, "COVER_{$episode}"))
            : (stripos($lastName, 'COVER_') !== false);

        $scenes = $hasCover ? array_slice($sketches, 0, -1) : $sketches;
        $cover = $hasCover ? $lastSketch : null;

        $checks = [];
        $errors = [];
        $warnings = [];

        if ($expectedSceneCount !== null) {
            $okCount = (count($scenes) === $expectedSceneCount);
            $checks[] = ['name' => 'scene_count == N', 'actual' => count($scenes), 'expected' => $expectedSceneCount, 'pass' => $okCount];
            if (!$okCount) $errors[] = "Expected {$expectedSceneCount} scene(s), found " . count($scenes) . ".";
        }

        if ($prefix && $episode) {
            $expectedCoverName = "{$prefix} COVER_{$episode}";
            $okCover = ($cover !== null && ($cover['name'] ?? '') === $expectedCoverName);
            $checks[] = ['name' => 'cover_is_last', 'actual' => $lastName, 'expected' => $expectedCoverName, 'pass' => $okCover];
            if (!$okCover) $errors[] = "Last item must be cover '{$expectedCoverName}', got '{$lastName}'.";

            $seqFailures = [];
            foreach ($scenes as $i => $sk) {
                $exp = sprintf('%s %s SCN%02d_', $prefix, $episode, $i + 1);
                if (!str_starts_with((string)($sk['name'] ?? ''), $exp)) {
                    $seqFailures[] = "#" . ($i + 1) . ": '{$sk['name']}' (expected prefix '{$exp}')";
                }
            }
            $checks[] = ['name' => 'numbering_sequential', 'actual' => empty($seqFailures) ? 'ok' : $seqFailures, 'pass' => empty($seqFailures)];
            if (!empty($seqFailures)) $errors[] = "Scene numbering errors: " . implode('; ', array_slice($seqFailures, 0, 5));
        }

        $missingEntityTag = [];
        $bareTagRefs = [];
        $missingPanel = [];
        $doubleSpaces = [];
        $badPrefix = [];
        $badEndStyle = [];
        $unresolvedTags = [];
        $distortStacking = [];

        $allowedStyleTags = [];
        if ($prefix) {
            $allowedStyleTags = ["{$prefix}_STYLE_BASE", "{$prefix}_STYLE_DISTORTION", "{$prefix}_STYLE_NOTE", "{$prefix}_STYLE_SUBJECT"];
        }
        foreach ($extraStyleTags as $st) {
            $allowedStyleTags[] = strtoupper(trim((string)$st));
        }
        $allowedStyleTags = array_values(array_unique(array_filter($allowedStyleTags)));

        $dialoguePages = 0;
        $dialogueLines = 0;
        $notePages = [];
        $valvePages = [];

        foreach ($sketches as $idx => $sk) {
            $skName = (string)($sk['name'] ?? ("item #" . ($idx + 1)));
            $desc = (string)($sk['description'] ?? $sk['prompt'] ?? '');
            $isCoverItem = ($cover !== null && $idx === count($sketches) - 1);

            // Entity tag check
            $entPat = $prefix ? ('/\(\{' . preg_quote($prefix, '/') . '_[A-Z0-9_]+\}\)/') : '/\(\{[A-Z0-9_]+\}\)/';
            if (!preg_match($entPat, $desc)) {
                $missingEntityTag[] = $skName;
            }

            // Bare (TAG) without braces
            $barePat = $prefix
                ? ('/\((?!' . preg_quote($prefix, '/') . '_STYLE)(' . preg_quote($prefix, '/') . '_[A-Z0-9_]+)\)/')
                : '/\(([A-Z][A-Z0-9]{1,5}_(?!STYLE)[A-Z0-9_]+)\)/';
            if (preg_match($barePat, $desc)) {
                $bareTagRefs[] = $skName;
            }

            // Unresolved {TAG} references
            if (preg_match_all('/\{([A-Z0-9_]+)\}/', $desc, $tm)) {
                foreach (array_unique($tm[1]) as $tagName) {
                    if (!isset($activeDbTags[$tagName]) && !isset($newTagsMap[$tagName])) {
                        $unresolvedTags[$tagName][] = $skName;
                    }
                }
            }

            // Panel count in first 400 chars (scenes only)
            if (!$isCoverItem && stripos(substr($desc, 0, 450), 'panel') === false) {
                $missingPanel[] = $skName;
            }

            // Double spaces
            if (str_contains($desc, '  ')) {
                $doubleSpaces[] = $skName;
            }

            // Prefix check (overridable)
            if (!$isCoverItem && empty($overrules['page_prefix']) && $pagePrefix !== '') {
                if (!str_starts_with($desc, $pagePrefix)) {
                    $badPrefix[] = $skName;
                }
            } elseif ($isCoverItem && empty($overrules['cover_prefix']) && $coverPrefix !== '') {
                if (!str_starts_with($desc, $coverPrefix)) {
                    $badPrefix[] = $skName . ' (cover)';
                }
            }

            // Style tag at end (Trap 1 fix: allows STYLE_BASE, STYLE_DISTORTION, STYLE_NOTE, STYLE_SUBJECT, or extra_style_tags)
            if (empty($overrules['style_suffix'])) {
                $trimmed = rtrim($desc);
                $endsWithStyle = false;
                if (!empty($allowedStyleTags)) {
                    foreach ($allowedStyleTags as $st) {
                        if (str_ends_with($trimmed, '{' . $st . '}')) {
                            $endsWithStyle = true;
                            break;
                        }
                    }
                } else {
                    $endsWithStyle = (bool)preg_match('/\{[A-Z0-9_]*STYLE_[A-Z0-9_]+\}$/', $trimmed);
                }
                if (!$endsWithStyle) {
                    $badEndStyle[] = $skName;
                }
            }

            // Valve stacking check
            if (str_contains($desc, 'STYLE_DISTORTION') && str_contains($desc, 'STYLE_BASE')) {
                $distortStacking[] = $skName;
            }

            if (!$isCoverItem) {
                if (str_contains($desc, 'STYLE_NOTE')) $notePages[] = $idx + 1;
                if (str_contains($desc, 'DISTORTION')) $valvePages[] = $idx + 1;

                $qCount = substr_count($desc, '"');
                if ($qCount >= 2) {
                    $dialoguePages++;
                    $dialogueLines += intdiv($qCount, 2);
                }
            } else {
                if (str_contains($desc, 'DISTORTION')) $valvePages[] = 'COVER';
            }

        }

        // Check Valve not on final scene page
        $finalSceneNum = count($scenes);
        $valveOnFinal = in_array($finalSceneNum, $valvePages, true);

        $checks[] = ['name' => 'entity_tags_present', 'missing' => $missingEntityTag, 'pass' => empty($missingEntityTag)];
        $checks[] = ['name' => 'no_bare_tag_refs', 'bad' => $bareTagRefs, 'pass' => empty($bareTagRefs)];
        $checks[] = ['name' => 'all_tags_resolved', 'unresolved' => array_keys($unresolvedTags), 'pass' => empty($unresolvedTags)];
        $checks[] = ['name' => 'panel_count_stated', 'missing' => $missingPanel, 'pass' => empty($missingPanel)];
        $checks[] = ['name' => 'prefixes_uniform', 'bad' => $badPrefix, 'pass' => empty($badPrefix)];
        $checks[] = ['name' => 'style_tag_at_end', 'bad' => $badEndStyle, 'pass' => empty($badEndStyle)];
        $checks[] = ['name' => 'no_double_spaces', 'bad' => $doubleSpaces, 'pass' => empty($doubleSpaces)];
        $checks[] = ['name' => 'no_distortion_base_stack', 'bad' => $distortStacking, 'pass' => empty($distortStacking)];
        $checks[] = ['name' => 'valve_not_on_final_page', 'valve_pages' => $valvePages, 'pass' => !$valveOnFinal];

        $sceneCount = max(1, count($scenes));
        $speechRatio = $dialoguePages / $sceneCount;
        $dialoguePass = ($speechRatio >= 0.60) || !empty($overrules['dialogue_density']);
        $checks[] = [
            'name' => 'dialogue_pages >= 60%',
            'pages_with_speech' => $dialoguePages,
            'scene_count' => count($scenes),
            'pct' => round($speechRatio * 100, 1),
            'total_lines' => $dialogueLines,
            'pass' => $dialoguePass,
        ];

        if (!empty($missingEntityTag)) $errors[] = "Missing ({TAG}) entity tag in: " . implode(', ', array_slice($missingEntityTag, 0, 5));
        if (!empty($bareTagRefs)) $errors[] = "Bare (TAG) without braces in: " . implode(', ', array_slice($bareTagRefs, 0, 5));
        if (!empty($unresolvedTags)) $errors[] = "Unresolved tags (not in continuity_entities or continuity_tags_new): " . implode(', ', array_keys($unresolvedTags));
        if (!empty($missingPanel)) $errors[] = "Missing 'panel' count in first 450 chars: " . implode(', ', array_slice($missingPanel, 0, 5));
        if (!empty($badPrefix)) $errors[] = "Prefix mismatch in: " . implode(', ', array_slice($badPrefix, 0, 5));
        if (!empty($badEndStyle)) $errors[] = "Missing trailing {STYLE_*} tag in: " . implode(', ', array_slice($badEndStyle, 0, 5));
        if (!empty($doubleSpaces)) $errors[] = "Double spaces found in: " . implode(', ', array_slice($doubleSpaces, 0, 5));
        if (!empty($distortStacking)) $errors[] = "DISTORTION stacked with STYLE_BASE in: " . implode(', ', $distortStacking);
        if ($valveOnFinal) $errors[] = "DISTORTION Valve cannot appear on the final scene page (#{$finalSceneNum}).";
        if (!$dialoguePass) $errors[] = "Dialogue density too low: {$dialoguePages}/" . count($scenes) . " pages (" . round($speechRatio * 100, 1) . "% < 60%).";

        $allPass = empty($errors);

        return [
            'ok' => $allPass,
            'all_pass' => $allPass,
            'checks' => $checks,
            'errors' => $errors,
            'warnings' => $warnings,
            'stats' => [
                'total_items' => count($sketches),
                'scenes' => count($scenes),
                'has_cover' => $hasCover,
                'dialogue_pages' => $dialoguePages,
                'dialogue_lines' => $dialogueLines,
                'lines_per_speaking_page' => $dialoguePages > 0 ? round($dialogueLines / $dialoguePages, 2) : 0,
                'note_bleed_pages' => $notePages,
                'valve_pages' => $valvePages,
            ],
        ];
    }

    public function validateAndIngestFile(
        string $path,
        bool $validate = true,
        bool $ingest = true,
        bool $inheritFrames = true,
        ?string $prefix = null,
        ?string $episode = null,
        ?int $expectedSceneCount = null,
        ?string $pagePrefix = null,
        ?string $coverPrefix = null,
        ?array $extraStyleTags = null,
        ?array $overrules = null
    ): array {
        $rel = ltrim(str_replace("\0", '', trim($path)), '/');
        if ($rel === '' || preg_match('#(^|/)\.\.(/|$)#', $rel)) {
            throw new Exception("Invalid payload file path '{$path}'.");
        }
        if ($rel === 'token' || str_starts_with($rel, 'token/') || preg_match('#(^|/)\.env#', $rel)) {
            throw new Exception("Access to sensitive path blocked.");
        }

        $abs = realpath($this->projectRoot . '/' . $rel);
        $realRoot = realpath($this->projectRoot) ?: $this->projectRoot;
        if (!$abs || !str_starts_with($abs, $realRoot . '/') || !is_file($abs) || !is_readable($abs)) {
            throw new Exception("Payload file not found or unreadable: {$path}");
        }

        $raw = file_get_contents($abs);
        $data = json_decode((string)$raw, true);
        if (!is_array($data)) {
            throw new Exception("Invalid JSON in '{$path}': " . json_last_error_msg());
        }

        $validation = null;
        if ($validate) {
            $opts = array_filter([
                'prefix' => $prefix,
                'episode' => $episode,
                'expected_scene_count' => $expectedSceneCount,
                'page_prefix' => $pagePrefix,
                'cover_prefix' => $coverPrefix,
                'extra_style_tags' => $extraStyleTags,
                'overrules' => $overrules,
            ], fn($v) => $v !== null);

            $validation = $this->validatePayload($data, $opts);
            if (!$validation['all_pass'] && $ingest) {
                return [
                    'ok' => false,
                    'path' => $rel,
                    'validation' => $validation,
                    'ingested' => null,
                    'error' => 'Validation failed; ingestion aborted. Fix errors and re-run.',
                ];
            }
        }

        if (!$ingest) {
            return [
                'ok' => $validation ? $validation['all_pass'] : true,
                'path' => $rel,
                'validation' => $validation,
                'ingested' => null,
            ];
        }

        $ingested = $this->ingestPayload($data, $inheritFrames);

        // Post-ingest DB verification summary (braces, unexpanded tags)
        $dbVerify = null;
        if (!empty($ingested['sketch_ids'])) {
            $ids = array_map('intval', $ingested['sketch_ids']);
            $ph = implode(',', array_fill(0, count($ids), '?'));
            $vStmt = $this->pdo->prepare("
                SELECT COUNT(*) AS row_count,
                       SUM(CASE WHEN description LIKE '%{%' THEN 1 ELSE 0 END) AS leftover_braces
                FROM sketches
                WHERE id IN ({$ph})
            ");
            $vStmt->execute($ids);
            $dbVerify = $vStmt->fetch(PDO::FETCH_ASSOC);
        }

        return [
            'ok' => true,
            'path' => $rel,
            'validation' => $validation,
            'ingested' => $ingested,
            'db_verify' => $dbVerify,
        ];
    }

    // Added $inheritFrames toggle, defaults to true to preserve all existing system behaviors
    public function ingestPayload(array $data, bool $inheritFrames = true): array
    {
        // 1. AUTO-INGEST NEW CONTINUITY TAGS IF PRESENT IN PAYLOAD
        $newTags = $data['continuity_tags_new'] ?? $data['continuity_tags'] ?? $data['new_tags'] ?? null;
        $ingestedTagCount = 0;
        $processedTags = [];
        
        if (is_array($newTags) && !empty($newTags)) {
            $stmtTag = $this->pdo->prepare("
                INSERT INTO continuity_entities (tag_name, canonical_name, entity_type, description, active, img2img_frame_id)
                VALUES (:tag, :cname, :etype, :desc, 1, :frame_id)
                ON DUPLICATE KEY UPDATE
                    description = VALUES(description),
                    canonical_name = COALESCE(VALUES(canonical_name), canonical_name),
                    img2img_frame_id = COALESCE(VALUES(img2img_frame_id), img2img_frame_id),
                    id = LAST_INSERT_ID(id)
            ");

            foreach ($newTags as $tagKey => $tagData) {
                $tagUpper = strtoupper(trim((string)$tagKey));
                if (empty($tagUpper)) continue;

                $desc = '';
                $frameId = null;

                if (is_array($tagData)) {
                    $desc = trim((string)($tagData['description'] ?? ''));
                    if (isset($tagData['img2img_frame_id']) && is_numeric($tagData['img2img_frame_id'])) {
                        $frameId = (int)$tagData['img2img_frame_id'];
                        if ($frameId <= 0) $frameId = null;
                    }
                } else {
                    $desc = trim((string)$tagData);
                }

                $cleanName = ucwords(strtolower(str_replace(['_', '-'], ' ', preg_replace('/^[A-Z0-9]+_/', '', $tagUpper))));

                $stmtTag->execute([
                    'tag'      => $tagUpper,
                    'cname'    => $cleanName,
                    'etype'    => 'character',
                    'desc'     => $desc,
                    'frame_id' => $frameId
                ]);
                $ingestedTagCount++;
                $processedTags[] = $tagUpper;
            }
        }

        // 2. EXTRACT SKETCHES ARRAY
        $sketches = [];
        if (isset($data['sketches']) && is_array($data['sketches'])) {
            $sketches = $data['sketches'];
        } elseif (isset($data['name']) || isset($data['description'])) {
            $sketches = [$data];
        } else {
            $sketches = $data;
        }

        $insertedCount = 0;
        $sketchIds = [];

        if (!empty($sketches)) {
            $baseEntities = [];
            $dbRows = $this->pdo->query("SELECT tag_name, description FROM continuity_entities WHERE active = 1")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($dbRows as $r) {
                $baseEntities[strtoupper($r['tag_name'])] = $r['description'];
            }

            $pyapiUrl = $this->getPyApiUrl() . '/continuity/process';

            $stmt = $this->pdo->prepare("
                INSERT INTO `sketches` (`name`, `description_raw`, `description`, `order`, `img2img`, `img2img_frame_id`) 
                VALUES (:name, :desc_raw, :desc_expanded, 0, :img2img, :img2img_frame_id)
                ON DUPLICATE KEY UPDATE 
                    `description_raw`  = VALUES(`description_raw`),
                    `description`      = VALUES(`description`),
                    `img2img`          = VALUES(`img2img`),
                    `img2img_frame_id` = VALUES(`img2img_frame_id`),
                    `id`               = LAST_INSERT_ID(`id`)
            ");

            foreach ($sketches as $index => $item) {
                $rawDesc = $item['description'] ?? ($item['prompt'] ?? '');
                $rawOverrides = $item['overrides'] ?? null;
                $isHardOverride = !empty($item['hard_override']);

                $img2imgFrameId = null;
                $img2imgFlag = 0;
                if (isset($item['img2img_frame_id']) && is_numeric($item['img2img_frame_id'])) {
                    $img2imgFrameId = (int)$item['img2img_frame_id'];
                    if ($img2imgFrameId > 0) {
                        $img2imgFlag = 1;
                    }
                }

                $processedOverrides = null;

                if (is_array($rawOverrides) && !empty($rawOverrides)) {
                    $processedOverrides = [];
                    foreach ($rawOverrides as $tag => $overrideVal) {
                        $tagUpper = strtoupper($tag);
                        if ($isHardOverride) {
                            $processedOverrides[$tagUpper] = $overrideVal;
                        } else {
                            $baseDesc = $baseEntities[$tagUpper] ?? '';
                            $processedOverrides[$tagUpper] = !empty($baseDesc) ? ($baseDesc . ', ' . $overrideVal) : $overrideVal;
                        }
                    }
                }

                $ch = curl_init($pyapiUrl);
                curl_setopt_array($ch, [
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_POST => true,
                    CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
                    CURLOPT_POSTFIELDS => json_encode([
                        'payload' => $rawDesc,
                        'overrides' => $processedOverrides
                    ]),
                    CURLOPT_TIMEOUT => 30
                ]);

                $response = curl_exec($ch);
                $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                curl_close($ch);

                $expandedDesc = $rawDesc;
                if ($httpCode === 200 && $response) {
                    $pyResult = json_decode($response, true);
                    if (isset($pyResult['data'])) {
                        $expandedDesc = $pyResult['data'];
                    }
                }

                $name = trim($item['name'] ?? ('AI Sketch ' . date('Y-m-d H:i:s') . ' #' . ($index + 1)));

                try {
                    $stmt->execute([
                        'name'             => $name,
                        'desc_raw'         => $rawDesc,
                        'desc_expanded'    => $expandedDesc,
                        'img2img'          => $img2imgFlag,
                        'img2img_frame_id' => $img2imgFrameId
                    ]);
                    $sketchIds[] = (int)$this->pdo->lastInsertId();
                    $insertedCount++;
                } catch (\PDOException $e) {
                    if ($e->getCode() == 23000) {
                        $name .= ' (' . time() . '_' . $index . ')';
                        $stmt->execute([
                            'name'             => $name,
                            'desc_raw'         => $rawDesc,
                            'desc_expanded'    => $expandedDesc,
                            'img2img'          => $img2imgFlag,
                            'img2img_frame_id' => $img2imgFrameId
                        ]);
                        $sketchIds[] = (int)$this->pdo->lastInsertId();
                        $insertedCount++;
                    } else {
                        throw $e;
                    }
                }

                $currentSketchId = end($sketchIds);
                if ($currentSketchId && $inheritFrames) {
                    preg_match_all('/\{([a-zA-Z0-9_]+)\}/', $rawDesc, $matches);
                    $usedTags = array_unique($matches[1]);
                    
                    if (!empty($usedTags)) {
                        $inClause = implode(',', array_fill(0, count($usedTags), '?'));
                        $stmtFrames = $this->pdo->prepare("
                            SELECT img2img_frame_id 
                            FROM continuity_entities 
                            WHERE tag_name IN ($inClause) 
                              AND img2img_frame_id IS NOT NULL 
                              AND img2img_frame_id > 0
                        ");
                        $stmtFrames->execute(array_values($usedTags));
                        $frameIds = $stmtFrames->fetchAll(PDO::FETCH_COLUMN);
                        
                        if (!empty($frameIds)) {
                            $stmtInsertFrame = $this->pdo->prepare("INSERT IGNORE INTO sketch_frames (sketch_id, frame_id) VALUES (?, ?)");
                            foreach ($frameIds as $fId) {
                                $stmtInsertFrame->execute([$currentSketchId, $fId]);
                            }
                        }
                    }
                }
            }
        }

        return [
            'tags_inserted' => $ingestedTagCount,
            'sketches_inserted' => $insertedCount,
            'sketch_ids' => $sketchIds,
            'processed_tags' => $processedTags
        ];
    }

    public function exportSketches(array $sketchIds = [], array $ranges = [], array $mapRunIds = [], array $sequenceIds = []): array
    {
        $sketchIds = array_map('intval', $sketchIds);
        $mapRunIds = array_map('intval', $mapRunIds);
        $sequenceIds = array_map('intval', $sequenceIds);

        $finalSketchIds = [];
        foreach ($sketchIds as $sid) {
            if ($sid > 0) {
                $finalSketchIds[$sid] = true;
            }
        }

        foreach ($ranges as $r) {
            if (!is_array($r)) {
                continue;
            }
            $st = (int)($r['start'] ?? 0);
            $en = (int)($r['end'] ?? 0);
            if ($st > 0 && $en >= $st) {
                $stmt = $this->pdo->prepare("SELECT id FROM sketches WHERE id BETWEEN ? AND ?");
                $stmt->execute([$st, $en]);
                while ($id = $stmt->fetchColumn()) {
                    $finalSketchIds[(int)$id] = true;
                }
            }
        }

        foreach ($mapRunIds as $mId) {
            if ($mId > 0) {
                $stmt = $this->pdo->prepare("SELECT DISTINCT entity_id FROM frames WHERE map_run_id = ? AND entity_type = 'sketches'");
                $stmt->execute([$mId]);
                while ($id = $stmt->fetchColumn()) {
                    if ($id) {
                        $finalSketchIds[(int)$id] = true;
                    }
                }

                $stmt2 = $this->pdo->prepare("SELECT DISTINCT f2s.to_id FROM frames f JOIN frames_2_sketches f2s ON f2s.from_id = f.id WHERE f.map_run_id = ?");
                $stmt2->execute([$mId]);
                while ($id = $stmt2->fetchColumn()) {
                    if ($id) {
                        $finalSketchIds[(int)$id] = true;
                    }
                }
            }
        }

        foreach ($sequenceIds as $seqId) {
            if ($seqId > 0) {
                $stmtSeq = $this->pdo->prepare("SELECT sequence_data FROM narrative_sequences WHERE id = ?");
                $stmtSeq->execute([$seqId]);
                $seqJson = $stmtSeq->fetchColumn();
                if ($seqJson) {
                    $seqData = json_decode($seqJson, true);
                    if (is_array($seqData)) {
                        array_walk_recursive($seqData, function ($val, $key) use (&$finalSketchIds) {
                            if (($key === 'entity_id' || $key === 'sketch_id' || $key === 'id') && is_numeric($val)) {
                                $finalSketchIds[(int)$val] = true;
                            }
                        });
                    }
                }
            }
        }

        $allSketchIds = array_keys($finalSketchIds);
        sort($allSketchIds);

        if (empty($allSketchIds)) {
            throw new Exception('No matching sketches found for export criteria');
        }

        $exportColumns = (defined('CONTINUITY_EXPORT_COLUMNS') && is_array(CONTINUITY_EXPORT_COLUMNS))
            ? CONTINUITY_EXPORT_COLUMNS
            : ['id', 'name', 'description', 'img2img', 'img2img_frame_id'];

        $cols = $exportColumns;
        if (!in_array('id', $cols, true)) $cols[] = 'id';
        if (!in_array('name', $cols, true)) $cols[] = 'name';
        if (!in_array('description_raw', $cols, true)) $cols[] = 'description_raw';
        if (!in_array('description', $cols, true)) $cols[] = 'description';

        $colsSql = implode(', ', array_map(fn($c) => "`$c`", array_unique($cols)));
        $inSk = implode(',', array_fill(0, count($allSketchIds), '?'));

        $stmtSk = $this->pdo->prepare("SELECT $colsSql FROM sketches WHERE id IN ($inSk) ORDER BY id ASC");
        $stmtSk->execute($allSketchIds);
        $rawRows = $stmtSk->fetchAll(PDO::FETCH_ASSOC);

        if (empty($rawRows)) {
            throw new Exception('No matching sketches found for export criteria');
        }

        $usedTagsMap = [];
        $exportedSketches = [];

        foreach ($rawRows as $row) {
            $item = [];
            $exportDesc = !empty($row['description_raw']) ? $row['description_raw'] : ($row['description'] ?? '');

            preg_match_all('/\{([a-zA-Z0-9_]+)\}/', $exportDesc, $matches);
            if (!empty($matches[1])) {
                foreach ($matches[1] as $tagMatched) {
                    $usedTagsMap[strtoupper($tagMatched)] = true;
                }
            }

            foreach ($exportColumns as $colKey) {
                if ($colKey === 'description') {
                    $item['description'] = $exportDesc;
                } else {
                    $item[$colKey] = $row[$colKey] ?? null;
                }
            }
            $exportedSketches[] = $item;
        }

        $usedEntities = [];
        if (!empty($usedTagsMap)) {
            $tagsList = array_keys($usedTagsMap);
            $inTags = implode(',', array_fill(0, count($tagsList), '?'));
            $stmtEnt = $this->pdo->prepare("SELECT tag_name, canonical_name, entity_type, description, img2img_frame_id FROM continuity_entities WHERE UPPER(tag_name) IN ($inTags)");
            $stmtEnt->execute($tagsList);
            foreach ($stmtEnt->fetchAll(PDO::FETCH_ASSOC) as $e) {
                $entData = [
                    'canonical_name' => $e['canonical_name'],
                    'entity_type'    => $e['entity_type'],
                    'description'    => $e['description']
                ];
                if (!empty($e['img2img_frame_id'])) {
                    $entData['img2img_frame_id'] = (int)$e['img2img_frame_id'];
                }
                $usedEntities[strtoupper($e['tag_name'])] = $entData;
            }
        }

        return [
            'export_meta' => [
                'generated_at'    => date('c'),
                'total_sketches'  => count($exportedSketches),
                'used_tags_count' => count($usedEntities),
                'used_tags'       => array_keys($usedEntities)
            ],
            'used_entities' => $usedEntities,
            'sketches'      => $exportedSketches
        ];
    }
}
