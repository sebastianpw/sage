<?php
// public/sceki3/cli_autopilot.php
// Scene Kitchen v3 Autopilot — Continuity-Native CLI Brainstormer
// Zero legacy characters/meta_sketches/two-pass continuity dependencies.
//
// Usage:
//   Interactive: php public/sceki3/cli_autopilot.php
//   Flags:       php public/sceki3/cli_autopilot.php --amount=5 --prefix=SC0 --respect-gf=1
//   Help:        php public/sceki3/cli_autopilot.php --help

if (php_sapi_name() !== 'cli') {
    die("This script can only be run from the command line.\n");
}

require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../env_locals.php';
require_once __DIR__ . '/ScekiSchema.php';
require_once __DIR__ . '/ScekiEngine.php';

const S3C_RESET  = "\033[0m";
const S3C_RED    = "\033[31m";
const S3C_GREEN  = "\033[32m";
const S3C_YELLOW = "\033[33m";
const S3C_BLUE   = "\033[34m";
const S3C_PURPLE = "\033[35m";
const S3C_CYAN   = "\033[36m";
const S3C_GRAY   = "\033[90m";
const S3C_WHITE  = "\033[1m";

function s3_prompt(string $label, string $default = ''): string
{
    $suffix = $default !== '' ? " [Default: {$default}]" : '';
    echo $label . $suffix . ': ';
    $line = fgets(STDIN);
    if ($line === false) return $default;
    $trimmed = trim($line);
    return $trimmed !== '' ? $trimmed : $default;
}

function s3_pick_panel_format(): string
{
    $presets = [
        '1-panel single splash illustration',
        '4-panel dynamic comic page',
        '5-panel comic page',
        '6-panel comic page',
        '7-panel comic page',
        '8-panel comic page',
        '9-panel dynamic comic grid',
        '10-panel action-crammed comic page',
        '12-panel rapid montage comic page',
        'Hand-inked comic cover art',
    ];
    echo "\n" . S3C_WHITE . "Panel Format (Enter for weighted random, avg 6-8 panels):" . S3C_RESET . "\n";
    foreach ($presets as $idx => $p) {
        printf("  [" . S3C_PURPLE . "%2d" . S3C_RESET . "] %s\n", $idx + 1, $p);
    }
    while (true) {
        $raw = s3_prompt("Pick # (1.." . count($presets) . "), type custom (e.g. \"14-panel spread\"), or Enter for random", "");
        if ($raw === '') {
            return '';
        }
        if (ctype_digit($raw)) {
            $i = (int)$raw - 1;
            if (isset($presets[$i])) {
                echo S3C_GREEN . "  ✓ Panel format: {$presets[$i]}" . S3C_RESET . "\n";
                return $presets[$i];
            }
            echo S3C_RED . "  Invalid # (choose 1.." . count($presets) . ", or type e.g. \"{$raw}-panel comic page\").\n" . S3C_RESET;
            continue;
        }
        echo S3C_GREEN . "  ✓ Panel format: {$raw}" . S3C_RESET . "\n";
        return $raw;
    }
}

function s3_print_style_proposals(array $items, string $heading): void
{
    echo "\n" . S3C_WHITE . $heading . S3C_RESET . "\n";
    foreach ($items as $idx => $st) {
        $label = trim((string)($st['canonical_name'] ?? ''));
        if ($label === '') {
            $label = trim((string)preg_replace('/\s+/u', ' ', strip_tags((string)($st['description'] ?? ''))));
        }
        if (mb_strlen($label) > 54) {
            $label = mb_substr($label, 0, 51) . '...';
        }
        printf(
            "  [" . S3C_PURPLE . "%2d" . S3C_RESET . "] {" . S3C_CYAN . "%s" . S3C_RESET . "}" . ($label !== '' ? S3C_GRAY . " — %s" . S3C_RESET : "") . "\n",
            $idx + 1,
            $st['tag_name'],
            $label
        );
    }
}

