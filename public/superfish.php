<?php
// public/superfish.php
// ─────────────────────────────────────────────────────────────────────────────
// SUPERFISH 🐳 — QA & Self-Healing Supervisor Control Panel
// Admin UI for configuring per-module supervisor policies (trigger mode,
// model, tool profile, step/time ceilings, recipes, instructions) and
// monitoring live/historical autonomous rescue & QA traces.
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
<title>Superfish — QA &amp; Rescue Supervisor</title>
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
  --amber: #f5a623; --amber-dim: rgba(245,166,35,0.1);
  --green: #22d3a0; --green-dim: rgba(34,211,160,0.1);
  --red: #f05060; --red-dim: rgba(240,80,96,0.1);
  --cyan: #06b6d4; --cyan-dim: rgba(6,182,212,0.1); --cyan-mid: rgba(6,182,212,0.18); --cyan-glow: rgba(6,182,212,0.45);
  --mono: 'Space Mono', 'Fira Mono', monospace; --sans: 'Syne', system-ui, sans-serif;
  --radius: 6px; --radius-lg: 10px;
}
:root[data-theme="light"], html[data-theme="light"] {
  --bg: #f6f8fa; --surface: #e1e4e8; --card: #ffffff; --card-hover: #f3f4f6;
  --border: #d1d5db; --border-glow: #9ca3af; --text: #111827; --text-dim: #4b5563; --text-bright: #000000;
  --amber: #d97706; --amber-dim: rgba(217,119,6,0.1);
  --green: #059669; --green-dim: rgba(5,150,105,0.1);
  --red: #dc2626; --red-dim: rgba(220,38,38,0.1);
  --cyan: #0891b2; --cyan-dim: rgba(8,145,178,0.1); --cyan-mid: rgba(8,145,178,0.18); --cyan-glow: rgba(8,145,178,0.4);
}
*, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
html, body { height: 100%; background: var(--bg); color: var(--text); font-family: var(--sans); font-size: 14px; overflow: hidden; }
::-webkit-scrollbar { width: 4px; height: 4px; }
::-webkit-scrollbar-thumb { background: var(--border-glow); border-radius: 4px; }

.sf-layout { display: flex; flex-direction: column; height: 100vh; height: 100dvh; }
.sf-header { height: 52px; flex-shrink: 0; display: flex; align-items: center; justify-content: space-between; padding: 0 16px; background: var(--surface); border-bottom: 1px solid var(--border); z-index: 100; }
.sf-logo { display: flex; align-items: center; gap: 10px; font-family: var(--mono); font-size: 0.82rem; font-weight: 700; color: var(--cyan); letter-spacing: 2px; text-transform: uppercase; }
.sf-logo-icon { width: 28px; height: 28px; background: var(--cyan-mid); border: 1px solid var(--cyan-glow); border-radius: var(--radius); display: flex; align-items: center; justify-content: center; font-size: 15px; }
.btn-icon-sm { width: 32px; height: 32px; border-radius: var(--radius); border: 1px solid var(--border); background: var(--card); color: var(--text-dim); cursor: pointer; display: flex; align-items: center; justify-content: center; font-size: 14px; text-decoration: none; }
.btn-icon-sm:hover { border-color: var(--cyan); color: var(--cyan); background: var(--cyan-dim); }
.sf-hamburger { display: flex; align-items: center; justify-content: center; width: 36px; height: 36px; border-radius: var(--radius); border: 1px solid var(--border); background: var(--card); color: var(--text-dim); cursor: pointer; flex-shrink: 0; font-size: 16px; }
.sf-hamburger:hover, .sf-hamburger.open { border-color: var(--cyan); color: var(--cyan); background: var(--cyan-dim); }

.sf-flyout { position: fixed; top: 52px; bottom: 0; width: min(310px, 88vw); background: var(--surface); border-right: 1px solid var(--border); z-index: 500; display: flex; flex-direction: column; overflow: hidden; transition: transform 0.28s cubic-bezier(0.25, 1, 0.5, 1); left: 0; transform: translateX(-100%); }
.sf-flyout.open { transform: translateX(0); }
.sf-flyout-backdrop { position: fixed; inset: 52px 0 0 0; background: rgba(0,0,0,0.45); z-index: 499; display: none; backdrop-filter: blur(2px); }
.sf-flyout-backdrop.visible { display: block; }
.flyout-head { padding: 12px 14px 10px; border-bottom: 1px solid var(--border); flex-shrink: 0; display: flex; align-items: center; justify-content: space-between; }
.flyout-head-title { font-family: var(--mono); font-size: 0.65rem; color: var(--cyan); text-transform: uppercase; letter-spacing: 2px; }

