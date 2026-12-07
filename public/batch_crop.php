<?php
// public/batch_crop.php
// Map-Run-Based Batch Crop UI based on Griditor
// Enforces max 2 horizontal & max 2 vertical cut guides; keeps only the central region.
require_once __DIR__ . '/bootstrap.php';
require __DIR__ . '/env_locals.php';

$spw = \App\Core\SpwBase::getInstance();

ob_start();
?>
<link rel="stylesheet" href="/css/base.css">
<link rel="stylesheet" href="/css/toast.css">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/photoswipe@5/dist/photoswipe.css" />

<style>
:root, [data-theme="dark"] {
    --pl-bg: #080b10; --pl-surface: #0e1319; --pl-card: #111820; --pl-border: #1c2535;
    --pl-text: #c8d4e8; --pl-text-dim: #5a6a80; --pl-amber: #f5a623; --pl-teal: #3ab5c8;
}
[data-theme="light"] {
    --pl-bg: #f4f6fa; --pl-surface: #ffffff; --pl-card: #ffffff; --pl-border: #d0d8e8;
    --pl-text: #1a2233; --pl-text-dim: #7a8aaa; --pl-amber: #c8880a; --pl-teal: #1a8090;
}

html, body {
    margin: 0; padding: 0;
    height: 100%; width: 100%;
    overflow: hidden;
    background: #111; color: var(--pl-text);
    font-family: 'Syne', -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
    touch-action: none;
}

.bc-shell {
    display: flex;
    flex-direction: column;
    height: 100vh;
    height: 100dvh;
    width: 100%;
    overflow: hidden;
}

