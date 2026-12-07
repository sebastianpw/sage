<?php
// public/swarmish.php
// ─────────────────────────────────────────────────────────────────────────────
// SWARMISH — Split -> Parallel Fan-Out -> Merge Composer & Monitor
// Modeled directly on Splash + Sqlish + WTF design language.
// ─────────────────────────────────────────────────────────────────────────────
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/env_locals.php';

$userId = $_SESSION['user_id'] ?? null;
if (!$userId) { header('Location: /login.php'); exit; }
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=0.8, viewport-fit=cover">
<title>Swarmish — Fan-Out Orchestrator</title>
<link href="https://fonts.googleapis.com/css2?family=Space+Mono:ital,wght@0,400;0,700;1,400&family=Syne:wght@400;600;700;800&display=swap" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
<script>
(function() {
  try {
    var t = localStorage.getItem('spw_theme');
    if (t) document.documentElement.setAttribute('data-theme', t);
  } catch(e) {}
})();
</script>
<style>
:root {
  --bg: #080b10; --surface: #0e1319; --card: #111820; --card-hover: #141e28;
  --border: #1c2535; --border-glow: #2a3a52; --text: #c8d4e8; --text-dim: #5a6a80; --text-bright: #e8f0ff;
  --amber: #f5a623; --green: #22d3a0; --green-dim: rgba(34,211,160,0.1);
  --red: #f05060; --red-dim: rgba(240,80,96,0.1);
  --coral: #f97316; --coral-dim: rgba(249,115,22,0.1); --coral-mid: rgba(249,115,22,0.18); --coral-glow: rgba(249,115,22,0.45);
  --mono: 'Space Mono', 'Fira Mono', monospace; --sans: 'Syne', system-ui, sans-serif;
  --radius: 6px; --radius-lg: 10px;
}
:root[data-theme="light"], html[data-theme="light"] {
  --bg: #f6f8fa; --surface: #e1e4e8; --card: #ffffff; --card-hover: #f3f4f6;
  --border: #d1d5db; --border-glow: #9ca3af; --text: #111827; --text-dim: #4b5563; --text-bright: #000000;
  --amber: #d97706; --green: #059669; --green-dim: rgba(5,150,105,0.1);
  --red: #dc2626; --red-dim: rgba(220,38,38,0.1);
  --coral: #ea580c; --coral-dim: rgba(234,88,12,0.1); --coral-mid: rgba(234,88,12,0.18); --coral-glow: rgba(234,88,12,0.4);
}
*, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
html, body { height: 100%; background: var(--bg); color: var(--text); font-family: var(--sans); font-size: 14px; overflow: hidden; }
::-webkit-scrollbar { width: 4px; height: 4px; }
::-webkit-scrollbar-thumb { background: var(--border-glow); border-radius: 4px; }

.sw-layout { display: flex; flex-direction: column; height: 100vh; height: 100dvh; }
.sw-header { height: 52px; flex-shrink: 0; display: flex; align-items: center; justify-content: space-between; padding: 0 16px; background: var(--surface); border-bottom: 1px solid var(--border); z-index: 100; }
.sw-logo { display: flex; align-items: center; gap: 10px; font-family: var(--mono); font-size: 0.82rem; font-weight: 700; color: var(--coral); letter-spacing: 2px; text-transform: uppercase; }
.sw-logo-icon { width: 28px; height: 28px; background: var(--coral-mid); border: 1px solid var(--coral-glow); border-radius: var(--radius); display: flex; align-items: center; justify-content: center; font-size: 14px; }
.btn-icon-sm { width: 32px; height: 32px; border-radius: var(--radius); border: 1px solid var(--border); background: var(--card); color: var(--text-dim); cursor: pointer; display: flex; align-items: center; justify-content: center; font-size: 14px; text-decoration: none; }
.btn-icon-sm:hover { border-color: var(--coral); color: var(--coral); background: var(--coral-dim); }
.sw-hamburger { display: flex; align-items: center; justify-content: center; width: 36px; height: 36px; border-radius: var(--radius); border: 1px solid var(--border); background: var(--card); color: var(--text-dim); cursor: pointer; flex-shrink: 0; font-size: 16px; }
.sw-hamburger:hover, .sw-hamburger.open { border-color: var(--coral); color: var(--coral); background: var(--coral-dim); }

.sw-flyout { position: fixed; top: 52px; bottom: 0; width: min(300px, 88vw); background: var(--surface); border-right: 1px solid var(--border); z-index: 500; display: flex; flex-direction: column; overflow: hidden; transition: transform 0.28s cubic-bezier(0.25, 1, 0.5, 1); left: 0; transform: translateX(-100%); }
.sw-flyout.open { transform: translateX(0); }
.sw-flyout-backdrop { position: fixed; inset: 52px 0 0 0; background: rgba(0,0,0,0.45); z-index: 499; display: none; backdrop-filter: blur(2px); }
.sw-flyout-backdrop.visible { display: block; }
.flyout-head { padding: 12px 14px 10px; border-bottom: 1px solid var(--border); flex-shrink: 0; display: flex; align-items: center; justify-content: space-between; }
.flyout-head-title { font-family: var(--mono); font-size: 0.65rem; color: var(--coral); text-transform: uppercase; letter-spacing: 2px; }

.left-tabs { display: flex; border-bottom: 1px solid var(--border); flex-shrink: 0; }
.left-tab { flex: 1; padding: 8px 4px; font-family: var(--mono); font-size: 0.65rem; color: var(--text-dim); text-align: center; cursor: pointer; text-transform: uppercase; border-bottom: 2px solid transparent; background: none; border-top: none; border-left: none; border-right: none; }
.left-tab.active { color: var(--coral); border-bottom-color: var(--coral); }
.left-tab-body { flex: 1; overflow: hidden; position: relative; }
.left-tab-content { position: absolute; inset: 0; overflow-y: auto; display: none; padding: 12px; }
.left-tab-content.active { display: block; }