.left-tabs { display: flex; border-bottom: 1px solid var(--border); flex-shrink: 0; }
.left-tab { flex: 1; padding: 8px 4px; font-family: var(--mono); font-size: 0.65rem; color: var(--text-dim); text-align: center; cursor: pointer; text-transform: uppercase; border-bottom: 2px solid transparent; background: none; border-top: none; border-left: none; border-right: none; }
.left-tab.active { color: var(--cyan); border-bottom-color: var(--cyan); }
.left-tab-body { flex: 1; overflow: hidden; position: relative; }
.left-tab-content { position: absolute; inset: 0; overflow-y: auto; display: none; padding: 12px; }
.left-tab-content.active { display: block; }

.ctx-group { margin-bottom: 12px; }
.ctx-label { font-family: var(--mono); font-size: 0.62rem; color: var(--text-dim); text-transform: uppercase; letter-spacing: 1px; margin-bottom: 5px; display: block; }
.ctx-textarea, .ctx-input, .ctx-select { width: 100%; background: var(--card); border: 1px solid var(--border); border-radius: var(--radius); color: var(--text); font-family: var(--mono); font-size: 0.73rem; padding: 7px 10px; }
.ctx-textarea { min-height: 75px; resize: vertical; line-height: 1.5; }
.ctx-textarea:focus, .ctx-input:focus, .ctx-select:focus { outline: none; border-color: var(--cyan); }
.ctx-select { appearance: none; background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='8' viewBox='0 0 12 8'%3E%3Cpath d='M1 1l5 5 5-5' stroke='%235a6a80' stroke-width='1.5' fill='none' stroke-linecap='round'/%3E%3C/svg%3E"); background-repeat: no-repeat; background-position: right 10px center; padding-right: 28px; }

.sf-item { display: flex; align-items: flex-start; gap: 8px; padding: 8px 10px; background: var(--card); border: 1px solid var(--border); border-radius: var(--radius); cursor: pointer; font-family: var(--mono); font-size: 0.7rem; margin-bottom: 6px; }
.sf-item:hover, .sf-item.active { border-color: var(--cyan); background: var(--cyan-dim); }
.sf-item-body { flex: 1; min-width: 0; }
.sf-item-title { color: var(--text); font-weight: 700; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.sf-item-meta { color: var(--text-dim); margin-top: 3px; font-size: 0.62rem; display: flex; gap: 6px; align-items: center; flex-wrap: wrap; }

.status-chip { font-size: 0.58rem; padding: 1px 6px; border-radius: 10px; border: 1px solid var(--border-glow); text-transform: uppercase; font-family: var(--mono); }
.status-chip.running, .status-chip.on_failure { color: var(--amber); border-color: var(--amber); background: var(--amber-dim); }
.status-chip.rescued, .status-chip.qa_passed, .status-chip.qa_fixed { color: var(--green); border-color: var(--green); background: var(--green-dim); }
.status-chip.qa_on_run_end, .status-chip.qa_every_step { color: var(--cyan); border-color: var(--cyan); background: var(--cyan-dim); }
.status-chip.escalated, .status-chip.failed { color: var(--red); border-color: var(--red); background: var(--red-dim); }
.status-chip.off { color: var(--text-dim); }

.sf-main { flex: 1; display: flex; flex-direction: column; overflow: hidden; background: var(--bg); }
.sf-feed { flex: 1; overflow-y: auto; padding: 18px; display: flex; flex-direction: column; gap: 14px; }

.policy-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(260px, 1fr)); gap: 10px; }
.policy-card { background: var(--card); border: 1px solid var(--border); border-radius: var(--radius); padding: 12px; display: flex; flex-direction: column; gap: 6px; cursor: pointer; transition: border-color 0.15s; }
.policy-card:hover { border-color: var(--cyan); }
.policy-card-head { display: flex; align-items: center; justify-content: space-between; font-family: var(--mono); font-size: 0.78rem; font-weight: 700; color: var(--text-bright); text-transform: uppercase; }
.policy-card-meta { font-family: var(--mono); font-size: 0.65rem; color: var(--text-dim); line-height: 1.5; }

.phase-section { background: var(--card); border: 1px solid var(--border); border-radius: var(--radius); padding: 14px; }
.phase-section-title { font-family: var(--mono); font-size: 0.72rem; color: var(--cyan); text-transform: uppercase; letter-spacing: 1.5px; margin-bottom: 10px; display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 8px; }

.run-header { border-bottom: 1px solid var(--border); padding-bottom: 12px; display: flex; flex-direction: column; gap: 8px; }
.run-title { font-size: 1.12rem; color: var(--cyan); font-weight: 700; font-family: var(--sans); }
.run-meta { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; font-family: var(--mono); font-size: 0.72rem; color: var(--text-dim); }