/* Nav Bar */
.griditor-nav {
    display: flex; align-items: center; justify-content: space-between; gap: 8px;
    padding: 8px 12px; background: var(--pl-surface);
    border-bottom: 1px solid var(--pl-border); height: 50px; box-sizing: border-box;
    flex-shrink: 0;
}
.griditor-nav-title {
    font-weight: bold; font-family: 'Space Mono', monospace; letter-spacing: 0.5px;
    color: var(--pl-teal); font-size: 0.9rem; white-space: nowrap;
}
.btn-ui {
    background: var(--pl-card); color: var(--pl-text); border: 1px solid var(--pl-border);
    padding: 6px 10px; border-radius: 4px; cursor: pointer; font-size: 0.8rem;
    display: inline-flex; align-items: center; gap: 5px; font-weight: bold; transition: all 0.15s;
    white-space: nowrap;
}
.btn-ui:hover { background: rgba(255,255,255,0.05); border-color: var(--pl-teal); }
.btn-action { background: var(--pl-teal); color: #000; border-color: var(--pl-teal); }
.btn-action:hover { filter: brightness(1.1); }
.btn-action:disabled { background: var(--pl-border); border-color: var(--pl-border); color: var(--pl-text-dim); cursor: not-allowed; }

/* Batch Context Bar */
.batch-bar {
    display: none;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    padding: 5px 10px;
    background: #121821;
    border-bottom: 1px solid var(--pl-border);
    flex-shrink: 0;
    overflow-x: auto;
    scrollbar-width: none;
    touch-action: pan-x;
}
.batch-bar::-webkit-scrollbar { display: none; }
.batch-bar.active { display: flex; }

.batch-group { display: flex; align-items: center; gap: 6px; flex-shrink: 0; }
.batch-pill {
    background: rgba(58,181,200,0.12);
    border: 1px solid rgba(58,181,200,0.35);
    color: var(--pl-teal);
    padding: 3px 8px;
    border-radius: 4px;
    font-size: 0.7rem;
    font-family: 'Space Mono', monospace;
    white-space: nowrap;
}
.batch-pill.amber {
    background: rgba(245,166,35,0.12);
    border-color: rgba(245,166,35,0.4);
    color: var(--pl-amber);
}
.batch-pill.clickable { cursor: pointer; }
.batch-pill.clickable:hover { filter: brightness(1.15); }

.mini-btn {
    background: var(--pl-card); color: var(--pl-text); border: 1px solid var(--pl-border);
    border-radius: 4px; padding: 3px 7px; font-size: 0.72rem; cursor: pointer;
    font-family: 'Space Mono', monospace; display: inline-flex; align-items: center; gap: 4px;
    white-space: nowrap;
}
.mini-btn:hover { border-color: var(--pl-teal); color: var(--pl-teal); }
.mini-btn:disabled { opacity: 0.4; cursor: not-allowed; }

/* Workspace Setup */
.griditor-workspace {
    display: grid;
    grid-template-rows: 24px 1fr;
    grid-template-columns: 24px 1fr;
    flex: 1;
    min-height: 0;
    width: 100%;
    background: #0a0a0a;
}
.ruler-corner {
    background: #222; border-right: 1px solid #444; border-bottom: 1px solid #444;
    z-index: 100; display:flex; align-items:center; justify-content:center;
    color:#777; font-size:12px; cursor:pointer;
}
.ruler-corner:hover { color:var(--pl-teal); }

.ruler-h { background: #222; border-bottom: 1px solid #444; position: relative; overflow: hidden; cursor: crosshair; }
.ruler-v { background: #222; border-right: 1px solid #444; position: relative; overflow: hidden; cursor: crosshair; }

/* Canvas Area */
.canvas-area {
    position: relative; overflow: hidden;
    background-color: #111;
    background-image:
        linear-gradient(45deg, #181818 25%, transparent 25%),
        linear-gradient(-45deg, #181818 25%, transparent 25%),
        linear-gradient(45deg, transparent 75%, #181818 75%),
        linear-gradient(-45deg, transparent 75%, #181818 75%);
    background-size: 20px 20px;
    background-position: 0 0, 0 10px, 10px -10px, -10px 0px;
    display: flex; align-items: center; justify-content: center;
}

/* Image Wrapper */
.image-wrapper {
    position: relative;
    box-shadow: 0 0 20px rgba(0,0,0,0.8);
    display: none;
    user-select: none;
    touch-action: none;
}
.image-wrapper img {
    display: block;
    width: 100%;
    height: 100%;
    pointer-events: none;
}

/* Crop Overlay (darkens outer discarded areas so central kept area stands out) */
.crop-shade {
    position: absolute;
    background: rgba(0, 0, 0, 0.65);
    pointer-events: none;
    z-index: 30;
}
.crop-center-frame {
    position: absolute;
    border: 1px dashed rgba(245, 166, 35, 0.9);
    box-sizing: border-box;
    pointer-events: none;
    z-index: 35;
}
.crop-dim-badge {
    position: absolute;
    bottom: 6px;
    right: 6px;
    background: rgba(0, 0, 0, 0.78);
    border: 1px solid rgba(245, 166, 35, 0.6);
    color: var(--pl-amber);
    font-family: 'Space Mono', monospace;
    font-size: 10px;
    padding: 2px 6px;
    border-radius: 3px;
    pointer-events: none;
    z-index: 36;
}

/* Guides */
.guide { position: absolute; background: var(--pl-teal); box-shadow: 0 0 3px rgba(0,0,0,0.8); z-index: 50; }
.guide::after { content: ''; position: absolute; }
.guide-h { width: 100%; height: 2px; left: 0; cursor: row-resize; }
.guide-h::after { top: -13px; height: 28px; width: 100%; left: 0; }
.guide-v { height: 100%; width: 2px; top: 0; cursor: col-resize; }
.guide-v::after { left: -13px; width: 28px; height: 100%; top: 0; }
.guide:active { background: #fff; }
.guide-label {
    position: absolute; background: rgba(58, 181, 200, 0.9); color: #000; font-weight: bold;
    font-size: 9px; font-family: monospace; padding: 1px 4px; border-radius: 2px;
    pointer-events: none; white-space: nowrap; z-index: 51;
}

/* Loading */
.loading-overlay {
    position: fixed; inset: 0; background: rgba(0,0,0,0.82); z-index: 500000;
    display: none; align-items: center; justify-content: center; flex-direction: column;
    color: var(--pl-teal); font-family: monospace; font-weight: bold; text-align: center; padding: 20px;
}
.spinner {
    border: 4px solid rgba(58, 181, 200, 0.2); border-left-color: var(--pl-teal);
    border-radius: 50%; width: 40px; height: 40px; animation: spin 1s linear infinite; margin-bottom: 15px;
}
@keyframes spin { 100% { transform: rotate(360deg); } }

/* ========================================================================= */
/* MODALS (Forge Picker + Batch Frame Drawer)                                */
/* ========================================================================= */
.compose-modal-backdrop {
    position: fixed; inset: 0; background: rgba(0,0,0,0.75);
    z-index: 300000; display: none; align-items: flex-end; justify-content: center;
    touch-action: auto;
}
.compose-modal-backdrop.active { display: flex; }
.compose-modal {
    width: 100%; max-width: 820px;
    background: var(--pl-surface); border: 1px solid var(--pl-border);
    border-bottom: none; border-radius: 14px 14px 0 0;
    box-shadow: 0 -8px 40px rgba(0,0,0,0.6);
    animation: slideUp 0.22s ease;
    height: 78vh; height: 78dvh; max-height: 92vh; overflow: hidden;
    display: flex; flex-direction: column;
}
@keyframes slideUp { from { transform: translateY(60px); opacity: 0; } to { transform: translateY(0); opacity: 1; } }

.cm-handle { text-align: center; padding: 10px 0 4px; cursor: pointer; flex-shrink:0; }
.cm-handle-bar { display: inline-block; width: 40px; height: 4px; background: var(--pl-border); border-radius: 2px; }
.cm-header {
    padding: 6px 14px 10px; display: flex; align-items: center; justify-content: space-between;
    border-bottom: 1px solid var(--pl-border); flex-shrink: 0; gap: 8px;
}
.cm-title { font-size: 0.85rem; font-weight: 700; color: var(--pl-teal); text-transform: uppercase; letter-spacing: 1px; font-family:'Space Mono', monospace; }
.cm-close-btn { background: transparent; border: 1px solid var(--pl-border); color: var(--pl-text-dim); border-radius: 4px; width: 28px; height: 28px; cursor: pointer; display: flex; align-items: center; justify-content: center; font-size: 14px; }
.cm-close-btn:hover { color: var(--pl-text); border-color: var(--pl-text); }

.forge-filters-bar { padding: 6px 12px; display: flex; gap: 6px; align-items: center; border-bottom: 1px solid var(--pl-border); overflow-x: auto; flex-shrink:0; min-height:34px; scrollbar-width:none; }
.forge-filters-bar::-webkit-scrollbar { display:none; }
.forge-pill { background: rgba(58,181,200,0.15); border: 1px solid rgba(58,181,200,0.3); color: var(--pl-teal); padding: 3px 8px; border-radius: 20px; font-size: 0.65rem; display: flex; align-items: center; gap: 6px; font-weight: bold; white-space:nowrap; }
.forge-pill-close { cursor: pointer; font-size: 0.8rem; opacity: 0.7; }
.forge-pill-close:hover { opacity: 1; color: #ef4444; }

.cm-body { display: flex; flex: 1; min-height: 0; padding: 0; }
.forge-sidebar {
    width: 108px; border-right: 1px solid var(--pl-border); padding: 8px 6px;
    display: flex; flex-direction: column; gap: 4px; overflow-y: auto; flex-shrink: 0;
    overscroll-behavior: contain; touch-action: pan-y;
}
.forge-sidebar-btn {
    width: 100%; padding: 8px 6px; background: transparent; border: none; color: var(--pl-text-dim);
    text-align: left; cursor: pointer; border-radius: 6px; font-weight: 600; font-size: 0.73rem;
    font-family: 'Syne', sans-serif; transition: all 0.15s;
}
.forge-sidebar-btn:hover { background: rgba(255,255,255,0.05); color: var(--pl-text); }
.forge-sidebar-btn.active { background: rgba(58,181,200,0.15); color: var(--pl-teal); }

.forge-content { flex: 1; padding: 12px; overflow-y: auto; position: relative; overscroll-behavior: contain; touch-action: pan-y; }
.forge-tab-pane { display: none; flex-direction: column; gap: 8px; }
.forge-tab-pane.active { display: flex; }

.ff-label { font-size: 0.7rem; font-weight: 700; text-transform: uppercase; color: var(--pl-text-dim); letter-spacing: 1px; }

.su-input { width:100%; box-sizing:border-box; background:var(--pl-card); color:var(--pl-text); border:1px solid var(--pl-border); border-radius:4px; padding:8px 12px; font-family:'Syne',sans-serif; font-size:.85rem; outline:none; transition:border-color .2s; }
.su-input:focus { border-color:var(--pl-teal); }

.pl-btn { padding:7px 12px; border-radius:4px; border:1px solid; font-family:'Space Mono',monospace; font-size:.73rem; cursor:pointer; transition:all .15s; white-space:nowrap; }
.pl-btn-secondary { border-color:var(--pl-border); background:var(--pl-card); color:var(--pl-text-dim); }
.pl-btn-secondary:hover { border-color:var(--pl-amber); color:var(--pl-amber); }
.pl-btn-teal { border-color:var(--pl-teal); background:var(--pl-teal); color:#000; font-weight:bold; }
.pl-btn-teal:hover { filter:brightness(1.1); }
.pl-btn-amber { border-color:var(--pl-amber); background:var(--pl-amber); color:#000; font-weight:bold; }

.ff-dropdown { border: 1px solid var(--pl-border); border-radius: 4px; background: var(--pl-card); max-height: 180px; overflow-y: auto; display: none; position: absolute; z-index: 100; width: calc(100% - 24px); left: 12px; box-shadow: 0 4px 15px rgba(0,0,0,0.3); overscroll-behavior: contain; touch-action: pan-y; }
.ff-dropdown.open { display: block; }
.ff-dropdown-item { padding: 8px 10px; font-size: 0.75rem; cursor: pointer; border-bottom: 1px solid rgba(255,255,255,0.03); color: var(--pl-text); display: flex; justify-content: space-between; align-items:center; }
.ff-dropdown-item:hover { background: rgba(58,181,200,0.1); color: var(--pl-teal); }

/* Map Runs List */
.mr-list { display: flex; flex-direction: column; gap: 8px; }
.mr-card {
    display: flex; align-items: center; gap: 10px;
    background: var(--pl-card); border: 1px solid var(--pl-border);
    border-radius: 6px; padding: 8px; cursor: pointer; transition: border-color 0.15s;
}
.mr-card:hover { border-color: var(--pl-teal); }
.mr-thumb {
    width: 52px; height: 52px; border-radius: 4px; object-fit: cover;
    background: #080b10; flex-shrink: 0; border: 1px solid var(--pl-border);
}
.mr-info { flex: 1; min-width: 0; }
.mr-title { font-size: 0.78rem; font-weight: 700; color: var(--pl-text); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.mr-meta { font-size: 0.68rem; color: var(--pl-text-dim); font-family: 'Space Mono', monospace; margin-top: 2px; }

/* Results Grid */
.ff-result-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 6px; }
@media (min-width: 600px) { .ff-result-grid { grid-template-columns: repeat(4, 1fr); } }
@media (min-width: 800px) { .ff-result-grid { grid-template-columns: repeat(5, 1fr); } }

.ff-result-card {
    border: 1px solid var(--pl-border); border-radius: 4px; background: var(--pl-card);
    overflow: hidden; position: relative; aspect-ratio: 1; transition: border-color 0.15s;
}
.ff-result-card.is-selected { border: 2px solid var(--pl-amber); }
.ff-result-card.is-preview { border: 2px solid var(--pl-teal); }
.ff-pswp-item { display: block; width: 100%; height: 100%; }
.ff-result-card img { width: 100%; height: 100%; object-fit: cover; display: block; }
.ff-result-label {
    position: absolute; bottom: 0; left: 0; right: 0; background: rgba(0,0,0,0.72);
    color: #fff; font-size: 0.6rem; padding: 3px 4px; white-space: nowrap; overflow: hidden;
    text-overflow: ellipsis; pointer-events: none;
}
.ff-select-indicator {
    position: absolute; top: 4px; right: 4px; background: rgba(0,0,0,0.68); color: #fff;
    border-radius: 4px; width: 28px; height: 28px; display: flex; align-items: center; justify-content: center;
    font-size: 1rem; z-index: 10; cursor: pointer; transition: all 0.15s;
}
.ff-select-indicator:hover { background: var(--pl-teal); color: #000; }

.ff-check-indicator {
    position: absolute; top: 4px; left: 4px; background: rgba(0,0,0,0.68); color: #fff;
    border: 1px solid rgba(255,255,255,0.25);
    border-radius: 4px; width: 26px; height: 26px; display: flex; align-items: center; justify-content: center;
    font-size: 0.9rem; z-index: 10; cursor: pointer; transition: all 0.15s;
}
.ff-result-card.is-selected .ff-check-indicator {
    background: var(--pl-amber); color: #000; border-color: var(--pl-amber); font-weight: bold;
}

.forge-result-empty { grid-column: 1 / -1; text-align: center; padding: 20px 0; color: var(--pl-text-dim); font-size: 0.8rem; }
.pswp { z-index: 400000 !important; }
</style>

<div class="bc-shell">
    <!-- Navbar -->
    <div class="griditor-nav">
        <div class="griditor-nav-title"><i class="bi bi-crop"></i> BATCH CROP</div>
        <div style="display:flex; gap:8px;">
            <button class="btn-ui" onclick="openForgeModal()"><i class="bi bi-images"></i> Pick</button>
            <button class="btn-ui btn-action" id="cropBtn" onclick="performBatchCrop()" disabled>
                <i class="bi bi-scissors"></i> <span id="cropBtnLabel">Crop</span>
            </button>
        </div>
    </div>

    <!-- Batch Context Bar -->
    <div class="batch-bar" id="batchBar">
        <div class="batch-group">
            <span class="batch-pill" id="batchSourceBadge">Run</span>
            <button class="mini-btn" id="prevExBtn" onclick="stepExample(-1)" title="Previous example frame">
                <i class="bi bi-chevron-left"></i>
            </button>
            <span style="font-size:0.72rem; font-family:'Space Mono',monospace; color:var(--pl-text);" id="exampleCounter">1/1</span>
            <button class="mini-btn" id="nextExBtn" onclick="stepExample(1)" title="Next example frame">
                <i class="bi bi-chevron-right"></i>
            </button>
            <button class="mini-btn" onclick="openBatchDrawer()" title="Choose example or toggle frames in batch">
                <i class="bi bi-check2-square"></i> <span id="activeCountLabel">0</span>
            </button>
        </div>
        <div class="batch-group">
            <span class="batch-pill amber" id="cropStatusBadge">0 H · 0 V</span>
            <button class="mini-btn" onclick="setDefaultInsetGuides()" title="Drop 10% inset crop box">
                <i class="bi bi-bounding-box"></i> Box
            </button>
            <button class="mini-btn" onclick="clearGuides()" title="Clear all guides">
                <i class="bi bi-x-lg"></i>
            </button>
        </div>
    </div>

    <!-- Workspace -->
    <div class="griditor-workspace" id="workspace">
        <div class="ruler-corner" title="Reset Guides" onclick="clearGuides()"><i class="bi bi-arrow-counterclockwise"></i></div>
        <div class="ruler-h" id="rulerH"></div>
        <div class="ruler-v" id="rulerV"></div>

        <div class="canvas-area" id="canvasArea">
            <div class="image-wrapper" id="imgWrap">
                <img id="sourceImg" src="" alt="">
                <!-- Crop shades, center box, and guides dynamically injected here -->
            </div>
            <div id="instructionText" style="color: var(--pl-text-dim); font-family: monospace; font-size: 13px; text-align:center; padding: 20px; max-width: 360px;">
                Pick a <strong>Map Run</strong> or <strong>Frame</strong> to set batch crop marks.<br><br>
                • Max <strong>2 horizontal</strong> &amp; <strong>2 vertical</strong> guides<br>
                • Only the <strong>central region</strong> remains<br>
                • Double-tap image or tap rulers to place lines<br>
                • Drag lines out of bounds to delete<br><br>
                <button class="btn-ui btn-action" onclick="openForgeModal()">
                    <i class="bi bi-collection"></i> Pick Map Run / Frame
                </button>
            </div>
        </div>
    </div>
</div>

<!-- FORGE & MAP RUN PICKER MODAL -->
<div class="compose-modal-backdrop" id="ffBackdrop" onmousedown="if(event.target===this)closeForgeModal()">
    <div class="compose-modal" id="ffModal">
        <div class="cm-handle" onclick="closeForgeModal()"><div class="cm-handle-bar"></div></div>
        <div class="cm-header">
            <div class="cm-title"><i class="bi bi-funnel"></i> Pick Map Run / Frame</div>
            <div style="display:flex; gap:6px; align-items:center;">
                <button class="pl-btn pl-btn-amber" id="useCustomBatchBtn" style="display:none; padding:4px 8px; font-size:0.68rem;" onclick="applyCustomSelectedBatch()">
                    Load (<span id="customBatchCount">0</span>)
                </button>
                <button class="cm-close-btn" onclick="closeForgeModal()">✕</button>
            </div>
        </div>

        <!-- Active Filters Bar -->
        <div class="forge-filters-bar" id="ffActiveFilters">
            <div style="font-size:0.7rem; color:var(--pl-text-dim); font-style:italic;">No active filters.</div>
        </div>

        <div class="cm-body">
            <!-- Sidebar Tabs -->
            <div class="forge-sidebar">
                <button class="forge-sidebar-btn active" data-tab="map_runs_list" onclick="switchForgeTab('map_runs_list')">📦 Runs</button>
                <hr style="border-color:var(--pl-border); margin:4px 0;">
                <button class="forge-sidebar-btn" data-tab="fuzz" onclick="switchForgeTab('fuzz')">🧩 Fuzz</button>
                <button class="forge-sidebar-btn" data-tab="doc" onclick="switchForgeTab('doc')">📜 Doc</button>
                <button class="forge-sidebar-btn" data-tab="kg" onclick="switchForgeTab('kg')">🌳 KG</button>
                <button class="forge-sidebar-btn" data-tab="seq" onclick="switchForgeTab('seq')">🎬 Seq</button>
                <button class="forge-sidebar-btn" data-tab="storyboard" onclick="switchForgeTab('storyboard')">🖼️ Board</button>
                <button class="forge-sidebar-btn" data-tab="map_run" onclick="switchForgeTab('map_run')">🗺️ Run</button>
                <button class="forge-sidebar-btn" data-tab="vector" onclick="switchForgeTab('vector')">🔍 Semantic</button>
                <button class="forge-sidebar-btn" data-tab="id" onclick="switchForgeTab('id')">🔢 ID/Text</button>
                <hr style="border-color:var(--pl-border); margin:4px 0;">
                <button class="forge-sidebar-btn" data-tab="results" onclick="switchForgeTab('results')" style="color:var(--pl-amber); font-weight:bold;">▶ Results</button>
            </div>

            <!-- Content Area -->
            <div class="forge-content">
                <!-- MAP RUNS DIRECT PICKER -->
                <div class="forge-tab-pane active" id="pane-map_runs_list">
                    <div style="display:flex; gap:6px; align-items:center;">
                        <input type="text" id="mrSearchInput" class="su-input" placeholder="Filter map runs by ID, note, or entity..." oninput="debounceMapRunsSearch(this.value)">
                        <button class="pl-btn pl-btn-secondary" onclick="loadMapRunsList(1)">↻</button>
                    </div>
                    <div style="font-size:0.7rem; color:var(--pl-text-dim);" id="mrListMeta">Loading map runs...</div>
                    <div class="mr-list" id="mrListContainer"></div>
                    <div id="mrPagination" style="display:none; justify-content:space-between; align-items:center; margin-top:8px;">
                        <button class="pl-btn pl-btn-secondary" id="mrPrevBtn" onclick="loadMapRunsList(mrCurrentPage - 1)">« Prev</button>
                        <span style="font-size:0.75rem; color:var(--pl-text-dim);" id="mrPageLabel">Page 1</span>
                        <button class="pl-btn pl-btn-secondary" id="mrNextBtn" onclick="loadMapRunsList(mrCurrentPage + 1)">Next »</button>
                    </div>
                </div>

                <!-- FUZZ -->
                <div class="forge-tab-pane" id="pane-fuzz">
                    <label class="ff-label">Fuzz Concept</label>
                    <input type="text" id="ffSearch-fuzz" class="su-input" placeholder="Search fuzz..." oninput="ffDebounceSearch('fuzz', this.value)">
                    <div class="ff-dropdown" id="ffDrop-fuzz"></div>
                </div>
                <!-- DOC -->
                <div class="forge-tab-pane" id="pane-doc">
                    <label class="ff-label">Lore Document</label>
                    <input type="text" id="ffSearch-doc" class="su-input" placeholder="Search docs..." oninput="ffDebounceSearch('doc', this.value)">
                    <div class="ff-dropdown" id="ffDrop-doc"></div>
                </div>
                <!-- KG -->
                <div class="forge-tab-pane" id="pane-kg">
                    <label class="ff-label">KG Node</label>
                    <input type="text" id="ffSearch-kg" class="su-input" placeholder="Search KG nodes..." oninput="ffDebounceSearch('kg', this.value)">
                    <div class="ff-dropdown" id="ffDrop-kg"></div>
                </div>
                <!-- SEQ -->
                <div class="forge-tab-pane" id="pane-seq">
                    <label class="ff-label">Narrative Sequence</label>
                    <input type="text" id="ffSearch-seq" class="su-input" placeholder="Search sequences..." onfocus="ffDebounceSearch('seq', this.value)" oninput="ffDebounceSearch('seq', this.value)">
                    <div class="ff-dropdown" id="ffDrop-seq"></div>
                </div>
                <!-- STORYBOARD -->
                <div class="forge-tab-pane" id="pane-storyboard">
                    <label class="ff-label">Storyboard</label>
                    <input type="text" id="ffSearch-storyboard" class="su-input" placeholder="Search storyboards..." onfocus="ffDebounceSearch('storyboard', this.value)" oninput="ffDebounceSearch('storyboard', this.value)">
                    <div class="ff-dropdown" id="ffDrop-storyboard"></div>
                </div>
                <!-- MAP RUN FILTER -->
                <div class="forge-tab-pane" id="pane-map_run">
                    <label class="ff-label">Filter by Map Run</label>
                    <input type="text" id="ffSearch-map_run" class="su-input" placeholder="Search map runs..." onfocus="ffDebounceSearch('map_run', this.value)" oninput="ffDebounceSearch('map_run', this.value)">
                    <div class="ff-dropdown" id="ffDrop-map_run"></div>
                </div>
                <!-- VECTOR -->
                <div class="forge-tab-pane" id="pane-vector">
                    <label class="ff-label">Semantic / Vector Search</label>
                    <textarea id="ffSearch-vector" class="su-input" style="height:80px; resize:none; margin-bottom:8px;" placeholder="Describe visually..."></textarea>
                    <button class="pl-btn pl-btn-teal" style="width:100%;" onclick="ffApplyVector()">Apply Semantic</button>
                </div>
                <!-- TEXT/ID -->
                <div class="forge-tab-pane" id="pane-id">
                    <label class="ff-label">Text Search</label>
                    <input type="text" id="ffSearch-text" class="su-input" placeholder="Name or description...">
                    <label class="ff-label" style="margin-top:12px;">Sketch ID</label>
                    <input type="number" id="ffSearch-sketchId" class="su-input" placeholder="e.g. 1042">
                    <label class="ff-label" style="margin-top:12px;">Frame ID</label>
                    <input type="number" id="ffSearch-frameId" class="su-input" placeholder="e.g. 5503">
                    <button class="pl-btn pl-btn-teal" style="margin-top:12px; width:100%;" onclick="ffApplyTextId()">Apply Text/ID</button>
                </div>
                <!-- RESULTS (Grid) -->
                <div class="forge-tab-pane" id="pane-results">
                    <div id="ffMapRunBanner" style="display:none; background:rgba(58,181,200,0.1); border:1px solid rgba(58,181,200,0.35); border-radius:4px; padding:6px 8px; justify-content:space-between; align-items:center; gap:8px;">
                        <span style="font-size:0.72rem; color:var(--pl-teal);" id="ffMapRunBannerText">Map Run</span>
                        <button class="pl-btn pl-btn-teal" style="padding:4px 8px; font-size:0.68rem;" onclick="loadActiveForgeMapRun()">Batch Load Run</button>
                    </div>

                    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:4px;">
                        <span style="font-size:0.72rem; color:var(--pl-text-dim);" id="ffResultMeta">Tap ✓ to load frame &amp; its map run, or □ to multi-select.</span>
                        <button class="pl-btn pl-btn-secondary" style="padding:4px 8px; font-size:0.65rem;" onclick="runForgeSearch(ffCurrentPage)">↻</button>
                    </div>

                    <div class="ff-result-grid" id="ffResultGrid"></div>

                    <div id="ffPagination" style="display:none; justify-content:space-between; align-items:center; margin-top:12px;">
                        <button class="pl-btn pl-btn-secondary" id="ffPrevBtn" onclick="runForgeSearch(ffCurrentPage - 1)">« Prev</button>
                        <span style="font-size:0.75rem; color:var(--pl-text-dim);" id="ffPageLabel">Page 1</span>
                        <button class="pl-btn pl-btn-secondary" id="ffNextBtn" onclick="runForgeSearch(ffCurrentPage + 1)">Next »</button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- BATCH FRAMES DRAWER MODAL -->
<div class="compose-modal-backdrop" id="batchDrawerBackdrop" onmousedown="if(event.target===this)closeBatchDrawer()">
    <div class="compose-modal" style="height:70vh; height:70dvh;">
        <div class="cm-handle" onclick="closeBatchDrawer()"><div class="cm-handle-bar"></div></div>
        <div class="cm-header">
            <div class="cm-title"><i class="bi bi-layers"></i> Batch Frames (<span id="drawerCountLabel">0</span>)</div>
            <div style="display:flex; gap:6px; align-items:center;">
                <button class="mini-btn" onclick="toggleAllBatchFrames(true)">All</button>
                <button class="mini-btn" onclick="toggleAllBatchFrames(false)">None</button>
                <button class="cm-close-btn" onclick="closeBatchDrawer()">✕</button>
            </div>
        </div>
        <div class="forge-content">
            <div style="font-size:0.72rem; color:var(--pl-text-dim); margin-bottom:8px;">
                Tap ✓ on any frame to preview it on the canvas with your current crop guides. Tap □ to include/exclude it from the batch.
            </div>
            <div class="ff-result-grid" id="batchDrawerGrid"></div>
        </div>
    </div>
</div>

<!-- Loading -->
<div class="loading-overlay" id="loadingOverlay">
    <div class="spinner"></div>
    <div id="loadingText">Cropping Batch...</div>
</div>

<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="/js/toast.js"></script>

<!-- PhotoSwipe Lightbox Module -->
<script type="module">
    import PhotoSwipeLightbox from 'https://cdn.jsdelivr.net/npm/photoswipe@5/dist/photoswipe-lightbox.esm.js';
    window.forgeLightbox = null;
    window.initForgeLightbox = () => {
        if (window.forgeLightbox) window.forgeLightbox.destroy();
        window.forgeLightbox = new PhotoSwipeLightbox({
            gallery: '#ffResultGrid',
            children: 'a.ff-pswp-item',
            pswpModule: () => import('https://cdn.jsdelivr.net/npm/photoswipe@5/dist/photoswipe.esm.js'),
            initialZoomLevel: 'fit',
            secondaryZoomLevel: 1
        });
        window.forgeLightbox.init();
    };
</script>

<script>
// --- Batch & Editor State ---
const MAX_GUIDES_PER_AXIS = 2;

let batchFrames = [];          // [{ id, map_run_id, name, filename, entity_type, entity_id, ... }]
let includedFrameIds = new Set();
let sourceMapRun = null;       // { id, entity_type, note } | null
let exampleIndex = 0;

let currentFrame = null;       // frame id currently shown on canvas
let imgNaturalWidth = 0;
let imgNaturalHeight = 0;
let scaleRatio = 1;
let guides = { h: [], v: [] }; // original pixel coordinates on the current preview image

// Custom multi-select in Filter Forge
let customSelectedIds = new Set();

const imgWrap = document.getElementById('imgWrap');
const sourceImg = document.getElementById('sourceImg');
const rulerH = document.getElementById('rulerH');
const rulerV = document.getElementById('rulerV');
const canvasArea = document.getElementById('canvasArea');

function drawRulers() {
    rulerH.style.backgroundImage = 'repeating-linear-gradient(to right, transparent, transparent 49px, #555 49px, #555 50px)';
    rulerV.style.backgroundImage = 'repeating-linear-gradient(to bottom, transparent, transparent 49px, #555 49px, #555 50px)';
}
drawRulers();

// --- Map Runs Direct List ---
let mrCurrentPage = 1;
let mrTotalPages = 1;
let mrDebounceTimer = null;

function debounceMapRunsSearch() {
    clearTimeout(mrDebounceTimer);
    mrDebounceTimer = setTimeout(() => loadMapRunsList(1), 250);
}

function loadMapRunsList(page = 1) {
    mrCurrentPage = page;
    const q = document.getElementById('mrSearchInput').value.trim();
    const container = document.getElementById('mrListContainer');
    const metaEl = document.getElementById('mrListMeta');

    container.innerHTML = '<div style="text-align:center; padding:16px; color:var(--pl-text-dim); font-size:0.8rem;">Loading map runs...</div>';

    fetch(`batch_crop_api.php?action=list_map_runs&page=${page}&per_page=15&q=${encodeURIComponent(q)}`)
        .then(r => r.json())
        .then(res => {
            if (!res.success) {
                container.innerHTML = `<div style="color:#ef4444; font-size:0.8rem;">${res.message || 'Failed loading map runs'}</div>`;
                return;
            }
            mrTotalPages = res.meta.pages || 1;
            metaEl.textContent = `${res.meta.total} map runs available. Tap one to load its batch.`;

            if (!res.data.length) {
                container.innerHTML = '<div style="text-align:center; padding:16px; color:var(--pl-text-dim); font-size:0.8rem;">No map runs found.</div>';
                document.getElementById('mrPagination').style.display = 'none';
                return;
            }

            container.innerHTML = res.data.map(mr => {
                const thumb = mr.sample_filename || '';
                const note = escapeHtml(mr.note || `Map Run #${mr.id}`);
                const ent = escapeHtml(mr.entity_type || 'sketches');
                return `
                    <div class="mr-card" onclick="loadMapRun(${mr.id})">
                        <img class="mr-thumb" src="${escapeHtml(thumb)}" loading="lazy" alt="">
                        <div class="mr-info">
                            <div class="mr-title">#${mr.id} · ${note}</div>
                            <div class="mr-meta">${ent} · ${mr.frame_count} frame${mr.frame_count === 1 ? '' : 's'} · ${escapeHtml((mr.created_at || '').slice(0, 16))}</div>
                        </div>
                        <i class="bi bi-chevron-right" style="color:var(--pl-text-dim);"></i>
                    </div>
                `;
            }).join('');

            if (mrTotalPages > 1) {
                document.getElementById('mrPagination').style.display = 'flex';
                document.getElementById('mrPageLabel').textContent = `Page ${page} of ${mrTotalPages}`;
                document.getElementById('mrPrevBtn').disabled = page <= 1;
                document.getElementById('mrNextBtn').disabled = page >= mrTotalPages;
            } else {
                document.getElementById('mrPagination').style.display = 'none';
            }
        })
        .catch(() => {
            container.innerHTML = '<div style="color:#ef4444; font-size:0.8rem;">Network error loading map runs.</div>';
        });
}

// --- Filter Forge State & Logic ---
let ffState = {
    fuzz: [], doc: null, kg: null, seq: null, storyboard: null, map_run: null,
    vectorText: '', textSearch: [], sketchId: '', frameId: ''
};
let ffCurrentPage = 1;
let ffTotalPages = 1;
let ffDebounceTimer;

function openForgeModal() {
    document.getElementById('ffBackdrop').classList.add('active');
    if (document.getElementById('mrListContainer').innerHTML === '') {
        loadMapRunsList(1);
    }
}

function closeForgeModal() {
    document.getElementById('ffBackdrop').classList.remove('active');
}

function switchForgeTab(tabId) {
    document.querySelectorAll('#ffModal .forge-sidebar-btn').forEach(b => b.classList.remove('active'));
    const btn = document.querySelector(`#ffModal .forge-sidebar-btn[data-tab="${tabId}"]`);
    if (btn) btn.classList.add('active');

    document.querySelectorAll('#ffModal .forge-tab-pane').forEach(p => p.classList.remove('active'));
    const pane = document.getElementById(`pane-${tabId}`);
    if (pane) pane.classList.add('active');

    if (tabId === 'results') runForgeSearch(1);
    if (tabId === 'map_runs_list' && document.getElementById('mrListContainer').innerHTML === '') {
        loadMapRunsList(1);
    }
}

function ffDebounceSearch(slot, q) {
    clearTimeout(ffDebounceTimer);
    ffDebounceTimer = setTimeout(() => {
        const dd = document.getElementById(`ffDrop-${slot}`);
        if (!q && !['storyboard', 'map_run', 'seq'].includes(slot)) { dd.classList.remove('open'); return; }

        dd.innerHTML = '<div style="padding:8px 10px; font-size:0.75rem; color:var(--pl-text-dim);">Searching...</div>';
        dd.classList.add('open');

        const url = `narseq_filter_forge_api.php?action=list_filter_options&mode=${slot}&q=${encodeURIComponent(q || '')}&entity_type=sketches`;

        fetch(url)
            .then(r => r.json())
            .then(res => {
                if (res.status !== 'success' || !res.data || !res.data.length) {
                    dd.innerHTML = '<div style="padding: 8px 10px; font-size: 0.75rem; color: var(--pl-text-dim);">No results</div>';
                    return;
                }
                dd.innerHTML = res.data.map(item => {
                    const safe = JSON.stringify(item).replace(/"/g, '&quot;');
                    return `<div class="ff-dropdown-item" onclick="ffSelectItem('${slot}', ${safe})">
                        <div style="display:flex; flex-direction:column; flex:1; min-width:0; padding-right:8px;">
                            <span style="white-space:nowrap; overflow:hidden; text-overflow:ellipsis; font-weight:500;">${escapeHtml(item.label)}</span>
                            <span style="font-size:0.65rem; color:var(--pl-text-dim); margin-top:2px;">${escapeHtml(item.meta || '')}</span>
                        </div>
                    </div>`;
                }).join('');
            })
            .catch(() => {
                dd.innerHTML = '<div style="padding: 8px 10px; font-size: 0.75rem; color: #ef4444;">Error searching</div>';
            });
    }, 300);
}

function ffSelectItem(slot, item) {
    if (slot === 'fuzz') {
        if (!ffState.fuzz.some(f => f.id === item.id)) ffState.fuzz.push(item);
    } else {
        ffState[slot] = item;
    }
    document.getElementById(`ffSearch-${slot}`).value = '';
    document.getElementById(`ffDrop-${slot}`).classList.remove('open');
    renderActiveFilters();
    switchForgeTab('results');
}

function ffApplyVector() {
    ffState.vectorText = document.getElementById('ffSearch-vector').value.trim();
    renderActiveFilters();
    switchForgeTab('results');
}

function ffApplyTextId() {
    const txt = document.getElementById('ffSearch-text').value.trim();
    if (txt && !ffState.textSearch.includes(txt)) ffState.textSearch.push(txt);
    document.getElementById('ffSearch-text').value = '';

    ffState.sketchId = document.getElementById('ffSearch-sketchId').value.trim();
    ffState.frameId = document.getElementById('ffSearch-frameId').value.trim();

    renderActiveFilters();
    switchForgeTab('results');
}

function removeFfFilter(key, index = null) {
    if (key === 'fuzz' || key === 'textSearch') {
        if (index !== null) ffState[key].splice(index, 1);
        else ffState[key] = [];
    } else if (['vectorText', 'sketchId', 'frameId'].includes(key)) {
        ffState[key] = '';
        const el = document.getElementById(`ffSearch-${key.replace('vectorText','vector')}`);
        if (el) el.value = '';
    } else {
        ffState[key] = null;
    }
    renderActiveFilters();
    runForgeSearch(1);
}

function renderActiveFilters() {
    const bar = document.getElementById('ffActiveFilters');
    bar.innerHTML = '';
    const labels = {
        fuzz: 'Fuzz', doc: 'Doc', kg: 'KG', seq: 'Seq', storyboard: 'Board', map_run: 'Run',
        vectorText: 'Semantic', textSearch: 'Text', sketchId: 'Sketch', frameId: 'Frame'
    };

    let hasAny = false;
    for (const [k, v] of Object.entries(ffState)) {
        if (Array.isArray(v)) {
            v.forEach((item, idx) => {
                hasAny = true;
                const display = (k === 'textSearch') ? item : item.label;
                bar.innerHTML += `<div class="forge-pill">${labels[k]}: ${escapeHtml(display)} <span class="forge-pill-close" onclick="removeFfFilter('${k}', ${idx})">×</span></div>`;
            });
        } else if (v && (typeof v === 'object' ? v.id : v.toString().length > 0)) {
            hasAny = true;
            const display = typeof v === 'object' ? v.label : v;
            bar.innerHTML += `<div class="forge-pill">${labels[k]}: ${escapeHtml(display)} <span class="forge-pill-close" onclick="removeFfFilter('${k}')">×</span></div>`;
        }
    }
    if (!hasAny) {
        bar.innerHTML = '<div style="font-size:0.7rem; color:var(--pl-text-dim); font-style:italic;">No active filters.</div>';
    }
}

function runForgeSearch(page) {
    ffCurrentPage = page;
    const p = new URLSearchParams();
    p.set('action', 'list_frames');
    p.set('entity_type', 'sketches');
    p.set('filter_mode', 'intersection');
    p.set('per_page', '12');
    p.set('page', page);

    let hasFilter = false;
    if (ffState.fuzz.length > 0) { ffState.fuzz.forEach(f => p.append('fuzz_id[]', f.id)); hasFilter = true; }
    if (ffState.textSearch.length > 0) { ffState.textSearch.forEach(t => p.append('search[]', t)); hasFilter = true; }
    if (ffState.doc) { p.set('doc_id', ffState.doc.id); hasFilter = true; }
    if (ffState.kg) { p.set('kg_node_id', ffState.kg.id); hasFilter = true; }
    if (ffState.seq) { p.set('seq_id', ffState.seq.id); hasFilter = true; }
    if (ffState.storyboard) { p.set('storyboard_id', ffState.storyboard.id); hasFilter = true; }
    if (ffState.map_run) { p.set('map_run_id', ffState.map_run.id); hasFilter = true; }
    if (ffState.vectorText) { p.set('vector_text', ffState.vectorText); hasFilter = true; }
    if (ffState.sketchId) { p.set('entity_id', ffState.sketchId); hasFilter = true; }
    if (ffState.frameId) { p.set('frame_id', ffState.frameId); hasFilter = true; }

    if (!hasFilter) {
        p.set('sort', 'newest');
        p.set('sort_by', 'id');
        p.set('sort_order', 'desc');
    }

    const mrBanner = document.getElementById('ffMapRunBanner');
    if (ffState.map_run && ffState.map_run.id) {
        mrBanner.style.display = 'flex';
        document.getElementById('ffMapRunBannerText').textContent = `Map Run: ${ffState.map_run.label}`;
    } else {
        mrBanner.style.display = 'none';
    }

    const grid = document.getElementById('ffResultGrid');
    grid.innerHTML = '<div class="forge-result-empty">Searching Forge...</div>';
    document.getElementById('ffPagination').style.display = 'none';

    fetch('narseq_filter_forge_api.php?' + p.toString())
        .then(r => r.json())
        .then(res => {
            if (res.status !== 'success') {
                grid.innerHTML = `<div class="forge-result-empty">Error: ${escapeHtml(res.message)}</div>`;
                return;
            }

            ffTotalPages = res.meta.pages;
            document.getElementById('ffResultMeta').textContent = `${res.meta.total} frames · ✓ loads run · □ multi-select`;

            if (!res.data.length) {
                grid.innerHTML = '<div class="forge-result-empty">No results found.</div>';
                return;
            }

            grid.innerHTML = res.data.map(row => {
                const fid = Number(row.frame_id);
                const isSel = customSelectedIds.has(fid);
                const safeFile = escapeHtml(row.filename);
                return `
                <div class="ff-result-card ${isSel ? 'is-selected' : ''}" data-frame-id="${fid}">
                    <div class="ff-check-indicator" title="Toggle in custom batch" onclick="event.preventDefault(); event.stopPropagation(); toggleCustomSelect(${fid}, this.parentElement)">
                        <i class="bi ${isSel ? 'bi-check-square-fill' : 'bi-square'}"></i>
                    </div>
                    <div class="ff-select-indicator" title="Load Frame &amp; its Map Run" onclick="event.preventDefault(); event.stopPropagation(); loadFrameContext(${fid})">
                        <i class="bi bi-check-lg"></i>
                    </div>
                    <a href="${safeFile}" class="ff-pswp-item" data-pswp-width="1024" data-pswp-height="1024" target="_blank">
                        <img src="${safeFile}" loading="lazy" onload="this.parentElement.dataset.pswpWidth = this.naturalWidth; this.parentElement.dataset.pswpHeight = this.naturalHeight;">
                    </a>
                    <div class="ff-result-label">${escapeHtml(row.entity_name || row.frame_name || ('#' + fid))}</div>
                </div>
            `}).join('');

            if (ffTotalPages > 1) {
                document.getElementById('ffPagination').style.display = 'flex';
                document.getElementById('ffPageLabel').innerHTML = `
                    <div style="display:flex; align-items:center; gap:4px;">
                        Pg <input type="number" value="${page}" min="1" max="${ffTotalPages}"
                            style="width:40px; background:var(--pl-bg); color:var(--pl-text); border:1px solid var(--pl-border); border-radius:4px; text-align:center; padding:2px; font-size:0.75rem; font-family:'Space Mono', monospace;"
                            onchange="if(this.value) runForgeSearch(parseInt(this.value))">
                        of ${ffTotalPages}
                    </div>
                `;
                document.getElementById('ffPrevBtn').disabled = (page <= 1);
                document.getElementById('ffNextBtn').disabled = (page >= ffTotalPages);
            }

            if (window.initForgeLightbox) window.initForgeLightbox();
        })
        .catch(() => {
            grid.innerHTML = '<div class="forge-result-empty">Network error.</div>';
        });
}

function toggleCustomSelect(frameId, cardEl) {
    if (customSelectedIds.has(frameId)) {
        customSelectedIds.delete(frameId);
        cardEl.classList.remove('is-selected');
        cardEl.querySelector('.ff-check-indicator i').className = 'bi bi-square';
    } else {
        customSelectedIds.add(frameId);
        cardEl.classList.add('is-selected');
        cardEl.querySelector('.ff-check-indicator i').className = 'bi bi-check-square-fill';
    }
    const btn = document.getElementById('useCustomBatchBtn');
    const cnt = document.getElementById('customBatchCount');
    cnt.textContent = customSelectedIds.size;
    btn.style.display = customSelectedIds.size > 0 ? 'inline-block' : 'none';
}

function applyCustomSelectedBatch() {
    if (!customSelectedIds.size) return;
    const ids = Array.from(customSelectedIds);
    fetch('batch_crop_api.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'get_frames_by_ids', frame_ids: ids })
    })
    .then(r => r.json())
    .then(res => {
        if (!res.success || !res.frames || !res.frames.length) {
            Toast.show(res.message || 'Could not load selected frames', 'error');
            return;
        }
        setBatchContext(null, res.frames, res.frames[0].id);
        closeForgeModal();
    })
    .catch(() => Toast.show('Network error loading selection', 'error'));
}

function loadActiveForgeMapRun() {
    if (ffState.map_run && ffState.map_run.id) {
        loadMapRun(ffState.map_run.id);
    }
}

// --- Load Map Run or Frame Context ---
function loadMapRun(mapRunId) {
    fetch(`batch_crop_api.php?action=get_map_run_frames&map_run_id=${encodeURIComponent(mapRunId)}`)
        .then(r => r.json())
        .then(res => {
            if (!res.success || !res.frames || !res.frames.length) {
                Toast.show(res.message || 'No frames found in map run', 'error');
                return;
            }
            setBatchContext(res.map_run, res.frames, res.frames[0].id);
            closeForgeModal();
        })
        .catch(() => Toast.show('Network error loading map run', 'error'));
}

function loadFrameContext(frameId) {
    fetch(`batch_crop_api.php?action=get_frame_context&frame_id=${encodeURIComponent(frameId)}`)
        .then(r => r.json())
        .then(res => {
            if (!res.success || !res.frames || !res.frames.length) {
                Toast.show(res.message || 'Frame not found', 'error');
                return;
            }
            setBatchContext(res.map_run, res.frames, res.frame.id);
            closeForgeModal();
        })
        .catch(() => Toast.show('Network error loading frame context', 'error'));
}

function setBatchContext(mapRun, frames, initialFrameId) {
    sourceMapRun = mapRun || null;
    batchFrames = frames || [];
    includedFrameIds = new Set(batchFrames.map(f => Number(f.id)));

    let idx = batchFrames.findIndex(f => Number(f.id) === Number(initialFrameId));
    exampleIndex = idx >= 0 ? idx : 0;

    document.getElementById('batchBar').classList.add('active');
    updateBatchBarUI();

    if (batchFrames.length > 0) {
        displayExampleFrame(batchFrames[exampleIndex], true);
    }
}

function updateBatchBarUI() {
    const sourceBadge = document.getElementById('batchSourceBadge');
    if (sourceMapRun && sourceMapRun.id) {
        sourceBadge.textContent = `Run #${sourceMapRun.id} (${sourceMapRun.entity_type || 'sketches'})`;
    } else {
        sourceBadge.textContent = batchFrames.length > 1 ? 'Custom Batch' : 'Single Frame';
    }

    document.getElementById('exampleCounter').textContent = `${exampleIndex + 1}/${batchFrames.length}`;
    document.getElementById('prevExBtn').disabled = batchFrames.length <= 1;
    document.getElementById('nextExBtn').disabled = batchFrames.length <= 1;

    const activeCount = includedFrameIds.size;
    document.getElementById('activeCountLabel').textContent = `${activeCount}/${batchFrames.length}`;
    document.getElementById('cropBtnLabel').textContent = activeCount > 1 ? `Crop (${activeCount})` : 'Crop';
    updateCropReadiness();
}

function stepExample(delta) {
    if (batchFrames.length <= 1) return;
    exampleIndex = (exampleIndex + delta + batchFrames.length) % batchFrames.length;
    updateBatchBarUI();
    displayExampleFrame(batchFrames[exampleIndex], false);
}

function displayExampleFrame(frameObj, resetGuides) {
    if (!frameObj) return;
    document.getElementById('instructionText').style.display = 'none';
    imgWrap.style.display = 'block';

    currentFrame = Number(frameObj.id);
    const prevW = imgNaturalWidth;
    const prevH = imgNaturalHeight;

    sourceImg.onload = () => {
        imgNaturalWidth = sourceImg.naturalWidth;
        imgNaturalHeight = sourceImg.naturalHeight;

        if (resetGuides) {
            clearGuides();
        } else if (prevW > 0 && prevH > 0 && (prevW !== imgNaturalWidth || prevH !== imgNaturalHeight)) {
            // Preserve proportional guide placement when switching to an example frame of different resolution
            guides.h = guides.h.map(y => Math.max(1, Math.min(imgNaturalHeight - 1, (y / prevH) * imgNaturalHeight)));
            guides.v = guides.v.map(x => Math.max(1, Math.min(imgNaturalWidth - 1, (x / prevW) * imgNaturalWidth)));
        }
        updateScale();
    };
    sourceImg.src = frameObj.filename;
}

// --- Batch Drawer ---
function openBatchDrawer() {
    renderBatchDrawer();
    document.getElementById('batchDrawerBackdrop').classList.add('active');
}

function closeBatchDrawer() {
    document.getElementById('batchDrawerBackdrop').classList.remove('active');
}

function renderBatchDrawer() {
    document.getElementById('drawerCountLabel').textContent = `${includedFrameIds.size}/${batchFrames.length}`;
    const grid = document.getElementById('batchDrawerGrid');
    grid.innerHTML = batchFrames.map((f, idx) => {
        const fid = Number(f.id);
        const isInc = includedFrameIds.has(fid);
        const isPrev = idx === exampleIndex;
        return `
            <div class="ff-result-card ${isInc ? 'is-selected' : ''} ${isPrev ? 'is-preview' : ''}">
                <div class="ff-check-indicator" title="Include/Exclude in batch" onclick="toggleFrameIncluded(${fid})">
                    <i class="bi ${isInc ? 'bi-check-square-fill' : 'bi-square'}"></i>
                </div>
                <div class="ff-select-indicator" title="Preview on canvas" onclick="selectDrawerExample(${idx})">
                    <i class="bi bi-eye"></i>
                </div>
                <img src="${escapeHtml(f.filename)}" loading="lazy" onclick="selectDrawerExample(${idx})" style="cursor:pointer;">
                <div class="ff-result-label">#${fid} ${escapeHtml(f.name || '')}</div>
            </div>
        `;
    }).join('');
}

function toggleFrameIncluded(frameId) {
    if (includedFrameIds.has(frameId)) includedFrameIds.delete(frameId);
    else includedFrameIds.add(frameId);
    updateBatchBarUI();
    renderBatchDrawer();
}

function toggleAllBatchFrames(state) {
    if (state) includedFrameIds = new Set(batchFrames.map(f => Number(f.id)));
    else includedFrameIds.clear();
    updateBatchBarUI();
    renderBatchDrawer();
}

function selectDrawerExample(idx) {
    exampleIndex = idx;
    updateBatchBarUI();
    displayExampleFrame(batchFrames[exampleIndex], false);
    closeBatchDrawer();
}

// --- Scaling & ResizeObserver ---
function updateScale() {
    if (!imgNaturalWidth || !imgNaturalHeight) return;
    const padding = 48;
    const viewW = Math.max(100, canvasArea.clientWidth - padding);
    const viewH = Math.max(100, canvasArea.clientHeight - padding);

    const ratioW = viewW / imgNaturalWidth;
    const ratioH = viewH / imgNaturalHeight;
    scaleRatio = Math.min(ratioW, ratioH, 1);

    imgWrap.style.width = (imgNaturalWidth * scaleRatio) + 'px';
    imgWrap.style.height = (imgNaturalHeight * scaleRatio) + 'px';

    renderGuides();
}

window.addEventListener('resize', updateScale);
if (typeof ResizeObserver !== 'undefined') {
    new ResizeObserver(updateScale).observe(canvasArea);
}

// --- Guide Logic (Strictly Max 2 H & Max 2 V) ---
function clearGuides() {
    guides = { h: [], v: [] };
    renderGuides();
}

function setDefaultInsetGuides() {
    if (!imgNaturalWidth || !imgNaturalHeight) return;
    guides.v = [Math.round(imgNaturalWidth * 0.1), Math.round(imgNaturalWidth * 0.9)];
    guides.h = [Math.round(imgNaturalHeight * 0.1), Math.round(imgNaturalHeight * 0.9)];
    renderGuides();
}

function addOrMoveNearestGuide(type, origPx) {
    const maxDim = type === 'v' ? imgNaturalWidth : imgNaturalHeight;
    origPx = Math.max(1, Math.min(origPx, maxDim - 1));

    if (guides[type].length < MAX_GUIDES_PER_AXIS) {
        guides[type].push(origPx);
    } else {
        // Move the nearest existing marker on this axis
        const d0 = Math.abs(guides[type][0] - origPx);
        const d1 = Math.abs(guides[type][1] - origPx);
        guides[type][d0 <= d1 ? 0 : 1] = origPx;
    }
    renderGuides();
}

function removeGuide(type, index) {
    guides[type].splice(index, 1);
    renderGuides();
}

function getCentralCropBox() {
    const hSorted = [...guides.h].sort((a, b) => a - b);
    const vSorted = [...guides.v].sort((a, b) => a - b);

    const hValid = (hSorted.length === 0 || hSorted.length === 2);
    const vValid = (vSorted.length === 0 || vSorted.length === 2);

    const x1 = vSorted.length === 2 ? Math.round(vSorted[0]) : 0;
    const x2 = vSorted.length === 2 ? Math.round(vSorted[1]) : imgNaturalWidth;
    const y1 = hSorted.length === 2 ? Math.round(hSorted[0]) : 0;
    const y2 = hSorted.length === 2 ? Math.round(hSorted[1]) : imgNaturalHeight;

    const nonZeroArea = (x2 > x1) && (y2 > y1);

    return {
        valid: hValid && vValid && nonZeroArea,
        hCount: hSorted.length,
        vCount: vSorted.length,
        x1, y1, x2, y2
    };
}

function updateCropReadiness() {
    const box = getCentralCropBox();
    const badge = document.getElementById('cropStatusBadge');
    const cropBtn = document.getElementById('cropBtn');

    if (!imgNaturalWidth || includedFrameIds.size === 0) {
        cropBtn.disabled = true;
        badge.textContent = `${box.hCount}/2 H · ${box.vCount}/2 V`;
        return;
    }

    if (box.hCount === 1) {
        badge.textContent = 'Need 2nd H guide';
        cropBtn.disabled = true;
        return;
    }
    if (box.vCount === 1) {
        badge.textContent = 'Need 2nd V guide';
        cropBtn.disabled = true;
        return;
    }
    if (!box.valid) {
        badge.textContent = 'Invalid crop area';
        cropBtn.disabled = true;
        return;
    }

    const w = box.x2 - box.x1;
    const h = box.y2 - box.y1;
    badge.textContent = `${w}×${h}px`;
    cropBtn.disabled = false;
}

function renderCropOverlay() {
    document.querySelectorAll('.crop-shade, .crop-center-frame, .crop-dim-badge').forEach(el => el.remove());
    if (!imgNaturalWidth || !imgNaturalHeight) return;

    const box = getCentralCropBox();
    const sx1 = box.x1 * scaleRatio;
    const sx2 = box.x2 * scaleRatio;
    const sy1 = box.y1 * scaleRatio;
    const sy2 = box.y2 * scaleRatio;
    const totalW = imgNaturalWidth * scaleRatio;
    const totalH = imgNaturalHeight * scaleRatio;

    if (guides.h.length > 0 || guides.v.length > 0) {
        // Top shade
        if (sy1 > 0) addShade(0, 0, totalW, sy1);
        // Bottom shade
        if (sy2 < totalH) addShade(0, sy2, totalW, totalH - sy2);
        // Left shade
        if (sx1 > 0) addShade(0, sy1, sx1, sy2 - sy1);
        // Right shade
        if (sx2 < totalW) addShade(sx2, sy1, totalW - sx2, sy2 - sy1);

        // Central kept box highlight
        const centerBox = document.createElement('div');
        centerBox.className = 'crop-center-frame';
        centerBox.style.left = sx1 + 'px';
        centerBox.style.top = sy1 + 'px';
        centerBox.style.width = Math.max(0, sx2 - sx1) + 'px';
        centerBox.style.height = Math.max(0, sy2 - sy1) + 'px';

        const dimBadge = document.createElement('div');
        dimBadge.className = 'crop-dim-badge';
        dimBadge.textContent = `${box.x2 - box.x1} × ${box.y2 - box.y1}`;
        centerBox.appendChild(dimBadge);

        imgWrap.appendChild(centerBox);
    }
    updateCropReadiness();
}

function addShade(x, y, w, h) {
    if (w <= 0 || h <= 0) return;
    const d = document.createElement('div');
    d.className = 'crop-shade';
    d.style.left = x + 'px';
    d.style.top = y + 'px';
    d.style.width = w + 'px';
    d.style.height = h + 'px';
    imgWrap.appendChild(d);
}

function renderGuides() {
    document.querySelectorAll('.guide, .guide-label').forEach(el => el.remove());
    guides.h.forEach((px, i) => drawGuideDom('h', px, i));
    guides.v.forEach((px, i) => drawGuideDom('v', px, i));
    renderCropOverlay();
}

function drawGuideDom(type, origPx, index) {
    const isV = (type === 'v');
    const scaledPx = origPx * scaleRatio;

    const el = document.createElement('div');
    el.className = `guide guide-${type}`;
    if (isV) el.style.left = scaledPx + 'px';
    else el.style.top = scaledPx + 'px';

    const lbl = document.createElement('div');
    lbl.className = 'guide-label';
    lbl.textContent = Math.round(origPx) + 'px';
    if (isV) { lbl.style.left = (scaledPx + 4) + 'px'; lbl.style.top = '4px'; }
    else { lbl.style.top = (scaledPx + 4) + 'px'; lbl.style.left = '4px'; }

    el.addEventListener('pointerdown', (e) => startDrag(e, type, index, el, lbl));

    imgWrap.appendChild(el);
    imgWrap.appendChild(lbl);
}

// --- Dragging Engine ---
let dragContext = null;

function startDrag(e, type, index, lineEl, lblEl) {
    e.preventDefault(); e.stopPropagation();
    lineEl.setPointerCapture(e.pointerId);
    dragContext = { type, index, lineEl, lblEl, rect: imgWrap.getBoundingClientRect() };

    lineEl.addEventListener('pointermove', onDragMove);
    lineEl.addEventListener('pointerup', onDragEnd);
    lineEl.addEventListener('pointercancel', onDragEnd);
}

function onDragMove(e) {
    if (!dragContext) return;
    const { type, index, lineEl, lblEl, rect } = dragContext;

    const clientPos = type === 'v' ? e.clientX : e.clientY;
    const boundStart = type === 'v' ? rect.left : rect.top;
    const maxPx = type === 'v' ? imgNaturalWidth : imgNaturalHeight;
    let origPx = (clientPos - boundStart) / scaleRatio;

    if (origPx < -50 || origPx > maxPx + 50) {
        lblEl.textContent = 'Drop to delete';
        lblEl.style.background = '#ef4444';
        lineEl.style.opacity = '0.3';
    } else {
        origPx = Math.max(1, Math.min(origPx, maxPx - 1));
        guides[type][index] = origPx;

        const newScaled = origPx * scaleRatio;
        if (type === 'v') {
            lineEl.style.left = newScaled + 'px';
            lblEl.style.left = (newScaled + 4) + 'px';
        } else {
            lineEl.style.top = newScaled + 'px';
            lblEl.style.top = (newScaled + 4) + 'px';
        }

        lblEl.textContent = Math.round(origPx) + 'px';
        lblEl.style.background = 'rgba(58, 181, 200, 0.9)';
        lineEl.style.opacity = '1';
        renderCropOverlay();
    }
}

function onDragEnd(e) {
    if (!dragContext) return;
    const { type, index, lineEl, rect } = dragContext;
    const origPx = ((type === 'v' ? e.clientX : e.clientY) - (type === 'v' ? rect.left : rect.top)) / scaleRatio;
    const maxPx = type === 'v' ? imgNaturalWidth : imgNaturalHeight;

    lineEl.releasePointerCapture(e.pointerId);
    lineEl.removeEventListener('pointermove', onDragMove);
    lineEl.removeEventListener('pointerup', onDragEnd);
    lineEl.removeEventListener('pointercancel', onDragEnd);
    dragContext = null;

    if (origPx < -50 || origPx > maxPx + 50) removeGuide(type, index);
    else renderGuides();
}

// --- Tap / Double Tap Logic ---
let lastTap = 0;
imgWrap.addEventListener('pointerdown', (e) => {
    if (e.target.classList.contains('guide')) return;
    const now = Date.now();
    if (now - lastTap < 300) {
        const rect = imgWrap.getBoundingClientRect();
        const origX = (e.clientX - rect.left) / scaleRatio;
        const origY = (e.clientY - rect.top) / scaleRatio;

        let added = false;
        if (guides.v.length < MAX_GUIDES_PER_AXIS) {
            guides.v.push(Math.max(1, Math.min(origX, imgNaturalWidth - 1)));
            added = true;
        }
        if (guides.h.length < MAX_GUIDES_PER_AXIS) {
            guides.h.push(Math.max(1, Math.min(origY, imgNaturalHeight - 1)));
            added = true;
        }
        if (!added) {
            Toast.show('Max 2 H & 2 V guides reached. Drag existing lines or tap rulers to move nearest.', 'info');
        } else {
            renderGuides();
        }
        lastTap = 0;
    } else {
        lastTap = now;
    }
});

rulerH.addEventListener('pointerdown', (e) => {
    if (!imgNaturalWidth) return;
    const rect = imgWrap.getBoundingClientRect();
    const origX = (e.clientX - rect.left) / scaleRatio;
    if (origX > 0 && origX < imgNaturalWidth) addOrMoveNearestGuide('v', origX);
});

rulerV.addEventListener('pointerdown', (e) => {
    if (!imgNaturalHeight) return;
    const rect = imgWrap.getBoundingClientRect();
    const origY = (e.clientY - rect.top) / scaleRatio;
    if (origY > 0 && origY < imgNaturalHeight) addOrMoveNearestGuide('h', origY);
});

// --- Execution ---
function performBatchCrop() {
    const targetIds = batchFrames
        .map(f => Number(f.id))
        .filter(id => includedFrameIds.has(id));

    if (!targetIds.length) {
        Toast.show('No frames selected in batch.', 'error');
        return;
    }

    const box = getCentralCropBox();
    if (!box.valid) {
        Toast.show('Each active crop axis needs 2 guides (or 0 to keep full span).', 'error');
        return;
    }

    const hg = guides.h.map(v => Math.round(v)).sort((a, b) => a - b);
    const vg = guides.v.map(v => Math.round(v)).sort((a, b) => a - b);

    if (hg.length === 0 && vg.length === 0) {
        if (!confirm(`No crop guides placed. Proceeding will copy all ${targetIds.length} frame(s) uncropped. Continue?`)) return;
    }

    document.getElementById('loadingText').textContent = `Cropping ${targetIds.length} frame${targetIds.length === 1 ? '' : 's'}...`;
    document.getElementById('loadingOverlay').style.display = 'flex';

    fetch('batch_crop_api.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
            action: 'batch_crop',
            frame_ids: targetIds,
            source_map_run_id: sourceMapRun ? Number(sourceMapRun.id) : 0,
            h_guides: hg,
            v_guides: vg,
            ref_width: imgNaturalWidth,
            ref_height: imgNaturalHeight
        })
    })
    .then(r => r.json())
    .then(res => {
        document.getElementById('loadingOverlay').style.display = 'none';
        if (res.success) {
            Toast.show(res.message, 'success');
            setTimeout(() => {
                window.location.href = `view_scrollmagic_map_run.php?map_run_id=${res.map_run_id}`;
            }, 900);
        } else {
            Toast.show(res.message || 'Error processing batch crop.', 'error');
        }
    })
    .catch(e => {
        document.getElementById('loadingOverlay').style.display = 'none';
        Toast.show('Network error.', 'error');
        console.error(e);
    });
}

function escapeHtml(str) {
    return String(str ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

// --- Auto-load from URL query parameters ---
(function initFromQuery() {
    const params = new URLSearchParams(window.location.search);
    const mrId = params.get('map_run_id');
    const fId = params.get('frame_id');
    if (mrId) {
        loadMapRun(mrId);
    } else if (fId) {
        loadFrameContext(fId);
    }
})();
</script>
<?php
$content = ob_get_clean();
$spw->renderLayout($content . ($eruda ?? ''), 'Batch Crop', $spw->getProjectPath() . '/templates/curation.php');
?>