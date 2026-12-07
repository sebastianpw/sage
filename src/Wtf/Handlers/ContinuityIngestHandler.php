<?php
namespace App\Wtf\Handlers;

use App\Wtf\StepHandlerInterface;
use App\Service\ContinuityEngine;
use Exception;

class ContinuityIngestHandler implements StepHandlerInterface
{
    public function execute(array $step, array $context): array
    {
        $config = $step['config'] ?? [];
        $sourceKey = (string)($config['source_text_context_key'] ?? '');
        $writebackKey = (string)($config['writeback_context_key'] ?? '');
        $flagRegen = !isset($config['set_regenerate_images']) || !empty($config['set_regenerate_images']);

        $keys = [];
        foreach (explode(',', $sourceKey) as $k) {
            $k = trim($k);
            if ($k !== '') $keys[] = $k;
        }
        if (!empty($config['extra_source_keys']) && is_array($config['extra_source_keys'])) {
            foreach ($config['extra_source_keys'] as $ek) {
                $k = trim(is_array($ek) ? (string)($ek['key'] ?? '') : (string)$ek);
                if ($k !== '') $keys[] = $k;
            }
        }
        $keys = array_values(array_unique($keys));

        if (empty($keys)) {
            return ['success' => false, 'error' => "continuity_ingest requires a valid 'source_text_context_key' containing JSON."];
        }

        $payloads = [];
        $foundAnyKey = false;
        foreach ($keys as $k) {
            if (!isset($context[$k])) continue;
            $foundAnyKey = true;
            $raw = $context[$k];
            if (is_array($raw)) {
                $payloads[] = $raw;
            } elseif (is_string($raw)) {
                foreach ($this->extractJsonPayloads($raw) as $p) {
                    $payloads[] = $p;
                }
            }
        }

        if (!$foundAnyKey) {
            return ['success' => false, 'error' => "continuity_ingest: none of context key(s) [" . implode(', ', $keys) . "] exist in run context."];
        }
        if (empty($payloads)) {
            return ['success' => false, 'error' => "Data at context key(s) [" . implode(', ', $keys) . "] could not be parsed as a JSON object or array."];
        }

        require_once PROJECT_ROOT . '/src/Service/ContinuityEngine.php';
        $engine = new ContinuityEngine();
        global $spw;
        $pdo = $spw->getPDO();

        try {
            $totalTags = 0;
            $totalSketches = 0;
            $allSketchIds = [];
            $allProcessedTags = [];

            foreach ($payloads as $payload) {
                $stats = $engine->ingestPayload($payload);
                $totalTags += (int)($stats['tags_inserted'] ?? 0);
                $totalSketches += (int)($stats['sketches_inserted'] ?? 0);
                foreach ($stats['sketch_ids'] ?? [] as $sid) {
                    $sid = (int)$sid;
                    if ($sid > 0) $allSketchIds[] = $sid;
                }
                foreach ($stats['processed_tags'] ?? [] as $pt) {
                    $allProcessedTags[] = $pt;
                }
            }

            $allSketchIds = array_values(array_unique($allSketchIds));
            $allProcessedTags = array_values(array_unique($allProcessedTags));

            // Flag newly ingested sketches with regenerate_images = 1
            if ($flagRegen && !empty($allSketchIds)) {
                $ph = implode(',', array_fill(0, count($allSketchIds), '?'));
                $pdo->prepare("UPDATE sketches SET regenerate_images = 1 WHERE id IN ({$ph})")->execute($allSketchIds);
            }

            $regenNote = ($flagRegen && !empty($allSketchIds)) ? " (flagged regenerate_images=1)" : "";
            $result = [
                'success' => true,
                'summary' => "Ingested {$totalTags} tags and {$totalSketches} sketches" . (count($payloads) > 1 ? " across " . count($payloads) . " payloads" : "") . "{$regenNote}.",
                'data' => [
                    'tags_inserted' => $totalTags,
                    'sketches_inserted' => $totalSketches,
                    'sketch_ids' => $allSketchIds,
                    'processed_tags' => $allProcessedTags,
                    'regenerate_images_set' => $flagRegen,
                ],
            ];

            if ($writebackKey !== '') {
                $result['context_patch'] = [
                    $writebackKey => [
                        'min_id' => !empty($allSketchIds) ? min($allSketchIds) : null,
                        'max_id' => !empty($allSketchIds) ? max($allSketchIds) : null,
                        'count' => count($allSketchIds),
                        'ids' => $allSketchIds,
                        'has_new_tags' => $totalTags > 0,
                        'processed_tags' => $allProcessedTags,
                    ],
                ];
            }

            return $result;
        } catch (Exception $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Brace-balanced JSON extractor that tolerates intro/outro prose, markdown
     * code fences, and multi-episode merged outputs (e.g. from Swarmish).
     */
    private function extractJsonPayloads(string $raw): array
    {
        $trimmed = trim($raw);
        if ($trimmed === '') return [];

        // Fast path: strip single wrapping fence & try direct decode
        $stripped = preg_replace('/^```(?:json)?\s*/i', '', $trimmed);
        $stripped = preg_replace('/\s*```$/', '', $stripped);
        $direct = json_decode(trim($stripped), true);
        if (is_array($direct) && $this->looksLikeContinuityPayload($direct)) {
            return [$direct];
        }

        // Scan for all balanced top-level {...} JSON objects (skipping string contents)
        $results = [];
        $len = strlen($trimmed);
        $depth = 0;
        $inStr = false;
        $escape = false;
        $start = -1;

        for ($i = 0; $i < $len; $i++) {
            $ch = $trimmed[$i];
            if ($escape) {
                $escape = false;
                continue;
            }
            if ($inStr) {
                if ($ch === '\\') $escape = true;
                elseif ($ch === '"') $inStr = false;
                continue;
            }
            if ($ch === '"') {
                $inStr = true;
                continue;
            }
            if ($ch === '{') {
                if ($depth === 0) $start = $i;
                $depth++;
            } elseif ($ch === '}') {
                if ($depth > 0) {
                    $depth--;
                    if ($depth === 0 && $start !== -1) {
                        $slice = substr($trimmed, $start, $i - $start + 1);
                        $dec = json_decode($slice, true);
                        if (is_array($dec) && $this->looksLikeContinuityPayload($dec)) {
                            $results[] = $dec;
                        }
                        $start = -1;
                    }
                }
            }
        }

        // Fallback: top-level JSON array of sketches
        if (empty($results) && ($aStart = strpos($trimmed, '[')) !== false && ($aEnd = strrpos($trimmed, ']')) !== false && $aEnd > $aStart) {
            $dec = json_decode(substr($trimmed, $aStart, $aEnd - $aStart + 1), true);
            if (is_array($dec) && !empty($dec)) {
                $results[] = ['sketches' => $dec];
            }
        }

        return $results;
    }

    private function looksLikeContinuityPayload(array $d): bool
    {
        return isset($d['sketches']) || isset($d['continuity_tags_new']) || isset($d['continuity_tags']) || isset($d['new_tags']) || isset($d['name']) || isset($d['description']);
    }
}
