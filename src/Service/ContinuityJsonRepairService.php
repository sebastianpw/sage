<?php
// src/Service/ContinuityJsonRepairService.php
// Shared deterministic Continuity JSON repair + schema validation.
// Used synchronously as Stage 1 in wtf_api.php and as post-AI validation in async_ai_bg_runner.php.

namespace App\Service;

class ContinuityJsonRepairService
{
    public static function stripJsonFencesAndOuter(string $raw): string
    {
        $s = preg_replace('/^\xEF\xBB\xBF/', '', $raw);
        $s = trim((string)$s);
        $topKeyPat = '/^"(?:continuity_tags_new|continuity_tags|new_tags|sketches)"\s*:/i';

        if (preg_match('/^\s*```(?:json)?\s*([\s\S]*?)\s*```\s*$/i', $s, $m)) {
            $s = trim($m[1]);
        } elseif (preg_match('/```(?:json)?\s*([\s\S]*?)\s*```/i', $s, $m)) {
            $inner = trim($m[1]);
            if ($inner !== '' && ($inner[0] === '{' || $inner[0] === '[' || preg_match($topKeyPat, $inner))) {
                $s = $inner;
            }
        }

        if (preg_match($topKeyPat, $s)) {
            $s = "{\n" . $s;
        }

        $firstObj = strpos($s, '{');
        $firstArr = strpos($s, '[');
        $start = false;
        $endChar = '}';
        if ($firstObj !== false && ($firstArr === false || $firstObj < $firstArr)) {
            $start = $firstObj;
            $endChar = '}';
        } elseif ($firstArr !== false) {
            $start = $firstArr;
            $endChar = ']';
        }
        if ($start !== false) {
            $end = strrpos($s, $endChar);
            if ($end !== false && $end > $start) {
                $s = substr($s, $start, $end - $start + 1);
            } elseif ($start > 0) {
                $s = substr($s, $start);
            }
        }
        return trim($s);
    }