.ev-card { background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius); padding: 8px 10px; margin-bottom: 6px; font-family: var(--mono); font-size: 0.72rem; }
.ev-card.tool { border-left: 3px solid var(--amber); }
.ev-card.assistant { border-left: 3px solid var(--cyan); }
.ev-card.user { border-left: 3px solid var(--green); }
.ev-body { margin-top: 6px; background: var(--bg); border: 1px solid var(--border); border-radius: 4px; padding: 8px; max-height: 240px; overflow-y: auto; white-space: pre-wrap; word-break: break-word; font-size: 0.7rem; color: var(--text); }

.sf-modal-overlay { position: fixed; inset: 0; background: rgba(0,0,0,0.8); z-index: 9999; display: none; align-items: center; justify-content: center; padding: 12px; }
.sf-modal-overlay.open { display: flex; }
.sf-modal { background: var(--surface); border: 1px solid var(--border-glow); border-radius: var(--radius-lg); width: 100%; max-width: 740px; max-height: 92vh; display: flex; flex-direction: column; }
.sf-modal-header { padding: 14px 18px; border-bottom: 1px solid var(--border); display: flex; justify-content: space-between; align-items: center; }
.sf-modal-title { font-family: var(--mono); font-size: 0.78rem; color: var(--cyan); text-transform: uppercase; letter-spacing: 1.5px; }
.sf-modal-close { width: 28px; height: 28px; border-radius: 4px; border: 1px solid var(--border); background: transparent; color: var(--text-dim); cursor: pointer; display: flex; align-items: center; justify-content: center; }
.sf-modal-close:hover { border-color: var(--red); color: var(--red); }
.sf-modal-body { padding: 16px 18px; overflow-y: auto; flex: 1; }
.sf-modal-footer { padding: 12px 18px; border-top: 1px solid var(--border); display: flex; justify-content: flex-end; gap: 8px; }

