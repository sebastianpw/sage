<?php
// public/splash.php
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/env_locals.php';

$userId = $_SESSION['user_id'] ?? null;
if (!$userId) { header('Location: /login.php'); exit; }
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=0.7, viewport-fit=cover">
<title>Splash — Writers' Room</title>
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
/* Splash Specific Accent (Pink/Fuchsia) */
:root {
  --bg: #080b10; --surface: #0e1319; --card: #111820; --card-hover: #141e28;
  --border: #1c2535; --border-glow: #2a3a52; --text: #c8d4e8; --text-dim: #5a6a80; --text-bright: #e8f0ff;
  --amber: #f5a623; --green: #22d3a0; --red: #f05060;
  --pink: #d946ef; --pink-dim: rgba(217, 70, 239, 0.1); --pink-mid: rgba(217, 70, 239, 0.18); --pink-glow: rgba(217, 70, 239, 0.45);
  --mono: 'Space Mono', 'Fira Mono', monospace; --sans: 'Syne', system-ui, sans-serif;
  --radius: 6px; --radius-lg: 10px;
}
:root[data-theme="light"], html[data-theme="light"] {
  --bg: #f6f8fa; --surface: #e1e4e8; --card: #ffffff; --card-hover: #f3f4f6;
  --border: #d1d5db; --border-glow: #9ca3af; --text: #111827; --text-dim: #4b5563; --text-bright: #000000;
  --amber: #d97706; --green: #059669; --red: #dc2626;
  --pink: #c026d3; --pink-dim: rgba(192, 38, 211, 0.1); --pink-mid: rgba(192, 38, 211, 0.18); --pink-glow: rgba(192, 38, 211, 0.4);
}
*, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
html, body { height: 100%; background: var(--bg); color: var(--text); font-family: var(--sans); font-size: 14px; overflow: hidden; }
::-webkit-scrollbar { width: 4px; height: 4px; }
::-webkit-scrollbar-thumb { background: var(--border-glow); border-radius: 4px; }

.sp-layout { display: flex; flex-direction: column; height: 100vh; }
.sp-header { height: 52px; flex-shrink: 0; display: flex; align-items: center; justify-content: space-between; padding: 0 16px; background: var(--surface); border-bottom: 1px solid var(--border); z-index: 100; }
.sp-logo { display: flex; align-items: center; gap: 10px; font-family: var(--mono); font-size: 0.82rem; font-weight: 700; color: var(--pink); letter-spacing: 2px; text-transform: uppercase; }
.sp-logo-icon { width: 28px; height: 28px; background: var(--pink-mid); border: 1px solid var(--pink-glow); border-radius: var(--radius); display: flex; align-items: center; justify-content: center; font-size: 14px; }
.btn-icon-sm { width: 32px; height: 32px; border-radius: var(--radius); border: 1px solid var(--border); background: var(--card); color: var(--text-dim); cursor: pointer; display: flex; align-items: center; justify-content: center; font-size: 14px; }
.btn-icon-sm:hover { border-color: var(--pink); color: var(--pink); background: var(--pink-dim); }
.sp-hamburger { display: flex; align-items: center; justify-content: center; width: 36px; height: 36px; border-radius: var(--radius); border: 1px solid var(--border); background: var(--card); color: var(--text-dim); cursor: pointer; flex-shrink: 0; font-size: 16px; }
.sp-hamburger:hover, .sp-hamburger.open { border-color: var(--pink); color: var(--pink); background: var(--pink-dim); }

.sp-flyout { position: fixed; top: 52px; bottom: 0; width: min(300px, 88vw); background: var(--surface); border-right: 1px solid var(--border); z-index: 500; display: flex; flex-direction: column; overflow: hidden; transition: transform 0.28s cubic-bezier(0.25, 1, 0.5, 1); left: 0; transform: translateX(-100%); }
.sp-flyout.open { transform: translateX(0); }
.sp-flyout-backdrop { position: fixed; inset: 52px 0 0 0; background: rgba(0,0,0,0.45); z-index: 499; display: none; backdrop-filter: blur(2px); }
.sp-flyout-backdrop.visible { display: block; }
.flyout-head { padding: 12px 14px 10px; border-bottom: 1px solid var(--border); flex-shrink: 0; display: flex; align-items: center; justify-content: space-between; }
.flyout-head-title { font-family: var(--mono); font-size: 0.65rem; color: var(--pink); text-transform: uppercase; letter-spacing: 2px; }

.left-tabs { display: flex; border-bottom: 1px solid var(--border); flex-shrink: 0; }
.left-tab { flex: 1; padding: 8px 4px; font-family: var(--mono); font-size: 0.65rem; color: var(--text-dim); text-align: center; cursor: pointer; text-transform: uppercase; border-bottom: 2px solid transparent; background: none; border-top: none; border-left: none; border-right: none; }
.left-tab.active { color: var(--pink); border-bottom-color: var(--pink); }
.left-tab-body { flex: 1; overflow: hidden; position: relative; }
.left-tab-content { position: absolute; inset: 0; overflow-y: auto; display: none; padding: 12px; }
.left-tab-content.active { display: block; }

