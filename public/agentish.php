<?php
// public/agentish.php
// ─────────────────────────────────────────────────────────────────────────────
// AGENTISH — Bounded Agent Step Composer & Execution Monitor
// Standalone Forge UI for configuring recipe-driven, sandboxed, bounded
// agent tasks with strict JSON/text contracts, plus live trace inspection.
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
<title>Agentish — Bounded Agent Steps</title>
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
  --indigo: #818cf8; --indigo-dim: rgba(129,140,248,0.1); --indigo-mid: rgba(129,140,248,0.18); --indigo-glow: rgba(129,140,248,0.45);
  --mono: 'Space Mono', 'Fira Mono', monospace; --sans: 'Syne', system-ui, sans-serif;
  --radius: 6px; --radius-lg: 10px;
}
:root[data-theme="light"], html[data-theme="light"] {
  --bg: #f6f8fa; --surface: #e1e4e8; --card: #ffffff; --card-hover: #f3f4f6;
  --border: #d1d5db; --border-glow: #9ca3af; --text: #111827; --text-dim: #4b5563; --text-bright: #000000;
  --amber: #d97706; --green: #059669; --green-dim: rgba(5,150,105,0.1);
  --red: #dc2626; --red-dim: rgba(220,38,38,0.1);
  --indigo: #4f46e5; --indigo-dim: rgba(79,70,229,0.1); --indigo-mid: rgba(79,70,229,0.18); --indigo-glow: rgba(79,70,229,0.4);
}
*, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
html, body { height: 100%; background: var(--bg); color: var(--text); font-family: var(--sans); font-size: 14px; overflow: hidden; }
::-webkit-scrollbar { width: 4px; height: 4px; }
::-webkit-scrollbar-thumb { background: var(--border-glow); border-radius: 4px; }

.ag-layout { display: flex; flex-direction: column; height: 100vh; height: 100dvh; }
.ag-header { height: 52px; flex-shrink: 0; display: flex; align-items: center; justify-content: space-between; padding: 0 16px; background: var(--surface); border-bottom: 1px solid var(--border); z-index: 100; }
.ag-logo { display: flex; align-items: center; gap: 10px; font-family: var(--mono); font-size: 0.82rem; font-weight: 700; color: var(--indigo); letter-spacing: 2px; text-transform: uppercase; }
.ag-logo-icon { width: 28px; height: 28px; background: var(--indigo-mid); border: 1px solid var(--indigo-glow); border-radius: var(--radius); display: flex; align-items: center; justify-content: center; font-size: 14px; }
.btn-icon-sm { width: 32px; height: 32px; border-radius: var(--radius); border: 1px solid var(--border); background: var(--card); color: var(--text-dim); cursor: pointer; display: flex; align-items: center; justify-content: center; font-size: 14px; text-decoration: none; }
.btn-icon-sm:hover { border-color: var(--indigo); color: var(--indigo); background: var(--indigo-dim); }
.ag-hamburger { display: flex; align-items: center; justify-content: center; width: 36px; height: 36px; border-radius: var(--radius); border: 1px solid var(--border); background: var(--card); color: var(--text-dim); cursor: pointer; flex-shrink: 0; font-size: 16px; }
.ag-hamburger:hover, .ag-hamburger.open { border-color: var(--indigo); color: var(--indigo); background: var(--indigo-dim); }

.ag-flyout { position: fixed; top: 52px; bottom: 0; width: min(300px, 88vw); background: var(--surface); border-right: 1px solid var(--border); z-index: 500; display: flex; flex-direction: column; overflow: hidden; transition: transform 0.28s cubic-bezier(0.25, 1, 0.5, 1); left: 0; transform: translateX(-100%); }
.ag-flyout.open { transform: translateX(0); }
.ag-flyout-backdrop { position: fixed; inset: 52px 0 0 0; background: rgba(0,0,0,0.45); z-index: 499; display: none; backdrop-filter: blur(2px); }
.ag-flyout-backdrop.visible { display: block; }
.flyout-head { padding: 12px 14px 10px; border-bottom: 1px solid var(--border); flex-shrink: 0; display: flex; align-items: center; justify-content: space-between; }
.flyout-head-title { font-family: var(--mono); font-size: 0.65rem; color: var(--indigo); text-transform: uppercase; letter-spacing: 2px; }

.left-tabs { display: flex; border-bottom: 1px solid var(--border); flex-shrink: 0; }
.left-tab { flex: 1; padding: 8px 4px; font-family: var(--mono); font-size: 0.65rem; color: var(--text-dim); text-align: center; cursor: pointer; text-transform: uppercase; border-bottom: 2px solid transparent; background: none; border-top: none; border-left: none; border-right: none; }
.left-tab.active { color: var(--indigo); border-bottom-color: var(--indigo); }
.left-tab-body { flex: 1; overflow: hidden; position: relative; }
.left-tab-content { position: absolute; inset: 0; overflow-y: auto; display: none; padding: 12px; }
.left-tab-content.active { display: block; }

