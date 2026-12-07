<?php
// public/chargrid.php
// CharGrid Studio — Async Multi-Step Character Reference Grid Generator & Auto-Cutter
// Cloned from cvbatch UI/UX (without Fuzz) + Griditor guide calibrator + stateful PyAPI polling.

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/env_locals.php';

$spw = \App\Core\SpwBase::getInstance();
$pdo = $spw->getPDO();
$initialSessionId = isset($_GET['session_id']) ? (int)$_GET['session_id'] : 0;

$styleTags = $pdo->query("
    SELECT tag_name, canonical_name
    FROM continuity_entities
    WHERE active=1 AND (entity_type='style' OR UPPER(tag_name) LIKE '%\\_STYLE\\_%')
    ORDER BY tag_name ASC
")->fetchAll(PDO::FETCH_ASSOC);

$defaultGridPrompt = <<<'PROMPT'
STRICT CHARACTER GRID REORGANIZATION  TASK: Reorganize the characters visible in the supplied reference image into a precisely structured 3-column × 3-row character grid.  This is a character extraction, rearrangement and preservation task.  The supplied image is the authoritative reference for all character identities and appearances.  CANVAS: Portrait orientation. Pure neutral white background (#FFFFFF). No environmental background. No scenery. No texture. No decorative elements.  GRID STRUCTURE — ABSOLUTE REQUIREMENT:  Create exactly three columns and three rows.  The composition must contain nine equally sized rectangular cells.  Every cell has precisely the same dimensions.  Each cell contains exactly ONE distinct character.  GRID READING ORDER:  Row 1: Character 1 | Character 2 | Character 3 Row 2: Character 4 | Character 5 | Character 6 Row 3: Character 7 | Character 8 | Character 9  CHARACTER EXTRACTION:  Identify the distinct characters in the supplied reference image.  Separate their visual identities from the original composition.  Reposition each character independently into its designated grid cell.  Preserve each character's original: - Facial identity. - Hair and hairstyle. - Clothing and costume. - Accessories. - Body proportions. - Species and physical characteristics. - Distinctive visual characteristics. - Original colour palette.  Do not redesign, reinterpret, modernize or replace any character.  Do not merge characters.  Do not duplicate characters.  Do not invent additional characters.  CHARACTER POSITIONING:  Each character must be completely contained within its individual grid cell.  Centre each character horizontally and vertically.  Maintain the original anatomical proportions.  Scale characters proportionally to fit their respective cells.  Keep all visible body parts and distinctive accessories within their assigned cell.  Characters must never overlap neighbouring cells.  No character may extend across a cell boundary.  UNUSED CELLS:  When fewer than nine distinct characters are present, leave the remaining cells completely empty and white.  BACKGROUND:  The entire canvas must have a uniform, pure white background.  No gradients. No shadows. No floor. No scenery. No background objects.  STRICT PROHIBITIONS:  No cell borders. No grid lines. No separators. No panel frames. No captions. No character names. No numbers. No labels. No decorative graphics.  FINAL REQUIREMENT:  The result must look like a professionally organized nine-position character reference sheet.  The 3×3 spatial arrangement is mandatory.  Do not reproduce the original composition of the supplied image. The original composition must be completely reorganized into the specified character grid.
PROMPT;

$pageTitle = "CharGrid Studio";
ob_start();
?>
<link rel="stylesheet" href="/css/base.css">
<link rel="stylesheet" href="/css/toast.css">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">

<style>
:root, [data-theme="dark"] {
    --pl-bg:        #080b10;
    --pl-surface:   #0e1319;
    --pl-card:      #111820;
    --pl-border:    #1c2535;
    --pl-text:      #c8d4e8;
    --pl-text-dim:  #5a6a80;
    --pl-amber:     #f5a623;
    --pl-red:       #f05060;
    --pl-green:     #4caf80;
    --pl-teal:      #3ab5c8;
    --pl-purple:    #a78bfa;
    --mono:         'Space Mono', 'Fira Mono', monospace;
    --sans:         'Syne', system-ui, sans-serif;
}
[data-theme="light"] {
    --pl-bg:        #f4f6fa;
    --pl-surface:   #ffffff;
    --pl-card:      #ffffff;
    --pl-border:    #d0d8e8;
    --pl-text:      #1a2233;
    --pl-text-dim:  #7a8aaa;
    --pl-amber:     #c8880a;
    --pl-red:       #d03040;
    --pl-green:     #2e8a58;
    --pl-teal:      #1a8090;
    --pl-purple:    #7c3aed;
}

* { box-sizing: border-box; }
body { background: var(--pl-bg); color: var(--pl-text); font-family: var(--sans); margin: 0; padding: 0; }

.pl-nav {
    display: flex; align-items: center; gap: 8px; padding: 10px 14px 10px 66px;
    background: rgba(14,19,25,0.92); border-bottom: 1px solid var(--pl-border);
    position: sticky; top: 0; z-index: 100; backdrop-filter: blur(6px); flex-wrap: wrap;
}
[data-theme="light"] .pl-nav { background: rgba(255,255,255,0.95); }
.pl-nav-title { font-family: var(--mono); font-size: .82rem; font-weight: 700; color: var(--pl-teal); margin-right: auto; white-space: nowrap; }

.workspace { max-width: 960px; margin: 0 auto; padding: 20px 14px 100px; }
.scene-block { background: var(--pl-card); border: 1px solid var(--pl-border); border-radius: 8px; padding: 16px; margin-bottom: 18px; box-shadow: 0 4px 18px rgba(0,0,0,.22); }
.scene-header { margin-bottom: 12px; border-bottom: 1px solid var(--pl-border); padding-bottom: 10px; display: flex; align-items: center; justify-content: space-between; gap: 8px; flex-wrap: wrap; }
.scene-title { font-family: var(--mono); font-size: .82rem; color: var(--pl-teal); text-transform: uppercase; letter-spacing: 1px; margin: 0; display: flex; align-items: center; gap: 8px; }

.su-input, .su-select, .su-textarea {
    width: 100%; background: var(--pl-surface); color: var(--pl-text);
    border: 1px solid var(--pl-border); border-radius: 6px; padding: 8px 11px;
    font-family: inherit; font-size: 16px; outline: none; transition: border-color .2s;
}
.su-input:focus, .su-select:focus, .su-textarea:focus { border-color: var(--pl-amber); }
.su-textarea { font-family: var(--mono); font-size: 0.78rem; resize: vertical; line-height: 1.45; }
.su-label { display: block; font-family: var(--mono); font-size: .68rem; color: var(--pl-text-dim); text-transform: uppercase; letter-spacing: .8px; margin-bottom: 4px; }

.su-ac-wrap { position: relative; margin-bottom: 10px; }
.su-ac-dropdown {
    position: absolute; top: 100%; left: 0; right: 0; z-index: 40;
    background: var(--pl-card); border: 1px solid var(--pl-amber); border-radius: 0 0 6px 6px;
    max-height: 220px; overflow-y: auto; display: none; box-shadow: 0 8px 24px rgba(0,0,0,.55);
}
.su-ac-item { padding: 9px 12px; font-size: .82rem; cursor: pointer; border-bottom: 1px solid var(--pl-border); }
.su-ac-item:hover { background: rgba(245,166,35,.12); color: var(--pl-amber); }
.su-ac-item:last-child { border-bottom: none; }

.beat-entity-chips { display: flex; flex-wrap: wrap; gap: 6px; }
.beat-entity-chip { display: inline-flex; align-items: center; gap: 5px; padding: 4px 10px; border-radius: 14px; font-size: .74rem; font-family: var(--mono); border: 1px solid; }
.chip-sket { background: rgba(58,181,200,.1); border-color: var(--pl-teal); color: var(--pl-teal); }
.chip-range { background: rgba(245,166,35,.1); border-color: var(--pl-amber); color: var(--pl-amber); }
.chip-maprun { background: rgba(76,175,128,.1); border-color: var(--pl-green); color: var(--pl-green); }
.chip-remove { background: none; border: none; cursor: pointer; color: inherit; opacity: .7; font-size: .9rem; padding: 0; line-height: 1; }
.chip-remove:hover { opacity: 1; }

.pl-btn {
    padding: 7px 12px; border-radius: 6px; border: 1px solid var(--pl-border);
    background: var(--pl-surface); color: var(--pl-text); font-family: var(--mono);
    font-size: .74rem; cursor: pointer; transition: all .15s; white-space: nowrap;
    display: inline-flex; align-items: center; justify-content: center; gap: 5px; text-decoration: none;
}
.pl-btn:hover:not(:disabled) { border-color: var(--pl-amber); color: var(--pl-amber); }
.pl-btn:disabled { opacity: 0.45; cursor: not-allowed; }
.pl-btn.primary { color: #000; background: var(--pl-teal); border-color: var(--pl-teal); font-weight: 700; }
.pl-btn.primary:hover:not(:disabled) { color: #000; filter: brightness(1.08); }
.pl-btn.amber { color: #000; background: var(--pl-amber); border-color: var(--pl-amber); font-weight: 700; }
.pl-btn.amber:hover:not(:disabled) { color: #000; filter: brightness(1.08); }
.pl-btn.danger { color: var(--pl-red); border-color: rgba(240,80,96,0.45); }

.grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
.grid-3 { display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 10px; }
@media (max-width: 640px) { .grid-2, .grid-3 { grid-template-columns: 1fr; } }
.row-flex { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; }

.style-chip-wrap { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 6px; }
.s3-style-chip {
    display: inline-flex; align-items: center; gap: 6px; padding: 4px 10px;
    border-radius: 16px; background: rgba(167,139,250,0.14);
    border: 1px solid rgba(167,139,250,0.45); color: var(--pl-purple);
    font-family: var(--mono); font-size: 0.72rem; font-weight: 700;
}
.s3-style-chip .rm { color: var(--pl-text-dim); cursor: pointer; font-size: 14px; }
.s3-style-chip .rm:hover { color: var(--pl-red); }

/* Mode tabs */
.su-mode-tabs { display: flex; border: 1px solid var(--pl-border); border-radius: 6px; overflow: hidden; margin-bottom: 16px; }
.su-mode-tab {
    flex: 1; padding: 10px 6px; background: transparent; border: none; border-right: 1px solid var(--pl-border);
    color: var(--pl-text-dim); font-family: var(--mono); font-size: .72rem; cursor: pointer;
    display: flex; flex-direction: column; align-items: center; gap: 4px;
}
.su-mode-tab:last-child { border-right: none; }
.su-mode-tab.active { background: rgba(58,181,200,.14); color: var(--pl-teal); border-bottom: 2px solid var(--pl-teal); }
.su-mode-panel { display: none; }
.su-mode-panel.active { display: block; }

.su-resolved-banner {
    padding: 10px 12px; background: rgba(58,181,200,.08); border: 1px solid rgba(58,181,200,.3);
    border-radius: 6px; font-family: var(--mono); font-size: .74rem; color: var(--pl-teal);
    display: flex; align-items: center; gap: 8px; flex-wrap: wrap;
}
.su-banner-clear { margin-left: auto; background: none; border: 1px solid currentColor; border-radius: 4px; color: inherit; font-family: var(--mono); font-size: .68rem; cursor: pointer; padding: 2px 7px; }

/* Clipboard chips */
.vision-clipboard-row { display: flex; gap: 8px; align-items: center; margin-bottom: 6px; }
.vision-clipboard-chips { flex: 1; display: flex; gap: 5px; overflow-x: auto; scrollbar-width: none; min-width: 0; align-items: center; }
.vision-clipboard-chips::-webkit-scrollbar { display: none; }
.vision-chip { flex-shrink: 0; padding: 4px 10px; border-radius: 20px; border: 1px solid var(--pl-border); background: rgba(255,255,255,0.04); color: var(--pl-text-dim); font-family: var(--mono); font-size: 0.7rem; cursor: pointer; white-space: nowrap; }
.vision-chip:hover { border-color: var(--pl-teal); color: var(--pl-teal); }
.vision-chip.pinned { border-color: rgba(245,166,35,0.45); color: var(--pl-amber); }

/* Status Badges & Progress */
.cg-badge {
    display: inline-flex; align-items: center; gap: 4px; padding: 3px 8px; border-radius: 4px;
    font-family: var(--mono); font-size: 0.68rem; border: 1px solid var(--pl-border);
    color: var(--pl-text-dim); background: var(--pl-surface); text-transform: uppercase;
}
.cg-badge.running, .cg-badge.queued { color: var(--pl-teal); border-color: rgba(58,181,200,0.45); }
.cg-badge.completed { color: var(--pl-green); border-color: rgba(76,175,128,0.45); }
.cg-badge.failed, .cg-badge.error { color: var(--pl-red); border-color: rgba(240,80,96,0.45); }
.cg-badge.stopped { color: var(--pl-amber); border-color: rgba(245,166,35,0.45); }

.cg-progress-bar { width: 100%; height: 8px; background: var(--pl-surface); border-radius: 4px; overflow: hidden; border: 1px solid var(--pl-border); }
.cg-progress-fill { height: 100%; background: linear-gradient(90deg, var(--pl-teal), var(--pl-amber)); width: 0%; transition: width 0.3s ease; }

/* Item Cards (Mobile-Friendly Results) */
.cg-item-card {
    background: var(--pl-surface); border: 1px solid var(--pl-border); border-radius: 8px;
    padding: 12px; margin-bottom: 10px; display: flex; flex-direction: column; gap: 10px;
}
.cg-item-top { display: flex; align-items: center; justify-content: space-between; gap: 8px; flex-wrap: wrap; }
.cg-thumbs-flow { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
.cg-thumb-box { display: flex; flex-direction: column; align-items: center; gap: 3px; }
.cg-thumb-img { width: 68px; height: 92px; object-fit: cover; border-radius: 4px; border: 1px solid var(--pl-border); background: #000; display: block; }
.cg-thumb-empty { width: 68px; height: 92px; border-radius: 4px; border: 1px dashed var(--pl-border); display: flex; align-items: center; justify-content: center; font-size: 0.65rem; color: var(--pl-text-dim); text-align: center; padding: 4px; }
.cg-char-strip { display: flex; gap: 6px; flex-wrap: wrap; flex: 1; }
.cg-char-pill {
    display: flex; flex-direction: column; align-items: center; gap: 2px;
    background: var(--pl-card); border: 1px solid var(--pl-border); border-radius: 6px; padding: 4px; width: 66px;
}
.cg-char-pill img { width: 56px; height: 74px; object-fit: cover; border-radius: 3px; background: #fff; }
.cg-char-pill a { font-family: var(--mono); font-size: 0.6rem; color: var(--pl-teal); text-decoration: none; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 100%; }

/* Modals */
.su-modal-backdrop { position: fixed; inset: 0; background: rgba(0,0,0,.78); z-index: 300000; display: none; align-items: center; justify-content: center; backdrop-filter: blur(2px); padding: 10px; }
.su-modal-backdrop.active { display: flex; }
.su-modal-box { width: 100%; max-width: 780px; max-height: 92vh; background: var(--pl-surface); border: 1px solid var(--pl-border); border-radius: 8px; display: flex; flex-direction: column; overflow: hidden; box-shadow: 0 10px 40px rgba(0,0,0,.65); }
.su-modal-header { display: flex; justify-content: space-between; align-items: center; padding: 10px 14px; border-bottom: 1px solid var(--pl-border); flex-shrink: 0; }
.su-modal-title { font-size: .92rem; font-weight: bold; font-family: var(--mono); color: var(--pl-amber); text-transform: uppercase; }
.su-modal-close { background: transparent; border: none; color: var(--pl-text-dim); cursor: pointer; font-size: 1.25rem; }

/* Grid Calibrator Canvas */
.cal-stage { position: relative; overflow: auto; background: #0a0a0a; border: 1px solid var(--pl-border); border-radius: 6px; min-height: 280px; max-height: 55vh; display: flex; align-items: center; justify-content: center; padding: 16px; touch-action: none; }
.cal-img-wrap { position: relative; display: none; user-select: none; touch-action: none; }
.cal-img-wrap img { display: block; width: 100%; height: 100%; pointer-events: none; }
.cal-guide { position: absolute; background: var(--pl-teal); box-shadow: 0 0 2px #000; z-index: 20; }
.cal-guide::after { content: ''; position: absolute; }
.cal-guide-h { width: 100%; height: 2px; left: 0; cursor: row-resize; }
.cal-guide-h::after { top: -12px; height: 26px; width: 100%; left: 0; }
.cal-guide-v { height: 100%; width: 2px; top: 0; cursor: col-resize; }
.cal-guide-v::after { left: -12px; width: 26px; height: 100%; top: 0; }
.cal-lbl { position: absolute; background: rgba(58,181,200,0.9); color: #000; font-family: var(--mono); font-size: 10px; font-weight: bold; padding: 1px 4px; border-radius: 2px; pointer-events: none; z-index: 21; }

.cli-box {
    background: #06080d; color: #a78bfa; font-family: var(--mono); font-size: 0.72rem;
    padding: 10px 12px; height: 210px; overflow-y: auto; border-radius: 6px;
    border: 1px solid var(--pl-border); white-space: pre-wrap; line-height: 1.45;
}
</style>

<div class="pl-nav">
    <span class="pl-nav-title"><i class="bi bi-grid-3x3-gap-fill"></i> CharGrid Studio</span>
    <span id="pyapiHealthBadge" class="cg-badge">PyAPI: checking…</span>
    <a href="view_queue.php" class="pl-btn" title="Open Map Run Queue"><i class="bi bi-list-task"></i> Queue</a>
    <a href="griditor.php" class="pl-btn" title="Manual Griditor"><i class="bi bi-scissors"></i> Griditor</a>
    <a id="navNarseqLink" href="narseq.php" class="pl-btn" style="display:none;"><i class="bi bi-film"></i> Output Seq</a>
</div>

<div class="workspace">

    <!-- ── Persistent Async Session Bar ── -->
    <div class="scene-block" style="border-color: var(--pl-purple);">
        <div class="scene-header">
            <h3 class="scene-title" style="color: var(--pl-purple);"><i class="bi bi-hdd-network"></i> Async Sessions (Refresh-Safe)</h3>
            <span id="sessionStatusBadge" class="cg-badge">IDLE</span>
        </div>
        <div class="row-flex" style="margin-bottom:10px;">
            <select id="sessionSelect" class="su-select" style="flex:1; min-width:180px;">
                <option value="">— New Session —</option>
            </select>
            <button class="pl-btn" onclick="CharGridApp.loadSelectedSession()"><i class="bi bi-download"></i> Load</button>
            <button class="pl-btn" onclick="CharGridApp.newSession()"><i class="bi bi-plus-lg"></i> New</button>
            <button class="pl-btn danger" onclick="CharGridApp.deleteCurrentSession()" title="Delete Session"><i class="bi bi-trash"></i></button>
        </div>
        <div class="row-flex">
            <input type="text" id="sessionName" class="su-input" style="flex:1; min-width:180px;" placeholder="Session Name (e.g. Group Tests 01 -> 3x3 Refs)">
            <button class="pl-btn" onclick="CharGridApp.saveSession()"><i class="bi bi-floppy"></i> Save Config</button>
        </div>
    </div>

    <!-- ── Source Selection (No Fuzz) ── -->
    <div class="su-mode-tabs">
        <button class="su-mode-tab active" id="cg-tab-standard" onclick="CharGridApp.setSourceMode('standard')">
            <i class="bi bi-search"></i><span>Standard</span>
        </button>
        <button class="su-mode-tab" id="cg-tab-sequence" onclick="CharGridApp.setSourceMode('sequence')">
            <i class="bi bi-collection-play"></i><span>Narrative Sequence</span>
        </button>
        <button class="su-mode-tab" id="cg-tab-prompts" onclick="CharGridApp.setSourceMode('prompts')">
            <i class="bi bi-card-text"></i><span>New Prompt Batch</span>
        </button>
    </div>

    <!-- Standard Source Panel -->
    <div class="su-mode-panel active" id="cg-panel-standard">
        <div class="scene-block">
            <div class="scene-header"><h3 class="scene-title"><i class="bi bi-image"></i> Specific Group Sketches</h3></div>
            <div class="su-ac-wrap">
                <input type="text" id="sketchSearch" class="su-input" placeholder="Search sketch by ID or Name..." oninput="CharGridApp.searchSketches(this.value)">
                <div id="sketchAc" class="su-ac-dropdown"></div>
            </div>
            <div id="sketchChips" class="beat-entity-chips"></div>

            <div style="margin-top:12px; padding-top:12px; border-top:1px solid var(--pl-border);">
                <label class="su-label">Sketch ID Ranges</label>
                <div id="rangesList" class="beat-entity-chips" style="margin-bottom:8px;"></div>
                <div class="row-flex">
                    <input type="number" id="rangeStart" class="su-input" placeholder="Start Sketch ID" style="width:140px;">
                    <input type="number" id="rangeEnd" class="su-input" placeholder="End Sketch ID" style="width:140px;">
                    <button class="pl-btn" onclick="CharGridApp.addRange()">+ Sketch Range</button>
                </div>
            </div>

            <div style="margin-top:12px; padding-top:12px; border-top:1px solid var(--pl-border);">
                <label class="su-label">Frame ID Ranges (Optional — cuts or edits specific frames directly)</label>
                <div id="frameRangesList" class="beat-entity-chips" style="margin-bottom:8px;"></div>
                <div class="row-flex">
                    <input type="number" id="frameRangeStart" class="su-input" placeholder="Start Frame ID" style="width:140px;">
                    <input type="number" id="frameRangeEnd" class="su-input" placeholder="End Frame ID" style="width:140px;">
                    <button class="pl-btn" onclick="CharGridApp.addFrameRange()">+ Frame Range</button>
                </div>
            </div>

            <div style="margin-top:12px; padding-top:12px; border-top:1px solid var(--pl-border);">
                <label class="su-label">Map Runs (Sketches)</label>
                <div class="su-ac-wrap">
                    <input type="text" id="mapRunSearch" class="su-input" placeholder="Search map run by ID or note (tap for latest)..." oninput="CharGridApp.searchMapRuns(this.value)" onfocus="CharGridApp.searchMapRuns(this.value)">
                    <div id="mapRunAc" class="su-ac-dropdown"></div>
                </div>
                <div id="mapRunChips" class="beat-entity-chips"></div>
            </div>
        </div>
    </div>

    <!-- Narrative Sequence Source Panel -->
    <div class="su-mode-panel" id="cg-panel-sequence">
        <div class="scene-block">
            <div class="scene-header"><h3 class="scene-title"><i class="bi bi-collection-play"></i> Select Narrative Sequence</h3></div>
            <p style="font-size:.8rem; color:var(--pl-text-dim); margin:0 0 10px;">
                Load group sketches &amp; frames from any Narrative Sequence (e.g., <code>#1262 GROUP TESTS01</code>).
            </p>
            <div class="su-ac-wrap">
                <input type="text" id="seqSearch" class="su-input" placeholder="Search sequence ID or name (tap for latest)..." oninput="CharGridApp.searchSequences(this.value)" onfocus="CharGridApp.searchSequences(this.value)">
                <div id="seqAc" class="su-ac-dropdown"></div>
            </div>
            <div id="seqResolvedBanner" class="su-resolved-banner" style="display:none;"></div>
        </div>
    </div>

    <!-- New Prompt Batch Source Panel -->
    <div class="su-mode-panel" id="cg-panel-prompts">
        <div class="scene-block">
            <div class="scene-header">
                <h3 class="scene-title"><i class="bi bi-card-text"></i> Batch Create New Group Sketches</h3>
                <div class="row-flex">
                    <button type="button" class="pl-btn" style="padding:4px 9px; font-size:0.7rem;" onclick="appendAllGroupTemplates()" title="Append all lean templates to batch"><i class="bi bi-plus-square"></i> Add All 10</button>
                    <button type="button" class="pl-btn danger" style="padding:4px 9px; font-size:0.7rem;" onclick="clearBatchPrompts()"><i class="bi bi-eraser"></i> Clear</button>
                </div>
            </div>

            <div class="grid-3" style="margin-bottom:10px;">
                <div>
                    <label class="su-label">Sketch Name Prefix</label>
                    <input type="text" id="batchPrefix" class="su-input" value="CharGroup" placeholder="e.g. XL1_Group">
                </div>
                <div>
                    <label class="su-label">Optional Subject (blank = generic)</label>
                    <input type="text" id="tplSubjectOverride" class="su-input" placeholder="e.g. travelers, merchants, pilots">
                </div>
                <div>
                    <label class="su-label">Optional Style (blank = model decides)</label>
                    <input type="text" id="tplStyleOverride" class="su-input" placeholder="e.g. bold ink comic, cel-shaded">
                </div>
            </div>

            <div style="margin-bottom:12px;">
                <label class="su-label">Continuity Franchise Style {TAG}s (auto-appended &amp; expanded on run)</label>
                <select id="cgStyleTagPicker" class="su-select" onchange="if(this.value){ addCgStyleTag(this.value); this.value=''; }">
                    <option value="">+ Add Continuity Style {TAG}…</option>
                    <?php foreach ($styleTags as $st): ?>
                        <option value="<?= htmlspecialchars(strtoupper($st['tag_name'])) ?>">
                            {<?= htmlspecialchars(strtoupper($st['tag_name'])) ?>}<?= !empty($st['canonical_name']) ? ' — ' . htmlspecialchars($st['canonical_name']) : '' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <div id="cgSelectedStyleTags" class="style-chip-wrap"></div>
            </div>

            <label class="su-label">Lean Group Templates (tap to append to batch)</label>
            <div id="groupTemplateChips" style="display:flex; flex-wrap:wrap; gap:6px; margin-bottom:12px;"></div>

            <label class="su-label">Group Prompts (separate multiple prompts with blank lines, <code>---</code>, or paste a JSON array)</label>
            <textarea id="batchPromptsInput" class="su-textarea" rows="7" placeholder="Tap a template above or paste prompts here (separate multiple prompts with a blank line or ---)..."></textarea>
        </div>
    </div>

    <!-- ── STEP 1: Group Image Generation ── -->
    <div class="scene-block">
        <div class="scene-header">
            <h3 class="scene-title"><i class="bi bi-1-circle"></i> Step 1 — Group Image Generation</h3>
        </div>
        <div class="grid-2" style="margin-bottom:10px;">
            <div>
                <label class="su-label">Step 1 Behavior</label>
                <select id="step1Mode" class="su-select">
                    <option value="skip_if_exists" selected>Generate only if sketch has no frame yet</option>
                    <option value="always_generate">Always generate fresh group image</option>
                    <option value="skip_all">Skip Step 1 (use existing frames only)</option>
                </select>
            </div>
            <div>
                <label class="su-label">Image Model (GPT Image 2 / Scope Default)</label>
                <div class="row-flex" style="flex-wrap:nowrap;">
                    <select id="step1ModelSelect" class="su-select" style="flex:1;" onchange="document.getElementById('step1ModelCustom').value=this.value"></select>
                    <input type="text" id="step1ModelCustom" class="su-input" style="flex:1;" placeholder="or type model slug">
                </div>
            </div>
        </div>
        <div class="grid-3">
            <div><label class="su-label">Group Width (px)</label><input type="number" id="step1W" class="su-input" value="1536"></div>
            <div><label class="su-label">Group Height (px)</label><input type="number" id="step1H" class="su-input" value="1024"></div>
            <div style="display:flex; align-items:flex-end; padding-bottom:6px;">
                <label style="display:flex; align-items:center; gap:8px; font-size:0.82rem; cursor:pointer;" title="Checked = include global style/quality prompt additions (no_styles = 0)">
                    <input type="checkbox" id="step1NoStyles" checked> <code>no_styles = 0</code>
                </label>
            </div>
        </div>
    </div>

    <!-- ── STEP 2: Grid Reorganization (Enhancement Worker) ── -->
    <div class="scene-block">
        <div class="scene-header">
            <h3 class="scene-title"><i class="bi bi-2-circle"></i> Step 2 — 3×3 Grid Reorganization (Enhancement Worker)</h3>
            <label style="display:flex; align-items:center; gap:6px; font-size:0.8rem; cursor:pointer;">
                <input type="checkbox" id="step2Enabled" checked> Enable Step 2
            </label>
        </div>

        <div class="vision-clipboard-row">
            <span class="su-label" style="margin:0; white-space:nowrap;">Grid Edit Prompt</span>
            <div id="gridClipboardChips" class="vision-clipboard-chips"></div>
            <button type="button" class="pl-btn" style="padding:4px 8px; font-size:0.7rem;" onclick="CharGridApp.openClipboardManager()"><i class="bi bi-clipboard"></i> Manage</button>
        </div>
        <textarea id="step2Prompt" class="su-textarea" rows="5" style="margin-bottom:10px;"><?= htmlspecialchars($defaultGridPrompt, ENT_QUOTES, 'UTF-8') ?></textarea>

        <div class="grid-3" style="margin-bottom:10px;">
            <div>
                <label class="su-label">Grid Edit Model (GPT Image 2)</label>
                <select id="step2ModelSelect" class="su-select" onchange="document.getElementById('step2ModelCustom').value=this.value"></select>
            </div>
            <div>
                <label class="su-label">Model Override Slug</label>
                <input type="text" id="step2ModelCustom" class="su-input" placeholder="e.g. gptimage">
            </div>
            <div class="grid-2">
                <div><label class="su-label">Grid W</label><input type="number" id="step2W" class="su-input" value="1024"></div>
                <div><label class="su-label">Grid H</label><input type="number" id="step2H" class="su-input" value="1536"></div>
            </div>
        </div>

        <div class="grid-2">
            <div>
                <label class="su-label">Shell Worker Dispatch Mode</label>
                <select id="workerMode" class="su-select" onchange="document.getElementById('schedTaskWrap').style.display = this.value==='scheduler_task' ? 'block' : 'none'">
                    <option value="direct_worker" selected>Direct Background genworker_queue.sh (Fastest, per MapRun)</option>
                    <option value="scheduler_task">Trigger Scheduled Task (run_now = 1) &amp; Poll</option>
                    <option value="queue_only">Enqueue to map_run_queue Only &amp; Poll</option>
                </select>
            </div>
            <div id="schedTaskWrap" style="display:none;">
                <label class="su-label">Target Scheduled Task</label>
                <select id="scheduledTaskId" class="su-select"></select>
            </div>
        </div>
    </div>

    <!-- ── STEP 3: Griditor Auto-Cut -> New Clean Sketches ── -->
    <div class="scene-block">
        <div class="scene-header">
            <h3 class="scene-title"><i class="bi bi-3-circle"></i> Step 3 — Griditor Auto-Cut → New Character Sketches</h3>
            <div class="row-flex">
                <button type="button" class="pl-btn" onclick="openCalibrator()"><i class="bi bi-sliders"></i> Visual Calibrator</button>
                <label style="display:flex; align-items:center; gap:6px; font-size:0.8rem; cursor:pointer;">
                    <input type="checkbox" id="step3Enabled" checked> Enable Step 3
                </label>
            </div>
        </div>

        <div class="grid-3" style="margin-bottom:10px;">
            <div>
                <label class="su-label">Cut Coordinates Mode</label>
                <select id="cutMode" class="su-select" onchange="onCutModeChange()">
                    <option value="equal" selected>Equal Grid (Cols × Rows)</option>
                    <option value="pixels">Fixed Pixel Guides (X / Y)</option>
                    <option value="percent">Percentage Guides (%)</option>
                </select>
            </div>
            <div id="cutEqualColsWrap"><label class="su-label">Columns</label><input type="number" id="cutCols" class="su-input" value="3" min="1" max="10"></div>
            <div id="cutEqualRowsWrap"><label class="su-label">Rows</label><input type="number" id="cutRows" class="su-input" value="3" min="1" max="10"></div>
            <div id="cutGuidesVWrap" style="display:none;"><label class="su-label">V Guides (X coords, comma-sep)</label><input type="text" id="cutVGuides" class="su-input" value="341, 682"></div>
            <div id="cutGuidesHWrap" style="display:none;"><label class="su-label">H Guides (Y coords, comma-sep)</label><input type="text" id="cutHGuides" class="su-input" value="512, 1024"></div>
        </div>

        <div class="grid-3" style="margin-bottom:10px;">
            <div><label class="su-label">Cell Trim Inset (px)</label><input type="number" id="cutTrimPx" class="su-input" value="0" min="0" max="64"></div>
            <div><label class="su-label">Blank White Threshold (%)</label><input type="number" id="cutWhiteThresh" class="su-input" value="99.0" min="50" max="100" step="0.5"></div>
            <div><label class="su-label">New Sketch Name Prefix (opt)</label><input type="text" id="cutNamePrefix" class="su-input" placeholder="blank = source_name_c01"></div>
        </div>

        <div class="grid-2">
            <label style="display:flex; align-items:center; gap:8px; font-size:0.82rem; cursor:pointer;">
                <input type="checkbox" id="cutSkipBlank" checked> Skip empty pure-white cells (#FFFFFF)
            </label>
            <label style="display:flex; align-items:center; gap:8px; font-size:0.82rem; cursor:pointer;">
                <input type="checkbox" id="cutCreateNarseq" checked> Collect extracted characters into a Narrative Sequence
            </label>
        </div>
        <div style="margin-top:8px;">
            <input type="text" id="cutNarseqName" class="su-input" placeholder="Output Narrative Sequence Name (blank = auto from session name)">
        </div>
    </div>

    <!-- ── STEP 4: Optional CV Character Description ── -->
    <div class="scene-block">
        <div class="scene-header">
            <h3 class="scene-title"><i class="bi bi-4-circle"></i> Step 4 — Optional CV Describe New Character Sketches</h3>
            <label style="display:flex; align-items:center; gap:6px; font-size:0.8rem; cursor:pointer;">
                <input type="checkbox" id="step4Enabled"> Enable CV Auto-Describe
            </label>
        </div>
        <div style="margin-bottom:10px;">
            <label class="su-label">CV Vision Model</label>
            <select id="cvModelSelect" class="su-select"></select>
        </div>
        <div class="vision-clipboard-row">
            <span class="su-label" style="margin:0; white-space:nowrap;">CV Prompt</span>
            <div id="cvClipboardChips" class="vision-clipboard-chips"></div>
            <button type="button" class="pl-btn" style="padding:4px 8px; font-size:0.7rem;" onclick="CharGridApp.openCvClipboardManager()"><i class="bi bi-clipboard"></i> Manage</button>
        </div>
        <textarea id="cvPrompt" class="su-textarea" rows="3">Describe this single character reference image in concise comma-separated Stable Diffusion prompt tags covering face, hair, outfit, accessories, pose, and art style.</textarea>
    </div>

    <!-- ── Execution & Live Async Progress ── -->
    <div class="scene-block" style="border-color: var(--pl-amber);">
        <div class="scene-header">
            <h3 class="scene-title" style="color: var(--pl-amber);"><i class="bi bi-cpu"></i> Background Execution &amp; Live Progress</h3>
            <span id="progressMetaLabel" style="font-family:var(--mono); font-size:0.74rem; color:var(--pl-text-dim);">Ready</span>
        </div>

        <div class="row-flex" style="margin-bottom:12px;">
            <button class="pl-btn primary" id="btnStart" onclick="CharGridApp.startPipeline('full')"><i class="bi bi-play-fill"></i> Start New Run</button>
            <button class="pl-btn amber" id="btnResume" onclick="CharGridApp.startPipeline('resume')" disabled><i class="bi bi-play-circle"></i> Resume</button>
            <button class="pl-btn" id="btnCutOnly" onclick="CharGridApp.startPipeline('cut_only')" disabled title="Re-run Step 3 Cut on existing frames"><i class="bi bi-scissors"></i> Re-Cut All</button>
            <button class="pl-btn danger" id="btnStop" onclick="CharGridApp.stopPipeline()" disabled><i class="bi bi-stop-fill"></i> Stop</button>
            <button class="pl-btn" id="btnRetryFailed" onclick="CharGridApp.retryFailed()" style="display:none;"><i class="bi bi-arrow-clockwise"></i> Retry Failed</button>
            <button class="pl-btn" onclick="CharGridApp.pollStatus()"><i class="bi bi-arrow-repeat"></i> Refresh</button>
        </div>

        <div class="cg-progress-bar" style="margin-bottom:12px;">
            <div class="cg-progress-fill" id="progressFill"></div>
        </div>

        <div id="itemsContainer" style="margin-bottom:14px;"></div>

        <label class="su-label">Persistent Server Log</label>
        <div id="cliMonitor" class="cli-box">Waiting to start…</div>
    </div>

</div>

<!-- Entity Details / Clipboard Modal -->
<div class="su-modal-backdrop" id="entityModalBg" onmousedown="if(event.target===this) CharGridApp.closeEntityModal()">
    <div class="su-modal-box" style="height:84vh;">
        <div class="su-modal-header">
            <span class="su-modal-title" id="entityModalTitle">Details</span>
            <button class="su-modal-close" onclick="CharGridApp.closeEntityModal()">✕</button>
        </div>
        <iframe id="entityIframe" src="about:blank" style="flex:1; border:none; width:100%; background:var(--pl-card);"></iframe>
    </div>
</div>

<!-- Visual Griditor Guide Calibrator Modal -->
<div class="su-modal-backdrop" id="calModalBg" onmousedown="if(event.target===this) closeCalibrator()">
    <div class="su-modal-box">
        <div class="su-modal-header">
            <span class="su-modal-title" style="color:var(--pl-teal);"><i class="bi bi-grid-3x3"></i> Griditor Coordinate Calibrator</span>
            <button class="su-modal-close" onclick="closeCalibrator()">✕</button>
        </div>
        <div style="padding:12px; overflow-y:auto; display:flex; flex-direction:column; gap:10px;">
            <div class="row-flex">
                <input type="text" id="calFrameSearch" class="su-input" style="flex:1; min-width:150px;" placeholder="Frame ID, Sketch ID, or name…">
                <button class="pl-btn" onclick="loadCalibratorFrames()"><i class="bi bi-search"></i> Find Frame</button>
                <button class="pl-btn" onclick="calPreset3x3()">Reset 3×3 Equal</button>
            </div>
            <div id="calFrameThumbs" style="display:flex; gap:6px; overflow-x:auto; padding-bottom:4px;"></div>
            <div class="cal-stage" id="calStage">
                <div class="cal-img-wrap" id="calImgWrap">
                    <img id="calImg" src="" alt="">
                </div>
                <div id="calHint" style="color:var(--pl-text-dim); font-family:var(--mono); font-size:0.78rem; text-align:center;">
                    Select a frame thumbnail above to inspect/drag cut coordinates.<br>
                    Double-tap image to add crosshairs; drag lines out of bounds to delete.
                </div>
            </div>
            <div class="row-flex" style="justify-content:space-between;">
                <span id="calCoordsReadout" style="font-family:var(--mono); font-size:0.74rem; color:var(--pl-teal);">V: — | H: —</span>
                <button class="pl-btn primary" onclick="applyCalibratorCoords()"><i class="bi bi-check-lg"></i> Apply Pixel Coordinates to Step 3</button>
            </div>
        </div>
    </div>
</div>

<div id="toast-container"></div>
<script src="/js/toast.js"></script>
<script>
const INITIAL_SESSION_ID = <?= $initialSessionId ?>;
const CB_AREA = 'chargrid_prompts';
const CV_CB_AREA = 'cvbatch_prompts';
const LS_SESSION_KEY = 'chargrid_active_session_id';
const LS_FORM_KEY = 'chargrid_form_prefs_v1';

let selectedStyleTags = [];

function addCgStyleTag(tag) {
    const clean = String(tag || '').toUpperCase().replace(/[^A-Z0-9_]/g, '');
    if (!clean) return;
    if (!selectedStyleTags.includes(clean)) {
        selectedStyleTags.push(clean);
        renderCgStyleTags();
        if (typeof saveFormPrefs === 'function') saveFormPrefs();
        toast(`+ {${clean}}`, 'success', 1200);
    }
}

function removeCgStyleTag(tag) {
    selectedStyleTags = selectedStyleTags.filter(t => t !== tag);
    renderCgStyleTags();
    if (typeof saveFormPrefs === 'function') saveFormPrefs();
}

function renderCgStyleTags() {
    const wrap = document.getElementById('cgSelectedStyleTags');
    if (!wrap) return;
    if (!selectedStyleTags.length) {
        wrap.innerHTML = '<span style="font-family:var(--mono); font-size:0.7rem; color:var(--pl-text-dim);">No Continuity Style {TAG}s selected (optional — any {TAG} in prompt text also expands)</span>';
        return;
    }
    wrap.innerHTML = selectedStyleTags.map(t => `
        <span class="s3-style-chip">
            <span>{${escHtml(t)}}</span>
            <span class="rm" onclick="removeCgStyleTag('${escAttr(t)}')">×</span>
        </span>
    `).join('');
}

const GROUP_PROMPT_TEMPLATES = [
    {
        label: '9 Distinct Lineup',
        text: 'A group of nine completely different {SUBJECT} standing clearly visible side by side. Every individual has a unique silhouette, body build, age, facial structure, hairstyle, outfit, and attitude. Nobody looks alike or repeats features.{STYLE}'
    },
    {
        label: 'Anti-Trope Ensemble',
        text: 'An ensemble of nine original {SUBJECT} where none look like standard tropes and nobody resembles anyone else in the group. Maximally varied proportions, sharp contrasting silhouettes, distinct clothing geometry, and expressive postures.{STYLE}'
    },
    {
        label: 'Working & Everyday Mix',
        text: 'A gathering of nine contrasting {SUBJECT} from completely different walks of life, mixing heights, builds, ages, workwear, accessories, and temperaments. Clear three-quarter to full-body visibility with no identical faces.{STYLE}'
    },
    {
        label: 'Bright Daylight',
        text: 'Nine unmistakable, wildly different {SUBJECT} posed together outdoors in bright open daylight. Strong contrast in height, posture, silhouette, garments, and expression so every character stands out cleanly.{STYLE}'
    },
    {
        label: 'Night Artificial-Light',
        text: 'Nine completely distinct {SUBJECT} gathered at night under contrasting artificial lights. Varied body proportions, distinctive silhouettes, mismatched outfits, and individual stances, each clearly readable.{STYLE}'
    },
    {
        label: 'Tight Interior',
        text: 'Nine very different {SUBJECT} sharing a tight interior space. Extreme variety in facial geometry, age, headwear, outerwear, and body language, with every character clearly distinguishable.{STYLE}'
    },
    {
        label: 'Eccentric Outsiders',
        text: 'A striking assembly of nine eccentric {SUBJECT}, each radiating a completely different personal aesthetic, wardrobe, posture, and silhouette. Zero repeated faces, hairstyles, or proportions.{STYLE}'
    },
    {
        label: 'Dynamic Action Group',
        text: 'Nine completely distinct {SUBJECT} caught in varied mid-motion stances and interactions, each clearly separated in silhouette, build, costume, and attitude.{STYLE}'
    },
    {
        label: 'Close-Up Busts',
        text: 'A tightly framed group portrait of nine completely different {SUBJECT} from the chest up, emphasizing contrasting facial structures, noses, eyes, hairstyles, collars, and micro-expressions.{STYLE}'
    },
    {
        label: 'Creature / Non-Human Mix',
        text: 'A group of nine completely distinct original beings and creatures with zero clones or generic dragon tropes. Wildly differing anatomy, limb counts, silhouettes, textures, and attitudes.{STYLE}'
    }
];

function formatGroupTemplate(tplText) {
    const subj = (document.getElementById('tplSubjectOverride')?.value || '').trim() || 'characters';
    const styleTxt = (document.getElementById('tplStyleOverride')?.value || '').trim();
    const styleTokens = selectedStyleTags.map(t => `{${t}}`).join(' ');
    const combinedStyle = [styleTxt, styleTokens].filter(Boolean).join(' ').trim();
    return tplText
        .replace(/\{SUBJECT\}/g, subj)
        .replace(/\{STYLE\}/g, combinedStyle ? ('\n' + combinedStyle) : '');
}

function renderGroupTemplates() {
    const cont = document.getElementById('groupTemplateChips');
    if (!cont) return;
    cont.innerHTML = GROUP_PROMPT_TEMPLATES.map((t, idx) =>
        `<button type="button" class="vision-chip pinned" style="font-size:0.72rem; padding:5px 10px;" onclick="appendGroupTemplate(${idx})" title="${escAttr(t.text)}">＋ ${escHtml(t.label)}</button>`
    ).join('');
}

function appendGroupTemplate(idx) {
    const tpl = GROUP_PROMPT_TEMPLATES[idx];
    if (!tpl) return;
    const ta = document.getElementById('batchPromptsInput');
    const prompt = formatGroupTemplate(tpl.text);
    const cur = ta.value.trim();
    ta.value = cur ? (cur + '\n\n' + prompt) : prompt;
    toast(`Added "${tpl.label}" to batch`, 'info');
}

function appendAllGroupTemplates() {
    const ta = document.getElementById('batchPromptsInput');
    const all = GROUP_PROMPT_TEMPLATES.map(t => formatGroupTemplate(t.text)).join('\n\n');
    const cur = ta.value.trim();
    ta.value = cur ? (cur + '\n\n' + all) : all;
    toast(`Added all ${GROUP_PROMPT_TEMPLATES.length} lean templates`, 'success');
}

function clearBatchPrompts() {
    document.getElementById('batchPromptsInput').value = '';
}

renderCgStyleTags();
renderGroupTemplates();

function onCutModeChange() {
    const m = document.getElementById('cutMode').value;
    const isEq = (m === 'equal');
    document.getElementById('cutEqualColsWrap').style.display = isEq ? 'block' : 'none';
    document.getElementById('cutEqualRowsWrap').style.display = isEq ? 'block' : 'none';
    document.getElementById('cutGuidesVWrap').style.display = isEq ? 'none' : 'block';
    document.getElementById('cutGuidesHWrap').style.display = isEq ? 'none' : 'block';
}

const CharGridApp = (() => {
    let sourceMode = 'standard';
    let selectedSketches = [];
    let sketchRanges = [];
    let frameRanges = [];
    let selectedMapRuns = [];
    let selectedSequence = null;

    let currentSessionId = null;
    let pollTimer = null;
    let acTimer = null;

    function setSourceMode(mode) {
        sourceMode = mode;
        ['standard', 'sequence', 'prompts'].forEach(m => {
            document.getElementById('cg-tab-' + m).classList.toggle('active', m === mode);
            document.getElementById('cg-panel-' + m).classList.toggle('active', m === mode);
        });
    }

    // ── Autocompletes ──
    function searchSketches(q) {
        clearTimeout(acTimer);
        const ac = document.getElementById('sketchAc');
        if (!q.trim()) { ac.style.display = 'none'; return; }
        acTimer = setTimeout(async () => {
            const res = await postApi({ action: 'search_sketches', q });
            if (!res.ok || !res.results.length) { ac.style.display = 'none'; return; }
            ac.innerHTML = res.results.map(r => `
                <div class="su-ac-item" onclick="CharGridApp.addSketch(${r.id}, '${escAttr(r.name)}')">
                    <span style="color:var(--pl-text-dim);font-family:var(--mono);font-size:.72rem;">#${r.id}</span> ${escHtml(r.name)}
                </div>`).join('');
            ac.style.display = 'block';
        }, 250);
    }

    function addSketch(id, name) {
        if (!selectedSketches.some(s => s.id === id)) {
            selectedSketches.push({ id, name });
            renderChips();
        }
        document.getElementById('sketchSearch').value = '';
        document.getElementById('sketchAc').style.display = 'none';
    }
    function removeSketch(id) {
        selectedSketches = selectedSketches.filter(s => s.id !== id);
        renderChips();
    }

    function addRange() {
        const s = parseInt(document.getElementById('rangeStart').value, 10);
        const e = parseInt(document.getElementById('rangeEnd').value, 10);
        if (!s || !e || s > e) return toast('Invalid sketch range', 'error');
        sketchRanges.push({ start: s, end: e });
        document.getElementById('rangeStart').value = '';
        document.getElementById('rangeEnd').value = '';
        renderChips();
    }
    function removeRange(idx) { sketchRanges.splice(idx, 1); renderChips(); }

    function addFrameRange() {
        const s = parseInt(document.getElementById('frameRangeStart').value, 10);
        const e = parseInt(document.getElementById('frameRangeEnd').value, 10);
        if (!s || !e || s > e) return toast('Invalid frame range', 'error');
        frameRanges.push({ start: s, end: e });
        document.getElementById('frameRangeStart').value = '';
        document.getElementById('frameRangeEnd').value = '';
        renderChips();
    }
    function removeFrameRange(idx) { frameRanges.splice(idx, 1); renderChips(); }

    function searchMapRuns(q) {
        clearTimeout(acTimer);
        const ac = document.getElementById('mapRunAc');
        acTimer = setTimeout(async () => {
            const res = await postApi({ action: 'search_map_runs', q });
            if (!res.ok || !res.results.length) { ac.style.display = 'none'; return; }
            ac.innerHTML = res.results.map(r => {
                const lbl = r.note || r.created_at || ('Run #' + r.id);
                return `<div class="su-ac-item" onclick="CharGridApp.addMapRun(${r.id}, '${escAttr(lbl)}')">
                    <span style="color:var(--pl-text-dim);font-family:var(--mono);font-size:.72rem;">#${r.id}</span> ${escHtml(lbl)}
                </div>`;
            }).join('');
            ac.style.display = 'block';
        }, 220);
    }
    function addMapRun(id, note) {
        if (!selectedMapRuns.some(m => m.id === id)) {
            selectedMapRuns.push({ id, note });
            renderChips();
        }
        document.getElementById('mapRunSearch').value = '';
        document.getElementById('mapRunAc').style.display = 'none';
    }
    function removeMapRun(id) { selectedMapRuns = selectedMapRuns.filter(m => m.id !== id); renderChips(); }

    function searchSequences(q) {
        clearTimeout(acTimer);
        const ac = document.getElementById('seqAc');
        acTimer = setTimeout(async () => {
            const res = await postApi({ action: 'search_narrative_sequences', q });
            if (!res.ok || !res.results.length) { ac.style.display = 'none'; return; }
            ac.innerHTML = res.results.map(r => `
                <div class="su-ac-item" onclick="CharGridApp.selectSequence(${r.id}, '${escAttr(r.name)}')">
                    <span style="color:var(--pl-text-dim);font-family:var(--mono);font-size:.72rem;">#${r.id}</span> ${escHtml(r.name)}
                </div>`).join('');
            ac.style.display = 'block';
        }, 220);
    }

    async function selectSequence(id, name) {
        selectedSequence = { id, name };
        document.getElementById('seqSearch').value = name;
        document.getElementById('seqAc').style.display = 'none';
        const banner = document.getElementById('seqResolvedBanner');
        banner.style.display = 'flex';
        banner.innerHTML = 'Resolving sequence…';
        const res = await postApi({ action: 'resolve_sequence_sketches', sequence_id: id });
        if (res.ok) {
            banner.innerHTML = `<i class="bi bi-check2-circle"></i> <strong>${res.sketches.length}</strong> sketch(es) (${res.frame_count} pinned frames) in <em>#${id} ${escHtml(name)}</em> <button class="su-banner-clear" onclick="CharGridApp.clearSequence()">Clear</button>`;
        } else {
            banner.style.display = 'none';
            toast(res.error || 'Failed to resolve sequence', 'error');
        }
    }

    function clearSequence() {
        selectedSequence = null;
        document.getElementById('seqSearch').value = '';
        document.getElementById('seqResolvedBanner').style.display = 'none';
    }

    function renderChips() {
        document.getElementById('sketchChips').innerHTML = selectedSketches.map(s => `
            <span class="beat-entity-chip chip-sket">
                <span style="cursor:pointer;" onclick="CharGridApp.openEntityModal('sketches', ${s.id}, '${escAttr(s.name)}')">#${s.id} ${escHtml(s.name)}</span>
                <button class="chip-remove" onclick="CharGridApp.removeSketch(${s.id})">×</button>
            </span>`).join('');
        document.getElementById('rangesList').innerHTML = sketchRanges.map((r, i) => `
            <span class="beat-entity-chip chip-range">Range ${r.start}-${r.end} <button class="chip-remove" onclick="CharGridApp.removeRange(${i})">×</button></span>`).join('');
        document.getElementById('frameRangesList').innerHTML = frameRanges.map((r, i) => `
            <span class="beat-entity-chip chip-range" style="border-color:var(--pl-purple);color:var(--pl-purple);">Frames ${r.start}-${r.end} <button class="chip-remove" onclick="CharGridApp.removeFrameRange(${i})">×</button></span>`).join('');
        document.getElementById('mapRunChips').innerHTML = selectedMapRuns.map(m => `
            <span class="beat-entity-chip chip-maprun">Run #${m.id} ${escHtml(m.note)} <button class="chip-remove" onclick="CharGridApp.removeMapRun(${m.id})">×</button></span>`).join('');
    }

    // ── Config Serialize / Restore ──
    function buildConfig() {
        const s1Model = document.getElementById('step1ModelCustom').value.trim() || document.getElementById('step1ModelSelect').value;
        const s2Model = document.getElementById('step2ModelCustom').value.trim() || document.getElementById('step2ModelSelect').value;
        return {
            source_mode: sourceMode,
            sketch_ids: selectedSketches.map(s => s.id),
            selected_sketches: selectedSketches,
            sketch_ranges: sketchRanges,
            frame_ranges: frameRanges,
            map_run_ids: selectedMapRuns.map(m => m.id),
            selected_map_runs: selectedMapRuns,
            selected_sequence: selectedSequence,
            batch_prefix: document.getElementById('batchPrefix').value.trim(),
            batch_prompts: document.getElementById('batchPromptsInput').value,
            style_tags: selectedStyleTags.slice(),
            worker_mode: document.getElementById('workerMode').value,
            scheduled_task_id: parseInt(document.getElementById('scheduledTaskId').value || '63', 10),
            step1: {
                mode: document.getElementById('step1Mode').value,
                model: s1Model,
                width: parseInt(document.getElementById('step1W').value || '1024', 10),
                height: parseInt(document.getElementById('step1H').value || '1024', 10),
                no_styles: document.getElementById('step1NoStyles').checked ? 0 : 1,
            },
            step2: {
                enabled: document.getElementById('step2Enabled').checked,
                prompt: document.getElementById('step2Prompt').value,
                model: s2Model,
                width: parseInt(document.getElementById('step2W').value || '1024', 10),
                height: parseInt(document.getElementById('step2H').value || '1536', 10),
            },
            step3: {
                enabled: document.getElementById('step3Enabled').checked,
                cut_mode: document.getElementById('cutMode').value,
                cols: parseInt(document.getElementById('cutCols').value || '3', 10),
                rows: parseInt(document.getElementById('cutRows').value || '3', 10),
                v_guides: document.getElementById('cutVGuides').value,
                h_guides: document.getElementById('cutHGuides').value,
                trim_px: parseInt(document.getElementById('cutTrimPx').value || '0', 10),
                skip_blank_cells: document.getElementById('cutSkipBlank').checked,
                white_threshold: parseFloat(document.getElementById('cutWhiteThresh').value || '99.0'),
                name_prefix: document.getElementById('cutNamePrefix').value.trim(),
                create_narseq: document.getElementById('cutCreateNarseq').checked,
                narseq_name: document.getElementById('cutNarseqName').value.trim(),
            },
            step4: {
                enabled: document.getElementById('step4Enabled').checked,
                model: document.getElementById('cvModelSelect').value,
                prompt: document.getElementById('cvPrompt').value.trim(),
            },
        };
    }

    function applyConfigToUi(c) {
        if (!c || typeof c !== 'object') return;
        setSourceMode(c.source_mode || 'standard');
        selectedSketches = c.selected_sketches || [];
        sketchRanges = c.sketch_ranges || [];
        frameRanges = c.frame_ranges || [];
        selectedMapRuns = c.selected_map_runs || [];
        renderChips();

        if (c.selected_sequence && c.selected_sequence.id) {
            selectSequence(c.selected_sequence.id, c.selected_sequence.name || ('Seq #' + c.selected_sequence.id));
        } else {
            clearSequence();
        }
        if (c.batch_prefix !== undefined) document.getElementById('batchPrefix').value = c.batch_prefix;
        if (c.batch_prompts !== undefined) document.getElementById('batchPromptsInput').value = c.batch_prompts;
        if (Array.isArray(c.style_tags)) { selectedStyleTags = c.style_tags.map(t => String(t).toUpperCase()).filter(Boolean); renderCgStyleTags(); }
        if (c.worker_mode) {
            document.getElementById('workerMode').value = c.worker_mode;
            document.getElementById('schedTaskWrap').style.display = c.worker_mode === 'scheduler_task' ? 'block' : 'none';
        }
        if (c.scheduled_task_id) document.getElementById('scheduledTaskId').value = String(c.scheduled_task_id);

        const s1 = c.step1 || {};
        if (s1.mode) document.getElementById('step1Mode').value = s1.mode;
        if (s1.model !== undefined) {
            document.getElementById('step1ModelCustom').value = s1.model;
            document.getElementById('step1ModelSelect').value = s1.model;
        }
        if (s1.width) document.getElementById('step1W').value = s1.width;
        if (s1.height) document.getElementById('step1H').value = s1.height;
        if (s1.no_styles !== undefined) document.getElementById('step1NoStyles').checked = !Number(s1.no_styles);

        const s2 = c.step2 || {};
        if (s2.enabled !== undefined) document.getElementById('step2Enabled').checked = !!s2.enabled;
        if (s2.prompt !== undefined) document.getElementById('step2Prompt').value = s2.prompt;
        if (s2.model !== undefined) {
            document.getElementById('step2ModelCustom').value = s2.model;
            document.getElementById('step2ModelSelect').value = s2.model;
        }
        if (s2.width) document.getElementById('step2W').value = s2.width;
        if (s2.height) document.getElementById('step2H').value = s2.height;

        const s3 = c.step3 || {};
        if (s3.enabled !== undefined) document.getElementById('step3Enabled').checked = !!s3.enabled;
        if (s3.cut_mode) { document.getElementById('cutMode').value = s3.cut_mode; onCutModeChange(); }
        if (s3.cols) document.getElementById('cutCols').value = s3.cols;
        if (s3.rows) document.getElementById('cutRows').value = s3.rows;
        if (s3.v_guides !== undefined) document.getElementById('cutVGuides').value = s3.v_guides;
        if (s3.h_guides !== undefined) document.getElementById('cutHGuides').value = s3.h_guides;
        if (s3.trim_px !== undefined) document.getElementById('cutTrimPx').value = s3.trim_px;
        if (s3.skip_blank_cells !== undefined) document.getElementById('cutSkipBlank').checked = !!s3.skip_blank_cells;
        if (s3.white_threshold) document.getElementById('cutWhiteThresh').value = s3.white_threshold;
        if (s3.name_prefix !== undefined) document.getElementById('cutNamePrefix').value = s3.name_prefix;
        if (s3.create_narseq !== undefined) document.getElementById('cutCreateNarseq').checked = !!s3.create_narseq;
        if (s3.narseq_name !== undefined) document.getElementById('cutNarseqName').value = s3.narseq_name;

        const s4 = c.step4 || {};
        if (s4.enabled !== undefined) document.getElementById('step4Enabled').checked = !!s4.enabled;
        if (s4.model) document.getElementById('cvModelSelect').value = s4.model;
        if (s4.prompt !== undefined) document.getElementById('cvPrompt').value = s4.prompt;
    }

    // ── Session Lifecycle ──
    async function refreshSessionsDropdown() {
        const res = await getApi('chargrid_api.php?action=list_sessions');
        if (!res.ok) return;
        const sel = document.getElementById('sessionSelect');
        sel.innerHTML = '<option value="">— New Session —</option>' +
            (res.sessions || []).map(s => `<option value="${s.id}">#${s.id} — ${escHtml(s.name)} [${s.status}]</option>`).join('');
        if (currentSessionId) sel.value = String(currentSessionId);
    }

    async function saveSession() {
        const res = await postApi({
            action: 'save_session',
            id: currentSessionId || 0,
            name: document.getElementById('sessionName').value.trim(),
            config: buildConfig(),
        });
        if (!res.ok) return toast(res.error || 'Save failed', 'error');
        setActiveSessionId(res.id);
        document.getElementById('sessionName').value = res.name;
        await refreshSessionsDropdown();
        toast('Session saved', 'success');
    }

    async function loadSelectedSession() {
        const id = parseInt(document.getElementById('sessionSelect').value || '0', 10);
        if (!id) return newSession();
        await loadSessionById(id, true);
    }

    async function loadSessionById(id, applyUi = true) {
        const res = await getApi(`chargrid_api.php?action=load_session&id=${id}`);
        if (!res.ok) return toast(res.error || 'Could not load session', 'error');
        setActiveSessionId(res.session.id);
        document.getElementById('sessionName').value = res.session.name || '';
        if (applyUi) applyConfigToUi(res.session.config);
        renderSessionState(res.session, res.items || []);
        await refreshSessionsDropdown();
    }

    function newSession() {
        stopPolling();
        currentSessionId = null;
        try { localStorage.removeItem(LS_SESSION_KEY); } catch (e) {}
        history.replaceState(null, '', 'chargrid.php');
        document.getElementById('sessionSelect').value = '';
        document.getElementById('sessionName').value = '';
        document.getElementById('cutNarseqName').value = '';
        document.getElementById('itemsContainer').innerHTML = '';
        document.getElementById('cliMonitor').textContent = 'Ready for new session…';
        document.getElementById('progressFill').style.width = '0%';
        document.getElementById('progressMetaLabel').textContent = 'Ready';
        const badge = document.getElementById('sessionStatusBadge');
        badge.className = 'cg-badge';
        badge.textContent = 'IDLE';
        const narseqLink = document.getElementById('navNarseqLink');
        narseqLink.style.display = 'none';
        narseqLink.href = 'narseq.php';
        narseqLink.innerHTML = '<i class="bi bi-film"></i> Output Seq';
        updateButtons('idle', false);
    }

    async function deleteCurrentSession() {
        if (!currentSessionId || !confirm(`Delete session #${currentSessionId}? Extracted sketches and frames remain untouched.`)) return;
        const res = await postApi({ action: 'delete_session', id: currentSessionId });
        if (res.ok) {
            toast('Session deleted', 'info');
            newSession();
            refreshSessionsDropdown();
        } else {
            toast(res.error || 'Delete failed', 'error');
        }
    }

    function setActiveSessionId(id) {
        currentSessionId = id;
        try { localStorage.setItem(LS_SESSION_KEY, String(id)); } catch (e) {}
        history.replaceState(null, '', `chargrid.php?session_id=${id}`);
    }

    // ── Async Pipeline Control ──
    async function startPipeline(mode) {
        const cfg = buildConfig();
        const res = await postApi({
            action: 'start_pipeline',
            session_id: currentSessionId || 0,
            name: document.getElementById('sessionName').value.trim(),
            config: cfg,
            mode: mode,
        });
        if (!res.ok) return toast(res.error || 'Failed to start pipeline', 'error');

        setActiveSessionId(res.session.id);
        document.getElementById('sessionName').value = res.session.name || '';
        renderSessionState(res.session, res.items || []);
        await refreshSessionsDropdown();
        startPolling();
        toast('Background pipeline started on PyAPI', 'success');
    }

    async function stopPipeline() {
        if (!currentSessionId) return;
        const res = await postApi({ action: 'stop_pipeline', session_id: currentSessionId });
        if (res.ok) {
            toast('Stop signal sent', 'info');
            pollStatus();
        } else {
            toast(res.error || 'Stop failed', 'error');
        }
    }

    async function retryFailed() {
        if (!currentSessionId) return;
        const res = await postApi({ action: 'retry_failed', session_id: currentSessionId });
        if (res.ok) {
            toast(`Reset ${res.reset_count} failed item(s)`, 'info');
            await startPipeline('resume');
        } else {
            toast(res.error || 'Retry failed', 'error');
        }
    }

    async function recutItem(itemId) {
        if (!currentSessionId) return;
        toast(`Re-cutting item #${itemId}…`, 'info');
        const res = await postApi({
            action: 'recut_item',
            session_id: currentSessionId,
            item_id: itemId,
            config: buildConfig(),
        });
        if (res.ok) {
            toast(`Re-cut complete (${res.cut_result?.created || 0} character sketches)`, 'success');
            renderSessionState(res.session, res.items || []);
        } else {
            toast(res.error || 'Re-cut failed', 'error');
        }
    }

    function startPolling() {
        stopPolling();
        pollTimer = setInterval(pollStatus, 2500);
    }

    function stopPolling() {
        if (pollTimer) { clearInterval(pollTimer); pollTimer = null; }
    }

    async function pollStatus() {
        if (!currentSessionId) return;
        const res = await getApi(`chargrid_api.php?action=get_session_status&id=${currentSessionId}`);
        if (!res.ok) return;
        renderSessionState(res.session, res.items || []);
    }

    function renderSessionState(sess, items) {
        const badge = document.getElementById('sessionStatusBadge');
        badge.className = 'cg-badge ' + (sess.status || 'idle');
        badge.textContent = `${sess.status || 'idle'} · ${sess.current_stage || ''}`;

        const prog = sess.progress || {};
        const total = prog.total || items.length || 0;
        const doneCount = items.filter(it => it.status === 'completed').length;
        const failCount = items.filter(it => it.status === 'failed').length;
        const pct = total > 0 ? Math.min(100, Math.round(((doneCount + failCount) / total) * 100)) : 0;
        document.getElementById('progressFill').style.width = (sess.status === 'completed' ? 100 : pct) + '%';
        document.getElementById('progressMetaLabel').textContent = prog.message || `${doneCount}/${total} completed`;

        const narseqLink = document.getElementById('navNarseqLink');
        if (sess.narrative_sequence_id) {
            narseqLink.style.display = 'inline-flex';
            narseqLink.href = `narseq.php?id=${sess.narrative_sequence_id}`;
            narseqLink.innerHTML = `<i class="bi bi-film"></i> Seq #${sess.narrative_sequence_id}`;
        } else {
            narseqLink.style.display = 'none';
        }

        const mon = document.getElementById('cliMonitor');
        const wasAtBottom = (mon.scrollTop + mon.clientHeight + 24) >= mon.scrollHeight;
        mon.textContent = sess.logs_text || 'No logs yet.';
        if (wasAtBottom) mon.scrollTop = mon.scrollHeight;

        const cont = document.getElementById('itemsContainer');
        if (!items.length) {
            cont.innerHTML = '';
        } else {
            cont.innerHTML = items.map(it => {
                const grpHtml = it.group_frame_url
                    ? `<a href="view_frame.php?frame_id=${it.group_frame_id}" target="_blank"><img src="${escAttr(it.group_frame_url)}" class="cg-thumb-img" loading="lazy"></a><span style="font-family:var(--mono);font-size:0.6rem;color:var(--pl-text-dim);">Grp #${it.group_frame_id}</span>`
                    : `<div class="cg-thumb-empty">No Group</div><span style="font-family:var(--mono);font-size:0.6rem;color:var(--pl-text-dim);">Grp —</span>`;

                const gridHtml = it.grid_frame_url
                    ? `<a href="view_frame.php?frame_id=${it.grid_frame_id}" target="_blank"><img src="${escAttr(it.grid_frame_url)}" class="cg-thumb-img" loading="lazy"></a><span style="font-family:var(--mono);font-size:0.6rem;color:var(--pl-teal);">Grid #${it.grid_frame_id}</span>`
                    : `<div class="cg-thumb-empty">No Grid</div><span style="font-family:var(--mono);font-size:0.6rem;color:var(--pl-text-dim);">Grid —</span>`;

                const outs = (it.outputs || []).filter(o => !o.skipped_blank && o.frame_id);
                const charsHtml = outs.length
                    ? outs.map(o => `
                        <div class="cg-char-pill">
                            <a href="view_frame.php?frame_id=${o.frame_id}" target="_blank"><img src="${escAttr(o.url || '')}" loading="lazy"></a>
                            <a href="javascript:void(0)" onclick="CharGridApp.openEntityModal('sketches', ${o.sketch_id}, '${escAttr(o.sketch_name || ('#' + o.sketch_id))}')">#${o.sketch_id}</a>
                        </div>`).join('')
                    : `<span style="font-size:0.74rem; color:var(--pl-text-dim); align-self:center;">${escHtml(it.message || '')}</span>`;

                const canCut = !!(it.grid_frame_id || it.group_frame_id);
                return `
                <div class="cg-item-card">
                    <div class="cg-item-top">
                        <div>
                            <a href="javascript:void(0)" onclick="CharGridApp.openEntityModal('sketches', ${it.source_sketch_id}, '${escAttr(it.source_sketch_name || '')}')" style="font-family:var(--mono); font-size:0.8rem; font-weight:700; color:var(--pl-amber); text-decoration:none;">
                                Sketch #${it.source_sketch_id} — ${escHtml(it.source_sketch_name || '')}
                            </a>
                            <div style="font-size:0.72rem; color:var(--pl-text-dim); margin-top:2px;">${escHtml(it.message || '')}</div>
                        </div>
                        <div class="row-flex">
                            ${canCut ? `<button class="pl-btn" style="padding:4px 8px; font-size:0.68rem;" onclick="CharGridApp.recutItem(${it.id})" title="Re-cut this item into new sketches"><i class="bi bi-scissors"></i> Re-Cut</button>` : ''}
                            <span class="cg-badge ${escAttr(it.status)}">${escHtml(it.status)}</span>
                        </div>
                    </div>
                    <div class="cg-thumbs-flow">
                        <div class="cg-thumb-box">${grpHtml}</div>
                        <span style="color:var(--pl-text-dim);">→</span>
                        <div class="cg-thumb-box">${gridHtml}</div>
                        <span style="color:var(--pl-text-dim);">→</span>
                        <div class="cg-char-strip">${charsHtml}</div>
                    </div>
                </div>`;
            }).join('');
        }

        const isActive = (sess.status === 'running' || sess.status === 'queued');
        updateButtons(sess.status, items.length > 0, failCount > 0);
        if (isActive && !pollTimer) startPolling();
        if (!isActive && pollTimer) stopPolling();
    }

    function updateButtons(status, hasItems, hasFailed = false) {
        const isActive = (status === 'running' || status === 'queued');
        document.getElementById('btnStart').disabled = isActive;
        document.getElementById('btnResume').disabled = isActive || !hasItems;
        document.getElementById('btnCutOnly').disabled = isActive || !hasItems;
        document.getElementById('btnStop').disabled = !isActive;
        document.getElementById('btnRetryFailed').style.display = (!isActive && hasFailed) ? 'inline-flex' : 'none';
    }

    // ── Clipboard & Modals ──
    function openClipboardManager() {
        document.getElementById('entityIframe').src = `clipboard_manager.php?view_area=${CB_AREA}`;
        document.getElementById('entityModalTitle').textContent = 'Manage Grid Edit Prompts';
        document.getElementById('entityModalBg').classList.add('active');
    }

    function openCvClipboardManager() {
        document.getElementById('entityIframe').src = `clipboard_manager.php?view_area=${CV_CB_AREA}`;
        document.getElementById('entityModalTitle').textContent = 'Manage CV Prompts';
        document.getElementById('entityModalBg').classList.add('active');
    }

    function openEntityModal(entityType, entityId, label) {
        document.getElementById('entityIframe').src = `entity_form.php?entity_type=${encodeURIComponent(entityType)}&entity_id=${encodeURIComponent(entityId)}&view=modal`;
        document.getElementById('entityModalTitle').textContent = `${label} — ${entityType}`;
        document.getElementById('entityModalBg').classList.add('active');
    }

    function closeEntityModal() {
        document.getElementById('entityModalBg').classList.remove('active');
        document.getElementById('entityIframe').src = 'about:blank';
    }

    async function loadClipboardChips() {
        const res = await getApi('clipboard_manager.php?api_action=cb_get&view_area=' + CB_AREA);
        const cont = document.getElementById('gridClipboardChips');
        if (!res || res.status !== 'success' || !res.data?.length) {
            cont.innerHTML = '<span style="font-size:0.7rem;color:var(--pl-text-dim);font-style:italic;">Clipboard empty</span>';
            return;
        }
        cont.innerHTML = '';
        res.data.forEach(item => {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'vision-chip' + (parseInt(item.pinned, 10) ? ' pinned' : '');
            const lbl = item.label || item.content;
            btn.textContent = lbl.length > 28 ? lbl.slice(0, 27) + '…' : lbl;
            btn.title = item.content;
            btn.onclick = () => {
                document.getElementById('step2Prompt').value = item.content;
                if (typeof saveFormPrefs === 'function') saveFormPrefs();
            };
            cont.appendChild(btn);
        });
    }

    async function loadCvClipboardChips() {
        const res = await getApi('clipboard_manager.php?api_action=cb_get&view_area=' + CV_CB_AREA);
        const cont = document.getElementById('cvClipboardChips');
        if (!cont) return;
        if (!res || res.status !== 'success' || !res.data?.length) {
            cont.innerHTML = '<span style="font-size:0.7rem;color:var(--pl-text-dim);font-style:italic;">Clipboard empty</span>';
            return;
        }
        cont.innerHTML = '';
        res.data.forEach(item => {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'vision-chip' + (parseInt(item.pinned, 10) ? ' pinned' : '');
            const lbl = item.label || item.content;
            btn.textContent = lbl.length > 28 ? lbl.slice(0, 27) + '…' : lbl;
            btn.title = item.content;
            btn.onclick = () => {
                document.getElementById('cvPrompt').value = item.content;
                if (typeof saveFormPrefs === 'function') saveFormPrefs();
            };
            cont.appendChild(btn);
        });
    }

    return {
        setSourceMode,
        searchSketches, addSketch, removeSketch,
        addRange, removeRange,
        addFrameRange, removeFrameRange,
        searchMapRuns, addMapRun, removeMapRun,
        searchSequences, selectSequence, clearSequence,
        saveSession, loadSelectedSession, loadSessionById, newSession, deleteCurrentSession,
        startPipeline, stopPipeline, retryFailed, recutItem, pollStatus,
        openClipboardManager, openCvClipboardManager, openEntityModal, closeEntityModal, loadClipboardChips, loadCvClipboardChips, refreshSessionsDropdown,
    };
})();

// ── Griditor Visual Guide Calibrator ─────────────────────────────────────────
let calNatW = 0, calNatH = 0, calScale = 1;
let calGuides = { v: [], h: [] };
let calDrag = null;

function openCalibrator() {
    document.getElementById('calModalBg').classList.add('active');
    loadCalibratorFrames();
}
function closeCalibrator() {
    document.getElementById('calModalBg').classList.remove('active');
}

async function loadCalibratorFrames() {
    const q = document.getElementById('calFrameSearch').value.trim();
    const res = await getApi('chargrid_api.php?action=fetch_frames_for_calibrator&q=' + encodeURIComponent(q));
    const strip = document.getElementById('calFrameThumbs');
    if (!res.ok || !res.frames?.length) {
        strip.innerHTML = '<span style="font-size:0.75rem;color:var(--pl-text-dim);">No frames found.</span>';
        return;
    }
    strip.innerHTML = res.frames.map(f => {
        const url = '/' + String(f.filename).replace(/^\/+/, '');
        return `<img src="${escAttr(url)}" title="#${f.id} ${escAttr(f.sketch_name || f.name || '')}"
            style="width:52px;height:68px;object-fit:cover;border-radius:4px;border:1px solid var(--pl-border);cursor:pointer;flex-shrink:0;"
            onclick="loadCalibratorImage('${escAttr(url)}')">`;
    }).join('');
}

function loadCalibratorImage(url) {
    const wrap = document.getElementById('calImgWrap');
    const img = document.getElementById('calImg');
    document.getElementById('calHint').style.display = 'none';
    wrap.style.display = 'block';
    img.src = url;
    img.onload = () => {
        calNatW = img.naturalWidth;
        calNatH = img.naturalHeight;
        const st = document.getElementById('calStage');
        const rw = (st.clientWidth - 40) / calNatW;
        const rh = (st.clientHeight - 40) / calNatH;
        calScale = Math.min(rw, rh, 1);
        wrap.style.width = (calNatW * calScale) + 'px';
        wrap.style.height = (calNatH * calScale) + 'px';

        // Initialize from Step 3 inputs or equal 3x3
        if (document.getElementById('cutMode').value === 'pixels') {
            calGuides.v = parseNums(document.getElementById('cutVGuides').value);
            calGuides.h = parseNums(document.getElementById('cutHGuides').value);
        } else {
            calPreset3x3();
        }
        renderCalGuides();
    };
}

function parseNums(str) {
    return String(str || '')
        .split(/[\s,;]+/)
        .map(s => parseFloat(s.trim()))
        .filter(n => !isNaN(n) && n > 0);
}

function calPreset3x3() {
    if (!calNatW || !calNatH) return;
    calGuides.v = [Math.round(calNatW / 3), Math.round((calNatW * 2) / 3)];
    calGuides.h = [Math.round(calNatH / 3), Math.round((calNatH * 2) / 3)];
    renderCalGuides();
}

function renderCalGuides() {
    const wrap = document.getElementById('calImgWrap');
    wrap.querySelectorAll('.cal-guide, .cal-lbl').forEach(el => el.remove());

    calGuides.h.forEach((px, idx) => drawCalGuide('h', px, idx));
    calGuides.v.forEach((px, idx) => drawCalGuide('v', px, idx));

    const vStr = calGuides.v.map(v => Math.round(v)).sort((a, b) => a - b).join(', ') || 'none';
    const hStr = calGuides.h.map(h => Math.round(h)).sort((a, b) => a - b).join(', ') || 'none';
    document.getElementById('calCoordsReadout').textContent = `V: [${vStr}] | H: [${hStr}] (${calNatW}×${calNatH})`;
}

function drawCalGuide(type, origPx, idx) {
    const wrap = document.getElementById('calImgWrap');
    const isV = (type === 'v');
    const scaled = origPx * calScale;

    const line = document.createElement('div');
    line.className = `cal-guide cal-guide-${type}`;
    if (isV) line.style.left = scaled + 'px';
    else line.style.top = scaled + 'px';

    const lbl = document.createElement('div');
    lbl.className = 'cal-lbl';
    lbl.textContent = Math.round(origPx) + 'px';
    if (isV) { lbl.style.left = (scaled + 4) + 'px'; lbl.style.top = '4px'; }
    else { lbl.style.top = (scaled + 4) + 'px'; lbl.style.left = '4px'; }

    line.addEventListener('pointerdown', e => startCalDrag(e, type, idx, line, lbl));
    wrap.appendChild(line);
    wrap.appendChild(lbl);
}

function startCalDrag(e, type, idx, lineEl, lblEl) {
    e.preventDefault();
    e.stopPropagation();
    lineEl.setPointerCapture(e.pointerId);
    const wrap = document.getElementById('calImgWrap');
    calDrag = { type, idx, lineEl, lblEl, rect: wrap.getBoundingClientRect() };
    lineEl.addEventListener('pointermove', onCalMove);
    lineEl.addEventListener('pointerup', onCalEnd);
    lineEl.addEventListener('pointercancel', onCalEnd);
}

function onCalMove(e) {
    if (!calDrag) return;
    const { type, idx, lineEl, lblEl, rect } = calDrag;
    const clientPos = type === 'v' ? e.clientX : e.clientY;
    const startPos = type === 'v' ? rect.left : rect.top;
    const maxPx = type === 'v' ? calNatW : calNatH;
    let origPx = (clientPos - startPos) / calScale;

    if (origPx < -40 || origPx > maxPx + 40) {
        lblEl.textContent = 'Drop to delete';
        lblEl.style.background = '#f05060';
        lineEl.style.opacity = '0.35';
    } else {
        origPx = Math.max(1, Math.min(origPx, maxPx - 1));
        calGuides[type][idx] = origPx;
        const sc = origPx * calScale;
        if (type === 'v') { lineEl.style.left = sc + 'px'; lblEl.style.left = (sc + 4) + 'px'; }
        else { lineEl.style.top = sc + 'px'; lblEl.style.top = (sc + 4) + 'px'; }
        lblEl.textContent = Math.round(origPx) + 'px';
        lblEl.style.background = 'rgba(58,181,200,0.9)';
        lineEl.style.opacity = '1';
    }
}

function onCalEnd(e) {
    if (!calDrag) return;
    const { type, idx, lineEl, rect } = calDrag;
    const clientPos = type === 'v' ? e.clientX : e.clientY;
    const startPos = type === 'v' ? rect.left : rect.top;
    const maxPx = type === 'v' ? calNatW : calNatH;
    const origPx = (clientPos - startPos) / calScale;

    try { lineEl.releasePointerCapture(e.pointerId); } catch (_) {}
    lineEl.removeEventListener('pointermove', onCalMove);
    lineEl.removeEventListener('pointerup', onCalEnd);
    lineEl.removeEventListener('pointercancel', onCalEnd);
    calDrag = null;

    if (origPx < -40 || origPx > maxPx + 40) {
        calGuides[type].splice(idx, 1);
    }
    renderCalGuides();
}

let calLastTap = 0;
document.getElementById('calImgWrap').addEventListener('pointerdown', e => {
    if (e.target.classList.contains('cal-guide') || !calNatW) return;
    const now = Date.now();
    if (now - calLastTap < 300) {
        const rect = document.getElementById('calImgWrap').getBoundingClientRect();
        const ox = Math.max(1, Math.min(calNatW - 1, (e.clientX - rect.left) / calScale));
        const oy = Math.max(1, Math.min(calNatH - 1, (e.clientY - rect.top) / calScale));
        calGuides.v.push(Math.round(ox));
        calGuides.h.push(Math.round(oy));
        renderCalGuides();
        calLastTap = 0;
    } else {
        calLastTap = now;
    }
});

function applyCalibratorCoords() {
    const vStr = calGuides.v.map(v => Math.round(v)).sort((a, b) => a - b).join(', ');
    const hStr = calGuides.h.map(h => Math.round(h)).sort((a, b) => a - b).join(', ');
    document.getElementById('cutMode').value = 'pixels';
    document.getElementById('cutVGuides').value = vStr;
    document.getElementById('cutHGuides').value = hStr;
    onCutModeChange();
    saveFormPrefs();
    closeCalibrator();
    toast('Applied pixel coordinates to Step 3', 'success');
}

// ── Model, Task & Health Loaders ─────────────────────────────────────────────
async function loadImageModels() {
    let models = [];
    try {
        const r = await fetch('https://gen.pollinations.ai/image/models');
        const d = await r.json();
        if (Array.isArray(d)) models = d.map(x => typeof x === 'string' ? x : x.name).filter(Boolean);
    } catch (e) {
        models = ['gptimage', 'gptimage-large', 'flux', 'turbo', 'nanobanana'];
    }
    const opts = '<option value="">— Scope Default (view_queue) —</option>' +
        models.map(m => `<option value="${escAttr(m)}">${escHtml(m)}</option>`).join('');

    const s1 = document.getElementById('step1ModelSelect');
    const s2 = document.getElementById('step2ModelSelect');
    s1.innerHTML = opts;
    s2.innerHTML = opts;

    const saved1 = localStorage.getItem('chargrid_s1_model') || '';
    const saved2 = localStorage.getItem('chargrid_s2_model') || '';
    if (saved1) { s1.value = saved1; document.getElementById('step1ModelCustom').value = saved1; }
    if (saved2) { s2.value = saved2; document.getElementById('step2ModelCustom').value = saved2; }

    s1.addEventListener('change', () => localStorage.setItem('chargrid_s1_model', s1.value));
    s2.addEventListener('change', () => localStorage.setItem('chargrid_s2_model', s2.value));
    document.getElementById('step1ModelCustom').addEventListener('input', e => localStorage.setItem('chargrid_s1_model', e.target.value));
    document.getElementById('step2ModelCustom').addEventListener('input', e => localStorage.setItem('chargrid_s2_model', e.target.value));
}

async function loadTextModels() {
    let models = [];
    try {
        const r = await fetch('https://gen.pollinations.ai/text/models');
        const d = await r.json();
        if (Array.isArray(d)) models = d.map(x => typeof x === 'string' ? x : x.name).filter(Boolean);
    } catch (e) {
        models = ['openai-fast', 'openai'];
    }
    if (!models.length) models = ['openai-fast', 'openai'];

    const sel = document.getElementById('cvModelSelect');
    sel.innerHTML = models.map(m => `<option value="${escAttr(m)}">${escHtml(m)}</option>`).join('');
    const saved = localStorage.getItem('chargrid_cv_model') || 'openai-fast';
    if (models.includes(saved)) sel.value = saved;
    sel.addEventListener('change', () => localStorage.setItem('chargrid_cv_model', sel.value));
}

async function loadScheduledTasks() {
    const res = await getApi('chargrid_api.php?action=list_scheduled_tasks');
    const sel = document.getElementById('scheduledTaskId');
    if (!res.ok || !res.tasks?.length) {
        sel.innerHTML = '<option value="63">#63 — genworker_queue.sh</option>';
        return;
    }
    sel.innerHTML = res.tasks.map(t => `<option value="${t.id}" ${t.id == 63 ? 'selected' : ''}>#${t.id} — ${escHtml(t.name)}</option>`).join('');
}

async function checkPyApiHealth() {
    const badge = document.getElementById('pyapiHealthBadge');
    const res = await getApi('chargrid_api.php?action=pyapi_health');
    if (res.ok && res.pyapi?.status === 'ok') {
        badge.className = 'cg-badge completed';
        badge.textContent = 'PyAPI: Ready';
    } else {
        badge.className = 'cg-badge failed';
        badge.textContent = 'PyAPI: Offline (restart pyapi)';
    }
}

// ── Fetch & UI Helpers ───────────────────────────────────────────────────────
async function getApi(url) {
    try {
        const r = await fetch(url);
        return JSON.parse(await r.text());
    } catch (e) {
        return { ok: false, error: 'Network error' };
    }
}

async function postApi(payload) {
    try {
        const r = await fetch('chargrid_api.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload),
        });
        return JSON.parse(await r.text());
    } catch (e) {
        return { ok: false, error: 'Network error' };
    }
}

function toast(msg, type = 'info') {
    if (window.Toast && typeof Toast.show === 'function') {
        Toast.show(msg, type);
        return;
    }
    const el = document.createElement('div');
    el.textContent = msg;
    el.style.cssText = 'position:fixed;bottom:20px;left:50%;transform:translateX(-50%);background:#111820;color:#fff;padding:10px 16px;border-radius:6px;z-index:999999;border:1px solid #3ab5c8;';
    document.body.appendChild(el);
    setTimeout(() => el.remove(), 3000);
}

function escHtml(s) { return String(s ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;'); }
function escAttr(s) { return String(s ?? '').replace(/"/g, '&quot;').replace(/'/g, '&#39;'); }

const FORM_VALUE_IDS = [
    'batchPrefix', 'tplSubjectOverride', 'tplStyleOverride',
    'step1Mode', 'step1ModelSelect', 'step1ModelCustom', 'step1W', 'step1H',
    'step2Prompt', 'step2ModelSelect', 'step2ModelCustom', 'step2W', 'step2H',
    'workerMode', 'scheduledTaskId',
    'cutMode', 'cutCols', 'cutRows', 'cutVGuides', 'cutHGuides',
    'cutTrimPx', 'cutWhiteThresh', 'cutNamePrefix',
    'cvModelSelect', 'cvPrompt'
];
const FORM_CHECK_IDS = [
    'step1NoStyles', 'step2Enabled', 'step3Enabled',
    'cutSkipBlank', 'cutCreateNarseq', 'step4Enabled'
];

function saveFormPrefs() {
    try {
        const data = { values: {}, checks: {} };
        FORM_VALUE_IDS.forEach(id => {
            const el = document.getElementById(id);
            if (el) data.values[id] = el.value;
        });
        FORM_CHECK_IDS.forEach(id => {
            const el = document.getElementById(id);
            if (el) data.checks[id] = !!el.checked;
        });
        data.style_tags = selectedStyleTags.slice();
        localStorage.setItem(LS_FORM_KEY, JSON.stringify(data));
    } catch (e) {}
}

function restoreFormPrefs() {
    try {
        const raw = localStorage.getItem(LS_FORM_KEY);
        if (!raw) return;
        const data = JSON.parse(raw);
        if (!data || typeof data !== 'object') return;
        if (data.values) {
            Object.entries(data.values).forEach(([id, val]) => {
                const el = document.getElementById(id);
                if (el && val !== undefined && val !== null) el.value = val;
            });
        }
        if (data.checks) {
            Object.entries(data.checks).forEach(([id, checked]) => {
                const el = document.getElementById(id);
                if (el) el.checked = !!checked;
            });
        }
        if (Array.isArray(data.style_tags)) {
            selectedStyleTags = data.style_tags.map(t => String(t).toUpperCase()).filter(Boolean);
            renderCgStyleTags();
        }
        onCutModeChange();
        const wm = document.getElementById('workerMode')?.value;
        const sw = document.getElementById('schedTaskWrap');
        if (sw) sw.style.display = (wm === 'scheduler_task') ? 'block' : 'none';
    } catch (e) {}
}

function bindFormPrefsListeners() {
    const allIds = FORM_VALUE_IDS.concat(FORM_CHECK_IDS);
    allIds.forEach(id => {
        const el = document.getElementById(id);
        if (!el) return;
        el.addEventListener('input', saveFormPrefs);
        el.addEventListener('change', saveFormPrefs);
    });
}

window.addEventListener('message', e => {
    if (!e.data || e.data.type !== 'clipboard_updated') return;
    if (e.data.view_area === CB_AREA) CharGridApp.loadClipboardChips();
    if (e.data.view_area === CV_CB_AREA) CharGridApp.loadCvClipboardChips();
});

document.addEventListener('click', e => {
    if (!e.target.closest('.su-ac-wrap')) {
        document.querySelectorAll('.su-ac-dropdown').forEach(el => { el.style.display = 'none'; });
    }
});

document.addEventListener('DOMContentLoaded', async () => {
    checkPyApiHealth();
    await Promise.all([
        loadImageModels(),
        loadTextModels(),
        loadScheduledTasks(),
        CharGridApp.loadClipboardChips(),
        CharGridApp.loadCvClipboardChips(),
        CharGridApp.refreshSessionsDropdown(),
    ]);

    restoreFormPrefs();
    bindFormPrefsListeners();

    const savedId = INITIAL_SESSION_ID || parseInt(localStorage.getItem(LS_SESSION_KEY) || '0', 10);
    if (savedId > 0) {
        await CharGridApp.loadSessionById(savedId, true);
    }
});
</script>
<?php
$content = ob_get_clean();
$spw->renderLayout($content . ($eruda ?? ''), $pageTitle, $spw->getProjectPath() . '/templates/curation.php');
?>