    public static function repairJsonStateMachine(string $s): string
    {
        // Convert curly smart quotes to ASCII apostrophes to prevent delimiter collisions
        $s = str_replace(["\xE2\x80\x9C", "\xE2\x80\x9D", "\xE2\x80\x98", "\xE2\x80\x99"], ["'", "'", "'", "'"], $s);

        $len = strlen($s);
        $out = '';
        $inString = false;
        $escape = false;
        $isKeyString = false;
        $stack = [];
        $expectingKeyOrEnd = false;

        $peekNextNonWs = static function (int $idx) use ($s, $len): int {
            while ($idx < $len) {
                $c = $s[$idx];
                if ($c !== ' ' && $c !== "\t" && $c !== "\n" && $c !== "\r") {
                    return $idx;
                }
                $idx++;
            }
            return -1;
        };

        $looksLikeKeyAfterComma = static function (int $afterCommaIdx) use ($s, $len, $peekNextNonWs): bool {
            $p = $peekNextNonWs($afterCommaIdx);
            if ($p === -1) return false;
            if ($s[$p] === '}' || $s[$p] === ']') return true;
            if ($s[$p] !== '"') return false;

            $j = $p + 1;
            $kLen = 0;
            while ($j < $len && $kLen < 120) {
                $c = $s[$j];
                if ($c === '\\') { $j += 2; $kLen += 2; continue; }
                if ($c === "\n" || $c === "\r") return false;
                if ($c === '"') {
                    $afterQ = $peekNextNonWs($j + 1);
                    return ($afterQ !== -1 && $s[$afterQ] === ':');
                }
                $j++;
                $kLen++;
            }
            return false;
        };

        for ($i = 0; $i < $len; $i++) {
            $ch = $s[$i];

            if ($inString) {
                if ($escape) {
                    $out .= $ch;
                    $escape = false;
                    continue;
                }
                if ($ch === '\\') {
                    $nxt = ($i + 1 < $len) ? $s[$i + 1] : '';
                    if (in_array($nxt, ['"', '\\', '/', 'b', 'f', 'n', 'r', 't', 'u'], true)) {
                        $out .= '\\';
                        $escape = true;
                    } else {
                        $out .= '\\\\';
                    }
                    continue;
                }
                if ($ch === "\r") {
                    if ($i + 1 < $len && $s[$i + 1] === "\n") $i++;
                    $out .= '\\n';
                    continue;
                }
                if ($ch === "\n") {
                    $out .= '\\n';
                    continue;
                }
                if ($ch === "\t") {
                    $out .= '\\t';
                    continue;
                }
                if ($ch === '"') {
                    $nextIdx = $peekNextNonWs($i + 1);
                    $nextCh = ($nextIdx !== -1) ? $s[$nextIdx] : '';

                    if ($isKeyString) {
                        if ($nextCh === ':') {
                            $inString = false;
                            $isKeyString = false;
                            $out .= '"';
                        } else {
                            $out .= '\\"';
                        }
                        continue;
                    }

                    $top = !empty($stack) ? $stack[count($stack) - 1] : '';
                    $isRealClose = false;
                    if ($nextCh === '' || $nextCh === '}' || $nextCh === ']') {
                        $afterBracket = ($nextIdx !== -1) ? $peekNextNonWs($nextIdx + 1) : -1;
                        $abCh = ($afterBracket !== -1) ? $s[$afterBracket] : '';
                        if ($nextCh === '' || $abCh === '' || $abCh === ',' || $abCh === '}' || $abCh === ']') {
                            $isRealClose = true;
                        }
                    } elseif ($nextCh === ',') {
                        if ($top === '{') {
                            $isRealClose = $looksLikeKeyAfterComma($nextIdx + 1);
                        } elseif ($top === '[') {
                            $p = $peekNextNonWs($nextIdx + 1);
                            $pc = ($p !== -1) ? $s[$p] : '';
                            $isRealClose = ($pc === '{' || $pc === '[' || $pc === ']' || $pc === '"');
                        } else {
                            $isRealClose = true;
                        }
                    }

                    if ($isRealClose) {
                        $inString = false;
                        $out .= '"';
                    } else {
                        $out .= '\\"';
                    }
                    continue;
                }

                $out .= $ch;
                continue;
            }

            if ($ch === '{') {
                $stack[] = '{';
                $expectingKeyOrEnd = true;
                $out .= $ch;
            } elseif ($ch === '[') {
                $stack[] = '[';
                $expectingKeyOrEnd = false;
                $out .= $ch;
            } elseif ($ch === '}' || $ch === ']') {
                array_pop($stack);
                $expectingKeyOrEnd = false;
                $out .= $ch;
            } elseif ($ch === ',') {
                $p = $peekNextNonWs($i + 1);
                if ($p !== -1 && ($s[$p] === '}' || $s[$p] === ']')) {
                    continue; // strip trailing comma
                }
                $top = !empty($stack) ? $stack[count($stack) - 1] : '';
                $expectingKeyOrEnd = ($top === '{');
                $out .= ',';
            } elseif ($ch === ':') {
                $expectingKeyOrEnd = false;
                $out .= ':';
            } elseif ($ch === '"') {
                $inString = true;
                $isKeyString = $expectingKeyOrEnd;
                $expectingKeyOrEnd = false;
                $out .= '"';
            } else {
                $out .= $ch;
            }
        }

        if ($inString) {
            $out .= '"';
        }
        $out = (string)preg_replace('/,\s*$/', '', $out);
        while (!empty($stack)) {
            $open = array_pop($stack);
            $out .= ($open === '{') ? '}' : ']';
        }

        return $out;
    }