.btn-primary { padding: 8px 16px; background: var(--cyan); color: #000; border: none; border-radius: var(--radius); cursor: pointer; font-family: var(--mono); font-size: 0.75rem; font-weight: 700; text-transform: uppercase; }
.btn-secondary { padding: 7px 14px; background: transparent; color: var(--text-dim); border: 1px solid var(--border); border-radius: var(--radius); cursor: pointer; font-family: var(--mono); font-size: 0.73rem; }
.btn-secondary:hover { border-color: var(--cyan); color: var(--cyan); }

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
<div class="sf-layout">
<div class="sf-flyout-backdrop" id="flyoutBackdrop" onclick="SF.closeFlyouts()"></div>

<header class="sf-header">
  <button class="sf-hamburger" id="hamburgerLeft" onclick="SF.toggleFlyout()">
    <i class="bi bi-layout-text-sidebar"></i>
  </button>
  <div class="sf-logo">
    <div class="sf-logo-icon">🐳</div>
    <span>Superfish</span>
  </div>
  <div style="display:flex;align-items:center;gap:6px;">
    <button id="masterToggleBtn" class="status-chip" style="cursor:pointer; font-size:0.68rem; padding:4px 10px; border-radius:14px; font-weight:700; transition:all 0.2s;" onclick="SF.toggleGlobalMaster()" title="Click to pause/resume Superfish globally"></button>
    <button class="btn-icon-sm" onclick="SF.openManualModal()" title="Dispatch Manual Rescue"><i class="bi bi-play-circle"></i></button>
    <a href="/wtf.php" class="btn-icon-sm" title="WTF Engine"><i class="bi bi-gear"></i></a>
  </div>
</header>

<div class="sf-flyout" id="flyoutLeft">
  <div class="flyout-head">
    <span class="flyout-head-title">Supervisor 🐳</span>
    <button class="btn-icon-sm" style="width:24px;height:24px;" onclick="SF.closeFlyouts()"><i class="bi bi-x-lg"></i></button>
  </div>
  <div style="display:flex;flex-direction:column;flex:1;overflow:hidden;">
    <div class="left-tabs">
      <button class="left-tab active" data-ltab="incidents">Incidents</button>
      <button class="left-tab" data-ltab="policies">Policies</button>
    </div>
    <div class="left-tab-body">
      <div class="left-tab-content active" id="ltab-incidents">
        <div id="incidentsList"></div>
        <div class="pg-bar" id="incidentsListPager" style="display:none;">
          <button class="pg-btn" id="incidentsListPagerPrev"><i class="bi bi-chevron-left"></i></button>
          <input type="text" class="pg-input" id="incidentsListPagerInput" inputmode="numeric">
          <span class="pg-of">/ <span id="incidentsListPagerTotal">1</span></span>
          <button class="pg-btn" id="incidentsListPagerNext"><i class="bi bi-chevron-right"></i></button>
        </div>
      </div>
      <div class="left-tab-content" id="ltab-policies">
        <div id="policiesSidebarList"></div>
      </div>
    </div>
  </div>
</div>

<main class="sf-main">
  <div class="sf-feed" id="feed"></div>
</main>
</div>

<!-- MODAL: POLICY EDITOR -->
<div class="sf-modal-overlay" id="policyModal">
  <div class="sf-modal">
    <div class="sf-modal-header">
      <div class="sf-modal-title" id="policyModalTitle">Edit Supervisor Policy</div>
      <button class="sf-modal-close" onclick="SF.closeModal('policyModal')"><i class="bi bi-x-lg"></i></button>
    </div>
    <div class="sf-modal-body">
      <input type="hidden" id="polModuleKey">
      <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px;">
        <div class="ctx-group">
          <label class="ctx-label">Trigger Mode</label>
          <select class="ctx-select" id="polTriggerMode">
            <option value="off">off (Disabled)</option>
            <option value="on_failure">on_failure (Auto-Rescue Failures)</option>
            <option value="qa_on_run_end">qa_on_run_end (QA at End of Run + Rescue)</option>
            <option value="qa_every_step">qa_every_step (QA Every Step + Rescue)</option>
          </select>
        </div>
        <div class="ctx-group">
          <label class="ctx-label">Supervisor Model ([🔧] = native tools)</label>
          <select class="ctx-select" id="polModel"></select>
        </div>
      </div>

      <div style="display:grid; grid-template-columns:1fr 1fr 1fr; gap:10px;">
        <div class="ctx-group">
          <label class="ctx-label">Tool Profile</label>
          <select class="ctx-select" id="polProfile">
            <option value="full">full (All Tools incl. Shell)</option>
            <option value="production">production (No Shell)</option>
            <option value="kg">kg (KG Only)</option>
            <option value="readonly">readonly (Inspect Only)</option>
          </select>
        </div>
        <div class="ctx-group">
          <label class="ctx-label">Tool Protocol</label>
          <select class="ctx-select" id="polProtocol">
            <option value="auto">auto</option>
            <option value="native">native</option>
            <option value="prompt">prompt</option>
          </select>
        </div>
        <div class="ctx-group">
          <label class="ctx-label">Tool Loading</label>
          <select class="ctx-select" id="polLoading">
            <option value="manifest">Full Manifest</option>
            <option value="all">All Schemas Upfront</option>
          </select>
        </div>
      </div>

      <div style="display:grid; grid-template-columns:1fr 1fr 1fr; gap:10px;">
        <div class="ctx-group">
          <label class="ctx-label">Max Steps (1–200)</label>
          <input class="ctx-input" type="number" id="polMaxSteps" min="1" max="200" value="100">
        </div>
        <div class="ctx-group">
          <label class="ctx-label">Max Seconds (10–3600)</label>
          <input class="ctx-input" type="number" id="polMaxSeconds" min="10" max="3600" value="600">
        </div>
        <div class="ctx-group">
          <label class="ctx-label">Max Rescues / Run</label>
          <input class="ctx-input" type="number" id="polMaxRescues" min="0" max="20" value="2">
        </div>
      </div>

      <div class="ctx-group">
        <label class="ctx-label">Optional Recipe SOP</label>
        <select class="ctx-select" id="polRecipe"></select>
      </div>

      <div class="ctx-group" style="margin-bottom:0;">
        <label class="ctx-label">Supervisor System Prompt / Recovery Instructions</label>
        <textarea class="ctx-textarea" id="polSystemPrompt" style="min-height:170px;"></textarea>
      </div>
    </div>
    <div class="sf-modal-footer">
      <button class="btn-secondary" onclick="SF.closeModal('policyModal')">Cancel</button>
      <button class="btn-primary" onclick="SF.savePolicy()">Save Policy</button>
    </div>
  </div>
</div>

<!-- MODAL: MANUAL RESCUE DISPATCH -->
<div class="sf-modal-overlay" id="manualModal">
  <div class="sf-modal" style="max-width:520px;">
    <div class="sf-modal-header">
      <div class="sf-modal-title">Dispatch Superfish 🐳 Manually</div>
      <button class="sf-modal-close" onclick="SF.closeModal('manualModal')"><i class="bi bi-x-lg"></i></button>
    </div>
    <div class="sf-modal-body">
      <div class="ctx-group">
        <label class="ctx-label">Module</label>
        <select class="ctx-select" id="manModule">
          <option value="splash">splash</option>
          <option value="swarmish">swarmish</option>
          <option value="wtf">wtf</option>
          <option value="wrish">wrish</option>
          <option value="splashu">splashu</option>
          <option value="sqlish">sqlish</option>
          <option value="agentish">agentish</option>
        </select>
      </div>
      <div class="ctx-group">
        <label class="ctx-label">Target Run / Session ID</label>
        <input class="ctx-input" id="manRunId" placeholder="e.g. 28 (or Wrish session UUID)">
      </div>
      <div class="ctx-group">
        <label class="ctx-label">Target Step / Role (Optional)</label>
        <input class="ctx-input" id="manStepRef" placeholder="e.g. Role #12 VALINT">
      </div>
      <div class="ctx-group" style="margin-bottom:0;">
        <label class="ctx-label">Problem / Rescue Instructions</label>
        <textarea class="ctx-textarea" id="manError" placeholder="Describe what failed or needs QA repair..."></textarea>
      </div>
    </div>
    <div class="sf-modal-footer">
      <button class="btn-secondary" onclick="SF.closeModal('manualModal')">Cancel</button>
      <button class="btn-primary" onclick="SF.confirmManualDispatch()">Launch Superfish</button>
    </div>
  </div>
</div>

<div class="toast-container" id="toastContainer"></div>

<script>
window.SF = (function() {
  let _policies = [], _incidents = [], _recipes = [], _currentIncident = null, _globalEnabled = true;
  let _models = [{ id: 'deepseek/deepseek-v4.1-flash-1017', supportsTools: true }, { id: 'openai', supportsTools: true }, { id: 'claude', supportsTools: true }];
  let _pollTimer = null, _lastSig = '', _openKeys = new Set();
  let _pg = { incidentsList: { page: 1, limit: 15, total_pages: 1 } };

  async function api(payload, method = 'POST') {
    let url = '/superfish_api.php';
    const opts = { method, headers: { 'Content-Type': 'application/json' } };
    if (method === 'GET') url += '?' + new URLSearchParams(payload).toString();
    else opts.body = JSON.stringify(payload);
    const res = await fetch(url, opts);
    const data = await res.json();
    if (data.error) throw new Error(data.error);
    return data;
  }

  function bindPager() {
    const prev = document.getElementById('incidentsListPagerPrev');
    const next = document.getElementById('incidentsListPagerNext');
    const inp = document.getElementById('incidentsListPagerInput');
    prev.onclick = () => { if (_pg.incidentsList.page > 1) loadIncidents(_pg.incidentsList.page - 1); };
    next.onclick = () => { if (_pg.incidentsList.page < _pg.incidentsList.total_pages) loadIncidents(_pg.incidentsList.page + 1); };
    inp.onchange = () => loadIncidents(Math.max(1, Math.min(_pg.incidentsList.total_pages, parseInt(inp.value, 10) || 1)));
  }

  function renderPager() {
    const st = _pg.incidentsList, bar = document.getElementById('incidentsListPager');
    bar.style.display = st.total_pages > 1 ? 'flex' : 'none';
    document.getElementById('incidentsListPagerInput').value = st.page;
    document.getElementById('incidentsListPagerTotal').textContent = st.total_pages;
    document.getElementById('incidentsListPagerPrev').disabled = st.page <= 1;
    document.getElementById('incidentsListPagerNext').disabled = st.page >= st.total_pages;
  }

  async function init() {
    document.querySelectorAll('.left-tab').forEach(b => b.addEventListener('click', () => setLeftTab(b.dataset.ltab)));
    document.querySelectorAll('.sf-modal-overlay').forEach(o => o.addEventListener('click', e => { if (e.target === o) o.classList.remove('open'); }));
    bindPager();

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

    try { const d = await api({ action: 'list_deps' }, 'GET'); _recipes = d.recipes || []; } catch (e) {}
    await Promise.all([loadPolicies(), loadIncidents(1)]);

    const active = _incidents.find(i => i.status === 'running');
    if (active) await openIncident(active.id);
    else showPoliciesDashboard();
  }

  async function loadPolicies() {
    const d = await api({ action: 'list_policies' }, 'GET');
    _policies = d.policies || [];
    if (d.global_enabled !== undefined) _globalEnabled = !!d.global_enabled;
    renderMasterButton();
    const side = document.getElementById('policiesSidebarList');
    side.innerHTML = _policies.map(p => `
      <div class="sf-item" onclick="SF.openPolicyModal('${esc(p.module_key)}')">
        <div class="sf-item-body">
          <div class="sf-item-title">${esc(p.module_key.toUpperCase())}</div>
          <div class="sf-item-meta">
            <span class="status-chip ${esc(p.trigger_mode)}">${esc(p.trigger_mode)}</span>
            <span>${esc(p.model)}</span>
          </div>
        </div>
      </div>`).join('');
    if (!_currentIncident) showPoliciesDashboard();
  }

  async function loadIncidents(page = 1) {
    const d = await api({ action: 'list_incidents', page, limit: _pg.incidentsList.limit }, 'GET');
    _incidents = d.incidents || [];
    _pg.incidentsList = { page: d.page || page, limit: d.limit || 15, total_pages: d.total_pages || 1 };
    const list = document.getElementById('incidentsList');
    if (!_incidents.length) { list.innerHTML = '<div style="text-align:center;padding:24px;color:var(--text-dim);font-family:var(--mono);font-size:0.74rem;">No incidents yet</div>'; renderPager(); return; }
    list.innerHTML = _incidents.map(inc => `
      <div class="sf-item ${(_currentIncident && _currentIncident.id == inc.id) ? 'active' : ''}" onclick="SF.openIncident(${inc.id})">
        <div class="sf-item-body">
          <div class="sf-item-title">#${inc.id} ${esc(inc.module_key)} #${esc(inc.target_run_id)}</div>
          <div class="sf-item-meta">
            <span class="status-chip ${esc(inc.status)}">${esc(inc.status)}</span>
            <span>${esc(inc.trigger_kind)}</span> · <span>${inc.steps_taken}s</span>
          </div>
        </div>
      </div>`).join('');
    renderPager();
  }

  function renderMasterButton() {
    const btn = document.getElementById('masterToggleBtn');
    if (!btn) return;
    if (_globalEnabled) {
      btn.className = 'status-chip qa_on_run_end';
      btn.style.borderColor = 'var(--cyan)';
      btn.style.color = 'var(--cyan)';
      btn.style.background = 'var(--cyan-dim)';
      btn.innerHTML = '<span style="display:inline-block; width:7px; height:7px; border-radius:50%; background:var(--cyan); margin-right:5px; vertical-align:middle; animation:pulse-dot 2s infinite;"></span><span>🐳 ACTIVE</span>';
    } else {
      btn.className = 'status-chip failed';
      btn.style.borderColor = 'var(--red)';
      btn.style.color = 'var(--red)';
      btn.style.background = 'var(--red-dim)';
      btn.innerHTML = '<span style="display:inline-block; width:7px; height:7px; border-radius:50%; background:var(--red); margin-right:5px; vertical-align:middle;"></span><span>⏸ PAUSED</span>';
    }
  }

  async function toggleGlobalMaster() {
    const next = !_globalEnabled;
    try {
      const d = await api({ action: 'toggle_global', is_enabled: next });
      _globalEnabled = !!d.is_enabled;
      renderMasterButton();
      if (!_currentIncident) showPoliciesDashboard();
      toast(_globalEnabled ? 'Superfish globally activated 🐳' : 'Superfish globally paused (all modules bypassed) ⏸', _globalEnabled ? 'success' : 'info');
    } catch (e) { toast(e.message, 'error'); }
  }

  function showPoliciesDashboard() {
    _currentIncident = null;
    stopPolling();
    closeFlyouts();
    const feed = document.getElementById('feed');
    feed.innerHTML = `
      ${!_globalEnabled ? `<div style="padding:10px 14px; border-radius:var(--radius); border:1px solid var(--red); background:var(--red-dim); color:var(--red); font-family:var(--mono); font-size:0.75rem; margin-bottom:12px; display:flex; align-items:center; justify-content:space-between; gap:10px;"><span><strong>⏸ SUPERFISH IS GLOBALLY PAUSED.</strong> Automatic rescues and QA triggers are inactive across all modules. Per-module settings below are preserved and will reactivate when turned back on.</span><button class="btn-primary" style="padding:4px 12px; font-size:0.7rem;" onclick="SF.toggleGlobalMaster()">Turn ON</button></div>` : ''}
      <div class="phase-section" style="${!_globalEnabled ? 'opacity:0.65;' : ''}">
        <div class="phase-section-title">
          <span>🐳 Superfish Supervisor Policies (Container Defaults &amp; Per-Module Config)</span>
          <div style="display:flex;gap:8px;">
            <button class="btn-secondary" style="padding:4px 10px;font-size:0.68rem;" onclick="SF.openManualModal()">+ Test / Manual Rescue</button>
            <button class="btn-secondary" style="padding:4px 10px;font-size:0.68rem;" onclick="SF.resetDefaults()">Reset Defaults</button>
          </div>
        </div>
        <div class="policy-grid">
          ${_policies.map(p => `
            <div class="policy-card" onclick="SF.openPolicyModal('${esc(p.module_key)}')">
              <div class="policy-card-head">
                <span>${esc(p.module_key)}</span>
                <span class="status-chip ${esc(p.trigger_mode)}">${esc(p.trigger_mode)}</span>
              </div>
              <div class="policy-card-meta">
                <div>Model: <strong style="color:var(--text);">${esc(p.model)}</strong></div>
                <div>Profile: <strong>${esc(p.tool_profile)}</strong> · Bounds: <strong>${p.max_steps} steps / ${p.max_seconds}s</strong></div>
                <div>Circuit Breaker: <strong>${p.max_rescues_per_run}/run</strong>${p.recipe_slug ? ` · Recipe: <strong>${esc(p.recipe_slug)}</strong>` : ''}</div>
              </div>
            </div>
          `).join('')}
        </div>
      </div>
    `;
  }

  function openPolicyModal(moduleKey) {
    const p = _policies.find(x => x.module_key === moduleKey);
    if (!p) return;
    document.getElementById('policyModalTitle').textContent = `Supervisor Policy: ${moduleKey.toUpperCase()}`;
    document.getElementById('polModuleKey').value = p.module_key;
    document.getElementById('polTriggerMode').value = p.trigger_mode;
    document.getElementById('polProfile').value = p.tool_profile;
    document.getElementById('polProtocol').value = p.tool_protocol;
    document.getElementById('polLoading').value = p.tool_loading;
    document.getElementById('polMaxSteps').value = p.max_steps;
    document.getElementById('polMaxSeconds').value = p.max_seconds;
    document.getElementById('polMaxRescues').value = p.max_rescues_per_run;
    document.getElementById('polSystemPrompt').value = p.system_prompt || '';

    const mSel = document.getElementById('polModel');
    mSel.innerHTML = _models.map(m => `<option value="${esc(m.id)}">${esc(m.supportsTools ? m.id + ' [🔧]' : m.id)}</option>`).join('');
    if (p.model && !_models.some(m => m.id === p.model)) mSel.innerHTML += `<option value="${esc(p.model)}">${esc(p.model)}</option>`;
    mSel.value = p.model;

    const rSel = document.getElementById('polRecipe');
    rSel.innerHTML = '<option value="">-- No Extra Recipe --</option>' +
      _recipes.map(r => `<option value="${esc(r.slug)}">${esc(r.title)} (${esc(r.slug)})</option>`).join('');
    rSel.value = p.recipe_slug || '';

    document.getElementById('policyModal').classList.add('open');
  }

  async function savePolicy() {
    const payload = {
      module_key: document.getElementById('polModuleKey').value,
      trigger_mode: document.getElementById('polTriggerMode').value,
      model: document.getElementById('polModel').value,
      tool_profile: document.getElementById('polProfile').value,
      tool_protocol: document.getElementById('polProtocol').value,
      tool_loading: document.getElementById('polLoading').value,
      max_steps: parseInt(document.getElementById('polMaxSteps').value, 10) || 100,
      max_seconds: parseInt(document.getElementById('polMaxSeconds').value, 10) || 600,
      max_rescues_per_run: parseInt(document.getElementById('polMaxRescues').value, 10) ?? 2,
      recipe_slug: document.getElementById('polRecipe').value || null,
      system_prompt: document.getElementById('polSystemPrompt').value,
    };
    try {
      await api({ action: 'save_policy', policy: payload });
      closeModal('policyModal');
      toast(`Saved ${payload.module_key} policy`, 'success');
      await loadPolicies();
    } catch (e) { toast(e.message, 'error'); }
  }

  async function resetDefaults() {
    if (!confirm('Reset all Superfish module policies to container defaults?')) return;
    try {
      await api({ action: 'reset_defaults' });
      toast('Policies reset to defaults', 'success');
      await loadPolicies();
    } catch (e) { toast(e.message, 'error'); }
  }

  function openManualModal() {
    document.getElementById('manRunId').value = '';
    document.getElementById('manStepRef').value = '';
    document.getElementById('manError').value = '';
    document.getElementById('manualModal').classList.add('open');
  }

  async function confirmManualDispatch() {
    try {
      const d = await api({
        action: 'dispatch_manual',
        module_key: document.getElementById('manModule').value,
        target_run_id: document.getElementById('manRunId').value.trim(),
        target_step_ref: document.getElementById('manStepRef').value.trim(),
        error_summary: document.getElementById('manError').value.trim() || 'Manual Superfish inspection & rescue',
      });
      closeModal('manualModal');
      setLeftTab('incidents');
      await loadIncidents(1);
      await openIncident(d.incident.id);
    } catch (e) { toast(e.message, 'error'); }
  }

  function sigOf(inc) {
    return inc ? [inc.id, inc.status, inc.is_generating ? 1 : 0, inc.steps_taken, (inc.events || []).length, (inc.resolution_summary || '').length].join('#') : '';
  }

  async function openIncident(id, silent = false) {
    try {
      const d = await api({ action: 'get_incident', id }, 'GET');
      const same = _currentIncident && _currentIncident.id === d.incident.id;
      if (!same || !silent) {
        if (!same) _openKeys.clear();
        _lastSig = '';
      }
      const nextSig = sigOf(d.incident);
      _currentIncident = d.incident;
      if (!silent || nextSig !== _lastSig) {
        _lastSig = nextSig;
        renderIncident();
      }
      if (!silent) { loadIncidents(_pg.incidentsList.page); closeFlyouts(); }
      if (_currentIncident.is_generating || _currentIncident.status === 'running') startPolling(_currentIncident.id);
      else stopPolling();
    } catch (e) { if (!silent) toast(e.message, 'error'); }
  }

  function startPolling(incId) {
    if (_pollTimer) clearInterval(_pollTimer);
    _pollTimer = setInterval(() => {
      if (!_currentIncident || _currentIncident.id !== incId) { stopPolling(); return; }
      openIncident(incId, true);
    }, 2000);
  }
  function stopPolling() { if (_pollTimer) { clearInterval(_pollTimer); _pollTimer = null; } }

  async function stopIncident() {
    if (!_currentIncident) return;
    await api({ action: 'stop_incident', incident_id: _currentIncident.id });
    openIncident(_currentIncident.id, false);
  }

  function renderIncident() {
    if (!_currentIncident) return;
    const feed = document.getElementById('feed');
    feed.querySelectorAll('details[data-dkey]').forEach(d => {
      if (d.open) _openKeys.add(d.dataset.dkey); else _openKeys.delete(d.dataset.dkey);
    });

    const inc = _currentIncident;
    let html = `
      <div class="run-header">
        <div class="run-title">🐳 Incident #${inc.id} — ${esc(inc.module_key.toUpperCase())} #${esc(inc.target_run_id)} ${inc.target_step_ref ? `(${esc(inc.target_step_ref)})` : ''}</div>
        <div class="run-meta">
          <span class="status-chip ${esc(inc.status)}">${esc(inc.status)}</span>
          <span>trigger: <strong>${esc(inc.trigger_kind)}</strong></span>
          <span>${inc.steps_taken} steps · ${inc.elapsed_seconds}s</span>
          ${inc.is_generating ? `<button class="btn-secondary" style="padding:3px 10px;" onclick="SF.stopIncident()">Stop</button>` : ''}
          <button class="btn-secondary" style="padding:3px 10px;" onclick="SF.showPoliciesDashboard()">← Policies</button>
        </div>
        ${inc.error_summary ? `<div style="font-family:var(--mono);font-size:0.72rem;color:var(--amber);">Trigger: ${esc(inc.error_summary)}</div>` : ''}
      </div>
    `;

    if (inc.resolution_summary) {
      html += `
        <div class="phase-section">
          <div class="phase-section-title"><span>Resolution &amp; Verdict</span></div>
          <div class="ev-body" style="max-height:360px;">${esc(inc.resolution_summary)}</div>
        </div>
      `;
    }

    html += `<div class="phase-section"><div class="phase-section-title"><span>Supervisor Execution Trace (${(inc.events || []).length} events)</span></div>`;
    html += (inc.events || []).map(ev => {
      const k = 'ev_' + ev.id;
      const label = ev.event_type === 'tool' ? `Tool Result: ${ev.tool_name}` :
        (ev.event_type === 'assistant' && ev.tool_calls && ev.tool_calls.length ? `Supervisor → Calls (${ev.tool_calls.map(tc => tc.function?.name).join(', ')})` : ev.event_type.toUpperCase());
      const body = ev.event_type === 'assistant' && ev.tool_calls && ev.tool_calls.length
        ? ((ev.content ? ev.content + '\n\n' : '') + JSON.stringify(ev.tool_calls, null, 2))
        : (ev.content || '');
      return `
        <details class="ev-card ${esc(ev.event_type)}" data-dkey="${k}" ${_openKeys.has(k) ? 'open' : ''}>
          <summary style="cursor:pointer;font-weight:700;">${esc(label)}</summary>
          <div class="ev-body">${esc(body)}</div>
        </details>
      `;
    }).join('') || '<div style="font-family:var(--mono);font-size:0.75rem;color:var(--text-dim);">Supervisor starting...</div>';
    html += `</div>`;

    feed.innerHTML = html;
    feed.querySelectorAll('details[data-dkey]').forEach(d => {
      d.addEventListener('toggle', () => { if (d.open) _openKeys.add(d.dataset.dkey); else _openKeys.delete(d.dataset.dkey); });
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
  function esc(s) { if (s === null || s === undefined) return ''; const d = document.createElement('div'); d.textContent = String(s); return d.innerHTML; }

  return {
    init, toggleFlyout, closeFlyouts, closeModal,
    showPoliciesDashboard, openPolicyModal, savePolicy, resetDefaults, toggleGlobalMaster,
    openManualModal, confirmManualDispatch, openIncident, stopIncident
  };
})();

document.addEventListener('DOMContentLoaded', () => { if (window.SF) window.SF.init(); });
</script>
</body>
</html>