.ctx-group { margin-bottom: 12px; }
.ctx-label { font-family: var(--mono); font-size: 0.62rem; color: var(--text-dim); text-transform: uppercase; letter-spacing: 1px; margin-bottom: 5px; display: block; }
.ctx-textarea, .ctx-input, .ctx-select { width: 100%; background: var(--card); border: 1px solid var(--border); border-radius: var(--radius); color: var(--text); font-family: var(--mono); font-size: 0.73rem; padding: 7px 10px; }
.ctx-textarea { min-height: 60px; resize: vertical; line-height: 1.5; }
.ctx-textarea:focus, .ctx-input:focus, .ctx-select:focus { outline: none; border-color: var(--coral); }
.ctx-select { appearance: none; background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='8' viewBox='0 0 12 8'%3E%3Cpath d='M1 1l5 5 5-5' stroke='%235a6a80' stroke-width='1.5' fill='none' stroke-linecap='round'/%3E%3C/svg%3E"); background-repeat: no-repeat; background-position: right 10px center; padding-right: 28px; }
.hint { font-family: var(--mono); font-size: 0.63rem; color: var(--text-dim); margin-top: 4px; }

.sw-item { display: flex; align-items: flex-start; gap: 8px; padding: 8px 10px; background: var(--card); border: 1px solid var(--border); border-radius: var(--radius); cursor: pointer; font-family: var(--mono); font-size: 0.7rem; margin-bottom: 6px; }
.sw-item:hover, .sw-item.active { border-color: var(--coral); background: var(--coral-dim); }
.sw-item-body { flex: 1; min-width: 0; }
.sw-item-title { color: var(--text); font-weight: 700; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.sw-item-meta { color: var(--text-dim); margin-top: 3px; font-size: 0.62rem; display: flex; gap: 6px; align-items: center; flex-wrap: wrap; }
.status-chip { font-size: 0.58rem; padding: 1px 6px; border-radius: 10px; border: 1px solid var(--border-glow); text-transform: uppercase; font-family: var(--mono); }
.status-chip.pending { color: var(--text-dim); }
.status-chip.running { color: var(--amber); border-color: var(--amber); }
.status-chip.done { color: var(--green); border-color: var(--green); background: var(--green-dim); }
.status-chip.failed, .status-chip.cancelled { color: var(--red); border-color: var(--red); background: var(--red-dim); }

.sw-main { flex: 1; display: flex; flex-direction: column; overflow: hidden; background: var(--bg); }
.sw-feed { flex: 1; overflow-y: auto; padding: 18px; display: flex; flex-direction: column; gap: 14px; }
.empty-state { text-align: center; padding: 36px 16px; color: var(--text-dim); font-family: var(--mono); font-size: 0.78rem; }

.run-header { border-bottom: 1px solid var(--border); padding-bottom: 12px; display: flex; flex-direction: column; gap: 8px; }
.run-title { font-size: 1.15rem; color: var(--coral); font-weight: 700; font-family: var(--sans); }
.run-meta { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; font-family: var(--mono); font-size: 0.72rem; color: var(--text-dim); }

.phase-section { background: var(--card); border: 1px solid var(--border); border-radius: var(--radius); padding: 14px; }
.phase-section-title { font-family: var(--mono); font-size: 0.72rem; color: var(--coral); text-transform: uppercase; letter-spacing: 1.5px; margin-bottom: 10px; display: flex; align-items: center; justify-content: space-between; }

.item-card { background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius); padding: 10px 12px; margin-bottom: 8px; }
.item-card.done { border-left: 3px solid var(--green); }
.item-card.running { border-left: 3px solid var(--amber); }
.item-card.failed { border-left: 3px solid var(--red); }
.item-head { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; font-family: var(--mono); font-size: 0.75rem; }
.item-output-box { margin-top: 8px; background: var(--bg); border: 1px solid var(--border); border-radius: 4px; padding: 8px; font-family: var(--mono); font-size: 0.7rem; max-height: 200px; overflow-y: auto; white-space: pre-wrap; word-break: break-word; color: var(--text); }

.sw-modal-overlay { position: fixed; inset: 0; background: rgba(0,0,0,0.8); z-index: 9999; display: none; align-items: center; justify-content: center; padding: 12px; }
.sw-modal-overlay.open { display: flex; }
.sw-modal { background: var(--surface); border: 1px solid var(--border-glow); border-radius: var(--radius-lg); width: 100%; max-width: 740px; max-height: 92vh; display: flex; flex-direction: column; }
.sw-modal-header { padding: 14px 18px; border-bottom: 1px solid var(--border); display: flex; justify-content: space-between; align-items: center; }
.sw-modal-title { font-family: var(--mono); font-size: 0.78rem; color: var(--coral); text-transform: uppercase; letter-spacing: 1.5px; }
.sw-modal-close { width: 28px; height: 28px; border-radius: 4px; border: 1px solid var(--border); background: transparent; color: var(--text-dim); cursor: pointer; display: flex; align-items: center; justify-content: center; }
.sw-modal-close:hover { border-color: var(--red); color: var(--red); }
.sw-modal-body { padding: 16px 18px; overflow-y: auto; flex: 1; }
.sw-modal-footer { padding: 12px 18px; border-top: 1px solid var(--border); display: flex; justify-content: flex-end; gap: 8px; }

.phase-box { border: 1px solid var(--border); border-radius: var(--radius); padding: 12px; margin-bottom: 14px; background: var(--bg); }
.phase-box-hd { font-family: var(--mono); font-size: 0.68rem; color: var(--coral); text-transform: uppercase; letter-spacing: 1.2px; margin-bottom: 10px; font-weight: 700; }
.route-row { display: grid; grid-template-columns: 1fr 140px 1fr 28px; gap: 6px; margin-bottom: 6px; align-items: center; }
@media (max-width: 600px) { .route-row { grid-template-columns: 1fr 1fr; } }

.btn-primary { padding: 8px 16px; background: var(--coral); color: #000; border: none; border-radius: var(--radius); cursor: pointer; font-family: var(--mono); font-size: 0.75rem; font-weight: 700; text-transform: uppercase; }
.btn-secondary { padding: 7px 14px; background: transparent; color: var(--text-dim); border: 1px solid var(--border); border-radius: var(--radius); cursor: pointer; font-family: var(--mono); font-size: 0.73rem; }
.btn-secondary:hover { border-color: var(--coral); color: var(--coral); }
.btn-danger { padding: 7px 14px; background: var(--red-dim); color: var(--red); border: 1px solid var(--red); border-radius: var(--radius); cursor: pointer; font-family: var(--mono); font-size: 0.73rem; }

.pg-bar { display: flex; align-items: center; justify-content: center; gap: 6px; padding: 8px 4px 2px; margin-top: 4px; font-family: var(--mono); }
.pg-btn { width: 26px; height: 26px; border-radius: var(--radius); border: 1px solid var(--border); background: var(--card); color: var(--text-dim); cursor: pointer; font-size: 12px; display: flex; align-items: center; justify-content: center; }
.pg-btn:disabled { opacity: 0.35; cursor: not-allowed; }
.pg-input { width: 40px; height: 26px; text-align: center; background: var(--card); border: 1px solid var(--border); border-radius: var(--radius); color: var(--text); font-family: var(--mono); font-size: 0.72rem; }
.pg-of { font-size: 0.68rem; color: var(--text-dim); }

.toast-container { position: fixed; bottom: 20px; right: 20px; z-index: 99999; display: flex; flex-direction: column; gap: 6px; }
.toast { padding: 8px 14px; border-radius: var(--radius); background: var(--card); border: 1px solid var(--border); font-family: var(--mono); font-size: 0.75rem; color: var(--text); box-shadow: 0 4px 20px rgba(0,0,0,0.5); }
.toast.success { border-color: var(--green); }
.toast.error { border-color: var(--red); color: var(--red); }
.polli-run-bar { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; padding: 8px 10px; border-radius: 6px; background: var(--card); border: 1px solid var(--border); font-family: var(--mono); font-size: 0.68rem; margin-top: 6px; }
.polli-pill { font-family: var(--mono); font-size: 0.58rem; padding: 1px 6px; border-radius: 4px; border: 1px solid rgba(249,115,22,0.45); background: var(--coral-dim); color: var(--coral); white-space: nowrap; }
.polli-pill.paid { border-color: var(--green); background: var(--green-dim); color: var(--green); }
.polli-pill.pending { border-color: var(--amber); background: rgba(245,166,35,0.1); color: var(--amber); }
.polli-req-table { width: 100%; border-collapse: collapse; margin-top: 6px; font-family: var(--mono); font-size: 0.63rem; }
.polli-req-table th { text-align: left; padding: 4px 6px; border-bottom: 1px solid var(--border); color: var(--text-dim); font-weight: 700; }
.polli-req-table td { padding: 4px 6px; border-bottom: 1px dashed var(--border); color: var(--text); vertical-align: top; }
</style>
</head>
<body>
<div class="sw-layout">
<div class="sw-flyout-backdrop" id="flyoutBackdrop" onclick="SW.closeFlyouts()"></div>

<header class="sw-header">
  <button class="sw-hamburger" id="hamburgerLeft" onclick="SW.toggleFlyout()">
    <i class="bi bi-layout-text-sidebar"></i>
  </button>
  <div class="sw-logo">
    <div class="sw-logo-icon">🐝</div>
    <span>Swarmish</span>
  </div>
  <div style="display:flex;align-items:center;gap:6px;">
    <button class="btn-icon-sm" onclick="SW.openNewTemplateModal()" title="New Swarmish Template"><i class="bi bi-plus-circle"></i></button>
    <a href="/wtf.php" class="btn-icon-sm" title="WTF Engine"><i class="bi bi-gear"></i></a>
  </div>
</header>

<div class="sw-flyout" id="flyoutLeft">
  <div class="flyout-head">
    <span class="flyout-head-title">Fan-Out Engine</span>
    <button class="btn-icon-sm" style="width:24px;height:24px;" onclick="SW.closeFlyouts()"><i class="bi bi-x-lg"></i></button>
  </div>
  <div style="display:flex;flex-direction:column;flex:1;overflow:hidden;">
    <div class="left-tabs">
      <button class="left-tab active" data-ltab="runs">Runs</button>
      <button class="left-tab" data-ltab="templates">Templates</button>
    </div>
    <div class="left-tab-body">
      <div class="left-tab-content active" id="ltab-runs">
        <div id="runsList"></div>
        <div class="pg-bar" id="runsListPager" style="display:none;">
          <button class="pg-btn" id="runsListPagerPrev"><i class="bi bi-chevron-left"></i></button>
          <input type="text" class="pg-input" id="runsListPagerInput" inputmode="numeric">
          <span class="pg-of">/ <span id="runsListPagerTotal">1</span></span>
          <button class="pg-btn" id="runsListPagerNext"><i class="bi bi-chevron-right"></i></button>
        </div>
      </div>
      <div class="left-tab-content" id="ltab-templates">
        <div id="templatesList"></div>
        <div class="pg-bar" id="templatesListPager" style="display:none;">
          <button class="pg-btn" id="templatesListPagerPrev"><i class="bi bi-chevron-left"></i></button>
          <input type="text" class="pg-input" id="templatesListPagerInput" inputmode="numeric">
          <span class="pg-of">/ <span id="templatesListPagerTotal">1</span></span>
          <button class="pg-btn" id="templatesListPagerNext"><i class="bi bi-chevron-right"></i></button>
        </div>
        <button class="btn-secondary" style="width:100%;font-size:0.7rem;margin-top:10px;" onclick="SW.openNewTemplateModal()">+ New Template</button>
      </div>
    </div>
  </div>
</div>

<main class="sw-main">
  <div class="sw-feed" id="feed">
    <div class="empty-state">
      <div style="font-size:48px;opacity:0.2;margin-bottom:10px;">🐝</div>
      <div style="color:var(--coral);font-weight:bold;text-transform:uppercase;letter-spacing:2px;">Swarmish — Split · Fan-Out · Merge</div>
      <p style="margin-top:10px; max-width:460px; margin-inline:auto;">
        Split a Season Bible or batch document into items, run a Splash Room / WTF Workflow / Generator concurrently per item with shared lore shaping, and merge results cleanly.
      </p>
      <div style="margin-top:16px;">
        <button class="btn-primary" onclick="SW.openNewTemplateModal()">+ New Template</button>
      </div>
    </div>
  </div>
</main>
</div>

<!-- MODAL: TEMPLATE COMPOSER -->
<div class="sw-modal-overlay" id="templateModal">
  <div class="sw-modal">
    <div class="sw-modal-header">
      <div class="sw-modal-title" id="templateModalTitle">New Swarmish Template</div>
      <button class="sw-modal-close" onclick="SW.closeModal('templateModal')"><i class="bi bi-x-lg"></i></button>
    </div>
    <div class="sw-modal-body">
      <input type="hidden" id="tplId">
      <div class="ctx-group">
        <label class="ctx-label">Template Name</label>
        <input class="ctx-input" type="text" id="tplName" placeholder="e.g. 8-Episode Comic Splash Fan-Out">
      </div>
      <div class="ctx-group">
        <label class="ctx-label">Description</label>
        <textarea class="ctx-textarea" id="tplDesc" style="min-height:42px;"></textarea>
      </div>

      <!-- PHASE 1: SPLITTER -->
      <div class="phase-box">
        <div class="phase-box-hd">1. Phase 1 — Evaluator / Splitter</div>
        <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px;">
          <div class="ctx-group">
            <label class="ctx-label">Split Mode</label>
            <select class="ctx-select" id="tplSplitMode" onchange="SW.onSplitModeChange()">
              <option value="ai_split">AI Splitter (Prose → Lean JSON Items)</option>
              <option value="json_array">Direct JSON Array (Skip AI Split)</option>
            </select>
          </div>
          <div class="ctx-group" id="wrapSplitGen">
            <label class="ctx-label">Splitter Generator Config (Optional)</label>
            <select class="ctx-select" id="tplSplitGen"></select>
          </div>
        </div>
        <div id="wrapSplitAiFields">
          <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px;">
            <div class="ctx-group">
              <label class="ctx-label">Splitter Model Override (Optional)</label>
              <select class="ctx-select" id="tplSplitModel"></select>
            </div>
            <div class="ctx-group">
              <label class="ctx-label">Splitter Fallback Model (3 Retries)</label>
              <select class="ctx-select" id="tplSplitFallbackModel"></select>
            </div>
          </div>
          <div class="ctx-group" style="margin-bottom:0;">
            <label class="ctx-label">Split Instructions</label>
            <textarea class="ctx-textarea" id="tplSplitInstr" placeholder="e.g. Extract every episode proposal as a separate item with key (EP01..), title, and brief outline."></textarea>
          </div>
        </div>
      </div>

      <!-- PHASE 2: FAN-OUT WORKER + ROUTING + CHILD SHAPING -->
      <div class="phase-box">
        <div class="phase-box-hd">2. Phase 2 — Target Worker, Child Shaping &amp; Routing</div>
        <div style="display:grid; grid-template-columns:1fr 1fr 100px; gap:10px;">
          <div class="ctx-group">
            <label class="ctx-label">Default Target Type</label>
            <select class="ctx-select" id="tplTargetType" onchange="SW.onTargetTypeChange()">
              <option value="splash_template">Splash Writers' Room</option>
              <option value="wtf_workflow">WTF Sub-Workflow</option>
              <option value="generator_config">Single Generator Config</option>
            </select>
          </div>
          <div class="ctx-group">
            <label class="ctx-label">Default Target</label>
            <select class="ctx-select" id="tplTargetId"></select>
          </div>
          <div class="ctx-group">
            <label class="ctx-label">Concurrency</label>
            <input class="ctx-input" type="number" id="tplMaxConc" min="1" max="6" value="2">
          </div>
        </div>

        <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px;">
          <div class="ctx-group">
            <label class="ctx-label">Worker Model Override (Optional)</label>
            <select class="ctx-select" id="tplWorkerModel"></select>
          </div>
          <div class="ctx-group">
            <label class="ctx-label">Worker Fallback Model (3 Retries)</label>
            <select class="ctx-select" id="tplWorkerFallbackModel"></select>
          </div>
        </div>

        <div class="ctx-group">
          <label class="ctx-label">Child Input Shaping</label>
          <select class="ctx-select" id="tplChildInputMode">
            <option value="shared_and_item">Shared World Lore + Assigned Item (Recommended)</option>
            <option value="item_only">Assigned Item Only (Minimal Context)</option>
          </select>
        </div>

        <div id="wrapWtfKeys" style="display:none; grid-template-columns:1fr 1fr 1fr; gap:8px; margin-bottom:12px;">
          <div>
            <label class="ctx-label">WTF Item Key</label>
            <input class="ctx-input" id="tplWtfInKey" value="batch_item">
          </div>
          <div>
            <label class="ctx-label">WTF Shared Key</label>
            <input class="ctx-input" id="tplWtfSharedKey" value="shared_context">
          </div>
          <div>
            <label class="ctx-label">WTF Output Key</label>
            <input class="ctx-input" id="tplWtfOutKey" placeholder="(last step if empty)">
          </div>
        </div>

        <div class="ctx-group">
          <label class="ctx-label">Custom Child Prompt Template (Optional, for Splash/Generator)</label>
          <textarea class="ctx-textarea" id="tplChildPrompt" placeholder="Leave blank for default clean format, or use {{shared}}, {{item}}, {{item.title}}, {{item.brief}}"></textarea>
        </div>

        <div class="ctx-group" style="margin-bottom:0;">
          <label class="ctx-label">Dynamic Route Table (Optional — maps Splitter route_key to specific targets)</label>
          <div id="routeTableList"></div>
          <button type="button" class="btn-secondary" style="width:100%; font-size:0.68rem;" onclick="SW.addRouteRow()">+ Add Route Rule</button>
        </div>
      </div>

      <!-- PHASE 3: COLLECTOR / MERGER -->
      <div class="phase-box" style="margin-bottom:0;">
        <div class="phase-box-hd">3. Phase 3 — Collector / Merger</div>
        <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px;">
          <div class="ctx-group">
            <label class="ctx-label">Merge Mode</label>
            <select class="ctx-select" id="tplMergeMode" onchange="SW.onMergeModeChange()">
              <option value="concat_text">Concatenate Text (Ordered)</option>
              <option value="json_array">JSON Array (Ordered)</option>
              <option value="json_flatten">JSON Flatten (Merge Child Arrays)</option>
              <option value="ai_reduce">AI Reduce / Synthesis</option>
            </select>
          </div>
          <div class="ctx-group" id="wrapMergeSep">
            <label class="ctx-label">Text Separator</label>
            <input class="ctx-input" id="tplMergeSep" value="\n\n---\n\n">
          </div>
          <div class="ctx-group" id="wrapMergeGen" style="display:none;">
            <label class="ctx-label">Reduce Generator Config</label>
            <select class="ctx-select" id="tplMergeGen"></select>
          </div>
        </div>
        <div class="ctx-group" id="wrapMergeInstr" style="display:none; margin-bottom:0;">
          <label class="ctx-label">Reduce Instructions</label>
          <textarea class="ctx-textarea" id="tplMergeInstr" placeholder="Synthesize all child outputs into a unified result..."></textarea>
        </div>
      </div>
    </div>
    <div class="sw-modal-footer">
      <button class="btn-danger" id="btnDeleteTpl" style="margin-right:auto; display:none;" onclick="SW.deleteTemplate()">Delete</button>
      <button class="btn-secondary" onclick="SW.closeModal('templateModal')">Cancel</button>
      <button class="btn-primary" onclick="SW.saveTemplate()">Save Template</button>
    </div>
  </div>
</div>

<!-- MODAL: START RUN -->
<div class="sw-modal-overlay" id="startRunModal">
  <div class="sw-modal">
    <div class="sw-modal-header">
      <div class="sw-modal-title">Start Swarmish Run</div>
      <button class="sw-modal-close" onclick="SW.closeModal('startRunModal')"><i class="bi bi-x-lg"></i></button>
    </div>
    <div class="sw-modal-body">
      <input type="hidden" id="startRunTplId">
      <div class="ctx-group">
        <label class="ctx-label">Run Title (Optional)</label>
        <input class="ctx-input" type="text" id="startRunTitle" placeholder="Defaults to template name + timestamp">
      </div>
      <div class="ctx-group">
        <label class="ctx-label">Source Text (To Split / Or JSON Array) <button type="button" style="float:right; background:none; border:1px solid var(--border); color:var(--text-dim); border-radius:4px; padding:1px 7px; font-family:var(--mono); font-size:0.62rem; cursor:pointer; text-transform:none; letter-spacing:0;" onclick="SW.attachFileToField('startRunSource', this)">📎 Attach File</button></label>
        <textarea class="ctx-textarea" id="startRunSource" style="min-height:140px;"></textarea>
      </div>
      <div class="ctx-group" style="margin-bottom:0;">
        <label class="ctx-label">Shared World / Lore Text (Optional — defaults to Source Text) <button type="button" style="float:right; background:none; border:1px solid var(--border); color:var(--text-dim); border-radius:4px; padding:1px 7px; font-family:var(--mono); font-size:0.62rem; cursor:pointer; text-transform:none; letter-spacing:0;" onclick="SW.attachFileToField('startRunShared', this)">📎 Attach File</button></label>
        <textarea class="ctx-textarea" id="startRunShared" style="min-height:90px;" placeholder="Optional separate shared lore passed to every child worker..."></textarea>
      </div>
    </div>
    <div class="sw-modal-footer">
      <button class="btn-secondary" onclick="SW.closeModal('startRunModal')">Cancel</button>
      <button class="btn-primary" onclick="SW.confirmStartRun()">Launch Swarmish</button>
    </div>
  </div>
</div>

<!-- MODAL: RETRY / RERUN SPLITTER -->
<div class="sw-modal-overlay" id="swarmishResplitModal">
  <div class="sw-modal" style="max-width:560px;">
    <div class="sw-modal-header">
      <div class="sw-modal-title" id="resplitModalTitle"><i class="bi bi-arrow-counterclockwise"></i> Retry Splitter Step</div>
      <button class="sw-modal-close" onclick="SW.closeModal('swarmishResplitModal')"><i class="bi bi-x-lg"></i></button>
    </div>
    <div class="sw-modal-body">
      <div id="resplitWarnBox" style="padding:8px 10px;margin-bottom:12px;border-radius:var(--radius);border:1px solid var(--amber);background:rgba(245,166,35,0.1);color:var(--amber);font-family:var(--mono);font-size:0.72rem;line-height:1.45;"></div>
      <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px;" class="ctx-group">
        <div>
          <label class="ctx-label">Splitter Model Override</label>
          <select class="ctx-select" id="resplitModelOverride"></select>
        </div>
        <div>
          <label class="ctx-label">Splitter Fallback Model</label>
          <select class="ctx-select" id="resplitFallbackModel"></select>
        </div>
      </div>
      <div class="ctx-group" style="margin-bottom:0;">
        <label class="ctx-label">Optional Guidance / Extra Instructions for Splitter</label>
        <textarea class="ctx-textarea" id="resplitExtraInstr" style="min-height:115px;" placeholder="e.g. Notice all 3 outlined episodes in the source text and emit 3 separate items (EP01, EP02, EP03), one per episode."></textarea>
        <div class="hint">Appended to the template's split instructions for this rerun. Phase 2 worker models stay as configured.</div>
      </div>
    </div>
    <div class="sw-modal-footer">
      <button class="btn-secondary" onclick="SW.closeModal('swarmishResplitModal')">Cancel</button>
      <button class="btn-primary" onclick="SW.confirmResplit()"><i class="bi bi-arrow-counterclockwise"></i> Rerun Splitter</button>
    </div>
  </div>
</div>

<div class="toast-container" id="toastContainer"></div>

<script>
window.SW = (function() {
  let _deps = { splash_templates: [], wtf_workflows: [], generator_configs: [] };
  let _models = ['openai', 'claude', 'llama'];
  let _templates = [], _runs = [], _currentRun = null;
  let _pollTimer = null;
  let _lastRunSig = '';
  let _openDetails = new Set();
  let _pg = { runsList: { page: 1, limit: 12, total_pages: 1 }, templatesList: { page: 1, limit: 12, total_pages: 1 } };

  async function api(payload, method = 'POST') {
    let url = '/swarmish_api.php';
    const opts = { method, headers: { 'Content-Type': 'application/json' } };
    if (method === 'GET') url += '?' + new URLSearchParams(payload).toString();
    else opts.body = JSON.stringify(payload);
    const res = await fetch(url, opts);
    const data = await res.json();
    if (data.error) throw new Error(data.error);
    return data;
  }

  function bindPager(listId, loader) {
    const prev = document.getElementById(listId + 'PagerPrev'), next = document.getElementById(listId + 'PagerNext'), inp = document.getElementById(listId + 'PagerInput');
    if (!prev || !next || !inp) return;
    prev.onclick = () => { if (_pg[listId].page > 1) loader(_pg[listId].page - 1); };
    next.onclick = () => { if (_pg[listId].page < _pg[listId].total_pages) loader(_pg[listId].page + 1); };
    inp.onchange = () => { let p = Math.max(1, Math.min(_pg[listId].total_pages, parseInt(inp.value, 10) || 1)); loader(p); };
  }

  function renderPager(listId) {
    const st = _pg[listId], bar = document.getElementById(listId + 'Pager');
    if (!bar) return;
    bar.style.display = st.total_pages > 1 ? 'flex' : 'none';
    document.getElementById(listId + 'PagerInput').value = st.page;
    document.getElementById(listId + 'PagerTotal').textContent = st.total_pages;
    document.getElementById(listId + 'PagerPrev').disabled = st.page <= 1;
    document.getElementById(listId + 'PagerNext').disabled = st.page >= st.total_pages;
  }

  async function init() {
    document.querySelectorAll('.left-tab').forEach(b => b.addEventListener('click', () => setLeftTab(b.dataset.ltab)));
    document.querySelectorAll('.sw-modal-overlay').forEach(o => o.addEventListener('click', e => { if (e.target === o) o.classList.remove('open'); }));
    bindPager('runsList', p => loadRuns(p));
    bindPager('templatesList', p => loadTemplates(p));

    try {
      const mr = await fetch('https://gen.pollinations.ai/text/models');
      const md = await mr.json();
      const arr = Array.isArray(md) ? md : (md.data || []);
      if (arr.length) _models = arr.map(x => x.name || x.id).filter(Boolean);
    } catch (e) {}

    try {
      const d = await api({ action: 'list_deps' }, 'GET');
      _deps = d;
    } catch (e) {}

    await Promise.all([loadTemplates(1), loadRuns(1)]);
    const urlRunId = parseInt(new URLSearchParams(window.location.search).get('run_id') || '0', 10);
    if (urlRunId > 0) {
      openRun(urlRunId);
    } else {
      const active = _runs.find(r => r.status === 'running');
      if (active) openRun(active.id);
    }
  }

  function getTargetListByType(type) {
    if (type === 'splash_template') return _deps.splash_templates || [];
    if (type === 'wtf_workflow') return _deps.wtf_workflows || [];
    return _deps.generator_configs || [];
  }

  function buildTargetOptionsHtml(type, selectedId = '') {
    const list = getTargetListByType(type);
    return '<option value="">-- Select Target --</option>' +
      list.map(x => `<option value="${esc(x.id)}" ${String(x.id) === String(selectedId) ? 'selected' : ''}>${esc(x.name)}</option>`).join('');
  }

  async function loadTemplates(page = 1) {
    const d = await api({ action: 'list_templates', page, limit: _pg.templatesList.limit }, 'GET');
    _templates = d.templates || [];
    _pg.templatesList = { page: d.page || page, limit: d.limit || 12, total_pages: d.total_pages || 1 };
    const list = document.getElementById('templatesList');
    if (!_templates.length) { list.innerHTML = '<div class="empty-state">No templates yet</div>'; renderPager('templatesList'); return; }
    list.innerHTML = _templates.map(t => `
      <div class="sw-item" onclick="SW.openStartRunModal(${t.id})">
        <div class="sw-item-body">
          <div class="sw-item-title">${esc(t.name)}</div>
          <div class="sw-item-meta">
            <span>${esc(t.target_type)}</span> · <span>c=${t.max_concurrency}</span>
            <span style="text-decoration:underline;cursor:pointer;margin-left:auto;" onclick="event.stopPropagation();SW.openEditModal(${t.id})">edit</span>
            <span style="text-decoration:underline;cursor:pointer;margin-left:6px;" onclick="event.stopPropagation();SW.copyTemplate(${t.id})">copy</span>
          </div>
        </div>
      </div>`).join('');
    renderPager('templatesList');
  }

  async function loadRuns(page = 1) {
    const d = await api({ action: 'list_runs', page, limit: _pg.runsList.limit }, 'GET');
    _runs = d.runs || [];
    _pg.runsList = { page: d.page || page, limit: d.limit || 12, total_pages: d.total_pages || 1 };
    const list = document.getElementById('runsList');
    if (!_runs.length) { list.innerHTML = '<div class="empty-state">No runs yet</div>'; renderPager('runsList'); return; }
    list.innerHTML = _runs.map(r => `
      <div class="sw-item ${(_currentRun && _currentRun.id == r.id) ? 'active' : ''}" onclick="SW.openRun(${r.id})">
        <div class="sw-item-body">
          <div class="sw-item-title">${esc(r.title)}</div>
          <div class="sw-item-meta">
            <span class="status-chip ${r.status}">${r.status}</span>
            <span>${r.items_done}/${r.items_total}</span>
          </div>
        </div>
      </div>`).join('');
    renderPager('runsList');
  }

  function populateGenDropdowns(splitVal = '', mergeVal = '', splitModelVal = '', splitFbVal = '', workerModelVal = '', workerFbVal = '') {
    const genOpts = '<option value="">-- Built-in Default --</option>' +
      (_deps.generator_configs || []).map(g => `<option value="${esc(g.id)}">${esc(g.name)}</option>`).join('');
    document.getElementById('tplSplitGen').innerHTML = genOpts;
    document.getElementById('tplMergeGen').innerHTML = genOpts;
    document.getElementById('tplSplitGen').value = splitVal || '';
    document.getElementById('tplMergeGen').value = mergeVal || '';

    const allM = [..._models];
    [splitModelVal, splitFbVal, workerModelVal, workerFbVal].forEach(v => { if (v && !allM.includes(v)) allM.unshift(v); });
    const ovOpts = '<option value="">-- Default Model --</option>' + allM.map(m => `<option value="${esc(m)}">${esc(m)}</option>`).join('');
    const fbOpts = '<option value="">-- No Fallback --</option>' + allM.map(m => `<option value="${esc(m)}">${esc(m)}</option>`).join('');

    document.getElementById('tplSplitModel').innerHTML = ovOpts;
    document.getElementById('tplSplitModel').value = splitModelVal || '';
    document.getElementById('tplSplitFallbackModel').innerHTML = fbOpts;
    document.getElementById('tplSplitFallbackModel').value = splitFbVal || '';
    document.getElementById('tplWorkerModel').innerHTML = ovOpts;
    document.getElementById('tplWorkerModel').value = workerModelVal || '';
    document.getElementById('tplWorkerFallbackModel').innerHTML = fbOpts;
    document.getElementById('tplWorkerFallbackModel').value = workerFbVal || '';
  }

  function onSplitModeChange() {
    const isAi = document.getElementById('tplSplitMode').value === 'ai_split';
    document.getElementById('wrapSplitGen').style.display = isAi ? 'block' : 'none';
    document.getElementById('wrapSplitAiFields').style.display = isAi ? 'block' : 'none';
  }

  function onTargetTypeChange(selectedId = '') {
    const type = document.getElementById('tplTargetType').value;
    document.getElementById('tplTargetId').innerHTML = buildTargetOptionsHtml(type, selectedId);
    document.getElementById('wrapWtfKeys').style.display = (type === 'wtf_workflow') ? 'grid' : 'none';
  }

  function onMergeModeChange() {
    const m = document.getElementById('tplMergeMode').value;
    document.getElementById('wrapMergeSep').style.display = (m === 'concat_text' || m === 'ai_reduce') ? 'block' : 'none';
    document.getElementById('wrapMergeGen').style.display = (m === 'ai_reduce') ? 'block' : 'none';
    document.getElementById('wrapMergeInstr').style.display = (m === 'ai_reduce') ? 'block' : 'none';
  }

  function addRouteRow(rt = {}) {
    const list = document.getElementById('routeTableList');
    const row = document.createElement('div');
    row.className = 'route-row';
    const rType = rt.target_type || document.getElementById('tplTargetType').value || 'splash_template';
    row.innerHTML = `
      <input class="ctx-input rt-key" placeholder="route_key (e.g. action)" value="${esc(rt.route_key || '')}">
      <select class="ctx-select rt-type">
        <option value="splash_template" ${rType === 'splash_template' ? 'selected' : ''}>Splash</option>
        <option value="wtf_workflow" ${rType === 'wtf_workflow' ? 'selected' : ''}>WTF Flow</option>
        <option value="generator_config" ${rType === 'generator_config' ? 'selected' : ''}>Generator</option>
      </select>
      <select class="ctx-select rt-target">${buildTargetOptionsHtml(rType, rt.target_id || '')}</select>
      <button type="button" class="btn-icon-sm" style="width:28px;height:28px;color:var(--red);" onclick="this.closest('.route-row').remove()"><i class="bi bi-x"></i></button>
    `;
    const typeSel = row.querySelector('.rt-type');
    const tgtSel = row.querySelector('.rt-target');
    typeSel.addEventListener('change', () => { tgtSel.innerHTML = buildTargetOptionsHtml(typeSel.value, ''); });
    list.appendChild(row);
  }

  function openNewTemplateModal() {
    document.getElementById('templateModalTitle').textContent = 'New Swarmish Template';
    document.getElementById('tplId').value = '';
    document.getElementById('tplName').value = '';
    document.getElementById('tplDesc').value = '';
    document.getElementById('tplSplitMode').value = 'ai_split';
    document.getElementById('tplSplitInstr').value = '';
    document.getElementById('tplTargetType').value = 'splash_template';
    document.getElementById('tplMaxConc').value = 2;
    document.getElementById('tplChildInputMode').value = 'shared_and_item';
    document.getElementById('tplWtfInKey').value = 'batch_item';
    document.getElementById('tplWtfSharedKey').value = 'shared_context';
    document.getElementById('tplWtfOutKey').value = '';
    document.getElementById('tplChildPrompt').value = '';
    document.getElementById('tplMergeMode').value = 'concat_text';
    document.getElementById('tplMergeSep').value = '\\n\\n---\\n\\n';
    document.getElementById('tplMergeInstr').value = '';
    document.getElementById('routeTableList').innerHTML = '';
    document.getElementById('btnDeleteTpl').style.display = 'none';

    populateGenDropdowns();
    onSplitModeChange();
    onTargetTypeChange();
    onMergeModeChange();
    document.getElementById('templateModal').classList.add('open');
  }

  function openEditModal(id) {
    const t = _templates.find(x => x.id === id);
    if (!t) return;
    document.getElementById('templateModalTitle').textContent = 'Edit Swarmish Template';
    document.getElementById('tplId').value = t.id;
    document.getElementById('tplName').value = t.name;
    document.getElementById('tplDesc').value = t.description || '';
    document.getElementById('tplSplitMode').value = t.split_mode || 'ai_split';
    document.getElementById('tplSplitInstr').value = t.split_instructions || '';
    document.getElementById('tplTargetType').value = t.target_type || 'splash_template';
    document.getElementById('tplMaxConc').value = t.max_concurrency || 2;
    document.getElementById('tplChildInputMode').value = t.child_input_mode || 'shared_and_item';
    document.getElementById('tplWtfInKey').value = t.child_wtf_input_key || 'batch_item';
    document.getElementById('tplWtfSharedKey').value = t.child_wtf_shared_key || 'shared_context';
    document.getElementById('tplWtfOutKey').value = t.child_wtf_output_key || '';
    document.getElementById('tplChildPrompt').value = t.child_prompt_template || '';
    document.getElementById('tplMergeMode').value = t.merge_mode || 'concat_text';
    document.getElementById('tplMergeSep').value = t.merge_separator || '\\n\\n---\\n\\n';
    document.getElementById('tplMergeInstr').value = t.merge_instructions || '';

    document.getElementById('routeTableList').innerHTML = '';
    (t.routes || []).forEach(rt => addRouteRow(rt));
    document.getElementById('btnDeleteTpl').style.display = 'inline-flex';

    populateGenDropdowns(t.split_generator_config_id, t.merge_generator_config_id, t.split_model_override, t.split_fallback_model, t.worker_model_override, t.worker_fallback_model);
    onSplitModeChange();
    onTargetTypeChange(t.target_id);
    onMergeModeChange();
    document.getElementById('templateModal').classList.add('open');
  }

  async function saveTemplate() {
    const routes = [];
    document.querySelectorAll('#routeTableList .route-row').forEach(r => {
      const k = r.querySelector('.rt-key').value.trim();
      const t = r.querySelector('.rt-type').value;
      const tid = r.querySelector('.rt-target').value;
      if (k && tid) routes.push({ route_key: k, target_type: t, target_id: tid });
    });

    const payload = {
      id: parseInt(document.getElementById('tplId').value, 10) || null,
      name: document.getElementById('tplName').value.trim(),
      description: document.getElementById('tplDesc').value.trim(),
      split_mode: document.getElementById('tplSplitMode').value,
      split_generator_config_id: document.getElementById('tplSplitGen').value || null,
      split_model_override: document.getElementById('tplSplitModel').value || null,
      split_fallback_model: document.getElementById('tplSplitFallbackModel').value || null,
      worker_model_override: document.getElementById('tplWorkerModel').value || null,
      worker_fallback_model: document.getElementById('tplWorkerFallbackModel').value || null,
      split_instructions: document.getElementById('tplSplitInstr').value.trim(),
      target_type: document.getElementById('tplTargetType').value,
      target_id: document.getElementById('tplTargetId').value,
      max_concurrency: parseInt(document.getElementById('tplMaxConc').value, 10) || 2,
      child_input_mode: document.getElementById('tplChildInputMode').value,
      child_wtf_input_key: document.getElementById('tplWtfInKey').value.trim() || 'batch_item',
      child_wtf_shared_key: document.getElementById('tplWtfSharedKey').value.trim() || 'shared_context',
      child_wtf_output_key: document.getElementById('tplWtfOutKey').value.trim() || null,
      child_prompt_template: document.getElementById('tplChildPrompt').value.trim() || null,
      routes,
      merge_mode: document.getElementById('tplMergeMode').value,
      merge_separator: document.getElementById('tplMergeSep').value,
      merge_generator_config_id: document.getElementById('tplMergeGen').value || null,
      merge_instructions: document.getElementById('tplMergeInstr').value.trim() || null,
    };

    try {
      await api({ action: 'save_template', template: payload });
      closeModal('templateModal');
      toast('Template saved', 'success');
      await loadTemplates(_pg.templatesList.page);
    } catch (e) { toast(e.message, 'error'); }
  }

  async function copyTemplate(id) {
    if (!confirm('Duplicate this template?')) return;
    try { await api({ action: 'copy_template', id }); await loadTemplates(1); toast('Template copied', 'success'); }
    catch (e) { toast(e.message, 'error'); }
  }

  async function deleteTemplate() {
    const id = parseInt(document.getElementById('tplId').value, 10);
    if (!id || !confirm('Delete this Swarmish template?')) return;
    try { await api({ action: 'delete_template', id }); closeModal('templateModal'); await loadTemplates(1); toast('Deleted', 'success'); }
    catch (e) { toast(e.message, 'error'); }
  }

  function attachFileToField(targetId, btnEl, asJsonMerge = false) {
    const inp = document.createElement('input');
    inp.type = 'file';
    inp.multiple = true;
    inp.accept = '.txt,.json,.md,.sql,.csv,.log,.xml,text/*';
    inp.onchange = () => {
      const files = Array.from(inp.files || []);
      if (!files.length) return;
      const ta = document.getElementById(targetId);
      if (!ta) return;
      let loaded = 0;
      files.forEach(file => {
        if (file.size > 5 * 1024 * 1024) {
          if (typeof toast === 'function') toast(`File ${file.name} exceeds 5MB limit.`, 'error');
          else alert(`File ${file.name} exceeds 5MB limit.`);
          return;
        }
        const reader = new FileReader();
        reader.onload = (e) => {
          const text = String(e.target.result || '');
          if (asJsonMerge) {
            try {
              const obj = JSON.parse(text);
              let cur = {};
              try { cur = JSON.parse(ta.value.trim() || '{}'); } catch (_) {}
              if (typeof obj === 'object' && obj !== null && !Array.isArray(obj) && typeof cur === 'object' && cur !== null && !Array.isArray(cur)) {
                ta.value = JSON.stringify(Object.assign(cur, obj), null, 2);
              } else {
                ta.value = text;
              }
            } catch (_) {
              ta.value = text;
            }
          } else {
            ta.value = ta.value.trim() === '' ? text : (ta.value.replace(/\s+$/, '') + '\n\n' + text);
          }
          loaded++;
          if (loaded === files.length) {
            if (typeof toast === 'function') toast(`Loaded ${files.length} file(s)`, 'success');
            else if (btnEl) {
              const old = btnEl.textContent;
              btnEl.textContent = '✓ Loaded';
              setTimeout(() => { btnEl.textContent = old; }, 1800);
            }
          }
        };
        reader.readAsText(file);
      });
    };
    inp.click();
  }

  function openStartRunModal(tplId) {
    document.getElementById('startRunTplId').value = tplId;
    document.getElementById('startRunTitle').value = '';
    document.getElementById('startRunSource').value = '';
    document.getElementById('startRunShared').value = '';
    document.getElementById('startRunModal').classList.add('open');
  }

  async function confirmStartRun() {
    try {
      const d = await api({
        action: 'start_run',
        template_id: parseInt(document.getElementById('startRunTplId').value, 10),
        title: document.getElementById('startRunTitle').value.trim() || null,
        source_text: document.getElementById('startRunSource').value,
        shared_text: document.getElementById('startRunShared').value.trim() || null,
      });
      closeModal('startRunModal');
      setLeftTab('runs');
      await loadRuns(1);
      await openRun(d.run.id);
    } catch (e) { toast(e.message, 'error'); }
  }

  function computeRunSig(r) {
    if (!r) return '';
    const itemsSig = (r.items || []).map(it => {
      const rolesSig = (it.child_splash_roles || []).map(sr => sr.sort_order + ':' + sr.status + ':' + (sr.polli ? sr.polli.cost_pollen : '')).join(',');
      return [it.id, it.status, it.progress_text || '', (it.progress_log || '').length, (it.output_text || '').length, (it.error_text || '').length, it.polli ? JSON.stringify(it.polli) : '', rolesSig].join(':');
    }).join('|');
    return [r.id, r.status, r.phase, r.is_generating ? 1 : 0, r.items_done, r.items_failed, (r.split_raw_output || '').length, (r.split_debug_log || '').length, (r.final_output_text || '').length, r.polli_summary ? JSON.stringify(r.polli_summary) : '', r.split_polli ? JSON.stringify(r.split_polli) : '', r.merge_polli ? JSON.stringify(r.merge_polli) : '', itemsSig].join('#');
  }

  async function openRun(id, silent = false) {
    try {
      const d = await api({ action: 'get_run', id }, 'GET');
      const isSameRun = _currentRun && _currentRun.id === d.run.id;
      if (!isSameRun || !silent) {
        if (!isSameRun) _openDetails.clear();
        _lastRunSig = '';
      }
      const newSig = computeRunSig(d.run);
      _currentRun = d.run;
      if (!silent || newSig !== _lastRunSig) {
        _lastRunSig = newSig;
        renderRun();
      }
      if (!silent) { loadRuns(_pg.runsList.page); closeFlyouts(); }
      if (_currentRun.is_generating || _currentRun.status === 'running') startPolling(_currentRun.id);
      else stopPolling();
    } catch (e) { if (!silent) toast(e.message, 'error'); }
  }

  function startPolling(runId) {
    if (_pollTimer) clearInterval(_pollTimer);
    _pollTimer = setInterval(() => {
      if (!_currentRun || _currentRun.id !== runId) { stopPolling(); return; }
      openRun(runId, true);
    }, 2000);
  }

  function stopPolling() { if (_pollTimer) { clearInterval(_pollTimer); _pollTimer = null; } }

  async function stopRun() {
    if (!_currentRun) return;
    await api({ action: 'stop_run', run_id: _currentRun.id });
    openRun(_currentRun.id, false);
  }

  async function retryFailed(itemId = null) {
    if (!_currentRun) return;
    try {
      await api({ action: 'retry_failed', run_id: _currentRun.id, item_id: itemId });
      toast(itemId ? 'Retrying item...' : 'Retrying failed items...', 'success');
      openRun(_currentRun.id, false);
    } catch (e) { toast(e.message, 'error'); }
  }

  function openResplitModal() {
    if (!_currentRun) return;
    const r = _currentRun;
    const curModel = r.split_model_override || r.model_override || r.tpl_split_model_override || '';
    const curFb = r.split_fallback_model || r.fallback_model || r.tpl_split_fallback_model || '';

    const models = [..._models];
    if (curModel && !models.includes(curModel)) models.unshift(curModel);
    if (curFb && !models.includes(curFb)) models.unshift(curFb);

    const sel = document.getElementById('resplitModelOverride');
    const fbSel = document.getElementById('resplitFallbackModel');
    sel.innerHTML = '<option value="">-- Run / Template Default --</option>' +
      models.map(m => `<option value="${esc(m)}" ${curModel === m ? 'selected' : ''}>${esc(m)}</option>`).join('');
    sel.value = curModel;

    fbSel.innerHTML = '<option value="">-- No Fallback --</option>' +
      models.map(m => `<option value="${esc(m)}" ${curFb === m ? 'selected' : ''}>${esc(m)}</option>`).join('');
    fbSel.value = curFb;

    const itemCount = (r.items || []).length;
    const activeWarning = r.is_generating ? 'This will STOP the active run, ' : 'This will ';
    document.getElementById('resplitWarnBox').textContent =
      `${activeWarning}clear the current ${itemCount} item(s) (and cancel any child jobs) and rerun Phase 1 (Splitter) using the selected model to produce a fresh dynamic set of sub-steps.`;
    document.getElementById('resplitExtraInstr').value = r.split_extra_instructions || '';
    document.getElementById('swarmishResplitModal').classList.add('open');
  }

  async function confirmResplit() {
    if (!_currentRun) return;
    const modelOverride = document.getElementById('resplitModelOverride').value;
    const fallbackModel = document.getElementById('resplitFallbackModel').value;
    const extraInstructions = document.getElementById('resplitExtraInstr').value.trim();
    closeModal('swarmishResplitModal');
    try {
      await api({
        action: 'resplit_run',
        run_id: _currentRun.id,
        model_override: modelOverride,
        fallback_model: fallbackModel,
        extra_instructions: extraInstructions
      });
      toast('Rerunning Splitter with updated settings...', 'success');
      openRun(_currentRun.id, false);
    } catch (e) { toast(e.message, 'error'); }
  }

  function downloadMerged() {
    if (!_currentRun || !_currentRun.final_output_text) return;
    const blob = new Blob([_currentRun.final_output_text], { type: 'text/plain;charset=utf-8' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url; a.download = `swarmish_run_${_currentRun.id}_merged.txt`; a.click();
    setTimeout(() => URL.revokeObjectURL(url), 1500);
  }

  function exportRun() {
    if (!_currentRun) return;
    const r = _currentRun;
    const parts = [
      `SWARMISH RUN EXPORT`,
      `Run #${r.id}: ${r.title}`,
      `Template: ${r.template_name || ''} | Status: ${r.status} | Phase: ${r.phase} | ${r.items_done}/${r.items_total} done`,
      ''
    ];
    (r.items || []).forEach((it, idx) => {
      parts.push(`========================================`);
      parts.push(`ITEM #${idx + 1}: ${it.item_key || ''} — ${it.item_title || ''} [${it.status}]`);
      if (it.progress_log) parts.push(`--- Step Log ---\n${it.progress_log}`);
      if (it.error_text) parts.push(`--- Error ---\n${it.error_text}`);
      if (it.output_text) parts.push(`--- Output ---\n${it.output_text}`);
      parts.push('');
    });
    if (r.final_output_text) {
      parts.push(`========================================`);
      parts.push(`FINAL MERGED OUTPUT (${r.merge_mode || ''})`);
      parts.push(`========================================\n${r.final_output_text}`);
    }
    const blob = new Blob([parts.join('\n')], { type: 'text/plain;charset=utf-8' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url; a.download = `swarmish_run_${r.id}_export.txt`; a.click();
    setTimeout(() => URL.revokeObjectURL(url), 1500);
  }

  function downloadItem(itemId) {
    if (!_currentRun) return;
    const it = (_currentRun.items || []).find(x => x.id === itemId);
    if (!it || !it.output_text) return;
    const safeKey = (it.item_key || ('item_' + itemId)).replace(/[^a-zA-Z0-9_-]+/g, '_');
    const blob = new Blob([it.output_text], { type: 'text/plain;charset=utf-8' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url; a.download = `swarmish_run_${_currentRun.id}_${safeKey}.txt`; a.click();
    setTimeout(() => URL.revokeObjectURL(url), 1500);
  }

  function renderRun() {
    if (!_currentRun) return;
    const feedEl = document.getElementById('feed');
    feedEl.querySelectorAll('details[data-dkey]').forEach(d => {
      if (d.open) _openDetails.add(d.dataset.dkey);
      else _openDetails.delete(d.dataset.dkey);
    });

    const r = _currentRun;
    let html = `
      <div class="run-header">
        <div class="run-title">${esc(r.title)}</div>
        <div class="run-meta">
          <span class="status-chip ${r.status}">${esc(r.status)}</span>
          <span class="status-chip">${esc(r.phase)}</span>
          <span>${r.items_done}/${r.items_total} done</span>
          ${r.items_failed > 0 ? `<span style="color:var(--red);">${r.items_failed} failed</span>` : ''}
          ${r.is_generating ? `<button class="btn-secondary" style="padding:3px 10px;" onclick="SW.stopRun()">Stop</button>` : ''}
          ${r.split_mode !== 'json_array' ? `<button class="btn-secondary" style="padding:3px 10px;border-color:var(--amber);color:var(--amber);" onclick="SW.openResplitModal()" title="Change splitter model/instructions and rerun Phase 1"><i class="bi bi-arrow-counterclockwise"></i> Retry Splitter</button>` : ''}
          ${r.items_failed > 0 && !r.is_generating ? `<button class="btn-primary" style="padding:4px 12px;" onclick="SW.retryFailed()">Retry All Failed</button>` : ''}
          ${!r.is_generating && r.status !== 'done' && r.items_total > 0 && r.items_done === r.items_total && r.items_failed === 0 ? `<button class="btn-primary" style="padding:4px 12px;" onclick="SW.retryFailed()">Merge &amp; Complete</button>` : ''}
          <button class="btn-secondary" style="padding:3px 10px;" onclick="SW.exportRun()" title="Export run log &amp; outputs"><i class="bi bi-file-earmark-text"></i> Export Run</button>
          ${r.status === 'done' && r.final_output_text ? `<button class="btn-secondary" style="border-color:var(--green);color:var(--green);" onclick="SW.downloadMerged()"><i class="bi bi-download"></i> Download Merged</button>` : ''}
        </div>
        ${r.last_error ? `<div style="color:var(--red);font-family:var(--mono);font-size:0.75rem;">${esc(r.last_error)}</div>` : ''}
        ${(() => {
          const ps = r.polli_summary;
          if (!ps) return '';
          const bal = ps.account_balance && ps.account_balance.total !== null
            ? `Balance: <strong>${fmtPollen(ps.account_balance.total)} P</strong>` : 'Balance: —';
          const costStr = (ps.matched_calls > 0 || ps.total_cost_pollen > 0)
            ? `Run Cost: <strong style="color:var(--green);">${fmtPollen(ps.total_cost_pollen)} P</strong> (Split ${fmtPollen(ps.split_cost_pollen || 0)} · Items ${fmtPollen(ps.items_cost_pollen || 0)} · Merge ${fmtPollen(ps.merge_cost_pollen || 0)})`
            : `Run Cost: <span style="color:var(--text-dim);">pending sync</span>`;
          const tkStr = ps.total_tokens > 0
            ? `Tokens: ${fmtTk(ps.prompt_tokens)} in / ${fmtTk(ps.completion_tokens)} out` + (ps.cached_tokens > 0 ? ` (${fmtTk(ps.cached_tokens)}c)` : '')
            : 'Tokens: —';
          return `
            <div class="polli-run-bar">
              <span>🌸 ${costStr}</span><span>·</span>
              <span>${tkStr}</span><span>·</span>
              <span>${ps.total_calls} call(s) (${ps.matched_calls} matched)</span><span>·</span>
              <span>${bal}</span>
              <button type="button" class="btn-secondary" style="margin-left:auto;padding:2px 9px;font-size:0.64rem;" onclick="SW.syncPolliBilling(this)">
                <i class="bi bi-arrow-clockwise"></i> Sync Polli Billing
              </button>
            </div>
          ` + ((Array.isArray(ps.unattributed_window_activity) && ps.unattributed_window_activity.length > 0) ? `
            <details data-dkey="sw_unattr_${r.id}" ${_openDetails.has('sw_unattr_' + r.id) ? 'open' : ''} style="margin-top:6px;">
              <summary style="cursor:pointer;font-family:var(--mono);font-size:0.66rem;color:var(--amber);">🌸 Unattributed Pollinations Activity During Run Window (${ps.unattributed_window_activity.length})</summary>
              <div style="overflow-x:auto;">
                <table class="polli-req-table">
                  <thead><tr><th>UTC Time</th><th>Model</th><th>Tokens (In/Out)</th><th>Cost</th></tr></thead>
                  <tbody>
                    ${ps.unattributed_window_activity.map(ua => `
                      <tr>
                        <td>${esc(String(ua.event_at_utc || '').slice(11, 23))}</td>
                        <td>${esc(ua.model || '?')}</td>
                        <td>${ua.prompt_tokens ?? '-'} / ${ua.completion_tokens ?? '-'}</td>
                        <td style="color:var(--green);">${fmtPollen(ua.cost_pollen)} P</td>
                      </tr>
                    `).join('')}
                  </tbody>
                </table>
              </div>
            </details>
          ` : '');
        })()}
      </div>
    `;

    const effSplitM = r.split_model_override || r.model_override || r.tpl_split_model_override || 'default';
    const srcKb = ((r.source_text || '').length / 1024).toFixed(1);
    const shKb = ((r.shared_text || '').length / 1024).toFixed(1);
    html += `
      <div class="phase-section">
        <div class="phase-section-title">
          <span style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">0. Splitter (${esc(r.split_mode || 'ai_split')}) · Model: ${esc(effSplitM)} ${polliSubBadge(r.split_polli)}</span>
          ${r.split_mode !== 'json_array' ? `<button class="btn-secondary" style="padding:2px 9px;font-size:0.65rem;" onclick="SW.openResplitModal()"><i class="bi bi-arrow-counterclockwise"></i> Retry Splitter</button>` : ''}
        </div>
        <div style="font-family:var(--mono);font-size:0.68rem;color:var(--text-dim);display:flex;gap:10px;flex-wrap:wrap;">
          <span>Source: ${srcKb} KB</span>
          <span>Shared: ${shKb} KB</span>
          <span>Produced: ${r.items_total} item(s)</span>
        </div>
        ${r.split_extra_instructions ? `<div style="margin-top:6px;font-family:var(--mono);font-size:0.66rem;color:var(--amber);">Guidance: ${esc(r.split_extra_instructions)}</div>` : ''}
        ${r.split_model_used ? `<div style="margin-top:4px;font-family:var(--mono);font-size:0.65rem;color:var(--text-dim);">Model Used: <strong style="color:var(--text);">${esc(r.split_model_used)}</strong></div>` : ''}
        ${(r.split_raw_output || r.split_debug_log) ? `
          <details data-dkey="split_raw_${r.id}" ${_openDetails.has('split_raw_' + r.id) ? 'open' : ''} style="margin-top:6px;">
            <summary style="cursor:pointer;font-family:var(--mono);font-size:0.66rem;color:var(--coral);">Inspect Splitter Debug &amp; Raw AI Answer (${((r.split_raw_output || '').length / 1024).toFixed(1)} KB)</summary>
            ${r.split_debug_log ? `<div class="item-output-box" style="max-height:120px;color:var(--amber);margin-bottom:6px;">${esc(r.split_debug_log)}</div>` : ''}
            ${r.split_raw_output ? `<div class="item-output-box" style="max-height:240px;">${esc(r.split_raw_output)}</div>` : ''}
          </details>
        ` : ''}
        <details data-dkey="src_${r.id}" ${_openDetails.has('src_' + r.id) ? 'open' : ''} style="margin-top:6px;">
          <summary style="cursor:pointer;font-family:var(--mono);font-size:0.66rem;color:var(--text-dim);">Inspect Source Text</summary>
          <div class="item-output-box" style="max-height:180px;">${esc(r.source_text || '')}</div>
        </details>
      </div>
    `;

    html += `<div class="phase-section">
      <div class="phase-section-title"><span>1. Fan-Out Items (${(r.items || []).length})</span></div>`;
    if (!(r.items || []).length) {
      html += `<div style="font-family:var(--mono);font-size:0.75rem;color:var(--text-dim);">${r.phase === 'splitting' ? 'Splitting source into items...' : 'No items.'}</div>`;
    } else {
      html += (r.items || []).map((it, idx) => {
        const logKey = 'log_' + it.id;
        const rolesKey = 'roles_' + it.id;
        const outKey = 'out_' + it.id;
        const spRoles = it.child_splash_roles || [];
        const spDone = spRoles.filter(sr => sr.status === 'done').length;
        return `
        <div class="item-card ${esc(it.status)}">
          <div class="item-head">
            <span style="color:var(--coral);font-weight:700;">#${idx + 1} ${esc(it.item_key || '')}</span>
            <span style="flex:1;color:var(--text-bright);font-weight:700;">${esc(it.item_title || '')}</span>
            ${it.route_key ? `<span class="status-chip">${esc(it.route_key)}</span>` : ''}
            ${it.resolved_target_type ? `<span style="color:var(--text-dim);font-size:0.65rem;">${esc(it.resolved_target_type)} #${esc(it.resolved_target_id || '')}${it.child_run_id ? ` → Run #${it.child_run_id}` : ''}</span>` : ''}
            ${polliSubBadge(it.polli)}
            <span class="status-chip ${esc(it.status)}">${esc(it.status)}</span>
            ${it.output_text ? `<button class="btn-secondary" style="padding:2px 8px;font-size:0.65rem;" onclick="SW.downloadItem(${it.id})" title="Download item output"><i class="bi bi-download"></i></button>` : ''}
            ${it.status === 'failed' ? `<button class="btn-secondary" style="padding:2px 8px;font-size:0.65rem;" onclick="SW.retryFailed(${it.id})" title="Resume/Retry this item">Retry</button>` : ''}
          </div>
          ${it.progress_text && it.status === 'running' ? `<div style="font-family:var(--mono);font-size:0.68rem;color:var(--amber);margin-top:5px;">⏳ ${esc(it.progress_text)}</div>` : ''}
          ${it.error_text ? `<div style="color:var(--red);font-family:var(--mono);font-size:0.7rem;margin-top:6px;">${esc(it.error_text)}</div>` : ''}
          ${spRoles.length ? `<details data-dkey="${rolesKey}" ${_openDetails.has(rolesKey) ? 'open' : ''} style="margin-top:6px;"><summary style="cursor:pointer;font-family:var(--mono);font-size:0.66rem;color:var(--coral);">Splash Roles (${spDone}/${spRoles.length} done)</summary><div style="display:flex;flex-wrap:wrap;gap:4px;margin-top:6px;">${spRoles.map(sr => {
            const rp = sr.polli;
            const rCost = rp ? (rp.has_cost ? ` · ${fmtPollen(rp.cost_pollen)}P` : ` · ${rp.calls}c`) : '';
            return `<span class="status-chip ${esc(sr.status)}">${sr.sort_order + 1}.${esc(sr.role_name)}${rCost}</span>`;
          }).join('')}</div></details>` : ''}
          ${(it.polli && Array.isArray(it.polli.requests) && it.polli.requests.length > 0) ? `
            <details data-dkey="ipolli_${it.id}" ${_openDetails.has('ipolli_' + it.id) ? 'open' : ''} style="margin-top:6px;">
              <summary style="cursor:pointer;font-family:var(--mono);font-size:0.66rem;color:var(--green);">🌸 Pollinations Billing (${it.polli.requests.length} call(s) · ${it.polli.has_cost ? fmtPollen(it.polli.cost_pollen) + ' P' : 'pending'})</summary>
              <div style="overflow-x:auto;">
                <table class="polli-req-table">
                  <thead><tr><th>Time</th><th>Ref</th><th>Model</th><th>HTTP / Dur</th><th>Tokens</th><th>Cost</th><th>Match</th></tr></thead>
                  <tbody>
                    ${it.polli.requests.map(rq => `
                      <tr>
                        <td>${fmtTimeMs(rq.started_at_ms)}</td>
                        <td><code>${esc(rq.sub_ref || '')}</code></td>
                        <td>${esc(rq.model || rq.requested_model || '?')}</td>
                        <td style="color:${rq.status==='ok'?'var(--green)':'var(--red)'};">${rq.http_code || rq.status} · ${(rq.duration_ms/1000).toFixed(1)}s</td>
                        <td>${rq.total_tokens !== null ? `${fmtTk(rq.prompt_tokens||0)}/${fmtTk(rq.completion_tokens||0)}` + (rq.cached_tokens ? ` (${fmtTk(rq.cached_tokens)}c)` : '') : '—'}</td>
                        <td style="color:${rq.cost_pollen!==null?'var(--green)':'var(--text-dim)'};">${rq.cost_pollen !== null ? fmtPollen(rq.cost_pollen) + ' P' : '—'}</td>
                        <td><span class="status-chip ${rq.cost_pollen!==null?'done':'pending'}" style="font-size:0.54rem;">${esc(rq.match_confidence)}</span></td>
                      </tr>
                    `).join('')}
                  </tbody>
                </table>
              </div>
            </details>
          ` : ''}
          ${it.item_json ? `<details data-dkey="ij_${it.id}" ${_openDetails.has('ij_' + it.id) ? 'open' : ''} style="margin-top:6px;"><summary style="cursor:pointer;font-family:var(--mono);font-size:0.66rem;color:var(--text-dim);">Splitter Item JSON (${(it.item_json.length / 1024).toFixed(1)} KB)</summary><div class="item-output-box" style="max-height:160px;">${esc(it.item_data ? JSON.stringify(it.item_data, null, 2) : it.item_json)}</div></details>` : ''}
          ${it.progress_log ? `<details data-dkey="${logKey}" ${_openDetails.has(logKey) ? 'open' : ''} style="margin-top:6px;"><summary style="cursor:pointer;font-family:var(--mono);font-size:0.66rem;color:var(--text-dim);">Step Log</summary><div class="item-output-box" style="max-height:140px;">${esc(it.progress_log)}</div></details>` : ''}
          ${it.output_text ? `<details data-dkey="${outKey}" ${_openDetails.has(outKey) ? 'open' : ''} style="margin-top:6px;"><summary style="cursor:pointer;font-family:var(--mono);font-size:0.68rem;color:var(--text-dim);">${it.status === 'failed' ? 'Partial Output' : 'Output'} (${it.output_text.length} chars)</summary><div class="item-output-box">${esc(it.output_text)}</div></details>` : ''}
        </div>`;
      }).join('');
    }
    html += `</div>`;

    if (r.final_output_text) {
      html += `
        <div class="phase-section">
          <div class="phase-section-title"><span style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">2. Final Merged Output (${esc(r.merge_mode || '')}) ${polliSubBadge(r.merge_polli)}</span></div>
          <div class="item-output-box" style="max-height:380px;">${esc(r.final_output_text)}</div>
        </div>
      `;
    }

    feedEl.innerHTML = html;
    feedEl.querySelectorAll('details[data-dkey]').forEach(d => {
      d.addEventListener('toggle', () => {
        if (d.open) _openDetails.add(d.dataset.dkey);
        else _openDetails.delete(d.dataset.dkey);
      });
    });
  }

  function toggleFlyout() {
    const el = document.getElementById('flyoutLeft'), bd = document.getElementById('flyoutBackdrop');
    if (el.classList.contains('open')) closeFlyouts();
    else { el.classList.add('open'); bd.classList.add('visible'); }
  }
  function closeFlyouts() { document.getElementById('flyoutLeft').classList.remove('open'); document.getElementById('flyoutBackdrop').classList.remove('visible'); }
  function setLeftTab(t) {
    document.querySelectorAll('.left-tab').forEach(b => b.classList.toggle('active', b.dataset.ltab === t));
    document.querySelectorAll('.left-tab-content').forEach(c => c.classList.toggle('active', c.id === 'ltab-' + t));
  }
  function closeModal(id) { document.getElementById(id).classList.remove('open'); }
  function toast(msg, type = 'info') {
    const el = document.createElement('div'); el.className = `toast ${type}`; el.textContent = msg;
    document.getElementById('toastContainer').appendChild(el);
    setTimeout(() => el.remove(), 2600);
  }
  function fmtTimeMs(ts) { return ts ? new Date(ts).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }) : ''; }
  function fmtPollen(v) {
    const n = Number(v);
    if (!Number.isFinite(n) || n === 0) return '0.0000';
    if (n > 0 && n < 0.000001) return n.toFixed(8);
    if (n > 0 && n < 0.0001) return n.toFixed(6);
    return n.toFixed(4);
  }
  function fmtTk(n) {
    n = Number(n) || 0;
    if (n >= 1000000) return (n / 1000000).toFixed(2) + 'M';
    if (n >= 1000) return (n / 1000).toFixed(1) + 'k';
    return String(n);
  }
  function polliSubBadge(p) {
    if (!p || !p.calls) return '';
    const costPart = p.has_cost ? `${fmtPollen(p.cost_pollen)} P` : `${p.calls}c`;
    const tkPart = (p.prompt_tokens || p.completion_tokens) ? ` · ${fmtTk(p.prompt_tokens)}/${fmtTk(p.completion_tokens)}` : '';
    return `<span class="polli-pill ${p.has_cost ? 'paid' : 'pending'}" title="Pollinations: ${p.calls} call(s)${tkPart}">🌸 ${costPart}${tkPart}</span>`;
  }
  async function syncPolliBilling(btnEl) {
    if (!_currentRun) return;
    if (btnEl) { btnEl.disabled = true; btnEl.innerHTML = 'Syncing...'; }
    try {
      const res = await api({ action: 'sync_polli_usage', force: true });
      const s = res.sync || {};
      toast(s.ok ? `Billing synced (${s.matched_new || 0} matched)` : (s.error || 'Sync finished'), s.error ? 'error' : 'info');
      _lastRunSig = '';
      await openRun(_currentRun.id, false);
    } catch (e) {
      toast('Sync error: ' + e.message, 'error');
    } finally {
      if (btnEl) { btnEl.disabled = false; btnEl.innerHTML = '<i class="bi bi-arrow-clockwise"></i> Sync Polli Billing'; }
    }
  }
  function esc(s) { if (s === null || s === undefined) return ''; const d = document.createElement('div'); d.textContent = String(s); return d.innerHTML; }

  return {
    init, toggleFlyout, closeFlyouts, closeModal,
    openNewTemplateModal, openEditModal, saveTemplate, copyTemplate, deleteTemplate,
    onSplitModeChange, onTargetTypeChange, onMergeModeChange, addRouteRow,
    openStartRunModal, confirmStartRun, attachFileToField, openRun, stopRun, retryFailed, openResplitModal, confirmResplit, downloadMerged, exportRun, downloadItem, syncPolliBilling
  };
})();

document.addEventListener('DOMContentLoaded', () => { if (window.SW) window.SW.init(); });
</script>
</body>
</html>