.ctx-group { margin-bottom: 12px; }
.ctx-label { font-family: var(--mono); font-size: 0.62rem; color: var(--text-dim); text-transform: uppercase; letter-spacing: 1px; margin-bottom: 5px; display: block; }
.ctx-textarea, .ctx-input, .ctx-select { width: 100%; background: var(--card); border: 1px solid var(--border); border-radius: var(--radius); color: var(--text); font-family: var(--mono); font-size: 0.73rem; padding: 7px 10px; }
.ctx-textarea { min-height: 60px; resize: vertical; line-height: 1.5; }
.ctx-textarea:focus, .ctx-input:focus, .ctx-select:focus { outline: none; border-color: var(--indigo); }
.ctx-select { appearance: none; background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='8' viewBox='0 0 12 8'%3E%3Cpath d='M1 1l5 5 5-5' stroke='%235a6a80' stroke-width='1.5' fill='none' stroke-linecap='round'/%3E%3C/svg%3E"); background-repeat: no-repeat; background-position: right 10px center; padding-right: 28px; }
.hint { font-family: var(--mono); font-size: 0.63rem; color: var(--text-dim); margin-top: 4px; }

.ag-item { display: flex; align-items: flex-start; gap: 8px; padding: 8px 10px; background: var(--card); border: 1px solid var(--border); border-radius: var(--radius); cursor: pointer; font-family: var(--mono); font-size: 0.7rem; margin-bottom: 6px; }
.ag-item:hover, .ag-item.active { border-color: var(--indigo); background: var(--indigo-dim); }
.ag-item-body { flex: 1; min-width: 0; }
.ag-item-title { color: var(--text); font-weight: 700; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.ag-item-meta { color: var(--text-dim); margin-top: 3px; font-size: 0.62rem; display: flex; gap: 6px; align-items: center; flex-wrap: wrap; }
.status-chip { font-size: 0.58rem; padding: 1px 6px; border-radius: 10px; border: 1px solid var(--border-glow); text-transform: uppercase; font-family: var(--mono); }
.status-chip.running { color: var(--amber); border-color: var(--amber); }
.status-chip.waiting_human { color: var(--indigo); border-color: var(--indigo); background: var(--indigo-dim); }
.status-chip.done { color: var(--green); border-color: var(--green); background: var(--green-dim); }
.status-chip.failed, .status-chip.cancelled { color: var(--red); border-color: var(--red); background: var(--red-dim); }

.ag-main { flex: 1; display: flex; flex-direction: column; overflow: hidden; background: var(--bg); }
.ag-feed { flex: 1; overflow-y: auto; padding: 18px; display: flex; flex-direction: column; gap: 12px; }
.empty-state { text-align: center; padding: 36px 16px; color: var(--text-dim); font-family: var(--mono); font-size: 0.78rem; }

.run-header { border-bottom: 1px solid var(--border); padding-bottom: 12px; display: flex; flex-direction: column; gap: 8px; }
.run-title { font-size: 1.15rem; color: var(--indigo); font-weight: 700; font-family: var(--sans); }
.run-meta { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; font-family: var(--mono); font-size: 0.72rem; color: var(--text-dim); }

.phase-section { background: var(--card); border: 1px solid var(--border); border-radius: var(--radius); padding: 14px; }
.phase-section-title { font-family: var(--mono); font-size: 0.72rem; color: var(--indigo); text-transform: uppercase; letter-spacing: 1.5px; margin-bottom: 10px; display: flex; align-items: center; justify-content: space-between; }

.ev-card { background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius); padding: 8px 10px; margin-bottom: 6px; font-family: var(--mono); font-size: 0.72rem; }
.ev-card.tool { border-left: 3px solid var(--amber); }
.ev-card.assistant { border-left: 3px solid var(--indigo); }
.ev-card.human, .ev-card.user { border-left: 3px solid var(--green); }
.ev-body { margin-top: 6px; background: var(--bg); border: 1px solid var(--border); border-radius: 4px; padding: 8px; max-height: 240px; overflow-y: auto; white-space: pre-wrap; word-break: break-word; font-size: 0.7rem; color: var(--text); }

.tools-check-box { max-height: 180px; overflow-y: auto; background: var(--card); border: 1px solid var(--border); border-radius: var(--radius); padding: 6px; }
.tools-check-row { display: flex; align-items: center; gap: 8px; padding: 4px 6px; border-radius: 4px; cursor: pointer; font-family: var(--mono); font-size: 0.71rem; }
.tools-check-row:hover { background: var(--card-hover); }

.ag-modal-overlay { position: fixed; inset: 0; background: rgba(0,0,0,0.8); z-index: 9999; display: none; align-items: center; justify-content: center; padding: 12px; }
.ag-modal-overlay.open { display: flex; }
.ag-modal { background: var(--surface); border: 1px solid var(--border-glow); border-radius: var(--radius-lg); width: 100%; max-width: 740px; max-height: 92vh; display: flex; flex-direction: column; }
.ag-modal-header { padding: 14px 18px; border-bottom: 1px solid var(--border); display: flex; justify-content: space-between; align-items: center; }
.ag-modal-title { font-family: var(--mono); font-size: 0.78rem; color: var(--indigo); text-transform: uppercase; letter-spacing: 1.5px; }
.ag-modal-close { width: 28px; height: 28px; border-radius: 4px; border: 1px solid var(--border); background: transparent; color: var(--text-dim); cursor: pointer; display: flex; align-items: center; justify-content: center; }
.ag-modal-close:hover { border-color: var(--red); color: var(--red); }
.ag-modal-body { padding: 16px 18px; overflow-y: auto; flex: 1; }
.ag-modal-footer { padding: 12px 18px; border-top: 1px solid var(--border); display: flex; justify-content: flex-end; gap: 8px; }

.phase-box { border: 1px solid var(--border); border-radius: var(--radius); padding: 12px; margin-bottom: 14px; background: var(--bg); }
.phase-box-hd { font-family: var(--mono); font-size: 0.68rem; color: var(--indigo); text-transform: uppercase; letter-spacing: 1.2px; margin-bottom: 10px; font-weight: 700; }

.btn-primary { padding: 8px 16px; background: var(--indigo); color: #fff; border: none; border-radius: var(--radius); cursor: pointer; font-family: var(--mono); font-size: 0.75rem; font-weight: 700; text-transform: uppercase; }
.btn-secondary { padding: 7px 14px; background: transparent; color: var(--text-dim); border: 1px solid var(--border); border-radius: var(--radius); cursor: pointer; font-family: var(--mono); font-size: 0.73rem; }
.btn-secondary:hover { border-color: var(--indigo); color: var(--indigo); }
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
</style>
</head>
<body>
<div class="ag-layout">
<div class="ag-flyout-backdrop" id="flyoutBackdrop" onclick="AG.closeFlyouts()"></div>

<header class="ag-header">
  <button class="ag-hamburger" id="hamburgerLeft" onclick="AG.toggleFlyout()">
    <i class="bi bi-layout-text-sidebar"></i>
  </button>
  <div class="ag-logo">
    <div class="ag-logo-icon">🤖</div>
    <span>Agentish</span>
  </div>
  <div style="display:flex;align-items:center;gap:6px;">
    <button class="btn-icon-sm" onclick="AG.openNewTemplateModal()" title="New Bounded Agent Template"><i class="bi bi-plus-circle"></i></button>
    <a href="/wtf.php" class="btn-icon-sm" title="WTF Engine"><i class="bi bi-gear"></i></a>
  </div>
</header>

<div class="ag-flyout" id="flyoutLeft">
  <div class="flyout-head">
    <span class="flyout-head-title">Bounded Agent</span>
    <button class="btn-icon-sm" style="width:24px;height:24px;" onclick="AG.closeFlyouts()"><i class="bi bi-x-lg"></i></button>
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
        <button class="btn-secondary" style="width:100%;font-size:0.7rem;margin-top:10px;" onclick="AG.openNewTemplateModal()">+ New Template</button>
      </div>
    </div>
  </div>
</div>

<main class="ag-main">
  <div class="ag-feed" id="feed">
    <div class="empty-state">
      <div style="font-size:48px;opacity:0.2;margin-bottom:10px;">🤖</div>
      <div style="color:var(--indigo);font-weight:bold;text-transform:uppercase;letter-spacing:2px;">Agentish — Bounded Agent Steps</div>
      <p style="margin-top:10px; max-width:460px; margin-inline:auto;">
        Create reusable bounded agent templates with a pre-loaded Recipe, Tool Profile sandbox, explicit tool allowlist, hard step/time limits, and a strict text or JSON output contract—run standalone or plug into WTF as a single step.
      </p>
      <div style="margin-top:16px;">
        <button class="btn-primary" onclick="AG.openNewTemplateModal()">+ New Template</button>
      </div>
    </div>
  </div>
</main>
</div>

<!-- MODAL: TEMPLATE COMPOSER -->
<div class="ag-modal-overlay" id="templateModal">
  <div class="ag-modal">
    <div class="ag-modal-header">
      <div class="ag-modal-title" id="templateModalTitle">New Agentish Template</div>
      <button class="ag-modal-close" onclick="AG.closeModal('templateModal')"><i class="bi bi-x-lg"></i></button>
    </div>
    <div class="ag-modal-body">
      <input type="hidden" id="tplId">
      <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px;">
        <div class="ctx-group">
          <label class="ctx-label">Template Name</label>
          <input class="ctx-input" type="text" id="tplName" placeholder="e.g. KG Continuity Checker">
        </div>
        <div class="ctx-group">
          <label class="ctx-label">Model ([🔧] = native tools)</label>
          <select class="ctx-select" id="tplModel"></select>
        </div>
      </div>
      <div class="ctx-group">
        <label class="ctx-label">Fallback Model (3 Retries if Main Fails)</label>
        <select class="ctx-select" id="tplFallbackModel"></select>
      </div>
      <div class="ctx-group">
        <label class="ctx-label">Description</label>
        <input class="ctx-input" type="text" id="tplDesc" placeholder="Short summary of what this bounded agent accomplishes">
      </div>

      <!-- SANDOX & RECIPE -->
      <div class="phase-box">
        <div class="phase-box-hd">1. Recipe, Sandbox &amp; Execution Bounds</div>
        <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px;">
          <div class="ctx-group">
            <label class="ctx-label">Pre-Load Recipe (Optional)</label>
            <select class="ctx-select" id="tplRecipe"></select>
          </div>
          <div class="ctx-group">
            <label class="ctx-label">Linked Kickstarter (Optional)</label>
            <select class="ctx-select" id="tplKickstarter"></select>
          </div>
        </div>
        <div style="display:grid; grid-template-columns:1fr; gap:10px;">
          <div class="ctx-group">
            <label class="ctx-label">Tool Profile Sandbox</label>
            <select class="ctx-select" id="tplProfile">
              <option value="production">production (blocks run_shell)</option>
              <option value="kg">kg (blocks run_shell &amp; write_file)</option>
              <option value="readonly">readonly (inspect/search only)</option>
              <option value="full">full (all enabled tools)</option>
            </select>
          </div>
        </div>

        <div style="display:grid; grid-template-columns:1fr 100px 110px; gap:10px;">
          <div class="ctx-group">
            <label class="ctx-label">Tool Protocol</label>
            <select class="ctx-select" id="tplProtocol">
              <option value="auto">auto</option>
              <option value="native">native</option>
              <option value="prompt">prompt</option>
            </select>
          </div>
          <div class="ctx-group">
            <label class="ctx-label">Max Steps</label>
            <input class="ctx-input" type="number" id="tplMaxSteps" min="1" max="200" value="20">
          </div>
          <div class="ctx-group">
            <label class="ctx-label">Max Secs</label>
            <input class="ctx-input" type="number" id="tplMaxSeconds" min="10" max="3600" value="300">
          </div>
        </div>

        <div style="display:flex; gap:16px; flex-wrap:wrap; margin-bottom:10px;">
          <label style="display:flex;align-items:center;gap:6px;font-family:var(--mono);font-size:0.72rem;cursor:pointer;">
            <input type="checkbox" id="tplAutoload" checked style="accent-color:var(--indigo);"> Autoload allowed tools immediately
          </label>
          <label style="display:flex;align-items:center;gap:6px;font-family:var(--mono);font-size:0.72rem;cursor:pointer;">
            <input type="checkbox" id="tplAskHuman" style="accent-color:var(--indigo);"> Allow ask_human pause
          </label>
        </div>

        <div class="ctx-group" style="margin-bottom:0;">
          <label class="ctx-label">Explicit Tool Allowlist (leave all unchecked to allow full profile)</label>
          <input class="ctx-input" id="tplToolFilter" placeholder="Filter tools..." style="margin-bottom:6px;" oninput="AG.renderToolCheckboxes()">
          <div class="tools-check-box" id="tplToolsList"></div>
        </div>
      </div>

      <!-- INPUT / OUTPUT CONTRACT -->
      <div class="phase-box" style="margin-bottom:0;">
        <div class="phase-box-hd">2. Prompt &amp; Output Contract</div>
        <div class="ctx-group">
          <label class="ctx-label">System Prompt (Optional)</label>
          <textarea class="ctx-textarea" id="tplSysPrompt" placeholder="Role &amp; constraints..."></textarea>
        </div>
        <div class="ctx-group">
          <label class="ctx-label">Task Prompt Template (Optional)</label>
          <textarea class="ctx-textarea" id="tplTaskPrompt" placeholder="Use {{source}}, {{shared}}, or {{source.field}} — leave blank to pass Source + Shared directly."></textarea>
        </div>
        <div style="display:grid; grid-template-columns:180px 1fr; gap:10px;">
          <div class="ctx-group" style="margin-bottom:0;">
            <label class="ctx-label">Output Mode</label>
            <select class="ctx-select" id="tplOutputMode" onchange="AG.onOutputModeChange()">
              <option value="text">Text / Markdown</option>
              <option value="json">Strict JSON Contract</option>
            </select>
          </div>
          <div class="ctx-group" id="wrapOutputSchema" style="display:none; margin-bottom:0;">
            <label class="ctx-label">Expected Output JSON Schema (Optional)</label>
            <textarea class="ctx-textarea" id="tplOutputSchema" placeholder='{"type":"object","properties":{"sketch_ids":{"type":"array"}}}'></textarea>
          </div>
        </div>
      </div>
    </div>
    <div class="ag-modal-footer">
      <button class="btn-danger" id="btnDeleteTpl" style="margin-right:auto; display:none;" onclick="AG.deleteTemplate()">Delete</button>
      <button class="btn-secondary" onclick="AG.closeModal('templateModal')">Cancel</button>
      <button class="btn-primary" onclick="AG.saveTemplate()">Save Template</button>
    </div>
  </div>
</div>

<!-- MODAL: START RUN -->
<div class="ag-modal-overlay" id="startRunModal">
  <div class="ag-modal">
    <div class="ag-modal-header">
      <div class="ag-modal-title">Start Bounded Agent Run</div>
      <button class="ag-modal-close" onclick="AG.closeModal('startRunModal')"><i class="bi bi-x-lg"></i></button>
    </div>
    <div class="ag-modal-body">
      <input type="hidden" id="startRunTplId">
      <div class="ctx-group">
        <label class="ctx-label">Run Title (Optional)</label>
        <input class="ctx-input" type="text" id="startRunTitle" placeholder="Defaults to template name + timestamp">
      </div>
      <div class="ctx-group">
        <label class="ctx-label">Kickstarter Template (Optional)</label>
        <select class="ctx-select" id="startRunKickstarter" onchange="AG.onStartRunKsChange()"></select>
      </div>
      <div id="startRunKsFields" style="display:none; padding:10px; margin-bottom:12px; background:var(--bg); border:1px solid var(--border-glow); border-radius:var(--radius);"></div>
      <div class="ctx-group">
        <label class="ctx-label">Task Input ({{source}}) <button type="button" style="float:right; background:none; border:1px solid var(--border); color:var(--text-dim); border-radius:4px; padding:1px 7px; font-family:var(--mono); font-size:0.62rem; cursor:pointer; text-transform:none; letter-spacing:0;" onclick="AG.attachFileToField('startRunSource', this)">📎 Attach File</button></label>
        <textarea class="ctx-textarea" id="startRunSource" style="min-height:130px;"></textarea>
      </div>
      <div class="ctx-group">
        <label class="ctx-label">Shared Context ({{shared}}, Optional) <button type="button" style="float:right; background:none; border:1px solid var(--border); color:var(--text-dim); border-radius:4px; padding:1px 7px; font-family:var(--mono); font-size:0.62rem; cursor:pointer; text-transform:none; letter-spacing:0;" onclick="AG.attachFileToField('startRunShared', this)">📎 Attach File</button></label>
        <textarea class="ctx-textarea" id="startRunShared" style="min-height:80px;"></textarea>
      </div>
      <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px;">
        <div class="ctx-group" style="margin-bottom:0;">
          <label class="ctx-label">Model Override (Optional)</label>
          <select class="ctx-select" id="startRunModel"></select>
        </div>
        <div class="ctx-group" style="margin-bottom:0;">
          <label class="ctx-label">Fallback Model (Optional)</label>
          <select class="ctx-select" id="startRunFallbackModel"></select>
        </div>
      </div>
    </div>
    <div class="ag-modal-footer">
      <button class="btn-secondary" onclick="AG.closeModal('startRunModal')">Cancel</button>
      <button class="btn-primary" onclick="AG.confirmStartRun()">Run Agent</button>
    </div>
  </div>
</div>

<div class="toast-container" id="toastContainer"></div>

<script>
window.AG = (function() {
  let _deps = { tools: [], recipes: [] };
  let _models = [{ id: 'openai', supportsTools: true }, { id: 'claude', supportsTools: true }, { id: 'llama', supportsTools: false }];
  let _templates = [], _runs = [], _currentRun = null, _selectedTools = new Set();
  let _pollTimer = null;
  let _pg = { runsList: { page: 1, limit: 12, total_pages: 1 }, templatesList: { page: 1, limit: 12, total_pages: 1 } };

  async function api(payload, method = 'POST') {
    let url = '/agentish_api.php';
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
    document.querySelectorAll('.ag-modal-overlay').forEach(o => o.addEventListener('click', e => { if (e.target === o) o.classList.remove('open'); }));
    bindPager('runsList', p => loadRuns(p));
    bindPager('templatesList', p => loadTemplates(p));

    try {
      const mr = await fetch('https://gen.pollinations.ai/text/models');
      const md = await mr.json();
      const arr = Array.isArray(md) ? md : (md.data || []);
      if (arr.length) {
        _models = arr.map(x => ({
          id: x.name || x.id,
          supportsTools: (x.tools === true) || (Array.isArray(x.capabilities) && x.capabilities.includes('tools'))
        })).filter(x => !!x.id);
      }
    } catch (e) {}

    try { _deps = await api({ action: 'list_deps' }, 'GET'); } catch (e) {}

    await Promise.all([loadTemplates(1), loadRuns(1)]);
    const active = _runs.find(r => r.status === 'running' || r.status === 'waiting_human');
    if (active) openRun(active.id);
  }

  async function loadTemplates(page = 1) {
    const d = await api({ action: 'list_templates', page, limit: _pg.templatesList.limit }, 'GET');
    _templates = d.templates || [];
    _pg.templatesList = { page: d.page || page, limit: d.limit || 12, total_pages: d.total_pages || 1 };
    const list = document.getElementById('templatesList');
    if (!_templates.length) { list.innerHTML = '<div class="empty-state">No templates yet</div>'; renderPager('templatesList'); return; }
    list.innerHTML = _templates.map(t => `
      <div class="ag-item" onclick="AG.openStartRunModal(${t.id})">
        <div class="ag-item-body">
          <div class="ag-item-title">${esc(t.name)}</div>
          <div class="ag-item-meta">
            <span>${esc(t.tool_profile)}</span> · <span>${t.max_steps}s</span>
            ${t.recipe_slug ? `<span>· ${esc(t.recipe_slug)}</span>` : ''}
            <span style="text-decoration:underline;cursor:pointer;margin-left:auto;" onclick="event.stopPropagation();AG.openEditModal(${t.id})">edit</span>
            <span style="text-decoration:underline;cursor:pointer;margin-left:6px;" onclick="event.stopPropagation();AG.copyTemplate(${t.id})">copy</span>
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
      <div class="ag-item ${(_currentRun && _currentRun.id == r.id) ? 'active' : ''}" onclick="AG.openRun(${r.id})">
        <div class="ag-item-body">
          <div class="ag-item-title">${esc(r.title)}</div>
          <div class="ag-item-meta">
            <span class="status-chip ${r.status}">${esc(r.status)}</span>
            <span>${r.steps_taken} steps</span>
          </div>
        </div>
      </div>`).join('');
    renderPager('runsList');
  }

  function populateDropdowns(modelVal = 'openai', recipeVal = '', ksVal = '', fbVal = '') {
    const mSel = document.getElementById('tplModel');
    mSel.innerHTML = _models.map(m => `<option value="${esc(m.id)}">${esc(m.supportsTools ? m.id + ' [🔧]' : m.id)}</option>`).join('');
    if (modelVal && !_models.some(m => m.id === modelVal)) {
      mSel.innerHTML += `<option value="${esc(modelVal)}">${esc(modelVal)}</option>`;
    }
    mSel.value = modelVal || 'openai';

    const fbSel = document.getElementById('tplFallbackModel');
    if (fbSel) {
      fbSel.innerHTML = '<option value="">-- No Fallback --</option>' +
        _models.map(m => `<option value="${esc(m.id)}">${esc(m.supportsTools ? m.id + ' [🔧]' : m.id)}</option>`).join('');
      if (fbVal && !_models.some(m => m.id === fbVal)) fbSel.innerHTML += `<option value="${esc(fbVal)}">${esc(fbVal)}</option>`;
      fbSel.value = fbVal || '';
    }

    const rSel = document.getElementById('tplRecipe');
    rSel.innerHTML = '<option value="">-- No Recipe --</option>' +
      (_deps.recipes || []).map(r => `<option value="${esc(r.slug)}">${esc(r.title)} (${esc(r.slug)})</option>`).join('');
    rSel.value = recipeVal || '';

    const kSel = document.getElementById('tplKickstarter');
    if (kSel) {
      kSel.innerHTML = '<option value="">-- No Linked Kickstarter --</option>' +
        (_deps.kickstarters || []).map(k => `<option value="${k.id}">${esc(k.title)} (${esc(k.slug)})</option>`).join('');
      kSel.value = ksVal ? String(ksVal) : '';
    }
  }

  function renderToolCheckboxes() {
    const q = (document.getElementById('tplToolFilter').value || '').trim().toLowerCase();
    const box = document.getElementById('tplToolsList');
    const filtered = (_deps.tools || []).filter(t => !q || t.name.toLowerCase().includes(q) || (t.category || '').toLowerCase().includes(q));
    box.innerHTML = filtered.map(t => `
      <label class="tools-check-row">
        <input type="checkbox" ${ _selectedTools.has(t.name) ? 'checked' : '' } onchange="AG.toggleToolSelection('${esc(t.name)}', this.checked)" style="accent-color:var(--indigo);">
        <span style="font-weight:700;color:var(--text-bright);">${esc(t.name)}</span>
        <span style="color:var(--text-dim);margin-left:auto;font-size:0.62rem;">${esc(t.category)}</span>
      </label>
    `).join('') || '<div style="padding:8px;color:var(--text-dim);font-size:0.7rem;">No matching tools.</div>';
  }

  function toggleToolSelection(name, checked) {
    if (checked) _selectedTools.add(name);
    else _selectedTools.delete(name);
  }

  function onOutputModeChange() {
    document.getElementById('wrapOutputSchema').style.display =
      document.getElementById('tplOutputMode').value === 'json' ? 'block' : 'none';
  }

  function openNewTemplateModal() {
    document.getElementById('templateModalTitle').textContent = 'New Agentish Template';
    document.getElementById('tplId').value = '';
    document.getElementById('tplName').value = '';
    document.getElementById('tplDesc').value = '';
    document.getElementById('tplProfile').value = 'production';
    document.getElementById('tplProtocol').value = 'auto';
    document.getElementById('tplMaxSteps').value = 20;
    document.getElementById('tplMaxSeconds').value = 300;
    document.getElementById('tplAutoload').checked = true;
    document.getElementById('tplAskHuman').checked = false;
    document.getElementById('tplSysPrompt').value = '';
    document.getElementById('tplTaskPrompt').value = '';
    document.getElementById('tplOutputMode').value = 'text';
    document.getElementById('tplOutputSchema').value = '';
    document.getElementById('tplToolFilter').value = '';
    document.getElementById('btnDeleteTpl').style.display = 'none';
    _selectedTools = new Set();

    populateDropdowns('openai', '');
    renderToolCheckboxes();
    onOutputModeChange();
    document.getElementById('templateModal').classList.add('open');
  }

  function openEditModal(id) {
    const t = _templates.find(x => x.id === id);
    if (!t) return;
    document.getElementById('templateModalTitle').textContent = 'Edit Agentish Template';
    document.getElementById('tplId').value = t.id;
    document.getElementById('tplName').value = t.name;
    document.getElementById('tplDesc').value = t.description || '';
    document.getElementById('tplProfile').value = t.tool_profile || 'production';
    document.getElementById('tplProtocol').value = t.tool_protocol || 'auto';
    document.getElementById('tplMaxSteps').value = t.max_steps || 20;
    document.getElementById('tplMaxSeconds').value = t.max_seconds || 300;
    document.getElementById('tplAutoload').checked = !!t.autoload_all_allowed;
    document.getElementById('tplAskHuman').checked = !!t.allow_ask_human;
    document.getElementById('tplSysPrompt').value = t.system_prompt || '';
    document.getElementById('tplTaskPrompt').value = t.task_prompt_template || '';
    document.getElementById('tplOutputMode').value = t.output_mode || 'text';
    document.getElementById('tplOutputSchema').value = t.output_schema_json || '';
    document.getElementById('tplToolFilter').value = '';
    document.getElementById('btnDeleteTpl').style.display = 'inline-flex';
    _selectedTools = new Set(t.allowed_tools || []);

    populateDropdowns(t.model, t.recipe_slug, t.kickstarter_id, t.fallback_model || '');
    renderToolCheckboxes();
    onOutputModeChange();
    document.getElementById('templateModal').classList.add('open');
  }

  async function saveTemplate() {
    const payload = {
      id: parseInt(document.getElementById('tplId').value, 10) || null,
      name: document.getElementById('tplName').value.trim(),
      description: document.getElementById('tplDesc').value.trim(),
      model: document.getElementById('tplModel').value,
      fallback_model: document.getElementById('tplFallbackModel')?.value || '',
      recipe_slug: document.getElementById('tplRecipe').value || null,
      kickstarter_id: parseInt(document.getElementById('tplKickstarter').value, 10) || null,
      tool_profile: document.getElementById('tplProfile').value,
      tool_protocol: document.getElementById('tplProtocol').value,
      max_steps: parseInt(document.getElementById('tplMaxSteps').value, 10) || 20,
      max_seconds: parseInt(document.getElementById('tplMaxSeconds').value, 10) || 300,
      autoload_all_allowed: document.getElementById('tplAutoload').checked,
      allow_ask_human: document.getElementById('tplAskHuman').checked,
      allowed_tools: Array.from(_selectedTools),
      system_prompt: document.getElementById('tplSysPrompt').value,
      task_prompt_template: document.getElementById('tplTaskPrompt').value,
      output_mode: document.getElementById('tplOutputMode').value,
      output_schema_json: document.getElementById('tplOutputSchema').value.trim(),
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
    try { await api({ action: 'copy_template', id }); await loadTemplates(1); toast('Copied', 'success'); }
    catch (e) { toast(e.message, 'error'); }
  }

  async function deleteTemplate() {
    const id = parseInt(document.getElementById('tplId').value, 10);
    if (!id || !confirm('Delete this template?')) return;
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

  function onStartRunKsChange() {
    const sel = document.getElementById('startRunKickstarter');
    const box = document.getElementById('startRunKsFields');
    if (!sel || !box) return;
    const ksId = parseInt(sel.value, 10) || 0;
    const ks = (_deps.kickstarters || []).find(k => k.id === ksId);
    if (!ks || !Array.isArray(ks.fields) || !ks.fields.length) {
      box.style.display = 'none';
      box.innerHTML = '';
      return;
    }
    box.style.display = 'block';
    box.innerHTML = ks.fields.map(f => {
      const fid = `agKsField_${f.key}`;
      const defVal = f.default !== undefined && f.default !== null ? String(f.default) : '';
      if (f.type === 'wtf_workflow_select') {
        const opts = '<option value="">-- Select WTF Workflow --</option>' +
          (_deps.wtf_workflows || []).map(w => `<option value="${w.id}" ${String(defVal) === String(w.id) ? 'selected' : ''}>#${w.id}: ${esc(w.title)}</option>`).join('');
        return `<div class="ctx-group"><label class="ctx-label">${esc(f.label)}</label><select class="ctx-select ag-ks-val" id="${esc(fid)}" data-ks-key="${esc(f.key)}" data-ks-type="wtf_workflow_select">${opts}</select></div>`;
      }
      if (f.type === 'textarea') {
        return `<div class="ctx-group"><label class="ctx-label">${esc(f.label)} <button type="button" style="float:right;background:none;border:1px solid var(--border);color:var(--text-dim);border-radius:4px;padding:1px 7px;font-family:var(--mono);font-size:0.62rem;cursor:pointer;text-transform:none;" onclick="AG.attachFileToField('${esc(fid)}', this)">📎 Attach File</button></label><textarea class="ctx-textarea ag-ks-val" id="${esc(fid)}" data-ks-key="${esc(f.key)}" data-ks-type="textarea" style="min-height:90px;" placeholder="${esc(f.placeholder || '')}">${esc(defVal)}</textarea></div>`;
      }
      if (f.type === 'select') {
        const rawOpts = Array.isArray(f.options) ? f.options : String(f.options || '').split(',').map(s => s.trim()).filter(Boolean);
        const opts = rawOpts.map(o => `<option value="${esc(o)}" ${defVal === o ? 'selected' : ''}>${esc(o)}</option>`).join('');
        return `<div class="ctx-group"><label class="ctx-label">${esc(f.label)}</label><select class="ctx-select ag-ks-val" id="${esc(fid)}" data-ks-key="${esc(f.key)}" data-ks-type="select">${opts}</select></div>`;
      }
      if (f.type === 'checkbox') {
        const chk = (defVal === '1' || defVal === 'true' || defVal === 'yes') ? 'checked' : '';
        return `<div class="ctx-group"><label style="display:flex;align-items:center;gap:6px;font-family:var(--mono);font-size:0.72rem;cursor:pointer;"><input type="checkbox" class="ag-ks-val" id="${esc(fid)}" data-ks-key="${esc(f.key)}" data-ks-type="checkbox" ${chk}> ${esc(f.label)}</label></div>`;
      }
      return `<div class="ctx-group"><label class="ctx-label">${esc(f.label)}</label><input type="${f.type === 'number' ? 'number' : 'text'}" class="ctx-input ag-ks-val" id="${esc(fid)}" data-ks-key="${esc(f.key)}" data-ks-type="${esc(f.type || 'text')}" value="${esc(defVal)}" placeholder="${esc(f.placeholder || '')}"></div>`;
    }).join('');
  }

  function openStartRunModal(tplId) {
    document.getElementById('startRunTplId').value = tplId;
    document.getElementById('startRunTitle').value = '';
    document.getElementById('startRunSource').value = '';
    document.getElementById('startRunShared').value = '';
    const tpl = _templates.find(x => x.id === tplId);
    const kSel = document.getElementById('startRunKickstarter');
    if (kSel) {
      kSel.innerHTML = '<option value="">-- None (Raw Source Input) --</option>' +
        (_deps.kickstarters || []).map(k => `<option value="${k.id}">${esc(k.title)} (${esc(k.slug)})</option>`).join('');
      kSel.value = (tpl && tpl.kickstarter_id) ? String(tpl.kickstarter_id) : '';
      onStartRunKsChange();
    }
    const sm = document.getElementById('startRunModel'), sfb = document.getElementById('startRunFallbackModel');
    const mOpts = _models.map(m => `<option value="${esc(m.id)}">${esc(m.supportsTools ? m.id + ' [🔧]' : m.id)}</option>`).join('');
    if (sm) sm.innerHTML = '<option value="">-- Template Default --</option>' + mOpts;
    if (sfb) sfb.innerHTML = '<option value="">-- Template Default --</option>' + mOpts;
    document.getElementById('startRunModal').classList.add('open');
  }

  async function confirmStartRun() {
    try {
      const ksId = parseInt(document.getElementById('startRunKickstarter')?.value || '0', 10) || null;
      let ksValues = null;
      if (ksId) {
        ksValues = {};
        document.querySelectorAll('#startRunKsFields .ag-ks-val').forEach(el => {
          const k = el.dataset.ksKey;
          const t = el.dataset.ksType;
          if (t === 'checkbox') ksValues[k] = el.checked ? 'yes' : '';
          else ksValues[k] = el.value;
        });
      }
      const d = await api({
        action: 'start_run',
        template_id: parseInt(document.getElementById('startRunTplId').value, 10),
        title: document.getElementById('startRunTitle').value.trim() || null,
        source_text: document.getElementById('startRunSource').value,
        shared_text: document.getElementById('startRunShared').value.trim() || null,
        kickstarter_id: ksId,
        kickstarter_values: ksValues,
        model_override: document.getElementById('startRunModel')?.value || null,
        fallback_model: document.getElementById('startRunFallbackModel')?.value || null,
      });
      closeModal('startRunModal');
      setLeftTab('runs');
      await loadRuns(1);
      await openRun(d.run.id);
    } catch (e) { toast(e.message, 'error'); }
  }

  async function openRun(id, silent = false) {
    try {
      const d = await api({ action: 'get_run', id }, 'GET');
      _currentRun = d.run;
      renderRun();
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

  async function sendHumanReply() {
    if (!_currentRun) return;
    const inp = document.getElementById('humanReplyInput');
    const reply = (inp?.value || '').trim();
    if (!reply) return;
    try {
      await api({ action: 'reply_human', run_id: _currentRun.id, reply });
      toast('Resuming agent...', 'success');
      openRun(_currentRun.id, false);
    } catch (e) { toast(e.message, 'error'); }
  }

  function downloadOutput() {
    if (!_currentRun || !_currentRun.final_output_text) return;
    const ext = _currentRun.output_mode === 'json' ? 'json' : 'txt';
    const blob = new Blob([_currentRun.final_output_text], { type: 'text/plain;charset=utf-8' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url; a.download = `agentish_run_${_currentRun.id}.${ext}`; a.click();
    setTimeout(() => URL.revokeObjectURL(url), 1500);
  }

  function renderRun() {
    if (!_currentRun) return;
    const r = _currentRun;
    let html = `
      <div class="run-header">
        <div class="run-title">${esc(r.title)}</div>
        <div class="run-meta">
          <span class="status-chip ${esc(r.status)}">${esc(r.status)}</span>
          <span>profile: <strong>${esc(r.tool_profile)}</strong></span>
          ${r.recipe_slug ? `<span>recipe: <strong>${esc(r.recipe_slug)}</strong></span>` : ''}
          <span>${r.steps_taken} steps · ${r.elapsed_seconds}s</span>
          ${r.is_generating ? `<button class="btn-secondary" style="padding:3px 10px;" onclick="AG.stopRun()">Stop</button>` : ''}
          ${r.status === 'done' && r.final_output_text ? `<button class="btn-secondary" style="border-color:var(--green);color:var(--green);" onclick="AG.downloadOutput()"><i class="bi bi-download"></i> Download Output</button>` : ''}
        </div>
        ${r.last_error ? `<div style="color:var(--red);font-family:var(--mono);font-size:0.75rem;">${esc(r.last_error)}</div>` : ''}
      </div>
    `;

    if (r.status === 'waiting_human') {
      html += `
        <div class="phase-section" style="border-color:var(--indigo);">
          <div class="phase-section-title"><span>Agent Requests Human Input</span></div>
          <div style="font-family:var(--mono);font-size:0.78rem;margin-bottom:10px;color:var(--text-bright);">${esc(r.human_question || 'Please provide guidance to continue.')}</div>
          <textarea class="ctx-textarea" id="humanReplyInput" placeholder="Enter your answer..."></textarea>
          <div style="margin-top:8px;display:flex;justify-content:flex-end;">
            <button class="btn-primary" onclick="AG.sendHumanReply()">Send &amp; Resume</button>
          </div>
        </div>
      `;
    }

    if (r.plan && Array.isArray(r.plan.steps) && r.plan.steps.length) {
      html += `<div class="phase-section">
        <div class="phase-section-title"><span>Plan: ${esc(r.plan.title || 'Agent Plan')}</span></div>
        ${r.plan.steps.map(s => `<div style="font-family:var(--mono);font-size:0.71rem;padding:3px 0;">[${esc(s.status)}] ${esc(s.title)}</div>`).join('')}
      </div>`;
    }

    html += `<div class="phase-section"><div class="phase-section-title"><span>Execution Trace (${(r.events || []).length} events)</span></div>`;
    html += (r.events || []).map(ev => {
      const label = ev.event_type === 'tool' ? `Tool Result: ${ev.tool_name}` :
        (ev.event_type === 'assistant' && ev.tool_calls && ev.tool_calls.length ? `Assistant → Calls (${ev.tool_calls.map(tc => tc.function?.name).join(', ')})` : ev.event_type.toUpperCase());
      const body = ev.event_type === 'assistant' && ev.tool_calls && ev.tool_calls.length
        ? ((ev.content ? ev.content + '\n\n' : '') + JSON.stringify(ev.tool_calls, null, 2))
        : (ev.content || '');
      return `
        <details class="ev-card ${esc(ev.event_type)}" ${ev.event_type === 'human' ? 'open' : ''}>
          <summary style="cursor:pointer;font-weight:700;">${esc(label)}</summary>
          <div class="ev-body">${esc(body)}</div>
        </details>
      `;
    }).join('') || '<div style="font-family:var(--mono);font-size:0.75rem;color:var(--text-dim);">Waiting for first step...</div>';
    html += `</div>`;

    if (r.final_output_text) {
      html += `
        <div class="phase-section">
          <div class="phase-section-title"><span>Final Output (${esc(r.output_mode)})</span></div>
          <div class="ev-body" style="max-height:420px;">${esc(r.final_output_text)}</div>
        </div>
      `;
    }

    document.getElementById('feed').innerHTML = html;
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
  function esc(s) { if (s === null || s === undefined) return ''; const d = document.createElement('div'); d.textContent = String(s); return d.innerHTML; }

  return {
    init, toggleFlyout, closeFlyouts, closeModal,
    openNewTemplateModal, openEditModal, saveTemplate, copyTemplate, deleteTemplate,
    renderToolCheckboxes, toggleToolSelection, onOutputModeChange,
    openStartRunModal, onStartRunKsChange, confirmStartRun, attachFileToField, openRun, stopRun, sendHumanReply, downloadOutput
  };
})();

document.addEventListener('DOMContentLoaded', () => { if (window.AG) window.AG.init(); });
</script>
</body>
</html>