    public static function normalizeSchema($decoded): array
    {
        if (!is_array($decoded)) {
            return ['ok' => false, 'error' => 'Parsed JSON is not an object or array.'];
        }

        if (array_is_list($decoded)) {
            $decoded = [
                'continuity_tags_new' => [],
                'sketches' => $decoded,
            ];
        }

        if (!isset($decoded['sketches']) || !is_array($decoded['sketches']) || empty($decoded['sketches'])) {
            return ['ok' => false, 'error' => 'JSON must contain a non-empty "sketches" array.'];
        }

        $tagsClean = [];
        $rawTags = $decoded['continuity_tags_new'] ?? $decoded['continuity_tags'] ?? $decoded['new_tags'] ?? null;
        if (!empty($rawTags) && is_array($rawTags)) {
            foreach ($rawTags as $tKey => $tVal) {
                $k = trim((string)$tKey);
                if ($k === '') continue;
                if (is_array($tVal)) {
                    $desc = trim((string)($tVal['description'] ?? ''));
                    if ($desc !== '') {
                        $fid = (isset($tVal['img2img_frame_id']) && is_numeric($tVal['img2img_frame_id']))
                            ? (int)$tVal['img2img_frame_id']
                            : 0;
                        if ($fid > 0) {
                            $tagsClean[$k] = [
                                'description' => $desc,
                                'img2img_frame_id' => $fid,
                            ];
                        } else {
                            $tagsClean[$k] = $desc;
                        }
                    }
                } elseif (is_string($tVal) && trim($tVal) !== '') {
                    $tagsClean[$k] = trim($tVal);
                }
            }
        }

        $sketchesClean = [];
        foreach ($decoded['sketches'] as $idx => $sk) {
            if (!is_array($sk)) {
                return ['ok' => false, 'error' => "Sketch at index {$idx} is not a JSON object."];
            }
            $name = trim((string)($sk['name'] ?? ''));
            $desc = trim((string)($sk['description'] ?? ''));
            if ($name === '' || $desc === '') {
                return ['ok' => false, 'error' => "Sketch at index {$idx} is missing a non-empty 'name' or 'description'."];
            }
            $item = [
                'name' => $name,
                'description' => $desc,
            ];
            if (!empty($sk['overrides']) && is_array($sk['overrides'])) {
                $ovClean = [];
                foreach ($sk['overrides'] as $ok => $ov) {
                    $oks = trim((string)$ok);
                    $ovs = trim((string)$ov);
                    if ($oks !== '' && $ovs !== '') {
                        $ovClean[$oks] = $ovs;
                    }
                }
                if (!empty($ovClean)) {
                    $item['overrides'] = $ovClean;
                }
            }
            if (!empty($sk['hard_override'])) {
                $item['hard_override'] = 1;
            }
            if (isset($sk['img2img_frame_id']) && is_numeric($sk['img2img_frame_id']) && (int)$sk['img2img_frame_id'] > 0) {
                $item['img2img_frame_id'] = (int)$sk['img2img_frame_id'];
            }
            $sketchesClean[] = $item;
        }

        return [
            'ok' => true,
            'data' => [
                'continuity_tags_new' => empty($tagsClean) ? new \stdClass() : $tagsClean,
                'sketches' => $sketchesClean,
            ],
            'stats' => [
                'tags_count' => count($tagsClean),
                'sketches_count' => count($sketchesClean),
            ],
        ];
    }

    public static function tryParseAndNormalize(string $raw): array
    {
        $stripped = self::stripJsonFencesAndOuter($raw);
        $dec = json_decode($stripped, true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($dec)) {
            $norm = self::normalizeSchema($dec);
            if ($norm['ok']) {
                $norm['repaired'] = ($stripped !== trim($raw));
                return $norm;
            }
        }

        $repairedStr = self::repairJsonStateMachine($stripped);
        $dec2 = json_decode($repairedStr, true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($dec2)) {
            $norm2 = self::normalizeSchema($dec2);
            if ($norm2['ok']) {
                $norm2['repaired'] = true;
                return $norm2;
            }
            return ['ok' => false, 'error' => $norm2['error']];
        }

        return ['ok' => false, 'error' => 'JSON syntax error: ' . json_last_error_msg()];
    }

    public static function looksLikeContinuityJson(string $raw): bool
    {
        return (str_contains($raw, '{') || str_contains($raw, '['))
            && (stripos($raw, 'sketches') !== false || stripos($raw, 'description') !== false || (bool)preg_match('/SCN0?\d+|COVER_EP/i', $raw));
    }
}