.ctx-group { margin-bottom: 12px; }
.ctx-label { font-family: var(--mono); font-size: 0.62rem; color: var(--text-dim); text-transform: uppercase; margin-bottom: 5px; display: block; }
.ctx-textarea, .ctx-input, .ctx-select { width: 100%; background: var(--card); border: 1px solid var(--border); border-radius: var(--radius); color: var(--text); font-family: var(--mono); font-size: 0.73rem; padding: 7px 10px; }
.ctx-textarea { min-height: 60px; resize: vertical; line-height: 1.5; }
.ctx-textarea:focus, .ctx-input:focus, .ctx-select:focus { outline: none; border-color: var(--pink); }
.ctx-select { appearance: none; background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='8' viewBox='0 0 12 8'%3E%3Cpath d='M1 1l5 5 5-5' stroke='%235a6a80' stroke-width='1.5' fill='none' stroke-linecap='round'/%3E%3C/svg%3E"); background-repeat: no-repeat; background-position: right 10px center; padding-right: 28px; }

.sp-item { display: flex; align-items: flex-start; gap: 8px; padding: 8px 10px; background: var(--card); border: 1px solid var(--border); border-radius: var(--radius); cursor: pointer; font-family: var(--mono); font-size: 0.7rem; margin-bottom: 6px; }
.sp-item:hover, .sp-item.active { border-color: var(--pink); background: var(--pink-dim); }
.sp-item-title { color: var(--text); font-weight: 700; }
.sp-item-meta { color: var(--text-dim); margin-top: 3px; font-size: 0.63rem; display: flex; gap: 6px; align-items: center; }
.status-chip { font-size: 0.58rem; padding: 1px 6px; border-radius: 10px; border: 1px solid var(--border-glow); text-transform: uppercase; }
.status-chip.running { color: var(--amber); border-color: var(--amber); }
.status-chip.done { color: var(--green); border-color: var(--green); }
.status-chip.failed { color: var(--red); border-color: var(--red); }

.sp-main { flex: 1; display: flex; flex-direction: column; overflow: hidden; background: var(--bg); }
.sp-feed { flex: 1; overflow-y: auto; padding: 20px; display: flex; flex-direction: column; gap: 16px; }
.empty-state { text-align: center; padding: 40px; color: var(--text-dim); font-family: var(--mono); }

.role-chain { display: flex; flex-direction: column; gap: 16px; }
.role-item { background: var(--card); border: 1px solid var(--border); border-radius: var(--radius); padding: 16px; }
.role-item.active { border-color: var(--pink); box-shadow: 0 0 10px var(--pink-dim); }
.role-item.done { border-left: 3px solid var(--green); }
.role-header { display: flex; justify-content: space-between; align-items: center; font-family: var(--mono); font-size: 0.8rem; cursor: pointer; list-style: none; user-select: none; gap: 8px; }
.role-header::-webkit-details-marker { display: none; }
.role-details[open] .role-header { margin-bottom: 10px; }
.role-chev { color: var(--text-dim); font-size: 0.72rem; transition: transform 0.15s; }
.role-details[open] .role-chev { transform: rotate(90deg); color: var(--pink); }
.role-name { color: var(--pink); font-weight: bold; text-transform: uppercase; }
.role-text-box { background: var(--surface); padding: 12px; border: 1px solid var(--border); border-radius: 4px; font-family: var(--mono); font-size: 0.75rem; white-space: pre-wrap; max-height: 250px; overflow-y: auto; color: var(--text-bright); }
.polli-run-bar { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; padding: 8px 10px; border-radius: 6px; background: var(--card); border: 1px solid var(--border); font-family: var(--mono); font-size: 0.68rem; margin-bottom: 10px; }
.polli-pill { font-family: var(--mono); font-size: 0.58rem; padding: 1px 6px; border-radius: 4px; border: 1px solid rgba(217,70,239,0.45); background: var(--pink-dim); color: var(--pink); white-space: nowrap; }
.polli-pill.paid { border-color: var(--green); background: rgba(34,211,160,0.1); color: var(--green); }
.polli-pill.pending { border-color: var(--amber); background: rgba(245,166,35,0.1); color: var(--amber); }
.polli-subcard { margin-top: 8px; padding: 6px 8px; background: var(--surface); border: 1px solid var(--border); border-radius: 4px; font-family: var(--mono); font-size: 0.68rem; }
.polli-req-table { width: 100%; border-collapse: collapse; margin-top: 6px; font-family: var(--mono); font-size: 0.63rem; }
.polli-req-table th { text-align: left; padding: 4px 6px; border-bottom: 1px solid var(--border); color: var(--text-dim); font-weight: 700; }
.polli-req-table td { padding: 4px 6px; border-bottom: 1px dashed var(--border); color: var(--text); vertical-align: top; }

.sp-modal-overlay { position: fixed; inset: 0; background: rgba(0,0,0,0.8); z-index: 9999; display: none; align-items: center; justify-content: center; padding: 16px; }
.sp-modal-overlay.open { display: flex; }
.sp-modal { background: var(--surface); border: 1px solid var(--border-glow); border-radius: var(--radius-lg); width: 100%; max-width: 700px; max-height: 90vh; display: flex; flex-direction: column; }
.sp-modal-header { padding: 16px 20px; border-bottom: 1px solid var(--border); display: flex; justify-content: space-between; align-items: center; }
.sp-modal-title { font-family: var(--mono); font-size: 0.78rem; color: var(--pink); text-transform: uppercase; letter-spacing: 1.5px; }
.sp-modal-close { width: 26px; height: 26px; border-radius: 4px; border: 1px solid var(--border); background: transparent; color: var(--text-dim); cursor: pointer; display: flex; align-items: center; justify-content: center; }
.sp-modal-close:hover { border-color: var(--red); color: var(--red); background: var(--red-dim); }
.sp-modal-body { padding: 20px; overflow-y: auto; flex: 1; }
.sp-modal-footer { padding: 12px 20px; border-top: 1px solid var(--border); display: flex; justify-content: flex-end; gap: 8px; }

.btn-primary { padding: 8px 18px; background: var(--pink); color: #fff; border: none; border-radius: var(--radius); cursor: pointer; font-family: var(--mono); font-size: 0.76rem; font-weight: 700; text-transform: uppercase; }
.btn-primary:hover { filter: brightness(1.1); }
.btn-secondary { padding: 8px 18px; background: transparent; color: var(--text-dim); border: 1px solid var(--border); border-radius: var(--radius); cursor: pointer; font-family: var(--mono); font-size: 0.76rem; }
.btn-secondary:hover { border-color: var(--border-glow); color: var(--text); }
.btn-danger { padding: 8px 18px; background: var(--red-dim); color: var(--red); border: 1px solid var(--red); border-radius: var(--radius); cursor: pointer; font-family: var(--mono); font-size: 0.76rem; }
.btn-danger:hover { background: var(--red); color: #fff; }

.role-editor-row { background: var(--card); border: 1px solid var(--border); border-radius: var(--radius); padding: 10px; margin-bottom: 8px; position: relative; }
.role-editor-head { display: flex; justify-content: space-between; margin-bottom: 8px; }
.role-move-btn, .role-remove-btn {
  width: 24px; height: 24px; border-radius: 4px; border: 1px solid var(--border);
  background: transparent; color: var(--text-dim); cursor: pointer; font-size: 11px;
  display: flex; align-items: center; justify-content: center; transition: all 0.15s; flex-shrink: 0;
}
.role-move-btn:hover { border-color: var(--pink); color: var(--pink); background: var(--pink-dim); }
.role-remove-btn:hover { border-color: var(--red); color: var(--red); background: var(--red-dim); }

/* Cloned Generator Forge Modals Styles */
.json-status-box {
    font-family: var(--mono); font-size: 0.72rem; font-weight: 700; padding: 6px 10px; margin-top: 6px;
    border-radius: var(--radius); border: 1px solid transparent; transition: all 0.15s; word-break: break-word;
}
.json-status-box.valid { background: var(--green-dim); color: var(--green); border-color: var(--green); }
.json-status-box.invalid { background: var(--red-dim); color: var(--red); border-color: var(--red); }
.json-status-box.empty { background: var(--amber-dim); color: var(--amber); border-color: var(--amber); }

.areas-check-list {
    max-height: 140px; overflow-y: auto; background: var(--card); border: 1px solid var(--border);
    border-radius: var(--radius); padding: 4px;
}
.areas-check-row {
    display: flex; align-items: center; gap: 8px; padding: 6px 8px; border-radius: 4px; cursor: pointer;
    font-family: var(--mono); font-size: 0.78rem; color: var(--text); transition: background 0.12s;
}
.areas-check-row:hover { background: var(--card-hover); }
.areas-check-row input[type="checkbox"] { accent-color: var(--amber); flex-shrink: 0; }

/* ── PAGINATION BAR ── */
.pg-bar { display: flex; align-items: center; justify-content: center; gap: 6px; padding: 8px 4px 2px; margin-top: 4px; font-family: var(--mono); }
.pg-btn { width: 26px; height: 26px; border-radius: var(--radius); border: 1px solid var(--border); background: var(--card); color: var(--text-dim); cursor: pointer; font-size: 12px; display: flex; align-items: center; justify-content: center; transition: all 0.15s; flex-shrink: 0; }
.pg-btn:hover:not(:disabled) { border-color: var(--pink); color: var(--pink); background: var(--pink-dim); }
.pg-btn:disabled { opacity: 0.35; cursor: not-allowed; }
.pg-input { width: 40px; height: 26px; text-align: center; background: var(--card); border: 1px solid var(--border); border-radius: var(--radius); color: var(--text); font-family: var(--mono); font-size: 0.72rem; padding: 0 2px; }
.pg-input:focus { outline: none; border-color: var(--pink); }
.pg-of { font-size: 0.68rem; color: var(--text-dim); white-space: nowrap; }
</style>
</head>
<body>
<div class="sp-layout">
<div class="sp-flyout-backdrop" id="flyoutBackdrop" onclick="SP.closeFlyouts()"></div>

<header class="sp-header">
  <button class="sp-hamburger" id="hamburgerLeft" onclick="SP.toggleFlyout()">
    <i class="bi bi-layout-text-sidebar"></i>
  </button>
  <div class="sp-logo">
    <div class="sp-logo-icon">🪶</div>
    <span>Splash</span>
  </div>
  <div style="display:flex;align-items:center;gap:6px;">
    <button class="btn-icon-sm" onclick="SP.openLogsModal()" title="Logs"><i class="bi bi-terminal"></i></button>
    <button class="btn-icon-sm" onclick="SP.openNewTemplateModal()" title="New Room"><i class="bi bi-plus-circle"></i></button>
    <a href="/wtf.php" class="btn-icon-sm" title="WTF Engine"><i class="bi bi-gear"></i></a>
  </div>
</header>

<div class="sp-flyout" id="flyoutLeft">
  <div class="flyout-head">
    <span class="flyout-head-title">Writers' Room</span>
    <button class="flyout-close" onclick="SP.closeFlyouts()"><i class="bi bi-x-lg"></i></button>
  </div>
  <div style="display:flex;flex-direction:column;flex:1;overflow:hidden;">
    <div class="left-tabs">
      <button class="left-tab active" data-ltab="runs">Runs</button>
      <button class="left-tab" data-ltab="templates">Rooms</button>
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
        <button class="btn-secondary" style="width:100%;font-size:0.7rem;margin-top:10px;" onclick="SP.openNewTemplateModal()">+ New Room</button>
      </div>
    </div>
  </div>
</div>

<main class="sp-main">
  <div class="sp-feed" id="feed">
    <div class="empty-state">
      <div style="font-size:48px;opacity:0.2;margin-bottom:10px;">🪶</div>
      <div style="color:var(--pink);font-weight:bold;text-transform:uppercase;letter-spacing:2px;">Splash — Writers' Room</div>
      <p style="margin-top:10px;">Configure a chain of AI roles to transform raw lore into polished scripts.</p>
    </div>
  </div>
</main>
</div>

<!-- MODAL: LOGS VIEWER -->
<div class="sp-modal-overlay" id="logsModal" style="z-index:10007;">
  <div class="sp-modal" style="max-width:880px; height:85vh; max-height:85vh;">
    <div class="sp-modal-header" style="flex-wrap:wrap; gap:8px;">
      <div class="sp-modal-title"><i class="bi bi-terminal"></i> Logs Viewer</div>
      <div style="display:flex; gap:8px; align-items:center; flex:1; justify-content:flex-end; flex-wrap:wrap;">
        <select id="logFileSelect" class="ctx-select" style="max-width:280px; min-width:180px;" onchange="SP.changeLogFile()"></select>
        <button class="btn-icon-sm" id="btnToggleLogRefresh" onclick="SP.toggleLogRefresh()" title="Toggle Auto-Refresh"><i class="bi bi-pause-fill"></i></button>
        <button class="btn-icon-sm" onclick="SP.copyLog()" title="Copy Log"><i class="bi bi-clipboard"></i></button>
        <button class="btn-icon-sm" onclick="SP.scrollLogBottom()" title="Scroll to bottom"><i class="bi bi-arrow-down-short"></i></button>
        <button class="sp-modal-close" onclick="SP.closeLogsModal()"><i class="bi bi-x-lg"></i></button>
      </div>
    </div>
    <div class="sp-modal-body" style="background:#050505; padding:0; display:flex; flex-direction:column; flex:1; overflow:hidden;">
      <pre id="logContentBox" style="margin:0; padding:15px; flex:1; overflow-y:auto; color:#00ff66; font-family:var(--mono); font-size:12px; line-height:1.45; white-space:pre-wrap; word-break:break-word;">Loading...</pre>
    </div>
  </div>
</div>

<!-- MODAL: TEMPLATE -->
<div class="sp-modal-overlay" id="templateModal">
  <div class="sp-modal">
    <div class="sp-modal-header">
      <div class="sp-modal-title" id="templateModalTitle">New Room</div><div style="margin-left:auto;margin-right:10px;display:flex;gap:6px;"><button type="button" class="btn-secondary" style="padding:4px 10px;font-size:0.7rem;" onclick="SP.openBlueprintModal()"><i class="bi bi-file-earmark-code"></i> Blueprint</button><button type="button" class="btn-secondary" style="border-color:var(--pink);color:var(--pink);padding:4px 10px;font-size:0.7rem;" onclick="SP.openWiringModal()"><i class="bi bi-bezier2"></i> Visual Wiring</button></div>
      <button class="sp-modal-close" onclick="SP.closeModal('templateModal')"><i class="bi bi-x-lg"></i></button>
    </div>
    <div class="sp-modal-body">
      <input type="hidden" id="tplId">
      <div class="ctx-group">
        <label class="ctx-label">Room Name</label>
        <input class="ctx-input" type="text" id="tplName" placeholder="e.g. Solo Claude Writer">
      </div>
      <div class="ctx-group">
        <label class="ctx-label">Description</label>
        <textarea class="ctx-textarea" id="tplDesc" style="min-height:40px;"></textarea>
      </div>
      <div class="ctx-group" style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px;">
          <div>
            <label class="ctx-label">Global AI Model Override</label>
            <select class="ctx-select" id="tplGlobalModel"></select>
          </div>
          <div>
            <label class="ctx-label">Global Fallback Model (3 Retries)</label>
            <select class="ctx-select" id="tplGlobalFallbackModel"></select>
          </div>
      </div>
      <div class="ctx-group" style="margin-top: -4px;">
          <label style="display:flex;align-items:center;gap:6px;cursor:pointer;font-family:var(--mono);font-size:0.75rem;color:var(--text);">
            <input type="checkbox" id="tplAutoAdvance" style="accent-color:var(--pink);" checked> Auto-Advance Roles
          </label>
      </div>
      <div class="ctx-group" style="margin-top: 16px;">
        <label class="ctx-label">Writing Chain (Roles in order)</label>
        <div id="roleEditorList"></div>
        <button class="btn-secondary" style="width:100%;font-size:0.7rem;margin-top:4px;" onclick="SP.addRoleRow()">+ Add Role</button>
      </div>
    </div>
    <div class="sp-modal-footer">
      <button class="btn-secondary" style="border-color:var(--red);color:var(--red);margin-right:auto;display:none;" id="btnDeleteTpl" onclick="SP.deleteTemplate()">Delete</button>
      <button class="btn-secondary" onclick="SP.closeModal('templateModal')">Cancel</button>
      <button class="btn-primary" onclick="SP.saveTemplate()">Save Room</button>
    </div>
  </div>
</div>

<!-- MODAL: START RUN -->
<div class="sp-modal-overlay" id="startRunModal">
  <div class="sp-modal">
    <div class="sp-modal-header">
      <div class="sp-modal-title">Manual Execution</div>
      <button class="sp-modal-close" onclick="SP.closeModal('startRunModal')"><i class="bi bi-x-lg"></i></button>
    </div>
    <div class="sp-modal-body">
      <input type="hidden" id="startRunTplId">
      <div class="ctx-group">
        <label class="ctx-label">Source Lore / Plot <button type="button" style="float:right; background:none; border:1px solid var(--border); color:var(--text-dim); border-radius:4px; padding:1px 7px; font-family:var(--mono); font-size:0.62rem; cursor:pointer; text-transform:none; letter-spacing:0;" onclick="SP.attachFileToField('startRunSource', this)">📎 Attach File</button></label>
        <textarea class="ctx-textarea" id="startRunSource" style="height:200px;"></textarea>
      </div>
    </div>
    <div class="sp-modal-footer">
      <button class="btn-secondary" onclick="SP.closeModal('startRunModal')">Cancel</button>
      <button class="btn-primary" onclick="SP.confirmStartRun()">Start Writing</button>
    </div>
  </div>
</div>

<!-- MODAL: SYSTEM BLUEPRINT EXPORT -->
<div class="sp-modal-overlay" id="blueprintModal" style="z-index:10006;">
  <div class="sp-modal" style="max-width:780px;">
    <div class="sp-modal-header">
      <div class="sp-modal-title"><i class="bi bi-file-earmark-code"></i> Room Blueprint &amp; Wiring Export</div>
      <button class="sp-modal-close" onclick="SP.closeModal('blueprintModal')"><i class="bi bi-x-lg"></i></button>
    </div>
    <div class="sp-modal-body">
      <div style="display:flex;gap:14px;flex-wrap:wrap;margin-bottom:10px;font-family:var(--mono);font-size:0.72rem;">
        <label style="display:flex;align-items:center;gap:6px;cursor:pointer;"><input type="checkbox" id="spBpIncConfigs" checked onchange="SP.reloadBlueprint()" style="accent-color:var(--pink);"> Include Generator Configs</label>
        <label style="display:flex;align-items:center;gap:6px;cursor:pointer;"><input type="checkbox" id="spBpIncSpec" checked onchange="SP.reloadBlueprint()" style="accent-color:var(--pink);"> Include Wiring &amp; SQL Spec</label>
        <span id="spBpMeta" style="margin-left:auto;color:var(--text-dim);"></span>
      </div>
      <textarea class="ctx-textarea" id="spBpText" readonly style="min-height:360px;font-size:0.7rem;"></textarea>
    </div>
    <div class="sp-modal-footer">
      <button class="btn-secondary" onclick="SP.closeModal('blueprintModal')">Close</button>
      <button class="btn-secondary" onclick="SP.copyBlueprint()"><i class="bi bi-clipboard"></i> Copy All</button>
      <button class="btn-primary" onclick="SP.downloadBlueprint()"><i class="bi bi-download"></i> Download .md</button>
    </div>
  </div>
</div>

<!-- MODAL: ROLLBACK & RERUN ROLE -->
<div class="sp-modal-overlay" id="splashRollbackModal">
  <div class="sp-modal" style="max-width:540px;">
    <div class="sp-modal-header">
      <div class="sp-modal-title" id="splashRollbackTitle">Rollback &amp; Rerun Role</div>
      <button class="sp-modal-close" onclick="SP.closeModal('splashRollbackModal')"><i class="bi bi-x-lg"></i></button>
    </div>
    <div class="sp-modal-body">
      <input type="hidden" id="rollbackSortOrder">
      <div id="rollbackWarnBox" style="padding:8px 10px;margin-bottom:10px;border-radius:var(--radius);border:1px solid var(--amber);background:rgba(245,166,35,0.1);color:var(--amber);font-family:var(--mono);font-size:0.72rem;"></div>
      <div class="ctx-group" style="display:grid; grid-template-columns:1fr 1fr; gap:10px;">
        <div>
          <label class="ctx-label">Model Override (Optional)</label>
          <select class="ctx-select" id="rollbackModelOverride"></select>
        </div>
        <div>
          <label class="ctx-label">Fallback Model (Optional)</label>
          <select class="ctx-select" id="rollbackFallbackModel"></select>
        </div>
      </div>
      <div class="ctx-group" style="margin-bottom:0;">
        <label class="ctx-label">Optional Tweak / Note for This Rerun (appended to role instructions)</label>
        <textarea class="ctx-textarea" id="rollbackExtraNote" style="min-height:110px;" placeholder="Optional: e.g. Make dialogue punchier and keep scene under 1,800 words..."></textarea>
      </div>
    </div>
    <div class="sp-modal-footer">
      <button class="btn-secondary" onclick="SP.closeModal('splashRollbackModal')">Cancel</button>
      <button class="btn-primary" onclick="SP.confirmRollback()"><i class="bi bi-arrow-counterclockwise"></i> Rewind &amp; Rerun</button>
    </div>
  </div>
</div>

<!-- MODAL: VISUAL WIRING (COMFY LITEGRAPH CANVAS) -->
<div class="sp-modal-overlay" id="wiringModal" style="padding:0; z-index:10005;">
  <div class="sp-modal" style="width:100vw; height:100dvh; max-width:100vw; max-height:100dvh; border-radius:0; border:none;">
    <iframe id="wiringIframe" style="width:100%; height:100%; border:none; background:#0e0f12;"></iframe>
  </div>
</div>

<!-- MODAL: NEW/EDIT GENERATOR CONFIG (Cloned from Generator Forge) -->
<div class="sp-modal-overlay" id="genEditModal" style="z-index:10001;">
    <div class="sp-modal">
        <div class="sp-modal-header">
            <div class="sp-modal-title" id="genEditModalTitle">New Generator Config</div>
            <button class="sp-modal-close" onclick="SP.closeModal('genEditModal')"><i class="bi bi-x-lg"></i></button>
        </div>
        <div class="sp-modal-body">
            <input type="hidden" id="editGenId">
            <div style="display:grid; grid-template-columns:1fr 90px; gap:12px; align-items:end; margin-bottom: 12px;">
                <div>
                    <label class="ctx-label">Config Title</label>
                    <input type="text" id="editTitle" class="ctx-input" placeholder="e.g. Dialogue Polisher">
                </div>
                <div>
                    <label class="ctx-label">Sort Order</label>
                    <input type="number" id="editListOrder" class="ctx-input" value="0" min="0" step="1">
                </div>
            </div>
            <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px; margin-bottom: 12px;">
                <div>
                    <label class="ctx-label">AI Model</label>
                    <select id="editModel" class="ctx-select"></select>
                </div>
                <div>
                    <label class="ctx-label">Display Areas
                        <span style="float:right; font-weight:normal; font-size:0.7rem;">
                            <a href="#" onclick="event.preventDefault();SP.selectAllAreas(true);" style="color:var(--amber); text-decoration:none;">All</a> · 
                            <a href="#" onclick="event.preventDefault();SP.selectAllAreas(false);" style="color:var(--text-dim); text-decoration:none;">None</a>
                        </span>
                    </label>
                    <div id="editAreas" class="areas-check-list"></div>
                </div>
            </div>
            <div class="ctx-group">
                <label class="ctx-label">Config JSON</label>
                <textarea id="editConfigJson" class="ctx-textarea" style="min-height:280px; font-family:var(--mono); font-size:0.75rem;" spellcheck="false" oninput="SP.validateConfigJson()"></textarea>
                <div class="json-status-box empty" id="jsonValidHint">Waiting for Config JSON input...</div>
            </div>
            <div style="display:flex; align-items:center; gap:20px; flex-wrap:wrap; margin-bottom: 18px;">
                <label style="display:flex; align-items:center; gap:6px; cursor:pointer; font-family:var(--mono); font-size:0.75rem; color:var(--text-dim);">
                    <input type="checkbox" id="editIsPublic"> Public
                </label>
                <label style="display:flex; align-items:center; gap:6px; cursor:pointer; font-family:var(--mono); font-size:0.75rem; color:var(--text-dim);">
                    <input type="checkbox" id="editIsActive"> Active
                </label>
            </div>

            <!-- Oracle Section -->
            <div style="border-top:1px solid var(--border); padding-top:18px;">
                <div style="font-family:var(--mono); font-size:0.7rem; color:var(--amber); text-transform:uppercase; letter-spacing:1.5px; margin-bottom:14px;">
                    ⚙ Creative Oracle <span style="color:var(--text-dim); text-transform:none; letter-spacing:0;">(optional)</span>
                </div>
                <div class="ctx-group">
                    <label class="ctx-label">Source Dictionaries
                        <span style="float:right; font-weight:normal; font-size:0.7rem;">
                            <a href="#" onclick="event.preventDefault();SP.selectAllOracleDicts(true);" style="color:var(--amber); text-decoration:none;">All</a> · 
                            <a href="#" onclick="event.preventDefault();SP.selectAllOracleDicts(false);" style="color:var(--text-dim); text-decoration:none;">None</a>
                        </span>
                    </label>
                    <div id="editOracleDicts" class="areas-check-list"></div>
                </div>
                <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px;">
                    <div>
                        <label class="ctx-label">Words to Sample</label>
                        <input type="number" id="editOracleNumWords" class="ctx-input" value="200" min="10" max="1000">
                    </div>
                    <div>
                        <label class="ctx-label">Error Rate</label>
                        <input type="number" id="editOracleErrorRate" class="ctx-input" value="0.01" step="0.001" min="0" max="1">
                    </div>
                </div>
            </div>
        </div>
        <div class="sp-modal-footer">
            <button class="btn-danger" id="btnDeleteGen" onclick="SP.deleteCurrentGenerator()" style="display:none; margin-right:auto;">Delete</button>
            <button class="btn-secondary" onclick="SP.closeModal('genEditModal')">Cancel</button>
            <button class="btn-primary" id="btnSaveGen" onclick="SP.saveGenerator()">Save Config</button>
        </div>
    </div>
</div>

<script>
window.SP = (function() {
  let _generators = [], _templates = [], _runs = [], _currentRun = null;
  let _pollTimer = null, _isPolling = false;
  let _openRoleKeys = new Set(), _openSubKeys = new Set(), _lastRunSig = '';
  
  // Generator Forge state
  let _gfModels = [], _gfAreas = [], _gfDictionaries = [], _activeRoleGenSelect = null;

  // Pagination state
  let _pg = {
    runsList: { page: 1, limit: 12, total_pages: 1 },
    templatesList: { page: 1, limit: 12, total_pages: 1 }
  };

  async function api(payload) {
    const res = await fetch('/splash_api.php', { method: 'POST', headers: {'Content-Type':'application/json'}, body: JSON.stringify(payload) });
    const data = await res.json();
    if(data.error) throw new Error(data.error);
    return data;
  }
  
  async function apiForge(action, data = {}) {
      const res = await fetch('/api/generator_forge_api.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ action, ...data })
      });
      const json = await res.json();
      if (!json.ok && res.status !== 400 && res.status !== 404) throw new Error(json.error || `HTTP ${res.status}`);
      return json;
  }

  // ── Pollinations API Integration ─────────────────────────────────────────
  async function fetchModels() {
      try {
          const r = await fetch('https://gen.pollinations.ai/text/models');
          const d = await r.json();
          _gfModels = d.map(x => x.name);
      } catch(e) {
          console.error('Model fetch failed', e);
          _gfModels = ['openai', 'claude', 'llama'];
      }
  }

  function bindPager(listId, loader) {
    const prevBtn = document.getElementById(listId + 'PagerPrev');
    const nextBtn = document.getElementById(listId + 'PagerNext');
    const input = document.getElementById(listId + 'PagerInput');
    if (!prevBtn || !nextBtn || !input) return;

    prevBtn.addEventListener('click', () => {
      const st = _pg[listId];
      if (st.page > 1) loader(st.page - 1);
    });
    nextBtn.addEventListener('click', () => {
      const st = _pg[listId];
      if (st.page < st.total_pages) loader(st.page + 1);
    });
    input.addEventListener('change', () => {
      let p = parseInt(input.value, 10);
      if (!Number.isFinite(p) || p < 1) p = 1;
      if (p > st.total_pages) p = st.total_pages;
      loader(p);
    });
    input.addEventListener('keydown', e => {
      if (e.key === 'Enter') { e.preventDefault(); input.blur(); input.dispatchEvent(new Event('change')); }
    });
  }

  function renderPager(listId) {
    const st = _pg[listId];
    const bar = document.getElementById(listId + 'Pager');
    const input = document.getElementById(listId + 'PagerInput');
    const total = document.getElementById(listId + 'PagerTotal');
    const prevBtn = document.getElementById(listId + 'PagerPrev');
    const nextBtn = document.getElementById(listId + 'PagerNext');
    if (!bar) return;

    bar.style.display = st.total_pages > 1 ? 'flex' : 'none';
    input.value = st.page;
    total.textContent = st.total_pages;
    prevBtn.disabled = st.page <= 1;
    nextBtn.disabled = st.page >= st.total_pages;
  }

  let _bpTplId = 0, _bpFilename = 'splash_blueprint.md';

  async function openBlueprintModal(explicitId = 0) {
      const id = explicitId || parseInt(document.getElementById('tplId').value, 10) || 0;
      if (!id) { alert('Save the room template first.'); return; }
      _bpTplId = id;
      document.getElementById('blueprintModal').classList.add('open');
      await reloadBlueprint();
  }

  async function reloadBlueprint() {
      if (!_bpTplId) return;
      const ta = document.getElementById('spBpText');
      const meta = document.getElementById('spBpMeta');
      ta.value = 'Generating blueprint...';
      try {
          const incC = document.getElementById('spBpIncConfigs').checked ? 1 : 0;
          const incS = document.getElementById('spBpIncSpec').checked ? 1 : 0;
          const d = await api({ action: 'export_template_blueprint', id: _bpTplId, include_configs: incC, include_spec: incS });
          _bpFilename = d.filename || `splash_blueprint_${_bpTplId}.md`;
          ta.value = d.markdown || '';
          const kb = (ta.value.length / 1024).toFixed(1);
          meta.textContent = `${kb} KB (~${Math.round(ta.value.length / 4)} tokens)`;
      } catch (e) {
          ta.value = 'Error: ' + e.message;
      }
  }

  function copyBlueprint() {
      const txt = document.getElementById('spBpText').value;
      navigator.clipboard?.writeText(txt).then(() => alert('Blueprint copied to clipboard!')).catch(() => {});
  }

  function downloadBlueprint() {
      const txt = document.getElementById('spBpText').value;
      const blob = new Blob([txt], { type: 'text/markdown;charset=utf-8' });
      const url = URL.createObjectURL(blob);
      const a = document.createElement('a');
      a.href = url; a.download = _bpFilename; a.click();
      setTimeout(() => URL.revokeObjectURL(url), 1500);
  }

  function openWiringModal() {
      const id = document.getElementById('tplId').value;
      if (!id) {
          alert('Please save the room template once before opening Visual Wiring.');
          return;
      }

      const iframe = document.getElementById('wiringIframe');
      iframe.src = `/splash_wiring.php?template_id=${id}`;
      document.getElementById('wiringModal').classList.add('open');
  }

  function setupWiringListener() {
      window.addEventListener('message', e => {
          if (e.origin !== window.location.origin) return;
          if (!e.data) return;

          if (e.data.type === 'SPLASH_WIRING_SAVED') {
              closeModal('wiringModal');
              loadTemplates(_pg.templatesList.page).then(() => {
                  const openTplId = parseInt(document.getElementById('tplId')?.value || '0', 10);
                  if (openTplId > 0 && document.getElementById('templateModal')?.classList.contains('open')) {
                      const updated = _templates.find(x => x.id === openTplId);
                      if (updated && Array.isArray(updated.roles)) {
                          const rows = document.querySelectorAll('#roleEditorList .role-editor-row');
                          rows.forEach((row, idx) => {
                              const chk = row.querySelector('.role-receive-source');
                              if (chk && updated.roles[idx]) {
                                  chk.checked = parseInt(updated.roles[idx].receive_source, 10) === 1;
                              }
                          });
                      }
                  }
              });
          } else if (e.data.type === 'SPLASH_WIRING_CLOSED') {
              closeModal('wiringModal');
          }
      });
  }

  // ── LOGS VIEWER ──────────────────────────────────────────────────────────
  let _logRefreshInterval = null;
  let _logFileListInterval = null;
  let _logAutoRefresh = true;
  let _currentLogFile = 'wtflogs/splash_bg.log';

  async function openLogsModal() {
    document.getElementById('logsModal').classList.add('open');
    await fetchLogFiles();
    await refreshLogContent(true);
    if (_logAutoRefresh) startLogIntervals();
  }

  function closeLogsModal() {
    document.getElementById('logsModal').classList.remove('open');
    stopLogIntervals();
  }

  function startLogIntervals() {
    if (!_logRefreshInterval) _logRefreshInterval = setInterval(() => refreshLogContent(false), 2000);
    if (!_logFileListInterval) _logFileListInterval = setInterval(fetchLogFiles, 10000);
  }

  function stopLogIntervals() {
    if (_logRefreshInterval) { clearInterval(_logRefreshInterval); _logRefreshInterval = null; }
    if (_logFileListInterval) { clearInterval(_logFileListInterval); _logFileListInterval = null; }
  }

  async function fetchLogFiles() {
    try {
      const r = await fetch('/wtf_api.php?action=list_log_files');
      const d = await r.json();
      const files = d.files || [];
      const sel = document.getElementById('logFileSelect');
      if (!sel) return;
      if (files.length > 0) {
        const cur = sel.value || _currentLogFile;
        sel.innerHTML = files.map(f => `<option value="${escAttr(f)}">${escHtml(f)}</option>`).join('');
        if (cur && files.includes(cur)) {
          sel.value = cur;
          _currentLogFile = cur;
        } else if (files.includes('wtflogs/splash_bg.log')) {
          _currentLogFile = 'wtflogs/splash_bg.log';
          sel.value = _currentLogFile;
        } else {
          _currentLogFile = files[0];
          sel.value = _currentLogFile;
        }
      } else {
        sel.innerHTML = '<option value="">No logs found</option>';
        _currentLogFile = '';
      }
    } catch (e) {}
  }

  async function refreshLogContent(forceBottom = false) {
    if (!_currentLogFile) return;
    try {
      const r = await fetch('/wtf_api.php?action=fetch_log_file&file=' + encodeURIComponent(_currentLogFile));
      const d = await r.json();
      const box = document.getElementById('logContentBox');
      if (!box) return;
      const nearBottom = (box.scrollHeight - box.scrollTop - box.clientHeight) < 30;
      box.textContent = d.content || '';
      if ((_logAutoRefresh && nearBottom) || forceBottom) {
        box.scrollTop = box.scrollHeight;
      }
    } catch (e) {}
  }

  function changeLogFile() {
    _currentLogFile = document.getElementById('logFileSelect').value;
    document.getElementById('logContentBox').textContent = 'Loading...';
    refreshLogContent(true);
  }

  function toggleLogRefresh() {
    _logAutoRefresh = !_logAutoRefresh;
    const btn = document.getElementById('btnToggleLogRefresh');
    if (btn) btn.innerHTML = _logAutoRefresh ? '<i class="bi bi-pause-fill"></i>' : '<i class="bi bi-play-fill"></i>';
    if (_logAutoRefresh) {
      startLogIntervals();
      refreshLogContent(true);
    } else {
      stopLogIntervals();
    }
  }

  function copyLog() {
    const txt = document.getElementById('logContentBox')?.textContent || '';
    if (!txt) return;
    navigator.clipboard?.writeText(txt).then(() => alert('Log copied to clipboard!')).catch(() => {});
  }

  function scrollLogBottom() {
    const box = document.getElementById('logContentBox');
    if (box) box.scrollTop = box.scrollHeight;
  }

  async function init() {
    bindEvents();
    setupWiringListener();
    bindPager('runsList', p => loadRuns(p));
    bindPager('templatesList', p => loadTemplates(p));
    try {
      await fetchModels();
      await loadForgeDeps();
      const g = await api({action:'list_generators'}); _generators = g.generators || [];
      await loadTemplates();
      await loadRuns();
      const urlRunId = parseInt(new URLSearchParams(window.location.search).get('run_id') || '0', 10);
      if (urlRunId > 0) {
        await openRun(urlRunId);
      } else {
        const active = _runs.find(r => r.status === 'running' || r.is_generating == 1);
        if (active) await openRun(active.id);
      }
    } catch(e) { console.error(e); }
  }

  async function loadForgeDeps() {
      try {
          const rAreas = await apiForge('get_areas');
          if (rAreas.ok) _gfAreas = rAreas.data || [];
          const rDicts = await apiForge('get_dictionaries');
          if (rDicts.ok) _gfDictionaries = rDicts.data || [];
      } catch (e) {
          console.error('Failed loading forge dependencies:', e);
      }
  }

  function bindEvents() {
    document.querySelectorAll('.left-tab').forEach(btn => btn.addEventListener('click', () => setLeftTab(btn.dataset.ltab)));
    document.querySelectorAll('.sp-modal-overlay').forEach(o => o.addEventListener('click', e => { if(e.target===o) { o.classList.remove('open'); if (o.id === 'logsModal') stopLogIntervals(); } }));
    document.addEventListener('keydown', e => { if (e.key === 'Escape') closeLogsModal(); });
  }

  async function loadTemplates(page) {
    page = page || _pg.templatesList.page || 1;
    const d = await api({action:'list_templates', page, limit: _pg.templatesList.limit});
    _templates = d.templates || [];
    _pg.templatesList = { page: d.page || page, limit: d.limit || _pg.templatesList.limit, total_pages: d.total_pages || 1 };
    const list = document.getElementById('templatesList');
    list.innerHTML = _templates.map(t => `
      <div class="sp-item" onclick="SP.openStartRunModal(${t.id})">
        <div class="sp-item-body">
          <div class="sp-item-title">${esc(t.name)}</div>
          <div class="sp-item-meta">
            <span style="text-decoration:underline;cursor:pointer;margin-left:auto;" onclick="event.stopPropagation();SP.openEditModal(${t.id})">edit</span>
            <span style="text-decoration:underline;cursor:pointer;margin-left:8px;" onclick="event.stopPropagation();SP.copyTemplate(${t.id})">copy</span><span style="text-decoration:underline;cursor:pointer;margin-left:8px;color:var(--pink);" onclick="event.stopPropagation();SP.openBlueprintModal(${t.id})">blueprint</span>
          </div>
        </div>
      </div>`).join('');
    renderPager('templatesList');
  }

  async function copyTemplate(id) {
    if (!confirm('Duplicate this room template?')) return;
    try {
      await api({ action: 'copy_template', id: parseInt(id) });
      await loadTemplates(_pg.templatesList.page);
    } catch(e) {
      alert('Failed to copy template: ' + e.message);
    }
  }

  async function loadRuns(page) {
    page = page || _pg.runsList.page || 1;
    const d = await api({action:'list_runs', page, limit: _pg.runsList.limit});
    _runs = d.runs || [];
    _pg.runsList = { page: d.page || page, limit: d.limit || _pg.runsList.limit, total_pages: d.total_pages || 1 };
    const list = document.getElementById('runsList');
    list.innerHTML = _runs.map(r => `<div class="sp-item ${(_currentRun&&_currentRun.id===r.id)?'active':''}" onclick="SP.openRun(${r.id})"><div class="sp-item-body"><div class="sp-item-title">${esc(r.title)}</div><div class="sp-item-meta"><span class="status-chip ${r.status}">${r.status}</span><span>${esc(r.template_name)}</span></div></div></div>`).join('');
    renderPager('runsList');
  }

  function addRoleRow(role = {}) {
    const list = document.getElementById('roleEditorList');
    const isFirstRow = list.children.length === 0;
    const div = document.createElement('div'); div.className = 'role-editor-row';
    if (role.id) div.dataset.roleId = String(role.id);
    const genOpts = '<option value="">-- Select AI Config --</option>' + _generators.map(g => `<option value="${g.config_id}" ${role.generator_config_id===g.config_id?'selected':''}>${esc(g.title)}</option>`).join('');
    const modelsList = [..._gfModels];
    if (role.model_override && !modelsList.includes(role.model_override)) modelsList.unshift(role.model_override);
    if (role.fallback_model && !modelsList.includes(role.fallback_model)) modelsList.unshift(role.fallback_model);
    const modelOpts = '<option value="">-- Room / Config Default --</option>' + modelsList.map(m => `<option value="${escAttr(m)}" ${role.model_override===m?'selected':''}>${esc(m)}</option>`).join('');
    const fbOpts = '<option value="">-- No Fallback --</option>' + modelsList.map(m => `<option value="${escAttr(m)}" ${role.fallback_model===m?'selected':''}>${esc(m)}</option>`).join('');
    const recSource = role.receive_source !== undefined ? (parseInt(role.receive_source, 10) === 1) : isFirstRow;
    
    div.innerHTML = `
      <div class="role-editor-head" style="align-items:center; gap:6px;">
        <input type="text" class="ctx-input role-name" placeholder="Role Name (e.g. Drafter)" value="${esc(role.role_name||'')}" style="flex:1;">
        <div style="display:flex; gap:4px; flex:1;">
            <select class="ctx-select role-gen" style="flex:1;">${genOpts}</select>
            <button type="button" class="btn-icon-sm" style="width:34px;height:34px;border-color:transparent;" onclick="SP.openNewGeneratorModal(this)" title="New Config"><i class="bi bi-plus-lg"></i></button>
            <button type="button" class="btn-icon-sm" style="width:34px;height:34px;border-color:transparent;" onclick="SP.openEditGeneratorModal(this)" title="Edit Config"><i class="bi bi-pencil"></i></button>
        </div>
        <div style="display:flex; gap:3px; align-items:center;">
          <button type="button" class="role-move-btn" onclick="SP.moveRoleRowUp(this)" title="Move Up"><i class="bi bi-arrow-up"></i></button>
          <button type="button" class="role-move-btn" onclick="SP.moveRoleRowDown(this)" title="Move Down"><i class="bi bi-arrow-down"></i></button>
          <button type="button" class="role-remove-btn" onclick="this.closest('.role-editor-row').remove()" title="Remove Role"><i class="bi bi-x"></i></button>
        </div>
      </div>
      <div class="ctx-group" style="display:flex; gap:8px; align-items:center; flex-wrap:wrap;">
          <select class="ctx-select role-model-override" style="flex:1; min-width:140px;" title="Model Override">${modelOpts}</select>
          <select class="ctx-select role-fallback-model" style="flex:1; min-width:140px;" title="Fallback Model (3 Retries)">${fbOpts}</select>
          <label style="display:flex; align-items:center; gap:5px; cursor:pointer; font-family:var(--mono); font-size:0.68rem; color:var(--text); white-space:nowrap;" title="Receive initial Source (WRISH) directly (uncheck for JSONCOMP etc.)">
            <input type="checkbox" class="role-receive-source" style="accent-color:var(--pink);" ${recSource ? 'checked' : ''}> Source (WRISH)
          </label>
      </div>
      <textarea class="ctx-textarea role-prompt" placeholder="Instructions for this role...">${esc(role.prompt_instructions||'')}</textarea>
    `;
    list.appendChild(div);
  }

  function openNewTemplateModal() {
    document.getElementById('tplId').value = ''; 
    document.getElementById('tplName').value = ''; 
    document.getElementById('tplDesc').value = '';
    
    const tplGlobalModelSelect = document.getElementById('tplGlobalModel');
    tplGlobalModelSelect.innerHTML = '<option value="">-- Config Default --</option>' + _gfModels.map(m => `<option value="${escAttr(m)}">${esc(m)}</option>`).join('');
    tplGlobalModelSelect.value = '';
    const tplGlobalFbSelect = document.getElementById('tplGlobalFallbackModel');
    if (tplGlobalFbSelect) {
      tplGlobalFbSelect.innerHTML = '<option value="">-- No Fallback --</option>' + _gfModels.map(m => `<option value="${escAttr(m)}">${esc(m)}</option>`).join('');
      tplGlobalFbSelect.value = '';
    }
    
    const tplAutoAdvance = document.getElementById('tplAutoAdvance');
    if (tplAutoAdvance) tplAutoAdvance.checked = true;
    
    document.getElementById('roleEditorList').innerHTML = ''; 
    document.getElementById('btnDeleteTpl').style.display='none';
    addRoleRow(); 
    document.getElementById('templateModal').classList.add('open');
  }

  function openEditModal(id) {
    const t = _templates.find(x => x.id === id); if(!t) return;
    document.getElementById('tplId').value = t.id; 
    document.getElementById('tplName').value = t.name; 
    document.getElementById('tplDesc').value = t.description||'';
    
    const gModels = [..._gfModels];
    if (t.global_model_override && !gModels.includes(t.global_model_override)) gModels.unshift(t.global_model_override);
    if (t.global_fallback_model && !gModels.includes(t.global_fallback_model)) gModels.unshift(t.global_fallback_model);
    const tplGlobalModelSelect = document.getElementById('tplGlobalModel');
    tplGlobalModelSelect.innerHTML = '<option value="">-- Config Default --</option>' + gModels.map(m => `<option value="${escAttr(m)}">${esc(m)}</option>`).join('');
    tplGlobalModelSelect.value = t.global_model_override || '';
    const tplGlobalFbSelect = document.getElementById('tplGlobalFallbackModel');
    if (tplGlobalFbSelect) {
      tplGlobalFbSelect.innerHTML = '<option value="">-- No Fallback --</option>' + gModels.map(m => `<option value="${escAttr(m)}">${esc(m)}</option>`).join('');
      tplGlobalFbSelect.value = t.global_fallback_model || '';
    }
    
    const tplAutoAdvance = document.getElementById('tplAutoAdvance');
    if (tplAutoAdvance) tplAutoAdvance.checked = (parseInt(t.auto_advance) !== 0);

    document.getElementById('roleEditorList').innerHTML = '';
    (t.roles||[]).forEach(r => addRoleRow(r));
    document.getElementById('btnDeleteTpl').style.display='block';
    document.getElementById('templateModal').classList.add('open');
  }

  async function saveTemplate() {
    const id = document.getElementById('tplId').value;
    const name = document.getElementById('tplName').value;
    const desc = document.getElementById('tplDesc').value;
    
    const globalModelSelect = document.getElementById('tplGlobalModel');
    const globalFbSelect = document.getElementById('tplGlobalFallbackModel');
    const autoAdvanceCheck = document.getElementById('tplAutoAdvance');
    
    const global_model_override = globalModelSelect ? globalModelSelect.value : null;
    const global_fallback_model = globalFbSelect ? globalFbSelect.value : null;
    const auto_advance = autoAdvanceCheck ? (autoAdvanceCheck.checked ? 1 : 0) : 1;

    const roles = [];
    document.querySelectorAll('.role-editor-row').forEach(r => {
      roles.push({
          id: r.dataset.roleId ? parseInt(r.dataset.roleId, 10) : null,
          role_name: r.querySelector('.role-name').value,
          generator_config_id: r.querySelector('.role-gen').value,
          model_override: r.querySelector('.role-model-override').value,
          fallback_model: r.querySelector('.role-fallback-model')?.value || '',
          receive_source: r.querySelector('.role-receive-source')?.checked ? 1 : 0,
          prompt_instructions: r.querySelector('.role-prompt').value
      });
    });
    
    await api({
        action:'save_template', 
        template: {
            id: id ? parseInt(id) : null, 
            name, 
            description: desc, 
            global_model_override,
            global_fallback_model,
            auto_advance,
            roles
        }
    });
    
    closeModal('templateModal'); 
    loadTemplates(_pg.templatesList.page);
  }

  async function deleteTemplate() {
    if(!confirm('Delete?')) return;
    await api({action:'delete_template', id: parseInt(document.getElementById('tplId').value)});
    closeModal('templateModal'); loadTemplates(_pg.templatesList.page);
  }

  // ── GENERATOR FORGE MODAL INTEGRATION ──
  function openNewGeneratorModal(btnEl) {
      _activeRoleGenSelect = btnEl.parentElement.querySelector('.role-gen');
      
      document.getElementById('genEditModalTitle').textContent = 'New Generator Config';
      document.getElementById('editGenId').value = '';
      document.getElementById('editTitle').value = '';
      document.getElementById('editIsPublic').checked = false;
      document.getElementById('editIsActive').checked = true;
      document.getElementById('editListOrder').value  = 0;
      document.getElementById('btnDeleteGen').style.display = 'none';
      
      document.getElementById('editModel').innerHTML = '<option value="">-- Model --</option>' + _gfModels.map(m => `<option value="${m}">${m}</option>`).join('');
      
      document.getElementById('editConfigJson').value = JSON.stringify({
          system: {
              role: 'You are a helpful content generator.',
              instructions:[
                  'Always return valid JSON matching the output schema.',
              ]
          },
          parameters: {
              topic: { type: 'string', label: 'Topic', default: '' }
          },
          output: {
              type: 'object',
              properties: { result: { type: 'string' } },
              required: ['result']
          },
          examples:[]
      }, null, 2);

      populateAreasSelect([]);
      populateOracleDicts([], null);
      document.getElementById('editOracleNumWords').value = 200;
      document.getElementById('editOracleErrorRate').value = 0.01;
      validateConfigJson();
      document.getElementById('genEditModal').classList.add('open');
  }

  async function openEditGeneratorModal(btnEl) {
      const selectEl = btnEl.parentElement.querySelector('.role-gen');
      _activeRoleGenSelect = selectEl;
      
      const configId = selectEl.value;
      if (!configId) {
          alert('Please select a config to edit first.');
          return;
      }
      
      const genObj = _generators.find(g => g.config_id === configId);
      
      if (!genObj || !genObj.id) {
          alert('Config not found. Please refresh the page.');
          return;
      }

      const r = await apiForge('get', { id: parseInt(genObj.id, 10) });
      if (!r.ok) { alert('Failed to load generator details.'); return; }
      
      const g = r.data;
      document.getElementById('genEditModalTitle').textContent = 'Edit Generator Config';
      document.getElementById('editGenId').value = g.id;
      document.getElementById('editTitle').value = g.title;
      document.getElementById('editModel').innerHTML = '<option value="">-- Model --</option>' + _gfModels.map(m => `<option value="${m}" ${g.model === m ? 'selected' : ''}>${m}</option>`).join('');
      
      document.getElementById('editIsPublic').checked = !!g.is_public;
      document.getElementById('editIsActive').checked = !!g.active;
      document.getElementById('editListOrder').value  = g.list_order ?? 0;
      document.getElementById('btnDeleteGen').style.display = 'inline-flex';
      
      const configPayload = {
          system: {
              role: g.system_role,
              instructions: g.instructions
          },
          parameters: g.parameters,
          output: g.output_schema,
          examples: g.examples
      };
      document.getElementById('editConfigJson').value = JSON.stringify(configPayload, null, 2);
      
      const selectedAreaIds = (g.display_area_keys || []).map(a => String(a.id));
      populateAreasSelect(selectedAreaIds);

      const oracle = g.oracle_config || null;
      document.getElementById('editOracleNumWords').value  = oracle?.num_words  ?? 200;
      document.getElementById('editOracleErrorRate').value = oracle?.error_rate ?? 0.01;
      populateOracleDicts(oracle?.dictionary_ids || [], null);

      validateConfigJson();
      document.getElementById('genEditModal').classList.add('open');
  }
  
  function populateAreasSelect(selectedIds) {
      const sel = document.getElementById('editAreas');
      if (!sel) return;
      const ids = (selectedIds || []).map(String);
      sel.innerHTML = _gfAreas.map(a => {
          const val     = String(a.id);
          const checked = ids.includes(val) ? 'checked' : '';
          const key     = escHtml(a.area_key || a.key || '');
          return `
              <label class="areas-check-row">
                  <input type="checkbox" value="${val}" ${checked}>
                  <span>${escHtml(a.label || a.area_key)}</span>
              </label>`;
      }).join('') || `<div style="padding:8px;color:var(--text-dim);font-size:0.75rem;">No areas configured</div>`;
  }
  
  function selectAllAreas(check) {
      document.querySelectorAll('#editAreas input[type="checkbox"]').forEach(cb => { cb.checked = !!check; });
  }

  function populateOracleDicts(selectedIds, _unused) {
      const sel = document.getElementById('editOracleDicts');
      if (!sel) return;
      const ids = (selectedIds || []).map(String);
      sel.innerHTML = _gfDictionaries.map(d => {
          const checked = ids.includes(String(d.id)) ? 'checked' : '';
          return `
              <label class="areas-check-row">
                  <input type="checkbox" value="${d.id}" ${checked}>
                  <span>${escHtml(d.title)}</span>
              </label>`;
      }).join('');
      if (sel.innerHTML === '') {
          sel.innerHTML = `<div style="padding:8px;color:var(--text-dim);font-size:0.75rem;">No dictionaries available</div>`;
      }
  }
  
  function selectAllOracleDicts(check) {
      document.querySelectorAll('#editOracleDicts input[type="checkbox"]').forEach(cb => { cb.checked = !!check; });
  }
  
  function validateConfigJson() {
      const ta      = document.getElementById('editConfigJson');
      const hint    = document.getElementById('jsonValidHint');
      const saveBtn = document.getElementById('btnSaveGen');
      if (!ta || !hint) return false;

      const val = ta.value.trim();
      if (!val) {
          hint.className   = 'json-status-box empty';
          hint.textContent = 'Waiting for Config JSON input...';
          if (saveBtn) saveBtn.disabled = true;
          return false;
      }

      try {
          const parsed = JSON.parse(val);

          if (typeof parsed !== 'object' || parsed === null || Array.isArray(parsed)) {
              hint.className   = 'json-status-box invalid';
              hint.textContent = '✕ Error: Root must be a JSON object {...}';
              if (saveBtn) saveBtn.disabled = true;
              return false;
          }

          hint.className   = 'json-status-box valid';
          hint.textContent = `✓ Valid JSON structure detected`;
          if (saveBtn) saveBtn.disabled = false;
          return true;
      } catch (e) {
          hint.className   = 'json-status-box invalid';
          hint.textContent = `✕ Syntax Error: ${e.message}`;
          if (saveBtn) saveBtn.disabled = true;
          return false;
      }
  }
  
  async function saveGenerator() {
      const id          = document.getElementById('editGenId').value;
      const title       = document.getElementById('editTitle').value.trim();
      const model       = document.getElementById('editModel').value;
      const configJson  = document.getElementById('editConfigJson').value.trim();
      const isPublic    = document.getElementById('editIsPublic').checked;
      const isActive    = document.getElementById('editIsActive').checked;
      const listOrder   = parseInt(document.getElementById('editListOrder').value) || 0;
      const areaIds     = Array.from(
          document.querySelectorAll('#editAreas input[type="checkbox"]:checked')
      ).map(cb => parseInt(cb.value, 10));

      if (!title) { alert('Title is required'); return; }
      if (!validateConfigJson()) { alert('Config JSON is invalid'); return; }

      const dictIds = Array.from(document.querySelectorAll('#editOracleDicts input[type="checkbox"]:checked')).map(cb => parseInt(cb.value, 10));
      const oracleConfig = dictIds.length > 0 ? {
          dictionary_ids: dictIds,
          num_words:  parseInt(document.getElementById('editOracleNumWords').value)  || 200,
          error_rate: parseFloat(document.getElementById('editOracleErrorRate').value) || 0.01,
      } : null;

      const payload = {
          title, model, config_json: configJson,
          is_public: isPublic, is_active: isActive,
          list_order: listOrder,
          display_area_ids: areaIds,
          oracle_config: oracleConfig,
      };

      try {
          let r;
          if (id) {
              r = await apiForge('update', { id: parseInt(id), ...payload });
          } else {
              r = await apiForge('create', payload);
          }

          closeModal('genEditModal');
          
          let targetConfigId = '';
          if (!id && r.data && r.data.id) {
              const fetchNew = await apiForge('get', { id: parseInt(r.data.id) });
              if (fetchNew.ok) targetConfigId = fetchNew.data.config_id;
          } else if (id) {
              const fetchOld = await apiForge('get', { id: parseInt(id) });
              if (fetchOld.ok) targetConfigId = fetchOld.data.config_id;
          }
          
          refreshGeneratorDropdowns(targetConfigId);
          
      } catch (e) {
          alert('Save failed: ' + e.message);
      }
  }
  
  async function deleteCurrentGenerator() {
      const id = document.getElementById('editGenId').value;
      if (!id) return;
      if (!confirm('Delete this generator config? This cannot be undone.')) return;

      try {
          const r = await apiForge('delete', { id: parseInt(id) });
          closeModal('genEditModal');
          refreshGeneratorDropdowns('');
      } catch (e) {
          alert('Delete failed: ' + e.message);
      }
  }
  
  async function refreshGeneratorDropdowns(newSelectedConfigId) {
      const g = await api({action:'list_generators'}); 
      _generators = g.generators || [];
      
      document.querySelectorAll('.role-gen').forEach(sel => {
          const currentVal = (sel === _activeRoleGenSelect && newSelectedConfigId) ? newSelectedConfigId : sel.value;
          sel.innerHTML = '<option value="">-- Select AI Config --</option>' + 
              _generators.map(gen => `<option value="${gen.config_id}" ${currentVal === gen.config_id ? 'selected' : ''}>${esc(gen.title)}</option>`).join('');
      });
      _activeRoleGenSelect = null;
  }
  
  // ── END GENERATOR FORGE MODAL ──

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
    document.getElementById('startRunTplId').value = tplId; document.getElementById('startRunSource').value = '';
    document.getElementById('startRunModal').classList.add('open');
  }

  async function confirmStartRun() {
    const d = await api({action:'start_run', template_id: parseInt(document.getElementById('startRunTplId').value), source_text: document.getElementById('startRunSource').value });
    closeModal('startRunModal'); loadRuns(1); openRun(d.run.id); setLeftTab('runs');
  }

  async function openRun(id, silent = false) {
    const d = await api({action:'get_run', id}); 
    _currentRun = d.run;
    if (!silent) _lastRunSig = '';
    renderRun(!silent); 
    if (!silent) {
        loadRuns(_pg.runsList.page); 
        closeFlyouts();
    }
    
    const hasExternalActive = _currentRun.status === 'running' && ((_currentRun.roles || []).some(r => r.status === 'active') || _currentRun.auto_advance);
    if (_currentRun.is_generating || hasExternalActive) {
        startPolling(_currentRun.id);
    } else {
        stopWaitingLocal();
    }
  }

  function startPolling(runId) {
    if (_pollTimer) clearInterval(_pollTimer);
    _isPolling = true;
    _pollTimer = setInterval(async () => {
        if (!_currentRun || _currentRun.id !== runId) {
            stopWaitingLocal();
            return;
        }
        await openRun(runId, true);
    }, 2000);
  }

  function stopWaitingLocal() {
    if (_pollTimer) {
      clearInterval(_pollTimer);
      _pollTimer = null;
    }
    _isPolling = false;
  }
  
  async function stopWaiting() {
    stopWaitingLocal();
    if (!_currentRun) return;
    try {
      await api({ action: 'cancel_run', id: _currentRun.id });
      await openRun(_currentRun.id, false);
    } catch(e) {}
  }
  
  function openRollbackModal(sortOrder, roleName) {
      if (!_currentRun || _currentRun.is_generating) {
          alert('Stop the active run before rolling back.');
          return;
      }
      document.getElementById('rollbackSortOrder').value = sortOrder;
      document.getElementById('splashRollbackTitle').textContent = `Rollback & Rerun: ${roleName}`;
      const role = (_currentRun.roles || []).find(r => parseInt(r.sort_order, 10) === sortOrder);
      const curModel = (role && role.model_override) ? role.model_override : '';
      const curFb = (role && role.fallback_model) ? role.fallback_model : '';
      const sel = document.getElementById('rollbackModelOverride');
      const fbSel = document.getElementById('rollbackFallbackModel');
      const models = [..._gfModels];
      if (curModel && !models.includes(curModel)) models.unshift(curModel);
      if (curFb && !models.includes(curFb)) models.unshift(curFb);
      sel.innerHTML = '<option value="">-- Room / Config Default --</option>' +
          models.map(m => `<option value="${escAttr(m)}" ${curModel === m ? 'selected' : ''}>${esc(m)}</option>`).join('');
      sel.value = curModel;
      if (fbSel) {
          fbSel.innerHTML = '<option value="">-- Room / No Fallback --</option>' +
              models.map(m => `<option value="${escAttr(m)}" ${curFb === m ? 'selected' : ''}>${esc(m)}</option>`).join('');
          fbSel.value = curFb;
      }

      const affected = (_currentRun.roles || []).filter(r => parseInt(r.sort_order, 10) >= sortOrder && (r.status === 'done' || r.status === 'failed' || r.status === 'active')).length;
      document.getElementById('rollbackWarnBox').textContent = `This preserves all roles before "${roleName}" and resets ${affected} role(s) from "${roleName}" onward before re-running.`;
      document.getElementById('rollbackExtraNote').value = '';
      document.getElementById('splashRollbackModal').classList.add('open');
  }

  async function confirmRollback() {
      if (!_currentRun) return;
      const sortOrder = parseInt(document.getElementById('rollbackSortOrder').value, 10);
      const extra = document.getElementById('rollbackExtraNote').value.trim();
      const modelOverride = document.getElementById('rollbackModelOverride').value;
      const fallbackModel = document.getElementById('rollbackFallbackModel')?.value || '';
      closeModal('splashRollbackModal');
      try {
          const d = await api({ action: 'rollback_to_role', run_id: _currentRun.id, sort_order: sortOrder, extra_instructions: extra, model_override: modelOverride, fallback_model: fallbackModel });
          _currentRun = d.run;
          renderRun(true);
          if (_currentRun.is_generating) startPolling(_currentRun.id);
      } catch (e) {
          alert('Rollback failed: ' + e.message);
      }
  }

  async function resumeRun() {
      if (_isPolling || !_currentRun) return;
      try {
          const d = await api({ action: 'resume_run', run_id: _currentRun.id });
          _currentRun = d.run;
          renderRun();
          if (_currentRun.is_generating) {
              startPolling(_currentRun.id);
          }
      } catch(e) {
          alert('Failed to resume run: ' + e.message);
      }
  }

  async function triggerNextRole() {
      if (_isPolling || !_currentRun) return;
      try {
          await api({ action: 'trigger_next_role', run_id: _currentRun.id });
          startPolling(_currentRun.id);
      } catch(e) {
          console.error(e);
      }
  }

  function exportRun() {
    if (!_currentRun) return;
    const r = _currentRun;
    const lines = [
      'SPLASH RUN EXPORT',
      `Run #${r.id}: ${r.title}`,
      `Room: ${r.template_name || ''} | Status: ${r.status}`,
      r.last_error ? `Last Error: ${r.last_error}` : '',
      ''
    ];
    (r.roles || []).forEach((role, i) => {
      lines.push('========================================');
      lines.push(`ROLE ${i + 1}: ${role.role_name} [${role.status}]`);
      lines.push('========================================');
      if (role.output_text) lines.push(role.output_text);
      else if (role.error_text) lines.push('ERROR: ' + role.error_text);
      else lines.push('(Not run yet)');
      lines.push('');
    });
    const blob = new Blob([lines.join('\n')], { type: 'text/plain;charset=utf-8' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url; a.download = `splash_run_${r.id}_export.txt`; a.click();
    setTimeout(() => URL.revokeObjectURL(url), 1500);
  }

  function downloadRole(sortOrder) {
    if (!_currentRun) return;
    const role = (_currentRun.roles || []).find(x => parseInt(x.sort_order, 10) === sortOrder);
    if (!role || !role.output_text) return;
    const safe = (role.role_name || 'role').replace(/[^a-zA-Z0-9_-]+/g, '_');
    const blob = new Blob([role.output_text], { type: 'text/plain;charset=utf-8' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url; a.download = `splash_run_${_currentRun.id}_${safe}.txt`; a.click();
    setTimeout(() => URL.revokeObjectURL(url), 1500);
  }

  function copyRole(sortOrder, btnEl, ev) {
    if (ev) { ev.preventDefault(); ev.stopPropagation(); }
    if (!_currentRun) return;
    const role = (_currentRun.roles || []).find(x => parseInt(x.sort_order, 10) === sortOrder);
    const txt = role ? (role.output_text || role.error_text || '') : '';
    if (!txt) return;
    const flash = () => {
      if (!btnEl) return;
      const old = btnEl.innerHTML;
      btnEl.innerHTML = '<i class="bi bi-check2"></i>';
      btnEl.style.color = 'var(--green)';
      btnEl.style.borderColor = 'var(--green)';
      setTimeout(() => { btnEl.innerHTML = old; btnEl.style.color = ''; btnEl.style.borderColor = ''; }, 1500);
    };
    if (navigator.clipboard?.writeText) {
      navigator.clipboard.writeText(txt).then(flash).catch(() => {
        const ta = document.createElement('textarea');
        ta.value = txt; ta.style.position = 'fixed'; ta.style.opacity = '0';
        document.body.appendChild(ta); ta.select();
        try { document.execCommand('copy'); flash(); } catch (_) {}
        ta.remove();
      });
    }
  }

  function renderRun(forceRender = false) {
    if(!_currentRun) return;
    const feed = document.getElementById('feed');

    // Snapshot open role drawers & internal scroll positions before checking diff
    const boxScrollMap = {};
    feed.querySelectorAll('details.role-details[data-role-key]').forEach(d => {
      const k = d.dataset.roleKey;
      if (d.open) {
        _openRoleKeys.add(k);
        const tb = d.querySelector('.role-text-box');
        if (tb) boxScrollMap[k] = tb.scrollTop;
      } else {
        _openRoleKeys.delete(k);
      }
    });
    feed.querySelectorAll('details[data-sub-key]').forEach(d => {
      if (d.open) _openSubKeys.add(d.dataset.subKey);
      else _openSubKeys.delete(d.dataset.subKey);
    });

    const nextSig = [
      _currentRun.id, _currentRun.status, _currentRun.is_generating ? 1 : 0,
      _currentRun.polli_summary ? JSON.stringify(_currentRun.polli_summary) : '',
      (_currentRun.roles || []).map(r => `${r.id}:${r.status}:${(r.output_text||'').length}:${(r.error_text||'').length}:${r.polli ? JSON.stringify(r.polli) : ''}`).join('|')
    ].join('#');

    if (!forceRender && nextSig === _lastRunSig) {
      return; // Zero DOM churn while scrolling/reading during active runs
    }
    _lastRunSig = nextSig;
    const prevFeedScroll = feed.scrollTop;

    let html = `<div class="run-header" style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:8px;"><div class="run-title" style="flex:1;">${esc(_currentRun.title)} <span class="status-chip ${_currentRun.status}">${_currentRun.status}</span></div><button class="btn-secondary" style="padding:4px 12px;font-size:0.7rem;border-color:var(--green);color:var(--green);" onclick="SP.exportRun()"><i class="bi bi-download"></i> Export Run</button></div>`;
    const ps = _currentRun.polli_summary;
    if (ps) {
      const bal = ps.account_balance && ps.account_balance.total !== null
        ? `Balance: <strong>${fmtPollen(ps.account_balance.total)} P</strong>` : 'Balance: —';
      const costStr = (ps.matched_calls > 0 || ps.total_cost_pollen > 0)
        ? `Run Cost: <strong style="color:var(--green);">${fmtPollen(ps.total_cost_pollen)} P</strong>`
        : `Run Cost: <span style="color:var(--text-dim);">pending sync</span>`;
      const tkStr = ps.total_tokens > 0
        ? `Tokens: ${fmtTk(ps.prompt_tokens)} in / ${fmtTk(ps.completion_tokens)} out` + (ps.cached_tokens > 0 ? ` (${fmtTk(ps.cached_tokens)}c)` : '')
        : 'Tokens: —';
      html += `
        <div class="polli-run-bar">
          <span>🌸 ${costStr}</span><span>·</span>
          <span>${tkStr}</span><span>·</span>
          <span>${ps.total_calls} call(s) (${ps.matched_calls} matched)</span><span>·</span>
          <span>${bal}</span>
          <button type="button" class="btn-secondary" style="margin-left:auto;padding:2px 9px;font-size:0.64rem;" onclick="SP.syncPolliBilling(this)">
            <i class="bi bi-arrow-clockwise"></i> Sync Polli Billing
          </button>
        </div>
      `;
      const extraReqs = (_currentRun.polli_requests || []).filter(rq => !/(?:^|\|)role:\d+/.test(rq.sub_ref || ''));
      if (extraReqs.length > 0) {
        const exKey = `sp_extra_${_currentRun.id}`;
        html += `
          <details class="polli-subcard" data-sub-key="${exKey}" ${_openSubKeys.has(exKey)?'open':''} style="margin-bottom:10px;">
            <summary style="cursor:pointer;color:var(--pink);font-weight:700;">🌸 Run-Level / Validator Pollinations Calls (${extraReqs.length})</summary>
            <div style="overflow-x:auto;">
              <table class="polli-req-table">
                <thead><tr><th>Time</th><th>Ref</th><th>Model</th><th>HTTP / Dur</th><th>Tokens</th><th>Cost</th></tr></thead>
                <tbody>
                  ${extraReqs.map(rq => `
                    <tr>
                      <td>${fmtTimeMs(rq.started_at_ms)}</td>
                      <td><code>${esc(rq.sub_ref || '')}</code></td>
                      <td>${esc(rq.model || rq.requested_model || '?')}</td>
                      <td>${rq.http_code || rq.status} · ${(rq.duration_ms/1000).toFixed(1)}s</td>
                      <td>${rq.total_tokens !== null ? `${fmtTk(rq.prompt_tokens||0)}/${fmtTk(rq.completion_tokens||0)}` : '—'}</td>
                      <td style="color:${rq.cost_pollen!==null?'var(--green)':'var(--text-dim)'};">${rq.cost_pollen !== null ? fmtPollen(rq.cost_pollen) + ' P' : '—'}</td>
                    </tr>
                  `).join('')}
                </tbody>
              </table>
            </div>
          </details>
        `;
      }
      if (Array.isArray(ps.unattributed_window_activity) && ps.unattributed_window_activity.length > 0) {
        const uwKey = `sp_unattr_${_currentRun.id}`;
        html += `
          <details class="polli-subcard" data-sub-key="${uwKey}" ${_openSubKeys.has(uwKey)?'open':''} style="margin-bottom:10px;">
            <summary style="cursor:pointer;color:var(--amber);font-weight:700;">🌸 Unattributed Pollinations Activity During Run Window (${ps.unattributed_window_activity.length})</summary>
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
        `;
      }
    }
    
    // Status block
    const isExtActive = !_currentRun.is_generating && _currentRun.status === 'running' && (_currentRun.roles || []).some(r => r.status === 'active');
    if (_currentRun.is_generating || isExtActive) {
        html += `<div style="margin-bottom:16px; display:flex; align-items:center; gap:10px;">
          <span class="status-chip running" style="font-size:0.75rem; padding:4px 10px;">
            <span style="display:inline-block; width:10px; height:10px; border:2px solid rgba(245,166,35,0.3); border-top-color:var(--amber); border-radius:50%; animation:spin 0.7s linear infinite; margin-right:6px; vertical-align:middle;"></span>
            ${_currentRun.is_generating ? 'AI is Writing...' : 'Running externally (Swarmish / WTF · live)...'}
          </span>
          <button onclick="SP.stopWaiting()" class="btn-secondary" style="border-color:var(--red);color:var(--red);padding:4px 12px;font-size:0.7rem;"><i class="bi bi-x-circle"></i> Stop Run</button>
        </div>`;
    } else if (_currentRun.status === 'failed') {
        html += `<div style="margin-bottom:16px; display:flex; align-items:center; gap:10px;"><button class="btn-primary" style="background:var(--amber);border-color:var(--amber);" onclick="SP.resumeRun()"><i class="bi bi-arrow-clockwise"></i> Resume Run / Retry Role</button></div>`;
    } else if (_currentRun.status === 'running' && !_currentRun.auto_advance) {
        html += `<div style="margin-bottom:16px;"><button class="btn-primary" onclick="SP.triggerNextRole()">Run Next Role</button></div>`;
    }
    
    html += `<div class="role-chain">`;
    const srcKey = `src_${_currentRun.id}`;
    html += `<details class="role-item role-details" data-role-key="${srcKey}" ${_openRoleKeys.has(srcKey)?'open':''}>
      <summary class="role-header"><span><i class="bi bi-chevron-right role-chev"></i> Source Lore</span><span class="status-chip">${((_currentRun.source_text||'').length/1024).toFixed(1)} KB</span></summary>
      <div class="role-text-box">${esc(_currentRun.source_text)}</div>
    </details>`;
    
    (_currentRun.roles||[]).forEach(r => {
      const rKey = `role_${_currentRun.id}_${r.id}`;
      const isOpen = _openRoleKeys.has(rKey);
      const hasBody = !!(r.output_text || r.error_text);
      const sizeTag = r.output_text ? `<span style="font-size:0.65rem;color:var(--text-dim);">${(r.output_text.length/1024).toFixed(1)} KB</span>` : '';
      const modelTag = r.model_override ? `<span class="status-chip" style="font-size:0.56rem;color:var(--amber);border-color:var(--amber);">${esc(r.model_override)}</span>` : '';
      const polliTag = polliSubBadge(r.polli);
      html += `<details class="role-item role-details ${r.status==='active'?'active':''} ${r.status==='done'?'done':''}" data-role-key="${rKey}" ${isOpen?'open':''}>
        <summary class="role-header">
          <span style="display:flex;align-items:center;gap:6px;min-width:0;flex-wrap:wrap;"><i class="bi bi-chevron-right role-chev"></i><span class="role-name">${esc(r.role_name)}</span>${sizeTag}${modelTag}${polliTag}</span>
          <span style="display:flex;gap:6px;align-items:center;" onclick="event.stopPropagation();">
            ${(r.status==='done'||r.status==='failed'||r.status==='active') && !_currentRun.is_generating ? `<button class="btn-secondary" style="padding:2px 8px;font-size:0.65rem;" onclick="event.preventDefault();event.stopPropagation();SP.openRollbackModal(${r.sort_order}, '${escAttr(r.role_name)}')" title="Rollback &amp; Rerun from this role"><i class="bi bi-arrow-counterclockwise"></i></button>` : ''}
            ${hasBody ? `<button class="btn-secondary" style="padding:2px 8px;font-size:0.65rem;" onclick="SP.copyRole(${r.sort_order}, this, event)" title="Copy role output"><i class="bi bi-clipboard"></i></button>` : ''}
            ${r.output_text ? `<button class="btn-secondary" style="padding:2px 8px;font-size:0.65rem;" onclick="event.preventDefault();event.stopPropagation();SP.downloadRole(${r.sort_order})" title="Download role output"><i class="bi bi-download"></i></button>` : ''}
            <span class="status-chip ${r.status}">${r.status}</span>
          </span>
        </summary>`;
      if(r.output_text) html += `<div class="role-text-box" style="border-color:var(--pink);">${esc(r.output_text)}</div>`;
      if(r.error_text) html += `<div class="role-text-box" style="color:var(--red);border-color:var(--red);margin-top:8px;">${esc(r.error_text)}</div>`;
      if(!hasBody) html += `<div style="font-family:var(--mono);font-size:0.7rem;color:var(--text-dim);padding-top:4px;">(${r.status === 'active' ? 'Generating...' : 'Waiting for turn...'})</div>`;
      if (r.polli && Array.isArray(r.polli.requests) && r.polli.requests.length > 0) {
        const pSubKey = `sp_polli_${_currentRun.id}_${r.id}`;
        const p = r.polli;
        html += `
          <details class="polli-subcard" data-sub-key="${pSubKey}" ${_openSubKeys.has(pSubKey)?'open':''}>
            <summary style="cursor:pointer;color:var(--pink);font-weight:700;">🌸 Pollinations Billing (${p.requests.length} call(s) · ${p.has_cost ? fmtPollen(p.cost_pollen) + ' P' : 'pending'})</summary>
            <div style="overflow-x:auto;">
              <table class="polli-req-table">
                <thead><tr><th>Time</th><th>Ref</th><th>Model</th><th>HTTP / Dur</th><th>Tokens (In/Out)</th><th>Cost</th><th>Match</th></tr></thead>
                <tbody>
                  ${p.requests.map(rq => `
                    <tr>
                      <td>${fmtTimeMs(rq.started_at_ms)}</td>
                      <td><code>${esc(rq.sub_ref || '')}</code></td>
                      <td>${esc(rq.model || rq.requested_model || '?')}</td>
                      <td style="color:${rq.status==='ok'?'var(--green)':'var(--red)'};">${rq.http_code || rq.status} · ${(rq.duration_ms/1000).toFixed(1)}s</td>
                      <td>${rq.total_tokens !== null ? `${fmtTk(rq.prompt_tokens||0)} / ${fmtTk(rq.completion_tokens||0)}` + (rq.cached_tokens ? ` (${fmtTk(rq.cached_tokens)}c)` : '') : '—'}</td>
                      <td style="color:${rq.cost_pollen!==null?'var(--green)':'var(--text-dim)'};">${rq.cost_pollen !== null ? fmtPollen(rq.cost_pollen) + ' P' : '—'}</td>
                      <td><span class="status-chip ${rq.cost_pollen!==null?'done':'pending'}" style="font-size:0.54rem;">${esc(rq.match_confidence)}</span></td>
                    </tr>
                  `).join('')}
                </tbody>
              </table>
            </div>
          </details>
        `;
      }
      html += `</details>`;
    });
    html += `</div>`;

    feed.innerHTML = html;
    if (!forceRender) feed.scrollTop = prevFeedScroll;

    feed.querySelectorAll('details.role-details[data-role-key]').forEach(d => {
      const k = d.dataset.roleKey;
      if (boxScrollMap[k] !== undefined) {
        const tb = d.querySelector('.role-text-box');
        if (tb) tb.scrollTop = boxScrollMap[k];
      }
      d.addEventListener('toggle', () => {
        if (d.open) _openRoleKeys.add(k);
        else _openRoleKeys.delete(k);
      });
    });
    feed.querySelectorAll('details[data-sub-key]').forEach(d => {
      d.addEventListener('toggle', () => {
        if (d.open) _openSubKeys.add(d.dataset.subKey);
        else _openSubKeys.delete(d.dataset.subKey);
      });
    });
  }

  function toggleFlyout() { const e = document.getElementById('flyoutLeft'); e.classList.contains('open') ? closeFlyouts() : (e.classList.add('open'), document.getElementById('flyoutBackdrop').classList.add('visible')); }
  function closeFlyouts() { document.getElementById('flyoutLeft').classList.remove('open'); document.getElementById('flyoutBackdrop').classList.remove('visible'); }
  function setLeftTab(t) { document.querySelectorAll('.left-tab').forEach(b=>b.classList.toggle('active', b.dataset.ltab===t)); document.querySelectorAll('.left-tab-content').forEach(c=>c.classList.toggle('active', c.id==='ltab-'+t)); }
  function closeModal(id) { document.getElementById(id).classList.remove('open'); }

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
      _lastRunSig = '';
      await openRun(_currentRun.id, true);
      if (s.error) alert('Polli sync: ' + s.error);
    } catch (e) {
      alert('Sync failed: ' + e.message);
    } finally {
      if (btnEl) { btnEl.disabled = false; btnEl.innerHTML = '<i class="bi bi-arrow-clockwise"></i> Sync Polli Billing'; }
    }
  }
  function escHtml(s) { if(s === null || s === undefined) return ''; const d=document.createElement('div'); d.textContent=String(s); return d.innerHTML; }
  function escAttr(s) { return escHtml(s).replace(/"/g, '&quot;'); }
  function esc(s) { return escHtml(s); }

  function moveRoleRowUp(btn) {
    const row = btn.closest('.role-editor-row');
    const prev = row.previousElementSibling;
    if (prev && prev.classList.contains('role-editor-row')) {
      row.parentNode.insertBefore(row, prev);
    }
  }

  function moveRoleRowDown(btn) {
    const row = btn.closest('.role-editor-row');
    const next = row.nextElementSibling;
    if (next && next.classList.contains('role-editor-row')) {
      row.parentNode.insertBefore(next, row);
    }
  }

  return { 
      init, toggleFlyout, closeFlyouts, closeModal, 
      openNewTemplateModal, openEditModal, openWiringModal, openBlueprintModal, reloadBlueprint, copyBlueprint, downloadBlueprint, saveTemplate, deleteTemplate, 
      copyTemplate,
      openStartRunModal, confirmStartRun, attachFileToField, openRun, exportRun, downloadRole, copyRole, openLogsModal, closeLogsModal, changeLogFile, toggleLogRefresh, copyLog, scrollLogBottom, 
      addRoleRow, moveRoleRowUp, moveRoleRowDown, triggerNextRole, resumeRun, openRollbackModal, confirmRollback, stopWaiting,
      openNewGeneratorModal, openEditGeneratorModal, saveGenerator, deleteCurrentGenerator,
      selectAllAreas, selectAllOracleDicts, validateConfigJson, syncPolliBilling
  };
})();

document.addEventListener('DOMContentLoaded', () => { if(window.SP) window.SP.init(); });

// Global animation override for the JS inline style
const style = document.createElement('style');
style.innerHTML = `@keyframes spin { to { transform: rotate(360deg); } }`;
document.head.appendChild(style);
</script>

</body>
</html>