function s3_pick_style_tags(PDO $pdo, array $defaultPrefixes = []): array
{
    $allStyles = $pdo->query("
        SELECT UPPER(tag_name) AS tag_name, canonical_name, description
        FROM continuity_entities
        WHERE active = 1
          AND (entity_type = 'style' OR tag_name LIKE '%\\_STYLE\\_%')
        ORDER BY tag_name ASC
    ")->fetchAll(PDO::FETCH_ASSOC);

    if (empty($allStyles)) {
        echo S3C_GRAY . "  (No active {STYLE_*} tags found in continuity_entities — using auto)\n" . S3C_RESET;
        return [];
    }

    $byTag = [];
    foreach ($allStyles as $row) {
        $byTag[strtoupper((string)$row['tag_name'])] = $row;
    }

    $cleanPrefixes = array_values(array_unique(array_filter(array_map(
        fn($p) => strtoupper(trim((string)$p)),
        $defaultPrefixes
    ))));

    $currentList = [];
    if (!empty($cleanPrefixes)) {
        foreach ($allStyles as $row) {
            foreach ($cleanPrefixes as $pfx) {
                if (str_starts_with((string)$row['tag_name'], $pfx . '_')) {
                    $currentList[] = $row;
                    break;
                }
            }
        }
    }

    if (!empty($currentList)) {
        s3_print_style_proposals($currentList, "Style Proposals (project scope: " . implode(', ', $cleanPrefixes) . "):");
    } else {
        $currentList = array_slice($allStyles, 0, 20);
        $suffix = count($allStyles) > 20 ? " (showing 20 of " . count($allStyles) . " — type filter or ? for all)" : "";
        s3_print_style_proposals($currentList, "Available {STYLE_*} Tags" . $suffix . ":");
    }

    while (true) {
        $raw = s3_prompt("Pick # (e.g. 1 or 1,2), search (e.g. PI0 or p), ? for all, Enter for auto", "");
        if ($raw === '') {
            return [];
        }
        if ($raw === '?' || $raw === '*') {
            $currentList = $allStyles;
            s3_print_style_proposals($currentList, "All Active {STYLE_*} Tags (" . count($allStyles) . "):");
            continue;
        }

        // Number selection: e.g. "1" or "1,2" or "1 2"
        if (preg_match('/^\d+(?:[\s,]+\d+)*$/', $raw)) {
            $nums   = preg_split('/[\s,]+/', $raw, -1, PREG_SPLIT_NO_EMPTY) ?: [];
            $picked = [];
            $bad    = [];
            foreach ($nums as $n) {
                $idx = (int)$n - 1;
                if (isset($currentList[$idx])) {
                    $picked[] = $currentList[$idx]['tag_name'];
                } else {
                    $bad[] = $n;
                }
            }
            if (!empty($bad)) {
                echo S3C_RED . "  Invalid number(s): " . implode(', ', $bad) . ". Pick 1.." . count($currentList) . " or search again.\n" . S3C_RESET;
                continue;
            }
            $picked = array_values(array_unique($picked));
            echo S3C_GREEN . "  ✓ Style(s): " . implode(', ', array_map(fn($t) => '{' . $t . '}', $picked)) . S3C_RESET . "\n";
            return $picked;
        }

        // Exact tag name(s) check (with or without braces)
        $parts = array_values(array_filter(array_map(
            fn($x) => strtoupper(trim($x, " \t\n\r{}")),
            explode(',', $raw)
        )));
        if (!empty($parts)) {
            $allExact = true;
            foreach ($parts as $pt) {
                if (!isset($byTag[$pt])) {
                    $allExact = false;
                    break;
                }
            }
            if ($allExact) {
                echo S3C_GREEN . "  ✓ Style(s): " . implode(', ', array_map(fn($t) => '{' . $t . '}', $parts)) . S3C_RESET . "\n";
                return $parts;
            }
        }

        // Otherwise treat input as live search filter across tag_name, canonical_name, description
        $q = strtolower($raw);
        $matches = array_values(array_filter($allStyles, function ($row) use ($q) {
            return str_contains(strtolower((string)$row['tag_name']), $q)
                || str_contains(strtolower((string)($row['canonical_name'] ?? '')), $q)
                || str_contains(strtolower((string)($row['description'] ?? '')), $q);
        }));

        if (empty($matches)) {
            echo S3C_YELLOW . "  No {STYLE_*} tags matched \"{$raw}\". Try another letter/prefix, or ? for all.\n" . S3C_RESET;
            continue;
        }

        $currentList = $matches;
        s3_print_style_proposals($currentList, "Matches for \"{$raw}\" (" . count($currentList) . "):");
    }
}

function s3_print_help(): void
{
    echo <<<TXT

Scene Kitchen v3 Autopilot (Continuity + KG Native)

Usage:
  php public/sceki3/cli_autopilot.php              (Interactive wizard)
  php public/sceki3/cli_autopilot.php [OPTIONS]    (Non-interactive batch)

Options:
  --gen-id=ID              Scene generator_config.id (default: sceki3_nubloom_continuity_scene_gen)
  --name-gen-id=ID         Optional name generator_config.id (default: 0)
  --amount=N               Sketches to cook; 0 = infinite loop (default: 0)
  --project="NAME"         Lock KG pool to project_name in kg_id_reservations
  --prefix=PFX             Territory prefix (e.g. SC0, BN1, PI0)
  --category-id=ID         Lock KG pool to kg_categories.id subtree
  --recipe-id=ID           Anchor on saved sceki_recipes.id (locks cast/location/style)
  --style-tags=A,B         Comma-separated trailing {STYLE_*} tags
  --panel-count="STR"      Panel directive (e.g. "6-panel comic page", "8-panel comic page")
  --notes="STR"            Shared chef notes for the batch
  --respect-gf=0|1         Honor kg_filter_state.live_ids whitelist (default: 0)
  --link-kg=0|1            Link cooked sketches to kg_node_items (default: 0)
  --inherit-frames=0|1     Inherit reference frames into sketch_frames (default: 1)
  --auto-bind=0|1          Auto-mint missing {TAG}s (default: 1)
  --max-chars=N            Max characters per roll (default: 2)
  --max-hops=N             KG walk depth 1..3 (default: 1)
  --max-refs=N             Max KG nodes in walk 1..8 (default: 3)
  --p-kg-walk=0..100       KG neighborhood walk probability (default: 60)
  --p-template=0..100      Sketch template probability (default: 80)
  --p-interaction=0..100   Interaction probability (default: 55)
  --p-anivoc=0..100        AniVoc spice probability (default: 75)
  --p-camera=0..100        Camera angle/perspective probability (default: 65)
  --p-style=0..100         Project style tag probability (default: 90)
  --p-location=0..100      Location node probability (default: 65)
  --p-character=0..100     Character node probability (default: 50)
  --cooldown=SEC           Seconds between sketches (default: 2)
  --retries=N              Max AI retries per sketch (default: 3)
  --json                   Output final summary as JSON (best with --amount=N)
  --help                   Show this help

TXT;
}

$pyapiUrl = (string)(getenv('WORDNET_PYAPI_URL') ?: ($GLOBALS['WORDNET_PYAPI_URL'] ?? 'http://127.0.0.1:8009'));
$engine   = new ScekiEngine($pdo, (string)$framesDirRel, $pyapiUrl);

$args = array_slice($argv, 1);
if (in_array('--help', $args, true) || in_array('-h', $args, true)) {
    s3_print_help();
    exit(0);
}

$opts = [
    'desc_gen_id'          => $engine->resolveDefaultSceneGeneratorId(),
    'name_gen_id'          => 0,
    'amount'               => 0,
    'project_name'         => '',
    'prefix'               => '',
    'category_id'          => null,
    'recipe_id'            => null,
    'style_tags'           => [],
    'panel_count'          => '',
    'notes'                => '',
    'respect_graph_filter' => false,
    'link_to_kg'           => false,
    'inherit_frames'       => true,
    'auto_bind_tags'       => true,
    'max_chars'            => 2,
    'max_hops'             => 1,
    'max_refs'             => 3,
    'cooldown_seconds'     => 2,
    'max_retries'          => 3,
    'source_mode'          => 'autopilot_cli',
    'probs'                => [
        'kg_walk'     => 60,
        'character'   => 50,
        'location'    => 65,
        'template'    => 80,
        'interaction' => 55,
        'anivoc'      => 75,
        'camera'      => 65,
        'style'       => 90,
    ],
];
$jsonMode = false;

if (empty($args)) {
    // ── Interactive Wizard ──
    echo "\n" . S3C_CYAN . "==================================================" . S3C_RESET . "\n";
    echo S3C_CYAN . "   🍳 SCENE KITCHEN v3 AUTOPILOT (Continuity + KG)" . S3C_RESET . "\n";
    echo S3C_CYAN . "==================================================" . S3C_RESET . "\n\n";

    $gens = $pdo->query("SELECT id, config_id, title, model FROM generator_config WHERE active = 1 ORDER BY list_order ASC, id ASC LIMIT 25")->fetchAll(PDO::FETCH_ASSOC);
    if (empty($gens)) {
        fwrite(STDERR, S3C_RED . "No active generators found in generator_config.\n" . S3C_RESET);
        exit(1);
    }

    echo S3C_WHITE . "Generators:" . S3C_RESET . "\n";
    foreach ($gens as $g) {
        $isDef = ((int)$g['id'] === $opts['desc_gen_id']) ? S3C_YELLOW . " [default]" . S3C_RESET : '';
        printf("  [" . S3C_GREEN . "%3d" . S3C_RESET . "] %s " . S3C_GRAY . "(%s)" . S3C_RESET . "%s\n", $g['id'], $g['title'], $g['model'], $isDef);
    }
    echo "\n";
    $opts['desc_gen_id'] = (int)s3_prompt("Generator ID", (string)$opts['desc_gen_id']);

    // Show reserved projects
    $projRes = $engine->getProjectProfile();
    $projects = $projRes['projects'] ?? [];
    if (!empty($projects)) {
        echo "\n" . S3C_WHITE . "Reserved Projects (optional territory lock):" . S3C_RESET . "\n";
        foreach ($projects as $idx => $p) {
            $pfxStr = !empty($p['inferred_prefixes']) ? implode(',', $p['inferred_prefixes']) : '—';
            printf("  [" . S3C_PURPLE . "%2d" . S3C_RESET . "] %-24s " . S3C_GRAY . "(prefixes: %s, nodes: %d)" . S3C_RESET . "\n", $idx + 1, $p['project_name'], $pfxStr, $p['active_nodes_count']);
        }
        $selectedProjectPrefixes = [];
        $pChoice = s3_prompt("Pick project # or type prefix/name (Enter for All)", "");
        if ($pChoice !== '') {
            if (ctype_digit($pChoice) && isset($projects[(int)$pChoice - 1])) {
                $pickedProj = $projects[(int)$pChoice - 1];
                $opts['project_name'] = $pickedProj['project_name'];
                $selectedProjectPrefixes = $pickedProj['inferred_prefixes'] ?? [];
            } elseif (preg_match('/^[A-Za-z0-9_]{2,10}$/', $pChoice)) {
                $opts['prefix'] = strtoupper($pChoice);
                $selectedProjectPrefixes = [$opts['prefix']];
            } else {
                $opts['project_name'] = $pChoice;
            }
        }
    }


    $opts['amount'] = max(0, (int)s3_prompt("\nHow many sketches? (0 for infinite)", "0"));

    $opts['style_tags'] = s3_pick_style_tags($pdo, $selectedProjectPrefixes ?? []);

    $opts['panel_count']          = s3_pick_panel_format();
    $opts['respect_graph_filter'] = strtolower(substr(s3_prompt("Respect kg_filter_state? [y/N]", "N"), 0, 1)) === 'y';
    $opts['link_to_kg']           = strtolower(substr(s3_prompt("Link cooked sketches back to KG? [y/N]", "N"), 0, 1)) === 'y';
    $opts['inherit_frames']       = strtolower(substr(s3_prompt("Inherit reference frames into sketch_frames? [Y/n]", "Y"), 0, 1)) !== 'n';

    echo "\n" . S3C_WHITE . "Ingredient Probabilities (Enter for default):" . S3C_RESET . "\n";
    $probLabels = [
        'kg_walk'     => 'KG Neighborhood Walk',
        'character'   => 'Independent Characters',
        'location'    => 'Independent Locations',
        'template'    => 'Sketch Templates (MVC_TPL)',
        'interaction' => 'Interactions (MVC_INT)',
        'anivoc'      => 'AniVoc Spices (ANV_*)',
        'camera'      => 'Camera Angle/Persp (MVC_CAM)',
        'style'       => 'Project Style Tag',
    ];
    foreach ($probLabels as $k => $lbl) {
        $val = (int)s3_prompt(sprintf("  %-30s", $lbl), (string)$opts['probs'][$k]);
        $opts['probs'][$k] = max(0, min(100, $val));
        if ($k === 'kg_walk' && $opts['probs'][$k] > 0) {
            $opts['max_hops'] = max(1, min(3, (int)s3_prompt("    ↳ Max KG Walk Hops (1..3)", (string)$opts['max_hops'])));
            $opts['max_refs'] = max(1, min(8, (int)s3_prompt("    ↳ Max KG Nodes in Walk", (string)$opts['max_refs'])));
        }
    }
    $opts['cooldown_seconds'] = max(0, (int)s3_prompt("Cooldown seconds between cooks", (string)$opts['cooldown_seconds']));
} else {
    // ── CLI Flag Parsing ──
    foreach ($args as $a) {
        if ($a === '--json') { $jsonMode = true; continue; }
        if (!str_starts_with($a, '--') || !str_contains($a, '=')) continue;
        [$k, $v] = explode('=', substr($a, 2), 2);
        switch ($k) {
            case 'gen-id':        $opts['desc_gen_id'] = (int)$v; break;
            case 'name-gen-id':   $opts['name_gen_id'] = (int)$v; break;
            case 'amount':        $opts['amount'] = max(0, (int)$v); break;
            case 'project':       $opts['project_name'] = $v; break;
            case 'prefix':        $opts['prefix'] = strtoupper($v); break;
            case 'category-id':   $opts['category_id'] = (int)$v; break;
            case 'recipe-id':     $opts['recipe_id'] = (int)$v; break;
            case 'style-tags':    $opts['style_tags'] = array_values(array_filter(array_map('trim', explode(',', $v)))); break;
            case 'panel-count':   $opts['panel_count'] = $v; break;
            case 'notes':         $opts['notes'] = $v; break;
            case 'respect-gf':    $opts['respect_graph_filter'] = ((int)$v === 1 || $v === 'true'); break;
            case 'link-kg':       $opts['link_to_kg'] = !($v === '0' || $v === 'false'); break;
            case 'inherit-frames':$opts['inherit_frames'] = !($v === '0' || $v === 'false'); break;
            case 'auto-bind':     $opts['auto_bind_tags'] = !($v === '0' || $v === 'false'); break;
            case 'max-chars':     $opts['max_chars'] = max(1, (int)$v); break;
            case 'max-hops':      $opts['max_hops'] = max(1, min(3, (int)$v)); break;
            case 'max-refs':      $opts['max_refs'] = max(1, min(8, (int)$v)); break;
            case 'cooldown':      $opts['cooldown_seconds'] = max(0, (int)$v); break;
            case 'retries':       $opts['max_retries'] = max(1, (int)$v); break;
            case 'p-kg-walk':     $opts['probs']['kg_walk'] = max(0, min(100, (int)$v)); break;
            case 'p-template':    $opts['probs']['template'] = max(0, min(100, (int)$v)); break;
            case 'p-interaction': $opts['probs']['interaction'] = max(0, min(100, (int)$v)); break;
            case 'p-anivoc':      $opts['probs']['anivoc'] = max(0, min(100, (int)$v)); break;
            case 'p-camera':      $opts['probs']['camera'] = max(0, min(100, (int)$v)); break;
            case 'p-style':       $opts['probs']['style'] = max(0, min(100, (int)$v)); break;
            case 'p-location':    $opts['probs']['location'] = max(0, min(100, (int)$v)); break;
            case 'p-character':   $opts['probs']['character'] = max(0, min(100, (int)$v)); break;
        }
    }
}

$onProgress = null;
if (!$jsonMode) {
    $onProgress = function (string $ev, array $d): void {
        switch ($ev) {
            case 'start':
                echo "\n" . S3C_GRAY . "--------------------------------------------------" . S3C_RESET . "\n";
                echo " Batch Key:  " . S3C_CYAN . ($d['batch_key'] ?? '-') . S3C_RESET . "\n";
                echo " Generator:  " . S3C_WHITE . "#" . $d['desc_gen_id'] . S3C_RESET . "\n";
                echo " Territory:  " . S3C_PURPLE . $d['prefix'] . S3C_RESET . " (KG pool: " . $d['pool_nodes'] . " nodes)\n";
                if (!empty($d['recipe_id'])) {
                    echo " Anchor Pot: " . S3C_CYAN . "Recipe #" . $d['recipe_id'] . S3C_RESET . "\n";
                }
                echo " Target:     " . S3C_WHITE . ($d['amount'] > 0 ? $d['amount'] . " sketches" : "Infinite (Ctrl+C to stop)") . S3C_RESET . "\n";
                echo S3C_GRAY . "--------------------------------------------------" . S3C_RESET . "\n\n";
                break;

            case 'warn':
                echo S3C_YELLOW . "  ⚠ " . $d['message'] . S3C_RESET . "\n";
                break;

            case 'iteration_start':
                $tot = $d['amount'] > 0 ? "/{$d['amount']}" : '';
                echo S3C_BLUE . "[{$d['index']}{$tot}] Cooking Continuity scene..." . S3C_RESET . "\n";
                break;

            case 'retry':
                echo S3C_YELLOW . "    ↻ Retry {$d['attempt']}/{$d['max']}: {$d['error']}" . S3C_RESET . "\n";
                break;

            case 'cooked':
                $tags = !empty($d['used_tags']) ? implode(', ', $d['used_tags']) : 'none';
                $fCnt = count($d['inherited_frame_ids'] ?? []);
                $kCnt = count($d['linked_kg_node_ids'] ?? []);
                echo S3C_GREEN . "    ✓ Sketch #{$d['sketch_id']}: {$d['sketch_name']}" . S3C_RESET
                   . S3C_GRAY . " (raw={$d['raw_chars']}c, exp={$d['expanded_chars']}c, frames={$fCnt}, kg_links={$kCnt})" . S3C_RESET . "\n";
                echo S3C_GRAY . "      Tags: {$tags}" . S3C_RESET . "\n";
                foreach ($d['warnings'] ?? [] as $w) {
                    echo S3C_YELLOW . "      ⚠ {$w}" . S3C_RESET . "\n";
                }
                break;

            case 'error':
                echo S3C_RED . "    ✕ Failed: {$d['error']}" . S3C_RESET . "\n";
                break;

            case 'cooldown':
                echo S3C_GRAY . "    ⏳ Cooldown ({$d['seconds']}s)..." . S3C_RESET . "\n\n";
                break;
        }
    };
}

try {
    $summary = $engine->runAutopilotBatch($opts, $onProgress);
    if ($jsonMode) {
        echo json_encode($summary, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n";
    } else {
        echo S3C_GREEN . "\n✅ Done! Cooked {$summary['cooked_count']} sketch(es)"
           . ($summary['error_count'] > 0 ? " ({$summary['error_count']} error(s))" : "") . ".\n" . S3C_RESET;
    }
} catch (\Throwable $e) {
    if ($jsonMode) {
        echo json_encode(['ok' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE) . "\n";
    } else {
        fwrite(STDERR, S3C_RED . "\n❌ Autopilot aborted: " . $e->getMessage() . "\n" . S3C_RESET);
    }
    exit(1);
}