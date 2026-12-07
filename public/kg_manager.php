<?php
// ============================================================================
// File: public/kg_manager.php
// AI Knowledge Graph Manager UI — Upgraded with Async Multi-Step Tool Calling
// ============================================================================
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/env_locals.php';

$userId = $_SESSION['user_id'] ?? null;
if (!$userId) { header('Location: /login.php'); exit; }
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=0.85, viewport-fit=cover">
<title>AI KG Manager</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Space+Mono:ital,wght@0,400;0,700;1,400&family=Syne:wght@400;600;700;800&display=swap" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">

<script>
(function() {
  try {
    var t = localStorage.getItem('spw_theme');
    if (t) document.documentElement.setAttribute('data-theme', t);
    else document.documentElement.setAttribute('data-theme', 'dark');
  } catch(e) {}
})();
</script>

<style>
:root {
  --bg:           #080b10;
  --surface:      #0e1319;
  --card:         #111820;
  --card-hover:   #151f2b;
  --border:       #1c2535;
  --border-glow:  #2a3a52;
  --text:         #c8d4e8;
  --text-dim:     #5a6a80;
  --text-bright:  #e8f0ff;
  --teal:         #2dd4bf;
  --teal-dim:     rgba(45, 212, 191, 0.1);
  --amber:        #f5a623;
  --amber-dim:    rgba(245, 166, 35, 0.12);
  --green:        #22d3a0;
  --green-dim:    rgba(34, 211, 160, 0.1);
  --blue:         #4da6ff;
  --blue-dim:     rgba(77, 166, 255, 0.1);
  --red:          #f87171;
  --red-dim:      rgba(248, 113, 113, 0.1);
  --purple:       #a78bfa;
  --purple-dim:   rgba(167, 139, 250, 0.1);
  --purple-glow:  rgba(167, 139, 250, 0.45);
  --mono:         'Space Mono', monospace;
  --sans:         'Syne', system-ui, sans-serif;
  --radius:       6px;
  --radius-lg:    10px;
}
:root[data-theme="light"] {
  --bg:           #f4f6fa;
  --surface:      #ffffff;
  --card:         #ffffff;
  --card-hover:   #f8fafc;
  --border:       #d0d8e8;
  --border-glow:  #9ca3af;
  --text:         #1a2233;
  --text-dim:     #64748b;
  --text-bright:  #000000;
  --amber:        #d97706;
  --amber-dim:    rgba(217, 119, 6, 0.1);
  --green:        #059669;
  --green-dim:    rgba(5, 150, 105, 0.1);
  --blue:         #2563eb;
  --blue-dim:     rgba(37, 99, 235, 0.1);
  --red:          #dc2626;
  --red-dim:      rgba(220, 38, 38, 0.1);
  --purple:       #7c3aed;
  --purple-dim:   rgba(124, 58, 237, 0.1);
  --purple-glow:  rgba(124, 58, 237, 0.4);
}

* { box-sizing: border-box; margin: 0; padding: 0; }
html, body { height: 100%; background: var(--bg); color: var(--text); font-family: var(--sans); font-size: 14px; line-height: 1.5; overflow: hidden; }
::-webkit-scrollbar { width: 4px; height: 4px; }
::-webkit-scrollbar-track { background: transparent; }
::-webkit-scrollbar-thumb { background: var(--border-glow); border-radius: 4px; }
::-webkit-scrollbar-thumb:hover { background: var(--text-dim); }

.layout { display: flex; flex-direction: column; height: 100vh; height: 100dvh; overflow: hidden; }
.header { height: 52px; flex-shrink: 0; display: flex; align-items: center; justify-content: space-between; padding: 0 16px; background: var(--surface); border-bottom: 1px solid var(--border); z-index: 100; }
.logo { display: flex; align-items: center; gap: 10px; font-family: var(--mono); font-size: 0.85rem; font-weight: 700; color: var(--purple); text-transform: uppercase; letter-spacing: 2px; }
.logo-icon { width: 28px; height: 28px; background: var(--purple-dim); border: 1px solid var(--purple); border-radius: var(--radius); display: flex; align-items: center; justify-content: center; }
.btn-icon { width: 36px; height: 36px; border-radius: var(--radius); border: 1px solid var(--border); background: var(--card); color: var(--text-dim); cursor: pointer; transition: all 0.15s; display: flex; align-items: center; justify-content: center; font-size: 16px; flex-shrink: 0; position: relative; }
.btn-icon:hover { border-color: var(--purple); color: var(--purple); background: var(--purple-dim); }
.btn-icon-sm { width: 30px; height: 30px; border-radius: var(--radius); border: 1px solid var(--border); background: var(--card); color: var(--text-dim); cursor: pointer; transition: all 0.15s; display: inline-flex; align-items: center; justify-content: center; font-size: 13px; flex-shrink: 0; }
.btn-icon-sm:hover { border-color: var(--purple); color: var(--purple); background: var(--purple-dim); }
.hamburger-dot { position: absolute; top: 5px; right: 5px; width: 7px; height: 7px; border-radius: 50%; background: var(--green); display: none; }
.hamburger-dot.active { display: block; }

/* Flyouts */
.flyout { position: fixed; top: 52px; bottom: 0; width: min(330px, 88vw); background: var(--surface); border-color: var(--border); z-index: 500; display: flex; flex-direction: column; overflow: hidden; transition: transform 0.28s cubic-bezier(0.25, 1, 0.5, 1); box-shadow: 0 0 40px rgba(0,0,0,0.6); }
.flyout-left { left: 0; border-right: 1px solid var(--border); transform: translateX(-100%); }
.flyout-right { right: 0; border-left: 1px solid var(--border); transform: translateX(100%); width: min(520px, 94vw); }
.flyout.open { transform: translateX(0); }
.flyout-backdrop { position: fixed; inset: 52px 0 0 0; background: rgba(0,0,0,0.5); z-index: 499; display: none; backdrop-filter: blur(2px); }
.flyout-backdrop.visible { display: block; }
.flyout-head { padding: 12px 14px; border-bottom: 1px solid var(--border); display: flex; justify-content: space-between; align-items: center; flex-shrink: 0; gap: 6px; }
.flyout-title { font-family: var(--mono); font-size: 0.72rem; color: var(--purple); text-transform: uppercase; letter-spacing: 2px; }
.flyout-body { flex: 1; overflow-y: auto; padding: 14px; display: flex; flex-direction: column; min-height: 0; }
.flyout-tool-btn { padding: 3px 8px; border-radius: 4px; border: 1px solid var(--purple); background: var(--purple-dim); color: var(--purple); cursor: pointer; font-family: var(--mono); font-size: 0.65rem; font-weight: 700; display: inline-flex; align-items: center; gap: 4px; transition: all 0.15s; }
.flyout-tool-btn:hover { background: var(--purple); color: #000; }

/* Left Flyout Tabs */
.left-tabs { display: flex; border-bottom: 1px solid var(--border); flex-shrink: 0; }
.left-tab { flex: 1; padding: 8px 4px; font-family: var(--mono); font-size: 0.65rem; color: var(--text-dim); text-align: center; cursor: pointer; text-transform: uppercase; letter-spacing: 1px; border-bottom: 2px solid transparent; transition: all 0.15s; background: none; border-top: none; border-left: none; border-right: none; }
.left-tab.active { color: var(--purple); border-bottom-color: var(--purple); }
.left-tab-body { flex: 1; overflow: hidden; position: relative; }
.left-tab-content { position: absolute; inset: 0; overflow-y: auto; display: none; padding: 12px; }
.left-tab-content.active { display: block; }

/* 3-Split Independent Scroll Panes + Optional Plan Panel for Right Flyout */
#flyoutRight .flyout-body { overflow: hidden; padding: 8px; gap: 8px; }
.agent-plan-panel { border: 1px solid var(--border); border-radius: var(--radius); background: var(--bg); max-height: 26%; display: flex; flex-direction: column; flex-shrink: 0; overflow: hidden; }
.agent-plan-head { padding: 6px 10px; font-family: var(--mono); font-size: 0.64rem; color: var(--green); text-transform: uppercase; letter-spacing: 1px; display: flex; align-items: center; justify-content: space-between; border-bottom: 1px solid var(--border); }
.agent-plan-steps { overflow-y: auto; padding: 6px 8px; display: flex; flex-direction: column; gap: 4px; }
.agent-plan-step { padding: 5px 7px; background: var(--card); border: 1px solid var(--border); border-radius: var(--radius); font-family: var(--mono); font-size: 0.68rem; display: flex; align-items: flex-start; gap: 6px; }
.agent-plan-step.st-active { border-color: var(--purple); background: var(--purple-dim); }
.agent-plan-step.st-done { border-left: 3px solid var(--green); opacity: 0.85; }
.agent-plan-step.st-failed { border-left: 3px solid var(--red); }
.agent-plan-step.st-skipped { opacity: 0.45; text-decoration: line-through; }
.agent-plan-step-notes { font-size: 0.6rem; color: var(--text-dim); margin-top: 2px; }

.sidebar-pane { flex: 1 1 0; min-height: 0; display: flex; flex-direction: column; background: var(--card); border: 1px solid var(--border); border-radius: var(--radius); padding: 8px 10px; overflow: hidden; }
.sidebar-pane-title { font-family: var(--mono); font-size: 0.65rem; color: var(--text-dim); text-transform: uppercase; letter-spacing: 1px; margin-bottom: 6px; flex-shrink: 0; }
.sidebar-pane-scroll { flex: 1; overflow-y: auto; min-height: 0; -webkit-overflow-scrolling: touch; }

/* Main Chat Structure */
.main { flex: 1; display: flex; flex-direction: column; overflow: hidden; min-height: 0; }
.chat-window { flex: 1; overflow-y: auto; padding: 20px; display: flex; flex-direction: column; gap: 14px; }
.chat-empty-state { display: flex; flex-direction: column; align-items: center; justify-content: center; height: 100%; color: var(--text-dim); text-align: center; gap: 8px; padding: 30px; }
.chat-empty-state .empty-icon { font-size: 42px; color: var(--purple); opacity: 0.35; margin-bottom: 6px; }

.load-earlier-wrap { display: flex; align-items: center; justify-content: center; gap: 8px; padding: 8px 10px; border-radius: var(--radius); background: var(--surface); border: 1px dashed var(--border-glow); flex-shrink: 0; flex-wrap: wrap; }
.load-earlier-btn { padding: 5px 12px; border-radius: 16px; border: 1px solid var(--purple); background: var(--purple-dim); color: var(--purple); font-family: var(--mono); font-size: 0.68rem; font-weight: 700; cursor: pointer; display: inline-flex; align-items: center; gap: 5px; min-height: 30px; }
.load-earlier-btn:hover { background: var(--purple); color: #000; }
.load-earlier-all-btn { padding: 5px 10px; border-radius: 16px; border: 1px solid var(--border); background: transparent; color: var(--text-dim); font-family: var(--mono); font-size: 0.66rem; cursor: pointer; min-height: 30px; }

.msg { display: flex; gap: 12px; animation: msgIn 0.2s ease; }
@keyframes msgIn { from { opacity: 0; transform: translateY(5px); } to { opacity: 1; transform: translateY(0); } }
.msg-user { flex-direction: row-reverse; }
.msg-avatar { width: 32px; height: 32px; border-radius: var(--radius); display: flex; align-items: center; justify-content: center; font-size: 13px; flex-shrink: 0; font-family: var(--mono); font-weight: bold; }
.msg-user .msg-avatar { background: var(--purple-dim); border: 1px solid var(--purple); color: var(--purple); }
.msg-ai .msg-avatar { background: var(--blue-dim); border: 1px solid var(--blue); color: var(--blue); }
.msg-tool .msg-avatar { background: var(--amber-dim); border: 1px solid var(--amber); color: var(--amber); font-size: 12px; }
.msg-bubble { max-width: calc(100% - 56px); padding: 12px 16px; border-radius: var(--radius-lg); font-size: 0.85rem; line-height: 1.65; }
.msg-user .msg-bubble { background: var(--purple-dim); border: 1px solid var(--purple); color: var(--text-bright); border-top-right-radius: 3px; }
.msg-ai .msg-bubble { background: var(--card); border: 1px solid var(--border); color: var(--text); border-top-left-radius: 3px; }

.msg-bubble-meta { display: flex; gap: 8px; align-items: center; margin-bottom: 6px; flex-wrap: wrap; border-bottom: 1px solid rgba(255,255,255,0.05); padding-bottom: 4px; }
.msg-protocol-badge { font-family: var(--mono); font-size: 0.6rem; padding: 1px 6px; border-radius: 3px; background: var(--purple-dim); border: 1px solid var(--purple); color: var(--purple); text-transform: uppercase; letter-spacing: 1px; }
.msg-timestamp { font-family: var(--mono); font-size: 0.62rem; color: var(--text-dim); }
.msg-actions { margin-left: auto; display: flex; align-items: center; gap: 4px; }
.msg-action-btn { background: none; border: none; color: var(--text-dim); cursor: pointer; font-size: 13px; padding: 2px 4px; transition: color 0.15s; }
.msg-action-btn:hover { color: var(--purple); }
.msg-action-btn.delete-btn:hover { color: var(--red); }

/* Tool Call & Result Cards */
.tool-calls-list { display: flex; flex-direction: column; gap: 6px; margin-top: 6px; }
.tool-card { background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius); font-family: var(--mono); font-size: 0.72rem; overflow: hidden; }
.tool-card summary { padding: 7px 10px; cursor: pointer; display: flex; align-items: center; gap: 8px; list-style: none; user-select: none; color: var(--text); }
.tool-card summary::-webkit-details-marker { display: none; }
.tool-card summary:hover { background: var(--card-hover); }
.tool-card-name { color: var(--amber); font-weight: 700; }
.tool-card-status { margin-left: auto; font-size: 0.65rem; padding: 1px 6px; border-radius: 10px; }
.tool-card-status.ok { color: var(--green); border: 1px solid var(--green); background: var(--green-dim); }
.tool-card-status.err { color: var(--red); border: 1px solid var(--red); background: var(--red-dim); }
.tool-card-body { padding: 8px 10px; border-top: 1px solid var(--border); background: var(--bg); max-height: 260px; overflow-y: auto; white-space: pre-wrap; word-break: break-word; font-size: 0.7rem; color: var(--text-dim); }

/* Delivery Cards (Download + Mini-Graph) */
.dl-card { margin-top: 8px; background: var(--card); border: 1px solid var(--green); border-radius: var(--radius); padding: 10px 12px; display: flex; align-items: center; gap: 10px; flex-wrap: wrap; }
.dl-card-icon { width: 34px; height: 34px; border-radius: var(--radius); background: var(--green-dim); color: var(--green); display: flex; align-items: center; justify-content: center; font-size: 16px; flex-shrink: 0; }
.dl-card-info { flex: 1; min-width: 140px; }
.dl-card-title { font-family: var(--mono); font-size: 0.78rem; font-weight: 700; color: var(--text-bright); word-break: break-word; }
.dl-card-meta { font-family: var(--mono); font-size: 0.65rem; color: var(--text-dim); margin-top: 2px; }
.dl-card-btn { padding: 7px 14px; border-radius: var(--radius); background: var(--green); color: #000; border: none; font-family: var(--mono); font-size: 0.72rem; font-weight: 700; cursor: pointer; display: inline-flex; align-items: center; gap: 6px; min-height: 34px; transition: filter 0.15s; flex-shrink: 0; }
.dl-card-btn:hover { filter: brightness(1.1); }
.dl-card.graph-card { border-color: var(--purple); }
.dl-card.graph-card .dl-card-icon { background: var(--purple-dim); color: var(--purple); }
.dl-card.graph-card .dl-card-btn { background: var(--purple); color: #000; }

/* Legacy operations_log pill */
.ops-pill { display: inline-block; margin-top: 10px; padding: 6px 12px; background: rgba(167, 139, 250, 0.08); border: 1px solid rgba(167, 139, 250, 0.4); border-radius: 6px; font-family: var(--mono); font-size: 0.7rem; color: var(--purple); cursor: pointer; }
.ops-details { display: none; margin-top: 6px; padding-top: 6px; border-top: 1px dashed rgba(167, 139, 250, 0.4); font-size: 0.65rem; color: var(--text-bright); white-space: pre-wrap; }
.ops-pill.open .ops-details { display: block; }

/* Code Blocks */
.code-block-wrapper { position: relative; margin: 10px 0; }
.code-copy-btn { position: absolute; top: 6px; right: 6px; background: var(--surface); border: 1px solid var(--border); color: var(--text-dim); border-radius: 4px; padding: 4px 8px; font-family: var(--mono); font-size: 0.65rem; cursor: pointer; display: flex; align-items: center; gap: 6px; }
.code-copy-btn:hover { color: var(--purple); border-color: var(--purple); }
.code-block-wrapper pre { background: var(--bg); padding: 12px; padding-top: 38px; border-radius: var(--radius); overflow-x: auto; margin: 0; border: 1px solid var(--border); }
.code-block-wrapper code { font-family: var(--mono); font-size: 0.8rem; }

/* Typing / Loading Bubble */
.msg-loading .msg-bubble { display: flex; align-items: center; justify-content: space-between; gap: 14px; padding: 12px 16px; }
.typing { display: flex; gap: 4px; align-items: center; height: 16px; }
.typing span { width: 6px; height: 6px; background: var(--purple); border-radius: 50%; animation: bounce 1.4s infinite ease-in-out both; }
.typing span:nth-child(1) { animation-delay: -0.32s; }
.typing span:nth-child(2) { animation-delay: -0.16s; }
@keyframes bounce { 0%, 80%, 100% { transform: scale(0); } 40% { transform: scale(1); } }
.bubble-stop-btn { background: transparent; border: 1px solid var(--border); color: var(--text-dim); border-radius: var(--radius); font-family: var(--mono); font-size: 0.68rem; padding: 3px 8px; cursor: pointer; display: flex; align-items: center; gap: 4px; }
.bubble-stop-btn:hover { border-color: var(--red); color: var(--red); background: var(--red-dim); }

/* Input Bar */
.input-bar { padding: 10px 16px 12px; border-top: 1px solid var(--border); background: var(--surface); flex-shrink: 0; display: flex; flex-direction: column; gap: 8px; }
.input-bar-top { display: flex; gap: 6px; align-items: center; flex-wrap: wrap; }
.mode-pill { padding: 4px 10px; border-radius: 20px; border: 1px solid var(--border); font-family: var(--mono); font-size: 0.66rem; color: var(--text-dim); cursor: pointer; background: var(--card); transition: all 0.15s; display: inline-flex; align-items: center; gap: 5px; min-height: 28px; }
.mode-pill:hover { border-color: var(--purple); color: var(--purple); }
.mode-pill.on { border-color: var(--green); color: var(--green); background: var(--green-dim); }
.mode-pill.plan-pill { border-color: var(--amber); color: var(--amber); background: var(--amber-dim); }
.mode-pill.model-pill { border-color: var(--border-glow); color: var(--text); max-width: 180px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }

.attached-files-container { display: flex; gap: 6px; flex-wrap: wrap; }
.file-chip { display: inline-flex; align-items: center; gap: 6px; padding: 4px 8px; border-radius: var(--radius); background: var(--card); border: 1px solid var(--border); font-family: var(--mono); font-size: 0.72rem; color: var(--text); }
.file-chip button { background: none; border: none; color: var(--text-dim); cursor: pointer; padding: 0; }
.file-chip button:hover { color: var(--red); }
.input-row { display: flex; gap: 8px; align-items: flex-end; }
.chat-textarea { flex: 1; background: var(--card); border: 1px solid var(--border); border-radius: var(--radius); color: var(--text-bright); font-family: var(--sans); font-size: 0.9rem; padding: 10px 14px; resize: none; min-height: 44px; max-height: 180px; overflow-y: auto; line-height: 1.5; }
.chat-textarea:focus { outline: none; border-color: var(--purple); }
.btn-send { width: 44px; height: 44px; border-radius: var(--radius); background: var(--purple); color: #000; border: none; cursor: pointer; flex-shrink: 0; display: flex; align-items: center; justify-content: center; font-size: 18px; transition: all 0.15s; }
.btn-send:hover { filter: brightness(1.15); }
.btn-send.loading { background: var(--red); color: #fff; }

/* Settings & List Items */
.ctx-group { margin-bottom: 12px; }
.ctx-label { font-family: var(--mono); font-size: 0.62rem; color: var(--text-dim); text-transform: uppercase; letter-spacing: 1px; margin-bottom: 5px; display: block; }
.ctx-input, .ctx-textarea, .ctx-select { width: 100%; background: var(--card); border: 1px solid var(--border); border-radius: var(--radius); color: var(--text); font-family: var(--mono); font-size: 0.73rem; padding: 8px 10px; }
.ctx-textarea { resize: vertical; min-height: 85px; }
.ctx-textarea.tall { min-height: 110px; }
.ctx-input:focus, .ctx-textarea:focus, .ctx-select:focus { outline: none; border-color: var(--purple); }
.btn-primary { padding: 8px 16px; background: var(--purple); color: #000; border: none; border-radius: var(--radius); cursor: pointer; font-family: var(--mono); font-size: 0.75rem; font-weight: bold; text-transform: uppercase; min-height: 36px; display: inline-flex; align-items: center; justify-content: center; gap: 6px; }
.btn-primary:hover { filter: brightness(1.15); }
.btn-secondary { padding: 8px 14px; background: transparent; color: var(--text-dim); border: 1px solid var(--border); border-radius: var(--radius); cursor: pointer; font-family: var(--mono); font-size: 0.75rem; min-height: 36px; display: inline-flex; align-items: center; justify-content: center; gap: 6px; }
.btn-secondary:hover { border-color: var(--border-glow); color: var(--text); }
.btn-danger { padding: 8px 14px; background: var(--red-dim); color: var(--red); border: 1px solid var(--red); border-radius: var(--radius); cursor: pointer; font-family: var(--mono); font-size: 0.75rem; min-height: 36px; display: inline-flex; align-items: center; justify-content: center; gap: 6px; }
.btn-danger:hover { background: var(--red); color: #fff; }
.sep { height: 1px; background: var(--border); margin: 10px 0; }

.list-item { padding: 8px 10px; background: var(--card); border: 1px solid var(--border); border-radius: var(--radius); margin-bottom: 6px; cursor: pointer; position: relative; transition: all 0.15s; }
.list-item:hover { border-color: var(--purple); }
.list-item.active { border-color: var(--purple); background: var(--purple-dim); }
.item-meta { font-family: var(--mono); font-size: 0.6rem; color: var(--purple); margin-bottom: 2px; }
.item-title { font-family: var(--mono); font-size: 0.75rem; font-weight: bold; color: var(--text); padding-right: 76px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.item-btn { position: absolute; top: 8px; width: 20px; height: 20px; background: transparent; border: none; color: var(--text-dim); cursor: pointer; display: flex; align-items: center; justify-content: center; font-size: 11px; border-radius: 4px; }
.item-btn:hover { color: var(--purple); background: var(--purple-dim); }
.item-btn.del:hover { color: var(--red); background: var(--red-dim); }

/* Pagination Bar */
.pg-bar { display: flex; align-items: center; justify-content: center; gap: 6px; padding: 8px 4px 2px; font-family: var(--mono); }
.pg-btn { width: 26px; height: 26px; border-radius: var(--radius); border: 1px solid var(--border); background: var(--card); color: var(--text-dim); cursor: pointer; font-size: 12px; display: flex; align-items: center; justify-content: center; }
.pg-btn:disabled { opacity: 0.35; cursor: not-allowed; }
.pg-input { width: 40px; height: 26px; text-align: center; background: var(--card); border: 1px solid var(--border); border-radius: var(--radius); color: var(--text); font-family: var(--mono); font-size: 0.72rem; }
.pg-of { font-size: 0.68rem; color: var(--text-dim); }

/* Tree & Working Set */
.kg-tree-container { padding: 2px 0; }
.kg-tree-node { display: flex; align-items: center; gap: 6px; padding: 5px 6px; cursor: pointer; user-select: none; font-size: 0.8rem; border-radius: 4px; margin: 1px 0; transition: background 0.1s; }
.kg-tree-node:hover { background: rgba(167,139,250,0.08); }
.kg-node-toggle { width: 18px; height: 18px; display: flex; align-items: center; justify-content: center; flex-shrink: 0; font-size: 0.65rem; color: var(--text-dim); cursor: pointer; border-radius: 3px; transition: transform 0.15s; }
.kg-node-toggle.open { transform: rotate(90deg); }
.kg-node-icon { font-size: 0.85rem; flex-shrink: 0; opacity: 0.85; }
.kg-node-label { flex: 1; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; min-width: 0; }
.kg-tree-children { display: none; }
.kg-tree-children.open { display: block; }
.is-folder > .kg-node-label { font-weight: 600; color: var(--text); }
.is-node > .kg-node-label { color: var(--text-dim); }
.node-actions { display: flex; gap: 4px; flex-shrink: 0; margin-left: auto; }
.tree-btn { background: var(--surface); border: 1px solid var(--border); border-radius: 4px; color: var(--text-dim); cursor: pointer; font-size: 11px; padding: 2px 6px; font-family: var(--mono); min-height: 24px; }
.tree-btn:hover { border-color: var(--purple); color: var(--purple); }
.mg-type-pill { font-size: 0.6rem; padding: 2px 6px; border-radius: 6px; text-transform: uppercase; font-family: var(--mono); font-weight: 700; border: 1px solid var(--border); background: var(--surface); }

.res-card { background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius); padding: 8px 10px; margin-bottom: 6px; font-family: var(--mono); font-size: 0.74rem; }
.res-title { font-weight: 700; color: var(--amber); margin-bottom: 2px; text-transform: uppercase; font-size: 0.7rem; }

/* Modals & Tool CRUD */
.modal-overlay { position: fixed; inset: 0; background: rgba(0,0,0,0.78); display: none; align-items: center; justify-content: center; z-index: 9999; padding: 12px; backdrop-filter: blur(2px); }
.modal-overlay.open { display: flex; }
.modal { background: var(--surface); border: 1px solid var(--border-glow); border-radius: var(--radius-lg); width: 100%; max-width: 680px; max-height: 92vh; display: flex; flex-direction: column; overflow: hidden; box-shadow: 0 20px 60px rgba(0,0,0,0.7); }
.modal-header { padding: 12px 16px; border-bottom: 1px solid var(--border); display: flex; justify-content: space-between; align-items: center; flex-shrink: 0; gap: 8px; }
.modal-title { font-family: var(--mono); font-size: 0.78rem; color: var(--purple); text-transform: uppercase; letter-spacing: 1.5px; font-weight: 700; }
.modal-body { padding: 16px; overflow-y: auto; flex: 1; }
.modal-footer { padding: 12px 16px; border-top: 1px solid var(--border); display: flex; justify-content: flex-end; gap: 8px; flex-shrink: 0; background: var(--bg); }

.tools-toolbar { display: flex; gap: 8px; flex-wrap: wrap; margin-bottom: 12px; }
.tools-list { display: flex; flex-direction: column; gap: 8px; }
.tool-item-card { background: var(--card); border: 1px solid var(--border); border-radius: var(--radius); padding: 10px 12px; display: flex; flex-direction: column; gap: 6px; }
.tool-item-card.disabled { opacity: 0.55; }
.tool-item-top { display: flex; align-items: center; gap: 6px; flex-wrap: wrap; }
.tool-item-name { font-family: var(--mono); font-size: 0.82rem; font-weight: 700; color: var(--text-bright); }
.tool-type-badge { font-family: var(--mono); font-size: 0.62rem; padding: 2px 7px; border-radius: 10px; border: 1px solid var(--border-glow); color: var(--amber); background: var(--amber-dim); text-transform: uppercase; }
.tool-cat-badge { font-family: var(--mono); font-size: 0.6rem; padding: 2px 6px; border-radius: 10px; border: 1px solid var(--purple); color: var(--purple); background: var(--purple-dim); }
.tool-ondemand-badge { font-family: var(--mono); font-size: 0.6rem; padding: 2px 6px; border-radius: 10px; border: 1px solid var(--green); color: var(--green); background: var(--green-dim); }
.tool-builtin-badge { font-family: var(--mono); font-size: 0.6rem; padding: 2px 6px; border-radius: 10px; border: 1px solid var(--blue); color: var(--blue); background: var(--blue-dim); }
.tool-item-desc { font-size: 0.76rem; color: var(--text-dim); line-height: 1.45; }
.tool-item-actions { display: flex; gap: 6px; align-items: center; margin-left: auto; }
.tool-toggle-btn { padding: 4px 10px; border-radius: 14px; font-family: var(--mono); font-size: 0.65rem; font-weight: 700; cursor: pointer; border: 1px solid var(--border); background: var(--bg); color: var(--text-dim); min-height: 30px; }
.tool-toggle-btn.on { border-color: var(--green); color: var(--green); background: var(--green-dim); }
.json-valid-pill { font-family: var(--mono); font-size: 0.68rem; padding: 4px 8px; border-radius: 4px; margin-top: 4px; }
.json-valid-pill.ok { color: var(--green); background: var(--green-dim); border: 1px solid var(--green); }
.json-valid-pill.err { color: var(--red); background: var(--red-dim); border: 1px solid var(--red); }

.toast-container { position: fixed; bottom: 80px; right: 20px; z-index: 99999; display: flex; flex-direction: column; gap: 8px; pointer-events: none; }
.toast { padding: 9px 15px; border-radius: var(--radius); background: var(--card); border: 1px solid var(--purple); font-family: var(--mono); font-size: 0.75rem; color: var(--text); box-shadow: 0 4px 20px rgba(0,0,0,0.5); pointer-events: all; cursor: pointer; }
.toast.error { border-color: var(--red); color: var(--red); }
.toast.success { border-color: var(--green); }
</style>
</head>
<body>

<div class="layout">
  <div class="flyout-backdrop" id="flyoutBackdrop" onclick="KgAgent.closeFlyouts()"></div>

  <!-- Header -->
  <header class="header">
    <button class="btn-icon" id="btnFlyLeft" onclick="KgAgent.toggleFlyout('left')" title="Sessions &amp; Settings">
      <i class="bi bi-layout-sidebar"></i>
    </button>
    <div class="logo">
      <div class="logo-icon"><i class="bi bi-diagram-3-fill"></i></div>
      <span>KG Agent</span>
    </div>
    <div style="display:flex; gap:6px;">
      <button class="btn-icon" onclick="KgAgent.downloadChat()" title="Download Chat Logs"><i class="bi bi-download"></i></button>
      <button class="btn-icon" onclick="KgAgent.newSession()" title="New Session"><i class="bi bi-plus-lg"></i></button>
      <button class="btn-icon" id="btnFlyRight" onclick="KgAgent.toggleFlyout('right')" title="Graph Explorer &amp; Plan">
        <i class="bi bi-diagram-2"></i>
        <span class="hamburger-dot" id="rightNavDot"></span>
      </button>
    </div>
  </header>

  <!-- Left Flyout: Sessions & Agent Settings -->
  <div class="flyout flyout-left" id="flyoutLeft">
    <div class="flyout-head">
      <span class="flyout-title">KG Project</span>
      <div style="display:flex; align-items:center; gap:6px;">
        <button class="flyout-tool-btn" onclick="KgAgent.cloneSession(event, null)" title="Clone Active Session">
          <i class="bi bi-copy"></i> Clone
        </button>
        <button class="flyout-tool-btn" onclick="KgAgent.openToolsModal()" title="Manage Agent Tools">
          <i class="bi bi-wrench-adjustable"></i> Tools
        </button>
        <button class="btn-icon-sm" onclick="KgAgent.closeFlyouts()"><i class="bi bi-x-lg"></i></button>
      </div>
    </div>

    <div class="left-tabs">
      <button class="left-tab active" data-ltab="sessions">Sessions</button>
      <button class="left-tab" data-ltab="settings">Settings</button>
    </div>

    <div class="left-tab-body">
      <!-- SESSIONS TAB -->
      <div class="left-tab-content active" id="ltab-sessions">
        <div id="sessionNameBanner" style="margin-bottom:10px; padding:7px 10px; background:var(--card); border:1px solid var(--border); border-radius:var(--radius); font-family:var(--mono); font-size:0.7rem; color:var(--purple);">New KG Session</div>
        <div id="sessionsList"></div>
        <div class="pg-bar" id="sessionsListPager" style="display:none;">
          <button class="pg-btn" id="sessionsListPagerPrev"><i class="bi bi-chevron-left"></i></button>
          <input type="text" class="pg-input" id="sessionsListPagerInput" inputmode="numeric">
          <span class="pg-of">/ <span id="sessionsListPagerTotal">1</span></span>
          <button class="pg-btn" id="sessionsListPagerNext"><i class="bi bi-chevron-right"></i></button>
        </div>
      </div>

      <!-- SETTINGS TAB -->
      <div class="left-tab-content" id="ltab-settings">
        <div class="ctx-group">
          <label class="ctx-label">AI Model ([🔧] = native tools)</label>
          <select id="setModel" class="ctx-select" onchange="KgAgent.onSettingLiveChange()"></select>
        </div>

        <div class="ctx-group">
          <label class="ctx-label">Directives &amp; Global Lore</label>
          <textarea id="setLore" class="ctx-textarea tall" placeholder="Overall world rules, structural graph constraints..." onchange="KgAgent.onSettingLiveChange()"></textarea>
        </div>

        <div class="sep"></div>
        <div class="ctx-group" style="display:flex; align-items:center; gap:8px;">
          <input type="checkbox" id="setAgentMode" checked style="accent-color:var(--green); width:16px; height:16px;" onchange="KgAgent.onSettingLiveChange(true)">
          <label class="ctx-label" style="margin:0; cursor:pointer; color:var(--green);" for="setAgentMode">
            Agent Mode (Multi-Step + Tools)
          </label>
        </div>
        <div class="ctx-group">
          <label class="ctx-label">Tool Protocol</label>
          <select id="setToolProtocol" class="ctx-select" onchange="KgAgent.onSettingLiveChange(true)">
            <option value="auto">Auto (Native if supported, else Prompt)</option>
            <option value="native">Native OpenAI Tools</option>
            <option value="prompt">Prompt Tools (Universal Fallback)</option>
          </select>
        </div>
        <div style="display:grid; grid-template-columns:1fr 1fr; gap:8px; margin-bottom:12px;">
          <div>
            <label class="ctx-label">Max Steps</label>
            <input type="number" class="ctx-input" id="setMaxSteps" min="1" max="100" value="15" onchange="KgAgent.onSettingLiveChange()">
          </div>
          <div>
            <label class="ctx-label">Time Limit (s)</label>
            <input type="number" class="ctx-input" id="setMaxSeconds" min="10" max="1800" value="300" onchange="KgAgent.onSettingLiveChange()">
          </div>
        </div>
        <div class="ctx-group">
          <button class="btn-secondary" id="btnManageToolsSidebar" style="width:100%;font-size:0.72rem;border-color:var(--purple);color:var(--purple);" onclick="KgAgent.openToolsModal()">
            <i class="bi bi-wrench-adjustable"></i> Manage Tools (CRUD)
          </button>
        </div>
        <div class="sep"></div>
        <button class="btn-primary" style="width:100%;" onclick="KgAgent.saveSettings()">
          <i class="bi bi-floppy"></i> Save Configuration
        </button>
      </div>
    </div>
  </div>

  <!-- Right Flyout: Optional Agent Plan + Dedicated 3-Split KG Explorer -->
  <div class="flyout flyout-right" id="flyoutRight">
    <div class="flyout-head">
      <span class="flyout-title">Graph Explorer</span>
      <div style="display:flex; align-items:center; gap:6px;">
        <button class="btn-icon-sm" onclick="KgAgent.loadKgTree()" title="Refresh Graph Tree"><i class="bi bi-arrow-clockwise"></i></button>
        <button class="btn-icon-sm" onclick="KgAgent.closeFlyouts()"><i class="bi bi-x-lg"></i></button>
      </div>
    </div>
    <div class="flyout-body">
      <!-- Live Agent Plan (shown only when a plan is active) -->
      <div class="agent-plan-panel" id="agentPlanPanel" style="display:none;">
        <div class="agent-plan-head">
          <span id="agentPlanTitle">Agent Plan</span>
          <span id="agentPlanProgress">0/0</span>
        </div>
        <div class="agent-plan-steps" id="agentPlanSteps"></div>
      </div>

      <!-- Pane 1: Session Working Set -->
      <div class="sidebar-pane">
        <div class="sidebar-pane-title">Session Working Set</div>
        <div class="sidebar-pane-scroll" id="workingSetList"></div>
      </div>

      <!-- Pane 2: ID Reservations -->
      <div class="sidebar-pane">
        <div class="sidebar-pane-title">ID Reservations</div>
        <div class="sidebar-pane-scroll" id="reservationsList"></div>
      </div>

      <!-- Pane 3: Graph Nodes Category Tree -->
      <div class="sidebar-pane">
        <div class="sidebar-pane-title" style="display:flex; justify-content:space-between; align-items:center; gap:6px;">
          <span>Graph Nodes</span>
          <input type="text" class="ctx-input" style="padding:2px 6px; font-size:0.7rem; width:140px; height:22px;" placeholder="Search tree..." oninput="KgAgent.filterKgTree(this.value)">
        </div>
        <div class="sidebar-pane-scroll kg-tree-container" id="kgTreeWrap"></div>
      </div>
    </div>
  </div>

  <!-- Main Chat Window -->
  <main class="main">
    <div class="chat-window" id="chatWindow">
      <div class="chat-empty-state" id="welcomeState">
        <div class="empty-icon"><i class="bi bi-diagram-3-fill"></i></div>
        <div style="font-family:var(--mono); color:var(--purple); letter-spacing:2px; text-transform:uppercase;">KG Agent</div>
        <div style="max-width:440px; font-size:0.84rem; color:var(--text-dim);">
          Autonomous Knowledge Graph curator &amp; storyteller. Ask to search lore, traverse relationships, check continuity milestones, create/link nodes, or visualize a node's mini graph.
        </div>
      </div>
    </div>

    <div class="input-bar">
      <div class="input-bar-top">
        <button class="mode-pill on" id="btnAgentToggle" onclick="KgAgent.quickToggleAgentMode()" title="Toggle Multi-Step Agent &amp; Tool Calling">
          <i class="bi bi-lightning-charge"></i> <span id="agentToggleLabel">Agent: ON</span>
        </button>
        <button class="mode-pill" onclick="KgAgent.openToolsModal()" title="Manage Tool Calling">
          <i class="bi bi-wrench-adjustable"></i> <span id="toolsCountLabel">Tools</span>
        </button>
        <button class="mode-pill model-pill" onclick="KgAgent.openSettingsFlyout()" title="Change Model">
          <i class="bi bi-cpu"></i> <span id="activeModelPill">openai</span>
        </button>
        <button class="mode-pill plan-pill" id="btnPlanBadge" onclick="KgAgent.toggleFlyout('right')" style="display:none;" title="View Agent Plan">
          <i class="bi bi-list-check"></i> <span id="planBadgeLabel">Plan</span>
        </button>
      </div>

      <div class="attached-files-container" id="attachedFilesContainer" style="display:none;"></div>
      <div class="input-row">
        <button class="btn-icon" style="width:44px;height:44px;" onclick="document.getElementById('fileInput').click()" title="Attach Reference Context">
          <i class="bi bi-paperclip"></i>
        </button>
        <input type="file" id="fileInput" multiple accept=".txt,.json,.md,.sql,.csv,.xml,text/*" style="display:none;">

        <textarea id="chatInput" class="chat-textarea" placeholder="e.g. Find connections between Kaelen and Crater City, or show the mini graph for #805..." rows="1"></textarea>

        <button id="btnSend" class="btn-send" onclick="KgAgent.handleSendOrStop()" title="Send"><i class="bi bi-arrow-up" id="sendIcon"></i></button>
      </div>
    </div>
  </main>
</div>

<!-- Rename Session Modal -->
<div class="modal-overlay" id="renameSessionModal">
  <div class="modal" style="max-width:400px;">
    <div class="modal-header">
      <div class="modal-title">Rename KG Session</div>
      <button class="btn-icon-sm" onclick="KgAgent.closeModal('renameSessionModal')"><i class="bi bi-x-lg"></i></button>
    </div>
    <div class="modal-body">
      <input type="hidden" id="renameSessionId" value="">
      <div class="ctx-group" style="margin-bottom:0;">
        <label class="ctx-label">Session Name</label>
        <input class="ctx-input" type="text" id="renameSessionTitle" placeholder="e.g. Emberveil Arc">
      </div>
    </div>
    <div class="modal-footer">
      <button class="btn-secondary" onclick="KgAgent.closeModal('renameSessionModal')">Cancel</button>
      <button class="btn-primary" onclick="KgAgent.saveRenameSession()">Save</button>
    </div>
  </div>
</div>

<!-- Tool Registry CRUD Modal -->
<div class="modal-overlay" id="toolsCrudModal">
  <div class="modal" style="max-width:740px; height:90vh;">
    <div class="modal-header">
      <div class="modal-title" id="toolsModalTitle"><i class="bi bi-wrench-adjustable"></i> Agent Tools Registry</div>
      <button class="btn-icon-sm" onclick="KgAgent.closeModal('toolsCrudModal')"><i class="bi bi-x-lg"></i></button>
    </div>

    <div class="modal-body" id="toolsListView">
      <div class="tools-toolbar">
        <input type="text" class="ctx-input" id="toolSearchInput" placeholder="Filter by name, category, type..." style="flex:1; min-width:140px;" oninput="KgAgent.renderToolsList()">
        <button class="btn-primary" onclick="KgAgent.openToolEditor(0)"><i class="bi bi-plus-lg"></i> New Tool</button>
        <button class="btn-secondary" onclick="KgAgent.seedDefaultTools()"><i class="bi bi-arrow-repeat"></i> Seed Defaults</button>
      </div>
      <div class="tools-list" id="toolsListContainer"><div style="color:var(--text-dim);">Loading tools...</div></div>
    </div>

    <div class="modal-body" id="toolEditorView" style="display:none;">
      <div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:14px;">
        <button class="btn-secondary" onclick="KgAgent.showToolsListView()"><i class="bi bi-arrow-left"></i> Back</button>
        <span style="font-family:var(--mono); font-size:0.7rem; color:var(--text-dim);" id="toolEditModeLabel">New Tool</span>
      </div>
      <input type="hidden" id="toolEditId" value="0">

      <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px;">
        <div class="ctx-group">
          <label class="ctx-label">Tool Name</label>
          <input type="text" class="ctx-input" id="toolEditName" placeholder="e.g. kg_custom_query">
        </div>
        <div class="ctx-group">
          <label class="ctx-label">Tool Type</label>
          <select class="ctx-select" id="toolEditType" onchange="KgAgent.onToolTypeChange()">
            <option value="php_service">php_service</option>
            <option value="shell_template">shell_template</option>
            <option value="sql_query">sql_query</option>
            <option value="http_webhook">http_webhook</option>
            <option value="generator_config">generator_config</option>
            <option value="builtin">builtin</option>
          </select>
        </div>
      </div>

      <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px;">
        <div class="ctx-group">
          <label class="ctx-label">Category</label>
          <input type="text" class="ctx-input" id="toolEditCategory" placeholder="kg, entities, general...">
        </div>
        <div class="ctx-group">
          <label class="ctx-label">Autoload</label>
          <select class="ctx-select" id="toolEditAutoload">
            <option value="always">Always Loaded</option>
            <option value="on_demand">On-Demand</option>
          </select>
        </div>
      </div>

      <div class="ctx-group">
        <label class="ctx-label">Description</label>
        <textarea class="ctx-textarea" id="toolEditDesc"></textarea>
      </div>

      <div class="ctx-group" style="display:flex; align-items:center; gap:8px;">
        <input type="checkbox" id="toolEditEnabled" checked style="accent-color:var(--green); width:16px; height:16px;">
        <label class="ctx-label" style="margin:0; cursor:pointer;" for="toolEditEnabled">Enabled</label>
      </div>

      <div id="toolCfgPanel_php_service" class="tool-cfg-panel" style="display:none; padding:10px; background:var(--bg); border:1px solid var(--border); border-radius:var(--radius); margin-bottom:12px;">
        <div class="ctx-group">
          <label class="ctx-label">Service Class</label>
          <input type="text" class="ctx-input" id="cfgPhpClass" oninput="KgAgent.syncTypeConfigToJson()">
        </div>
        <div style="display:grid; grid-template-columns:1fr 1fr; gap:8px;">
          <div class="ctx-group" style="margin-bottom:0;">
            <label class="ctx-label">Method</label>
            <input type="text" class="ctx-input" id="cfgPhpMethod" oninput="KgAgent.syncTypeConfigToJson()">
          </div>
          <div class="ctx-group" style="margin-bottom:0;">
            <label class="ctx-label">Pass Mode</label>
            <select class="ctx-select" id="cfgPhpPassMode" onchange="KgAgent.syncTypeConfigToJson()">
              <option value="named_params">named_params</option>
              <option value="args_as_first_param">args_as_first_param</option>
            </select>
          </div>
        </div>
      </div>

      <div id="toolCfgPanel_shell_template" class="tool-cfg-panel" style="display:none; padding:10px; background:var(--bg); border:1px solid var(--border); border-radius:var(--radius); margin-bottom:12px;">
        <div class="ctx-group">
          <label class="ctx-label">Command Template</label>
          <input type="text" class="ctx-input" id="cfgShellCmd" oninput="KgAgent.syncTypeConfigToJson()">
        </div>
        <div style="display:grid; grid-template-columns:1fr 1fr; gap:8px;">
          <div class="ctx-group" style="margin-bottom:0;">
            <label class="ctx-label">Timeout (s)</label>
            <input type="number" class="ctx-input" id="cfgShellTimeout" value="60" oninput="KgAgent.syncTypeConfigToJson()">
          </div>
          <div class="ctx-group" style="margin-bottom:0;">
            <label class="ctx-label">Working Dir</label>
            <input type="text" class="ctx-input" id="cfgShellCwd" oninput="KgAgent.syncTypeConfigToJson()">
          </div>
        </div>
      </div>

      <div id="toolCfgPanel_sql_query" class="tool-cfg-panel" style="display:none; padding:10px; background:var(--bg); border:1px solid var(--border); border-radius:var(--radius); margin-bottom:12px;">
        <div class="ctx-group">
          <label class="ctx-label">SQL Query</label>
          <textarea class="ctx-textarea" id="cfgSqlQuery" oninput="KgAgent.syncTypeConfigToJson()"></textarea>
        </div>
        <div style="display:flex; align-items:center; gap:8px;">
          <input type="checkbox" id="cfgSqlAllowWrite" style="accent-color:var(--amber);" onchange="KgAgent.syncTypeConfigToJson()">
          <label class="ctx-label" style="margin:0; cursor:pointer;" for="cfgSqlAllowWrite">Allow Write</label>
        </div>
      </div>

      <div id="toolCfgPanel_http_webhook" class="tool-cfg-panel" style="display:none; padding:10px; background:var(--bg); border:1px solid var(--border); border-radius:var(--radius); margin-bottom:12px;">
        <div style="display:grid; grid-template-columns:100px 1fr; gap:8px;">
          <div class="ctx-group">
            <label class="ctx-label">Method</label>
            <select class="ctx-select" id="cfgHttpMethod" onchange="KgAgent.syncTypeConfigToJson()">
              <option value="POST">POST</option><option value="GET">GET</option><option value="PUT">PUT</option>
            </select>
          </div>
          <div class="ctx-group">
            <label class="ctx-label">URL</label>
            <input type="text" class="ctx-input" id="cfgHttpUrl" oninput="KgAgent.syncTypeConfigToJson()">
          </div>
        </div>
        <div class="ctx-group">
          <label class="ctx-label">Headers JSON</label>
          <input type="text" class="ctx-input" id="cfgHttpHeaders" value='{"Content-Type":"application/json"}' oninput="KgAgent.syncTypeConfigToJson()">
        </div>
        <div class="ctx-group" style="margin-bottom:0;">
          <label class="ctx-label">Body Template</label>
          <textarea class="ctx-textarea" id="cfgHttpBody" oninput="KgAgent.syncTypeConfigToJson()"></textarea>
        </div>
      </div>

      <div id="toolCfgPanel_generator_config" class="tool-cfg-panel" style="display:none; padding:10px; background:var(--bg); border:1px solid var(--border); border-radius:var(--radius); margin-bottom:12px;">
        <div class="ctx-group">
          <label class="ctx-label">Generator Config</label>
          <select class="ctx-select" id="cfgGenConfigId" onchange="KgAgent.syncTypeConfigToJson()"></select>
        </div>
        <div class="ctx-group">
          <label class="ctx-label">Prompt Template</label>
          <textarea class="ctx-textarea" id="cfgGenPrompt" oninput="KgAgent.syncTypeConfigToJson()"></textarea>
        </div>
        <div class="ctx-group" style="margin-bottom:0;">
          <label class="ctx-label">Model Override</label>
          <input type="text" class="ctx-input" id="cfgGenModel" oninput="KgAgent.syncTypeConfigToJson()">
        </div>
      </div>

      <div id="toolCfgPanel_builtin" class="tool-cfg-panel" style="display:none; padding:10px; background:var(--bg); border:1px solid var(--border); border-radius:var(--radius); margin-bottom:12px;">
        <div class="ctx-group" style="margin-bottom:0;">
          <label class="ctx-label">Built-in Key</label>
          <select class="ctx-select" id="cfgBuiltinKey" onchange="KgAgent.syncTypeConfigToJson()">
            <option value="search_tools">search_tools</option>
            <option value="load_tools">load_tools</option>
            <option value="manage_plan">manage_plan</option>
            <option value="ask_human">ask_human</option>
            <option value="list_files">list_files</option>
            <option value="read_file">read_file</option>
            <option value="write_file">write_file</option>
            <option value="run_shell">run_shell</option>
            <option value="query_db_readonly">query_db_readonly</option>
            <option value="http_fetch">http_fetch</option>
          </select>
        </div>
      </div>

      <div class="ctx-group">
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:5px;">
          <label class="ctx-label" style="margin:0;">Parameters JSON Schema</label>
          <button type="button" class="flyout-tool-btn" onclick="KgAgent.insertToolParamPreset()"><i class="bi bi-magic"></i> Preset</button>
        </div>
        <textarea class="ctx-textarea tall" id="toolEditParamsJson" spellcheck="false" oninput="KgAgent.validateToolJsonFields()"></textarea>
        <div class="json-valid-pill ok" id="toolParamsStatus">✓ Valid JSON Schema</div>
      </div>

      <details style="margin-bottom:10px;">
        <summary style="cursor:pointer; font-family:var(--mono); font-size:0.7rem; color:var(--text-dim); margin-bottom:6px;">Raw Handler Config JSON</summary>
        <textarea class="ctx-textarea" id="toolEditConfigJson" spellcheck="false" oninput="KgAgent.validateToolJsonFields()"></textarea>
        <div class="json-valid-pill ok" id="toolConfigStatus">✓ Valid Config JSON</div>
      </details>

      <div style="display:flex; gap:8px; justify-content:flex-end; padding-top:8px; border-top:1px solid var(--border);">
        <button class="btn-danger" id="btnDeleteTool" style="display:none; margin-right:auto;" onclick="KgAgent.deleteCurrentTool()"><i class="bi bi-trash"></i> Delete</button>
        <button class="btn-secondary" onclick="KgAgent.showToolsListView()">Cancel</button>
        <button class="btn-primary" onclick="KgAgent.saveToolForm()"><i class="bi bi-check-lg"></i> Save Tool</button>
      </div>
    </div>

    <div class="modal-footer" id="toolsModalFooter">
      <button class="btn-secondary" onclick="KgAgent.closeModal('toolsCrudModal')">Close</button>
    </div>
  </div>
</div>

<!-- Entity Details Iframe Modal -->
<div class="modal-overlay" id="kgDetailsModal">
  <div class="modal" style="max-width:94vw; height:90vh;">
    <div class="modal-header">
      <span class="modal-title">Entity Details</span>
      <button class="btn-icon-sm" onclick="KgAgent.closeIframeModal('kgDetailsModal')"><i class="bi bi-x-lg"></i></button>
    </div>
    <iframe id="kgDetailsIframe" src="about:blank" style="flex:1; width:100%; border:none; background:var(--bg);"></iframe>
  </div>
</div>

<!-- Mini Graph Iframe Modal -->
<div class="modal-overlay" id="miniGraphModal">
  <div class="modal" style="max-width:920px; width:96vw; height:86vh; height:86dvh;">
    <div class="modal-header">
      <span class="modal-title" id="miniGraphModalTitle"><i class="bi bi-diagram-3-fill"></i> Mini Graph</span>
      <div style="display:flex; align-items:center; gap:6px;">
        <a id="miniGraphNewTabLink" href="#" target="_blank" rel="noopener" class="btn-icon-sm" title="Open in new tab" style="text-decoration:none;"><i class="bi bi-box-arrow-up-right"></i></a>
        <button class="btn-icon-sm" onclick="KgAgent.closeIframeModal('miniGraphModal')"><i class="bi bi-x-lg"></i></button>
      </div>
    </div>
    <iframe id="miniGraphIframe" src="about:blank" style="flex:1; width:100%; border:none; background:var(--bg);"></iframe>
  </div>
</div>

<div class="toast-container" id="toastContainer"></div>

<script>
window.KgAgent = (function() {
  'use strict';

  const API_URL = '/kg_manager_api.php';
  const INITIAL_VISIBLE_MSGS = 30;
  const LOAD_MORE_BATCH = 25;

  function generateUUID() {
    return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, function(c) {
      const r = Math.random() * 16 | 0, v = c === 'x' ? r : (r & 0x3 | 0x8);
      return v.toString(16);
    });
  }

  // ── Pollinations Text Models ───────────────────────────────────────────
  const PollinationsAPI = (() => {
    let _models = [];
    async function getModels() {
      if (_models.length > 0) return _models;
      try {
        const r = await fetch('https://gen.pollinations.ai/text/models');
        const d = await r.json();
        const items = Array.isArray(d) ? d : (Array.isArray(d.data) ? d.data : []);
        _models = items.map(x => {
          const id = x.name || x.id;
          const supportsTools = (x.tools === true) || (Array.isArray(x.capabilities) && x.capabilities.includes('tools'));
          return { id, supportsTools };
        }).filter(x => !!x.id);
      } catch (e) {
        _models = [
          { id: 'openai', supportsTools: true },
          { id: 'claude', supportsTools: true },
          { id: 'llama', supportsTools: false }
        ];
      }
      return _models;
    }
    return { getModels };
  })();

  function ensureModelOption(modelId) {
    const sel = document.getElementById('setModel');
    if (!sel || !modelId) return;
    if (!Array.from(sel.options).some(o => o.value === modelId)) {
      const opt = document.createElement('option');
      opt.value = modelId;
      opt.textContent = modelId;
      sel.appendChild(opt);
    }
    sel.value = modelId;
  }

  async function populateModelSelect() {
    const sel = document.getElementById('setModel');
    if (!sel) return;
    const models = await PollinationsAPI.getModels();
    sel.innerHTML = '';
    models.forEach(m => {
      const opt = document.createElement('option');
      opt.value = m.id;
      opt.textContent = m.supportsTools ? `${m.id} [🔧]` : m.id;
      sel.appendChild(opt);
    });
    if (_settings.model) ensureModelOption(_settings.model);
  }

  // ── State ──────────────────────────────────────────────────────────────
  let _conversation = [];
  let _visibleStartIndex = 0;
  let _earlierObserver = null;
  let _scrollReadyForObs = false;
  let _sessions = [];
  let _sessionsPg = { page: 1, limit: 12, total_pages: 1 };
  let _sessionId = generateUUID();
  let _sessionTitle = 'New KG Session';
  let _plan = null;
  let _tools = [];
  let _genConfigs = [];
  let _settings = {
    model: 'openai',
    lore: '',
    agent_mode: true,
    tool_protocol: 'auto',
    max_steps: 15,
    max_seconds: 300
  };
  let _isLoading = false;
  let _isPolling = false;
  let _pollTimer = null;
  let _pollStartTime = 0;
  let _attachedFiles = [];
  let _kgRawTree = [];
  let _kgTreeFilter = '';
  let _lastSeenMsgCount = 0;

  async function api(payload, method = 'POST') {
    const opts = { method, headers: { 'Content-Type': 'application/json' } };
    let url = API_URL;
    if (method === 'GET') {
      url += '?' + new URLSearchParams(payload).toString();
    } else {
      opts.body = JSON.stringify(payload);
    }
    const res = await fetch(url, opts);
    const data = await res.json();
    if (data.error) throw new Error(data.error);
    return data;
  }

  // ── Settings & Agent Sync ──────────────────────────────────────────────
  function syncAgentModeUI() {
    const isOn = !!_settings.agent_mode;
    const pill = document.getElementById('btnAgentToggle');
    const lbl = document.getElementById('agentToggleLabel');
    if (pill && lbl) {
      pill.classList.toggle('on', isOn);
      lbl.textContent = isOn ? 'Agent: ON' : 'Agent: OFF';
    }
    const mPill = document.getElementById('activeModelPill');
    if (mPill) mPill.textContent = _settings.model || 'openai';
    const chk = document.getElementById('setAgentMode');
    if (chk) chk.checked = isOn;
    const tp = document.getElementById('setToolProtocol');
    if (tp) tp.value = _settings.tool_protocol || 'auto';
    const ms = document.getElementById('setMaxSteps');
    if (ms) ms.value = _settings.max_steps || 15;
    const mt = document.getElementById('setMaxSeconds');
    if (mt) mt.value = _settings.max_seconds || 300;
    const banner = document.getElementById('sessionNameBanner');
    if (banner) banner.textContent = _sessionTitle || 'New KG Session';
  }

  async function onSettingLiveChange(showToast = false) {
    _settings.model = document.getElementById('setModel').value;
    _settings.lore = document.getElementById('setLore').value.trim();
    _settings.agent_mode = document.getElementById('setAgentMode').checked;
    _settings.tool_protocol = document.getElementById('setToolProtocol').value || 'auto';
    _settings.max_steps = Math.max(1, Math.min(100, parseInt(document.getElementById('setMaxSteps').value, 10) || 15));
    _settings.max_seconds = Math.max(10, Math.min(1800, parseInt(document.getElementById('setMaxSeconds').value, 10) || 300));
    syncAgentModeUI();
    try {
      await api({ action: 'save_settings', session_id: _sessionId, settings: _settings });
      if (showToast) toast(_settings.agent_mode ? `Agent Mode ON (${_settings.tool_protocol})` : 'Agent Mode OFF', 'info', 1800);
    } catch (e) {}
  }

  async function quickToggleAgentMode() {
    _settings.agent_mode = !_settings.agent_mode;
    syncAgentModeUI();
    try {
      await api({ action: 'save_settings', session_id: _sessionId, settings: _settings });
      toast(_settings.agent_mode ? 'Agent Mode ON (Multi-step + Tools)' : 'Agent Mode OFF (Classic Chat)', 'info');
    } catch (e) { toast('Error toggling Agent Mode', 'error'); }
  }

  async function saveSettings() {
    await onSettingLiveChange(false);
    toast('Configuration saved ✓', 'success');
    await loadSessions(1);
  }

  function openSettingsFlyout() {
    setLeftTab('settings');
    if (!document.getElementById('flyoutLeft').classList.contains('open')) toggleFlyout('left');
  }

  // ── Agent Plan Renderer ────────────────────────────────────────────────
  function renderAgentPlan() {
    const panel = document.getElementById('agentPlanPanel');
    const stepsEl = document.getElementById('agentPlanSteps');
    const titleEl = document.getElementById('agentPlanTitle');
    const progEl = document.getElementById('agentPlanProgress');
    const badge = document.getElementById('btnPlanBadge');
    const badgeLbl = document.getElementById('planBadgeLabel');
    const dot = document.getElementById('rightNavDot');

    const steps = (_plan && Array.isArray(_plan.steps)) ? _plan.steps : [];
    if (steps.length === 0) {
      if (panel) panel.style.display = 'none';
      if (badge) badge.style.display = 'none';
      if (dot) dot.classList.remove('active');
      return;
    }

    const doneCount = steps.filter(s => s.status === 'done').length;
    const hasActive = steps.some(s => s.status === 'active');

    if (panel) panel.style.display = 'flex';
    if (titleEl) titleEl.textContent = _plan.title || 'Agent Plan';
    if (progEl) progEl.textContent = `${doneCount}/${steps.length}`;
    if (badge) badge.style.display = 'inline-flex';
    if (badgeLbl) badgeLbl.textContent = `Plan (${doneCount}/${steps.length})`;
    if (dot) dot.classList.toggle('active', hasActive);

    const iconMap = { pending: 'bi-circle', active: 'bi-play-circle-fill', done: 'bi-check-circle-fill', failed: 'bi-x-circle-fill', skipped: 'bi-slash-circle' };
    const colorMap = { pending: 'var(--text-dim)', active: 'var(--purple)', done: 'var(--green)', failed: 'var(--red)', skipped: 'var(--text-dim)' };

    if (stepsEl) {
      stepsEl.innerHTML = steps.map(s => `
        <div class="agent-plan-step st-${escAttr(s.status || 'pending')}">
          <i class="bi ${iconMap[s.status] || 'bi-circle'}" style="color:${colorMap[s.status] || 'var(--text-dim)'}; margin-top:2px;"></i>
          <div style="flex:1; min-width:0;">
            <div>${escHtml(s.title || '')}</div>
            ${s.notes ? `<div class="agent-plan-step-notes">${escHtml(s.notes)}</div>` : ''}
          </div>
        </div>
      `).join('');
    }
  }

  // ── Right Flyout: KG Tree, Working Set, Reservations ───────────────────
  function renderWorkingSet(nodes) {
    const list = document.getElementById('workingSetList');
    if (!nodes || !nodes.length) {
      list.innerHTML = '<div style="color:var(--text-dim);font-style:italic;font-size:0.75rem;">No nodes pinned to this session yet.</div>';
      return;
    }
    list.innerHTML = nodes.map(n => `
      <div class="res-card" style="display:flex; justify-content:space-between; align-items:center; gap:6px;">
        <div style="flex:1; min-width:0; display:flex; align-items:center; gap:6px;">
          <span class="mg-type-pill" style="color:var(--text-dim);">${escHtml(n.node_type)}</span>
          <strong style="color:var(--text-bright); white-space:nowrap; overflow:hidden; text-overflow:ellipsis;">#${n.id} ${escHtml(n.name)}</strong>
        </div>
        <div style="display:flex; gap:4px; flex-shrink:0;">
          <button class="tree-btn" onclick="KgAgent.openMiniGraph(${n.id})" title="Mini Graph">🔮</button>
          <button class="tree-btn" onclick="KgAgent.openEntityDetails(${n.id})" title="Edit">🕸️</button>
          <button class="tree-btn" style="color:var(--red);" onclick="KgAgent.unlinkNode(${n.id})" title="Unlink from session">✖</button>
        </div>
      </div>
    `).join('');
  }

  function renderReservations(resList) {
    const list = document.getElementById('reservationsList');
    if (!resList || !resList.length) {
      list.innerHTML = '<div style="color:var(--text-dim);font-style:italic;font-size:0.75rem;">No active reservations.</div>';
      return;
    }
    list.innerHTML = resList.map(r => `
      <div class="res-card">
        <div class="res-title">${escHtml(r.project_name)}</div>
        <div style="display:flex; justify-content:space-between; align-items:center;">
          <span>${r.start_id} - ${r.end_id}</span>
          <span class="mg-type-pill" style="border-color:var(--purple); color:var(--purple); background:var(--purple-dim);">${escHtml(r.target_table)}</span>
        </div>
      </div>
    `).join('');
  }

  async function linkNode(id) {
    try {
      const data = await api({ action: 'link_node', session_id: _sessionId, id });
      if (data.data_state) {
        renderWorkingSet(data.data_state.session_nodes);
      }
      toast(`Pinned #${id} to session`, 'success', 1600);
    } catch (e) { toast(e.message, 'error'); }
  }

  async function unlinkNode(id) {
    if (!confirm(`Unlink node #${id} from this session working set?`)) return;
    try {
      const data = await api({ action: 'unlink_node', session_id: _sessionId, id });
      if (data.data_state) renderWorkingSet(data.data_state.session_nodes);
      toast('Unlinked', 'info');
    } catch (e) { toast(e.message, 'error'); }
  }

  async function loadKgTree() {
    try {
      const data = await api({ action: 'fetch_tree' }, 'GET');
      if (data.success) {
        _kgRawTree = data.tree || [];
        renderTree();
      }
    } catch (e) {}
  }

  function filterKgTree(val) {
    _kgTreeFilter = val.trim().toLowerCase();
    renderTree();
  }

  function getKgIcon(type) {
    const map = { relationship:'🔗', character:'👤', location:'📍', event:'📅', concept:'💡', arc:'🌀', episode:'🎬', note:'📝' };
    return map[type] || '📝';
  }

  function renderTree() {
    const wrap = document.getElementById('kgTreeWrap');
    if (!_kgRawTree.length) {
      wrap.innerHTML = '<div style="color:var(--text-dim);font-size:0.75rem;padding:8px;">Graph is empty.</div>';
      return;
    }

    const childMap = {};
    _kgRawTree.forEach(n => {
      const p = n.parent || '#';
      if (!childMap[p]) childMap[p] = [];
      childMap[p].push(n);
    });

    let matchingJsIds = null;
    if (_kgTreeFilter) {
      matchingJsIds = new Set();
      _kgRawTree.forEach(n => {
        const rawText = n.text.replace(/<[^>]*>?/gm, '');
        if (n.type === 'node' && rawText.toLowerCase().includes(_kgTreeFilter)) {
          matchingJsIds.add(n.id);
          let cur = n;
          while (cur.parent && cur.parent !== '#') {
            matchingJsIds.add(cur.parent);
            cur = _kgRawTree.find(x => x.id === cur.parent) || { parent: '#' };
          }
        }
      });
    }

    function buildLevel(parentId, depth) {
      const children = (childMap[parentId] || []).filter(n => !matchingJsIds || matchingJsIds.has(n.id));
      if (!children.length) return '';
      let html = '';
      children.forEach(node => {
        const isFolder = node.type === 'folder';
        const jsId = node.id;
        const hasKids = !!(childMap[jsId] && childMap[jsId].filter(c => !matchingJsIds || matchingJsIds.has(c.id)).length);
        const icon = isFolder ? '📁' : getKgIcon(node.data && node.data.node_type ? node.data.node_type : 'note');
        const toggleBtn = (isFolder && hasKids)
          ? `<span class="kg-node-toggle" data-jid="${jsId}" onclick="KgAgent.toggleFolder(this)">▶</span>`
          : `<span style="width:18px;display:inline-block;flex-shrink:0;"></span>`;
        const dbId = (node.data && node.data.db_id) ? node.data.db_id : '';

        let actionsHtml = '';
        if (!isFolder && dbId) {
          actionsHtml = `
            <div class="node-actions">
              <button class="tree-btn" onclick="event.stopPropagation(); KgAgent.linkNode(${dbId})" title="Pin to Working Set">📌</button>
              <button class="tree-btn" onclick="event.stopPropagation(); KgAgent.openMiniGraph(${dbId})" title="Mini Graph">🔮</button>
              <button class="tree-btn" onclick="event.stopPropagation(); KgAgent.openEntityDetails(${dbId})" title="Edit">🕸️</button>
            </div>
          `;
        }

        html += `
          <div class="kg-tree-node ${isFolder ? 'is-folder' : 'is-node'}" style="padding-left:${4 + (depth * 12)}px;">
            ${toggleBtn}
            <span class="kg-node-icon">${icon}</span>
            <span class="kg-node-label">${node.text}</span>
            ${actionsHtml}
          </div>`;

        if (isFolder && hasKids) {
          html += `<div class="kg-tree-children" id="kg-kids-${jsId}">${buildLevel(jsId, depth + 1)}</div>`;
        }
      });
      return html;
    }

    wrap.innerHTML = buildLevel('#', 0);

    if (_kgTreeFilter) {
      wrap.querySelectorAll('.kg-tree-children').forEach(el => el.classList.add('open'));
      wrap.querySelectorAll('.kg-node-toggle').forEach(el => el.classList.add('open'));
    } else {
      const firstKids = wrap.querySelector('.kg-tree-children');
      if (firstKids) firstKids.classList.add('open');
      const firstTog = wrap.querySelector('.kg-node-toggle');
      if (firstTog) firstTog.classList.add('open');
    }
  }

  function toggleFolder(btn) {
    const jsId = btn.dataset.jid;
    const kids = document.getElementById('kg-kids-' + jsId);
    if (!kids) return;
    kids.classList.toggle('open');
    btn.classList.toggle('open');
  }

  function openEntityDetails(id) {
    const modal = document.getElementById('kgDetailsModal');
    const iframe = document.getElementById('kgDetailsIframe');
    iframe.src = `entity_form.php?entity_type=kg_nodes&entity_id=${id}`;
    modal.classList.add('open');
  }

  function openMiniGraph(id, customUrl = null, customTitle = null) {
    const url = customUrl || `/mini_graph.php?graph=kg&node_id=${id}`;
    const title = customTitle || (`Mini Graph #${id}`);
    const modal = document.getElementById('miniGraphModal');
    const iframe = document.getElementById('miniGraphIframe');
    const titleEl = document.getElementById('miniGraphModalTitle');
    const extLink = document.getElementById('miniGraphNewTabLink');
    if (titleEl) titleEl.innerHTML = `<i class="bi bi-diagram-3-fill"></i> ${escHtml(title)}`;
    if (extLink) extLink.href = url;
    if (iframe) iframe.src = url;
    if (modal) modal.classList.add('open');
  }

  function openMiniGraphCard(btn) {
    openMiniGraph(0, btn.getAttribute('data-url'), btn.getAttribute('data-title') || 'Mini Graph');
  }

  function closeIframeModal(id) {
    const modal = document.getElementById(id);
    if (modal) modal.classList.remove('open');
    const iframe = modal ? modal.querySelector('iframe') : null;
    if (iframe) iframe.src = 'about:blank';
    if (id === 'kgDetailsModal') loadKgTree();
  }

  // ── Tool Registry CRUD Modal ───────────────────────────────────────────
  async function loadToolsCatalog() {
    try {
      const data = await api({ action: 'list_tools' }, 'GET');
      _tools = data.tools || [];
      updateToolsCountBadges();
    } catch (e) {}
  }

  function updateToolsCountBadges() {
    const enabledCount = _tools.filter(t => t.is_enabled).length;
    const lbl = document.getElementById('toolsCountLabel');
    if (lbl) lbl.textContent = `Tools (${enabledCount})`;
    const sbBtn = document.getElementById('btnManageToolsSidebar');
    if (sbBtn) sbBtn.innerHTML = `<i class="bi bi-wrench-adjustable"></i> Manage Tools (${enabledCount} active)`;
  }

  async function openToolsModal() {
    closeFlyouts();
    document.getElementById('toolsCrudModal').classList.add('open');
    showToolsListView();
    await loadToolsCatalog();
    renderToolsList();
    if (_genConfigs.length === 0) {
      try {
        const cfgRes = await api({ action: 'list_generator_configs' }, 'GET');
        _genConfigs = cfgRes.configs || [];
      } catch (e) {}
    }
  }

  function showToolsListView() {
    document.getElementById('toolsListView').style.display = 'block';
    document.getElementById('toolEditorView').style.display = 'none';
    document.getElementById('toolsModalFooter').style.display = 'flex';
    document.getElementById('toolsModalTitle').innerHTML = '<i class="bi bi-wrench-adjustable"></i> Agent Tools Registry';
  }

  function renderToolsList() {
    const container = document.getElementById('toolsListContainer');
    const q = (document.getElementById('toolSearchInput')?.value || '').trim().toLowerCase();
    const filtered = q
      ? _tools.filter(t =>
          t.name.toLowerCase().includes(q) ||
          (t.description || '').toLowerCase().includes(q) ||
          (t.category || '').toLowerCase().includes(q) ||
          t.tool_type.toLowerCase().includes(q)
        )
      : _tools;

    if (filtered.length === 0) {
      container.innerHTML = `<div style="text-align:center;color:var(--text-dim);padding:20px;">No matching tools found.</div>`;
      return;
    }

    container.innerHTML = filtered.map(t => `
      <div class="tool-item-card ${t.is_enabled ? '' : 'disabled'}">
        <div class="tool-item-top">
          <span class="tool-item-name">${escHtml(t.name)}</span>
          <span class="tool-type-badge">${escHtml(t.tool_type)}</span>
          <span class="tool-cat-badge">${escHtml(t.category || 'general')}</span>
          ${t.autoload === 'on_demand' ? '<span class="tool-ondemand-badge">on-demand</span>' : ''}
          ${t.is_builtin ? '<span class="tool-builtin-badge">built-in</span>' : ''}
          <div class="tool-item-actions">
            <button class="tool-toggle-btn ${t.is_enabled ? 'on' : ''}" onclick="KgAgent.toggleTool(${t.id})">${t.is_enabled ? 'ON' : 'OFF'}</button>
            <button class="btn-icon-sm" onclick="KgAgent.openToolEditor(${t.id})" title="Edit"><i class="bi bi-pencil"></i></button>
            <button class="btn-icon-sm" onclick="KgAgent.deleteTool(${t.id})" title="Delete" style="color:var(--red);"><i class="bi bi-trash"></i></button>
          </div>
        </div>
        <div class="tool-item-desc">${escHtml(t.description)}</div>
      </div>
    `).join('');
  }

  async function toggleTool(id) {
    try {
      const r = await api({ action: 'toggle_tool', id });
      if (r.tool) {
        const idx = _tools.findIndex(x => x.id === id);
        if (idx !== -1) _tools[idx] = r.tool;
      }
      updateToolsCountBadges();
      renderToolsList();
      toast(r.tool?.is_enabled ? `Enabled ${r.tool.name}` : `Disabled ${r.tool?.name || ''}`, 'info', 1800);
    } catch (e) { toast('Toggle failed: ' + e.message, 'error'); }
  }

  async function deleteTool(id) {
    const t = _tools.find(x => x.id === id);
    if (!confirm(`Delete tool "${t ? t.name : id}"?`)) return;
    try {
      await api({ action: 'delete_tool', id });
      _tools = _tools.filter(x => x.id !== id);
      updateToolsCountBadges();
      renderToolsList();
      toast('Tool deleted', 'success');
    } catch (e) { toast('Delete failed: ' + e.message, 'error'); }
  }

  async function seedDefaultTools() {
    try {
      const r = await api({ action: 'seed_tools' });
      _tools = r.tools || [];
      updateToolsCountBadges();
      renderToolsList();
      toast(`Restored ${r.added || 0} built-in tool(s)`, 'success');
    } catch (e) { toast('Seed failed: ' + e.message, 'error'); }
  }

  function openToolEditor(id) {
    document.getElementById('toolsListView').style.display = 'none';
    document.getElementById('toolEditorView').style.display = 'block';
    document.getElementById('toolsModalFooter').style.display = 'none';

    const genSel = document.getElementById('cfgGenConfigId');
    if (genSel) {
      genSel.innerHTML = '<option value="">-- Select Generator Config --</option>' +
        _genConfigs.map(c => `<option value="${escAttr(c.config_id)}">${escHtml(c.title)} (${escHtml(c.config_id)})</option>`).join('');
    }

    if (!id) {
      document.getElementById('toolsModalTitle').innerHTML = '<i class="bi bi-plus-circle"></i> New Tool';
      document.getElementById('toolEditModeLabel').textContent = 'Creating custom tool';
      document.getElementById('toolEditId').value = '0';
      document.getElementById('toolEditName').value = '';
      document.getElementById('toolEditType').value = 'php_service';
      document.getElementById('toolEditCategory').value = 'kg';
      document.getElementById('toolEditAutoload').value = 'on_demand';
      document.getElementById('toolEditDesc').value = '';
      document.getElementById('toolEditEnabled').checked = true;
      document.getElementById('btnDeleteTool').style.display = 'none';
      document.getElementById('toolEditParamsJson').value = JSON.stringify({ type: 'object', properties: { input: { type: 'string' } }, required: ['input'] }, null, 2);
      document.getElementById('toolEditConfigJson').value = JSON.stringify({ class: 'App\\Service\\KgEngine', method: 'listNodes', pass_mode: 'named_params' }, null, 2);
    } else {
      const t = _tools.find(x => x.id === id);
      if (!t) return;
      document.getElementById('toolsModalTitle').innerHTML = `<i class="bi bi-pencil"></i> Edit: ${escHtml(t.name)}`;
      document.getElementById('toolEditModeLabel').textContent = t.is_builtin ? 'Built-in tool' : 'Custom tool';
      document.getElementById('toolEditId').value = t.id;
      document.getElementById('toolEditName').value = t.name;
      document.getElementById('toolEditType').value = t.tool_type;
      document.getElementById('toolEditCategory').value = t.category || 'general';
      document.getElementById('toolEditAutoload').value = t.autoload || 'always';
      document.getElementById('toolEditDesc').value = t.description;
      document.getElementById('toolEditEnabled').checked = !!t.is_enabled;
      document.getElementById('btnDeleteTool').style.display = 'inline-flex';
      document.getElementById('toolEditParamsJson').value = t.parameters_json || JSON.stringify(t.parameters || {}, null, 2);
      document.getElementById('toolEditConfigJson').value = t.handler_config_json || JSON.stringify(t.handler_config || {}, null, 2);
    }
    populateTypeConfigFieldsFromJson();
    validateToolJsonFields();
  }

  function onToolTypeChange() {
    const type = document.getElementById('toolEditType').value;
    document.querySelectorAll('.tool-cfg-panel').forEach(p => p.style.display = 'none');
    const panel = document.getElementById('toolCfgPanel_' + type);
    if (panel) panel.style.display = 'block';
    syncTypeConfigToJson();
  }

  function populateTypeConfigFieldsFromJson() {
    const type = document.getElementById('toolEditType').value;
    document.querySelectorAll('.tool-cfg-panel').forEach(p => p.style.display = 'none');
    const panel = document.getElementById('toolCfgPanel_' + type);
    if (panel) panel.style.display = 'block';
    let cfg = {};
    try { cfg = JSON.parse(document.getElementById('toolEditConfigJson').value || '{}') || {}; } catch (e) {}
    if (type === 'php_service') {
      document.getElementById('cfgPhpClass').value = cfg.class || '';
      document.getElementById('cfgPhpMethod').value = cfg.method || '';
      document.getElementById('cfgPhpPassMode').value = cfg.pass_mode || 'named_params';
    } else if (type === 'shell_template') {
      document.getElementById('cfgShellCmd').value = cfg.command_template || '';
      document.getElementById('cfgShellTimeout').value = cfg.timeout || 60;
      document.getElementById('cfgShellCwd').value = cfg.working_dir || '';
    } else if (type === 'sql_query') {
      document.getElementById('cfgSqlQuery').value = cfg.sql || '';
      document.getElementById('cfgSqlAllowWrite').checked = !!cfg.allow_write;
    } else if (type === 'http_webhook') {
      document.getElementById('cfgHttpMethod').value = cfg.method || 'POST';
      document.getElementById('cfgHttpUrl').value = cfg.url || '';
      document.getElementById('cfgHttpHeaders').value = JSON.stringify(cfg.headers || {'Content-Type': 'application/json'});
      document.getElementById('cfgHttpBody').value = cfg.body_template || '';
    } else if (type === 'generator_config') {
      document.getElementById('cfgGenConfigId').value = cfg.config_id || '';
      document.getElementById('cfgGenPrompt').value = cfg.prompt_template || '';
      document.getElementById('cfgGenModel').value = cfg.model_override || '';
    } else if (type === 'builtin') {
      document.getElementById('cfgBuiltinKey').value = cfg.builtin_key || 'manage_plan';
    }
  }

  function syncTypeConfigToJson() {
    const type = document.getElementById('toolEditType').value;
    let cfg = {};
    if (type === 'php_service') {
      cfg = { class: document.getElementById('cfgPhpClass').value.trim(), method: document.getElementById('cfgPhpMethod').value.trim(), pass_mode: document.getElementById('cfgPhpPassMode').value || 'named_params' };
    } else if (type === 'shell_template') {
      cfg = { command_template: document.getElementById('cfgShellCmd').value.trim(), timeout: parseInt(document.getElementById('cfgShellTimeout').value, 10) || 60 };
      const cwd = document.getElementById('cfgShellCwd').value.trim();
      if (cwd) cfg.working_dir = cwd;
    } else if (type === 'sql_query') {
      cfg = { sql: document.getElementById('cfgSqlQuery').value.trim(), allow_write: document.getElementById('cfgSqlAllowWrite').checked };
    } else if (type === 'http_webhook') {
      let headers = {'Content-Type': 'application/json'};
      try { headers = JSON.parse(document.getElementById('cfgHttpHeaders').value || '{}'); } catch (e) {}
      cfg = { method: document.getElementById('cfgHttpMethod').value, url: document.getElementById('cfgHttpUrl').value.trim(), headers };
      const bodyTpl = document.getElementById('cfgHttpBody').value.trim();
      if (bodyTpl) cfg.body_template = bodyTpl;
    } else if (type === 'generator_config') {
      cfg = { config_id: document.getElementById('cfgGenConfigId').value, prompt_template: document.getElementById('cfgGenPrompt').value.trim() };
      const m = document.getElementById('cfgGenModel').value.trim();
      if (m) cfg.model_override = m;
    } else if (type === 'builtin') {
      cfg = { builtin_key: document.getElementById('cfgBuiltinKey').value };
    }
    document.getElementById('toolEditConfigJson').value = JSON.stringify(cfg, null, 2);
    validateToolJsonFields();
  }

  function insertToolParamPreset() {
    document.getElementById('toolEditParamsJson').value = JSON.stringify({
      type: 'object',
      properties: { query: { type: 'string', description: 'Search query' }, limit: { type: 'integer' } },
      required: ['query']
    }, null, 2);
    validateToolJsonFields();
  }

  function validateToolJsonFields() {
    let ok = true;
    const pPill = document.getElementById('toolParamsStatus');
    const cPill = document.getElementById('toolConfigStatus');
    try {
      const p = JSON.parse(document.getElementById('toolEditParamsJson').value || '{}');
      if (typeof p !== 'object' || Array.isArray(p)) throw new Error('Must be JSON object');
      pPill.className = 'json-valid-pill ok'; pPill.textContent = '✓ Valid JSON Schema';
    } catch (e) { pPill.className = 'json-valid-pill err'; pPill.textContent = '✕ ' + e.message; ok = false; }
    try {
      const c = JSON.parse(document.getElementById('toolEditConfigJson').value || '{}');
      if (typeof c !== 'object' || Array.isArray(c)) throw new Error('Must be JSON object');
      cPill.className = 'json-valid-pill ok'; cPill.textContent = '✓ Valid Config JSON';
    } catch (e) { cPill.className = 'json-valid-pill err'; cPill.textContent = '✕ ' + e.message; ok = false; }
    return ok;
  }

  async function saveToolForm() {
    if (!validateToolJsonFields()) { toast('Fix JSON syntax errors first', 'error'); return; }
    const payload = {
      id: parseInt(document.getElementById('toolEditId').value, 10) || 0,
      name: document.getElementById('toolEditName').value.trim(),
      tool_type: document.getElementById('toolEditType').value,
      category: document.getElementById('toolEditCategory').value.trim() || 'general',
      autoload: document.getElementById('toolEditAutoload').value || 'always',
      description: document.getElementById('toolEditDesc').value.trim(),
      is_enabled: document.getElementById('toolEditEnabled').checked,
      parameters_json: document.getElementById('toolEditParamsJson').value.trim(),
      handler_config_json: document.getElementById('toolEditConfigJson').value.trim(),
    };
    try {
      await api({ action: 'save_tool', tool: payload });
      toast('Tool saved ✓', 'success');
      await loadToolsCatalog();
      renderToolsList();
      showToolsListView();
    } catch (e) { toast('Save failed: ' + e.message, 'error'); }
  }

  async function deleteCurrentTool() {
    const id = parseInt(document.getElementById('toolEditId').value, 10) || 0;
    if (!id) return;
    await deleteTool(id);
    showToolsListView();
  }

  // ── Polling & Send/Stop/Retry ──────────────────────────────────────────
  function startPolling(sessionId) {
    if (_pollTimer) clearInterval(_pollTimer);
    _isPolling = true;
    _pollStartTime = Date.now();
    _pollTimer = setInterval(async () => {
      if (_sessionId !== sessionId) { stopWaitingLocal(); return; }
      if (Date.now() - _pollStartTime > 30 * 60 * 1000) {
        stopWaitingLocal();
        toast('Generation reached safety timeout', 'error');
        return;
      }
      await loadSession(sessionId, true);
    }, 3000);
  }

  function stopWaitingLocal() {
    if (_pollTimer) { clearInterval(_pollTimer); _pollTimer = null; }
    _isPolling = false;
    _isLoading = false;
    setMainButtonLoading(false);
    const bubble = document.querySelector('.msg-loading');
    if (bubble) bubble.remove();
  }

  async function stopWaiting() {
    stopWaitingLocal();
    try { await api({ action: 'stop_waiting', session_id: _sessionId }); } catch (e) {}
    toast('Generation stopped', 'info');
  }

  function handleSendOrStop() {
    if (_isLoading || _isPolling) { stopWaiting(); return; }
    sendMessage();
  }

  function setMainButtonLoading(loading) {
    const btn = document.getElementById('btnSend');
    const icon = document.getElementById('sendIcon');
    if (!btn || !icon) return;
    if (loading) {
      btn.classList.add('loading'); btn.title = 'Stop'; icon.className = 'bi bi-stop-fill';
    } else {
      btn.classList.remove('loading'); btn.title = 'Send'; icon.className = 'bi bi-arrow-up';
    }
  }

  async function sendMessage() {
    if (_isLoading || _isPolling) return;
    const input = document.getElementById('chatInput');
    let text = input.value.trim();
    if (!text && _attachedFiles.length === 0) return;

    if (_attachedFiles.length > 0) {
      text += (text ? "\n\n" : "") + _attachedFiles.map(f => `=== FILE: ${f.name} ===\n${f.content}\n====================`).join("\n\n");
    }

    input.value = '';
    autoResizeTextarea(input);
    _attachedFiles = [];
    renderAttachedFiles();
    const wel = document.getElementById('welcomeState');
    if (wel) wel.style.display = 'none';

    _isLoading = true;
    setMainButtonLoading(true);

    const ts = Date.now();
    const pendingIdx = _conversation.length;
    const pendingMsg = { id: null, role: 'user', content: text, ts };
    _conversation.push(pendingMsg);
    const userNode = renderUserMsg(pendingMsg, pendingIdx);
    addLoadingBubble();

    try {
      const data = await api({
        action: 'send_message',
        session_id: _sessionId,
        message: text,
        settings: _settings
      });
      pendingMsg.id = data.user_msg_id;
      if (userNode && data.user_msg_id) {
        userNode.replaceWith(buildUserMsgNode(pendingMsg, pendingIdx));
      }
      if (data.data_state) {
        renderWorkingSet(data.data_state.session_nodes);
        renderReservations(data.data_state.reservations);
      }
      await loadSessions(1);
      startPolling(_sessionId);
    } catch (e) {
      toast('Error: ' + e.message, 'error');
      stopWaitingLocal();
      await loadSession(_sessionId, true);
    }
  }

  async function retryMessage(msgId) {
    if (_isLoading || _isPolling) return;
    _isLoading = true;
    setMainButtonLoading(true);
    addLoadingBubble();
    try {
      await api({ action: 'retry_message', session_id: _sessionId, msg_id: msgId });
      startPolling(_sessionId);
    } catch (e) {
      toast('Retry error: ' + e.message, 'error');
      stopWaitingLocal();
    }
  }

  // ── Rendering & Lazy-Loading Conversation ──────────────────────────────
  function disconnectEarlierObserver() {
    if (_earlierObserver) { _earlierObserver.disconnect(); _earlierObserver = null; }
  }

  function setupEarlierObserver(conv) {
    disconnectEarlierObserver();
    const wrap = document.getElementById('loadEarlierWrap');
    if (!wrap || typeof IntersectionObserver === 'undefined') return;
    _earlierObserver = new IntersectionObserver((entries) => {
      if (!_scrollReadyForObs) return;
      for (const entry of entries) {
        if (entry.isIntersecting && _visibleStartIndex > 0 && conv.scrollTop <= 240) {
          loadEarlierMessages();
          break;
        }
      }
    }, { root: conv, rootMargin: '120px 0px 0px 0px', threshold: 0.01 });
    _earlierObserver.observe(wrap);
  }

  function renderLoadEarlierBar(conv) {
    let wrap = document.getElementById('loadEarlierWrap');
    if (_visibleStartIndex <= 0) {
      if (wrap) wrap.remove();
      disconnectEarlierObserver();
      return;
    }
    const html = `
      <button type="button" class="load-earlier-btn" onclick="KgAgent.loadEarlierMessages()">
        <i class="bi bi-arrow-up-circle"></i> Load ${Math.min(LOAD_MORE_BATCH, _visibleStartIndex)} earlier (${_visibleStartIndex} hidden)
      </button>
      ${_visibleStartIndex > LOAD_MORE_BATCH ? `<button type="button" class="load-earlier-all-btn" onclick="KgAgent.loadEarlierMessages(0)">Load all</button>` : ''}
    `;
    if (!wrap) {
      wrap = document.createElement('div');
      wrap.id = 'loadEarlierWrap';
      wrap.className = 'load-earlier-wrap';
      wrap.innerHTML = html;
      const wel = document.getElementById('welcomeState');
      if (wel && wel.nextSibling) conv.insertBefore(wrap, wel.nextSibling);
      else conv.prepend(wrap);
      setupEarlierObserver(conv);
    } else {
      wrap.innerHTML = html;
    }
  }

  function loadEarlierMessages(targetStartIdx = null) {
    if (_visibleStartIndex <= 0) return;
    const conv = document.getElementById('chatWindow');
    const newStart = targetStartIdx !== null ? Math.max(0, targetStartIdx) : Math.max(0, _visibleStartIndex - LOAD_MORE_BATCH);
    if (newStart >= _visibleStartIndex) return;
    const prevH = conv.scrollHeight;
    const prevTop = conv.scrollTop;
    const frag = document.createDocumentFragment();
    for (let i = newStart; i < _visibleStartIndex; i++) {
      const node = createMessageNode(_conversation[i], i);
      if (node) frag.appendChild(node);
    }
    const wrap = document.getElementById('loadEarlierWrap');
    if (wrap && wrap.nextSibling) conv.insertBefore(frag, wrap.nextSibling);
    else conv.appendChild(frag);
    _visibleStartIndex = newStart;
    renderLoadEarlierBar(conv);
    conv.scrollTop = prevTop + (conv.scrollHeight - prevH);
  }

  function createMessageNode(msg, convIdx) {
    if (!msg) return null;
    if (msg.role === 'user') return buildUserMsgNode(msg, convIdx);
    if (msg.role === 'tool') return buildToolMsgNode(msg, convIdx);
    return buildAiMsgNode(msg, convIdx);
  }

  function redrawConversation(resetWindow = true) {
    const conv = document.getElementById('chatWindow');
    disconnectEarlierObserver();
    _scrollReadyForObs = false;
    [...conv.children].forEach(el => { if (el.id !== 'welcomeState') el.remove(); });

    const wel = document.getElementById('welcomeState');
    if (_conversation.length === 0) {
      _visibleStartIndex = 0;
      if (wel) wel.style.display = 'flex';
    } else {
      if (wel) wel.style.display = 'none';
      _visibleStartIndex = resetWindow
        ? Math.max(0, _conversation.length - INITIAL_VISIBLE_MSGS)
        : Math.max(0, Math.min(_visibleStartIndex, _conversation.length - 1));
      renderLoadEarlierBar(conv);
      const frag = document.createDocumentFragment();
      for (let i = _visibleStartIndex; i < _conversation.length; i++) {
        const node = createMessageNode(_conversation[i], i);
        if (node) frag.appendChild(node);
      }
      conv.appendChild(frag);
    }
    conv.scrollTop = conv.scrollHeight;
    setTimeout(() => { _scrollReadyForObs = true; }, 120);
    renderAgentPlan();
    _lastSeenMsgCount = _conversation.length;
  }

  function appendIncrementalMessages(newConv) {
    const conv = document.getElementById('chatWindow');
    const wasNearBottom = (conv.scrollHeight - conv.scrollTop - conv.clientHeight) < 180;
    const loadingBubble = conv.querySelector('.msg-loading');
    const startIdx = _conversation.length;
    _conversation = newConv;

    let sawToolResult = false;
    const frag = document.createDocumentFragment();
    for (let i = startIdx; i < _conversation.length; i++) {
      if (_conversation[i].role === 'tool') sawToolResult = true;
      const node = createMessageNode(_conversation[i], i);
      if (node) frag.appendChild(node);
    }
    if (loadingBubble) conv.insertBefore(frag, loadingBubble);
    else conv.appendChild(frag);
    if (wasNearBottom) conv.scrollTop = conv.scrollHeight;
    renderAgentPlan();
    if (sawToolResult) loadKgTree();
    _lastSeenMsgCount = _conversation.length;
  }

  function getActionHtml(msg) {
    if (!msg.id) return '';
    return `
      <span class="msg-actions">
        <button onclick="KgAgent.copyMsg(this)" data-content="${escAttr(msg.content || '')}" class="msg-action-btn" title="Copy"><i class="bi bi-clipboard"></i></button>
        ${msg.role === 'user' ? `<button onclick="KgAgent.retryMessage('${msg.id}')" class="msg-action-btn" title="Regenerate / Retry"><i class="bi bi-arrow-clockwise"></i></button>` : ''}
        <button onclick="KgAgent.branchChat('${msg.id}')" class="msg-action-btn" title="Branch from here"><i class="bi bi-diagram-2"></i></button>
        <button onclick="KgAgent.deleteMsg('${msg.id}')" class="msg-action-btn delete-btn" title="Delete"><i class="bi bi-trash"></i></button>
      </span>
    `;
  }

  function buildUserMsgNode(msg, convIdx) {
    const node = document.createElement('div');
    node.className = 'msg msg-user';
    if (convIdx !== undefined) node.setAttribute('data-conv-idx', String(convIdx));
    node.innerHTML = `
      <div class="msg-avatar">U</div>
      <div class="msg-bubble">
        <div class="msg-bubble-meta">
          <span class="msg-timestamp">${formatTime(msg.ts)}</span>
          ${getActionHtml(msg)}
        </div>
        <div>${renderMarkdownLite(msg.content || '', true)}</div>
      </div>
    `;
    return node;
  }

  function renderUserMsg(msg, convIdx) {
    const conv = document.getElementById('chatWindow');
    const node = buildUserMsgNode(msg, convIdx);
    conv.appendChild(node);
    conv.scrollTop = conv.scrollHeight;
    return node;
  }

  function buildAiMsgNode(msg, convIdx) {
    const node = document.createElement('div');
    node.className = 'msg msg-ai';
    if (convIdx !== undefined) node.setAttribute('data-conv-idx', String(convIdx));
    const hasProse = !!(msg.content && msg.content.trim() !== '');

    let toolCallsHtml = '';
    if (Array.isArray(msg.tool_calls) && msg.tool_calls.length > 0) {
      toolCallsHtml = `<div class="tool-calls-list">` + msg.tool_calls.map(tc => {
        const fnName = tc.function?.name || 'tool';
        let prettyArgs = tc.function?.arguments || '{}';
        try { prettyArgs = JSON.stringify(JSON.parse(prettyArgs), null, 2); } catch (e) {}
        return `
          <details class="tool-card">
            <summary>
              <i class="bi bi-lightning-charge-fill" style="color:var(--purple);"></i>
              <span>Calling <span class="tool-card-name">${escHtml(fnName)}</span></span>
              <span class="tool-card-status ok">call</span>
            </summary>
            <div class="tool-card-body">${escHtml(prettyArgs)}</div>
          </details>
        `;
      }).join('') + `</div>`;
    }

    let opsHtml = '';
    if (msg.operations_log) {
      opsHtml = `
        <div class="ops-pill" onclick="this.classList.toggle('open')">
          <i class="bi bi-terminal"></i> Legacy Operations Log (tap to inspect)
          <div class="ops-details">${escHtml(msg.operations_log)}</div>
        </div>
      `;
    }

    node.innerHTML = `
      <div class="msg-avatar">AI</div>
      <div class="msg-bubble">
        <div class="msg-bubble-meta">
          <span class="msg-protocol-badge">${msg.tool_calls && msg.tool_calls.length ? 'Agent Step' : 'KG Agent'}</span>
          <span class="msg-timestamp">${formatTime(msg.ts)}</span>
          ${getActionHtml(msg)}
        </div>
        ${hasProse ? `<div>${renderMarkdownLite(msg.content, false)}</div>` : ''}
        ${toolCallsHtml}
        ${opsHtml}
      </div>
    `;
    return node;
  }

  function buildToolMsgNode(msg, convIdx) {
    const node = document.createElement('div');
    node.className = 'msg msg-tool';
    if (convIdx !== undefined) node.setAttribute('data-conv-idx', String(convIdx));

    let parsed = null;
    try { parsed = JSON.parse(msg.content || '{}'); } catch (e) {}
    const isOk = parsed ? (parsed.ok !== false && (!parsed.result || parsed.result.ok !== false)) : true;
    const prettyOut = parsed ? JSON.stringify(parsed, null, 2) : (msg.content || '');
    const tName = msg.tool_name || 'tool';

    const dlItem = parsed ? (parsed.download_item || (parsed.result && parsed.result.download_item) || null) : null;
    let dlHtml = '';
    if (dlItem && (dlItem.url || dlItem.post_payload)) {
      const metaStr = [dlItem.filename || '', typeof dlItem.size_bytes === 'number' ? formatBytes(dlItem.size_bytes) : (dlItem.persisted === false ? 'On-the-fly' : '')].filter(Boolean).join(' • ');
      dlHtml = `
        <div class="dl-card">
          <div class="dl-card-icon"><i class="bi bi-file-earmark-arrow-down"></i></div>
          <div class="dl-card-info">
            <div class="dl-card-title">${escHtml(dlItem.label || dlItem.filename || 'File Download')}</div>
            <div class="dl-card-meta">${escHtml(metaStr)}</div>
          </div>
          <button type="button" class="dl-card-btn" data-url="${escAttr(dlItem.url || '')}" data-payload="${escAttr(JSON.stringify(dlItem.post_payload || null))}" data-filename="${escAttr(dlItem.filename || 'download')}" onclick="KgAgent.triggerDownload(this)"><i class="bi bi-download"></i> Download</button>
        </div>
      `;
    }

    const graphItem = parsed ? (parsed.graph_item || (parsed.result && parsed.result.graph_item) || null) : null;
    let graphHtml = '';
    if (graphItem && graphItem.url) {
      const gMeta = [(graphItem.graph || 'kg').toUpperCase() + ' #' + graphItem.node_id, graphItem.node_type || '', (graphItem.hops || 1) + (Number(graphItem.hops || 1) === 1 ? ' hop' : ' hops')].filter(Boolean).join(' • ');
      graphHtml = `
        <div class="dl-card graph-card">
          <div class="dl-card-icon"><i class="bi bi-diagram-3-fill"></i></div>
          <div class="dl-card-info">
            <div class="dl-card-title">${escHtml(graphItem.label || ('Node #' + graphItem.node_id))}</div>
            <div class="dl-card-meta">${escHtml(gMeta)}</div>
          </div>
          <button type="button" class="dl-card-btn" data-url="${escAttr(graphItem.url)}" data-title="${escAttr(graphItem.label || ('Mini Graph #' + graphItem.node_id))}" onclick="KgAgent.openMiniGraphCard(this)"><i class="bi bi-diagram-2-fill"></i> Open Graph</button>
        </div>
      `;
    }

    node.innerHTML = `
      <div class="msg-avatar"><i class="bi bi-wrench-adjustable"></i></div>
      <div style="flex:1; max-width:calc(100% - 56px);">
        <details class="tool-card">
          <summary>
            <i class="bi ${isOk ? 'bi-check-circle-fill' : 'bi-exclamation-triangle-fill'}" style="color:${isOk ? 'var(--green)' : 'var(--red)'};"></i>
            <span>Result: <span class="tool-card-name">${escHtml(tName)}</span></span>
            <span class="tool-card-status ${isOk ? 'ok' : 'err'}">${isOk ? 'ok' : 'error'}</span>
          </summary>
          <div class="tool-card-body">${escHtml(prettyOut)}</div>
        </details>
        ${dlHtml}
        ${graphHtml}
      </div>
    `;
    return node;
  }

  function renderMarkdownLite(text, isUser) {
    let html = escHtml(text);
    if (isUser) {
      html = html.replace(/=== FILE: (.*?) ===[\s\S]*?====================/g, '<div class="file-chip" style="margin:4px 0;"><i class="bi bi-file-text"></i> $1 (attached)</div>');
    }
    const codeBlocks = [];
    html = html.replace(/```([\s\S]*?)```/g, (m, p1) => {
      const ph = `__CODEBLOCK_${codeBlocks.length}__`;
      codeBlocks.push(p1);
      return ph;
    });
    html = html.replace(/`([^`\n]+)`/g, '<code style="background:var(--bg);padding:2px 4px;border-radius:4px;">$1</code>');
    html = html.replace(/\*\*([^*]+)\*\*/g, '<strong style="color:var(--text-bright)">$1</strong>');
    if (!isUser) {
      html = html.replace(/^(#{1,6})\s+(.+)$/gm, '<div style="font-family:var(--mono);color:var(--purple);margin:10px 0 6px;font-weight:bold;">$2</div>');
      html = html.replace(/^[•\-]\s+(.+)$/gm, '<div style="margin-left:10px;border-left:2px solid var(--purple);padding-left:8px;">$1</div>');
    }
    html = html.replace(/\n/g, '<br>');
    html = html.replace(/__CODEBLOCK_(\d+)__/g, (m, idx) =>
      `<div class="code-block-wrapper"><button class="code-copy-btn" onclick="KgAgent.copyCode(this)"><i class="bi bi-clipboard"></i> Copy</button><pre><code>${codeBlocks[idx]}</code></pre></div>`
    );
    return html;
  }

  function addLoadingBubble() {
    let node = document.querySelector('.msg-loading');
    if (node) return node;
    const conv = document.getElementById('chatWindow');
    node = document.createElement('div');
    node.className = 'msg msg-ai msg-loading';
    node.innerHTML = `
      <div class="msg-avatar">AI</div>
      <div class="msg-bubble">
        <div class="typing"><span></span><span></span><span></span></div>
        <button class="bubble-stop-btn" onclick="KgAgent.stopWaiting()"><i class="bi bi-x-circle"></i> Stop</button>
      </div>
    `;
    conv.appendChild(node);
    conv.scrollTop = conv.scrollHeight;
    return node;
  }

  // ── Sessions Management ────────────────────────────────────────────────
  async function loadSessions(page = null) {
    const p = page || _sessionsPg.page || 1;
    try {
      const data = await api({ action: 'list_sessions', page: p, limit: _sessionsPg.limit }, 'GET');
      _sessions = data.sessions || [];
      _sessionsPg = { page: data.page || p, limit: data.limit || _sessionsPg.limit, total_pages: data.total_pages || 1 };
      renderSessionsList();
    } catch (e) {}
  }

  function renderSessionsList() {
    const list = document.getElementById('sessionsList');
    if (!_sessions.length) {
      list.innerHTML = '<div style="text-align:center;padding:20px;color:var(--text-dim);font-family:var(--mono);font-size:0.75rem;">No past KG sessions</div>';
      renderSessionsPager();
      return;
    }
    list.innerHTML = _sessions.map(s => `
      <div class="list-item ${s.id === _sessionId ? 'active' : ''}" onclick="KgAgent.loadSession('${s.id}')">
        <div class="item-meta">${new Date(s.updated_at).toLocaleDateString()}</div>
        <div class="item-title">${escHtml(s.title || 'KG Session')}</div>
        <button class="item-btn" style="right:50px;" onclick="KgAgent.cloneSession(event, '${s.id}')" title="Clone"><i class="bi bi-copy"></i></button>
        <button class="item-btn" style="right:28px;" onclick="KgAgent.openRenameSessionModal(event, '${s.id}')" title="Rename"><i class="bi bi-pencil"></i></button>
        <button class="item-btn del" style="right:6px;" onclick="KgAgent.deleteSession(event, '${s.id}')" title="Delete"><i class="bi bi-trash"></i></button>
      </div>
    `).join('');
    renderSessionsPager();
  }

  function renderSessionsPager() {
    const bar = document.getElementById('sessionsListPager');
    if (!bar) return;
    bar.style.display = _sessionsPg.total_pages > 1 ? 'flex' : 'none';
    document.getElementById('sessionsListPagerInput').value = _sessionsPg.page;
    document.getElementById('sessionsListPagerTotal').textContent = _sessionsPg.total_pages;
    document.getElementById('sessionsListPagerPrev').disabled = _sessionsPg.page <= 1;
    document.getElementById('sessionsListPagerNext').disabled = _sessionsPg.page >= _sessionsPg.total_pages;
  }

  function openRenameSessionModal(e, id) {
    e.stopPropagation();
    const s = _sessions.find(x => String(x.id) === String(id));
    document.getElementById('renameSessionId').value = id || '';
    document.getElementById('renameSessionTitle').value = s ? s.title : (_sessionTitle || '');
    document.getElementById('renameSessionModal').classList.add('open');
  }

  async function saveRenameSession() {
    const id = document.getElementById('renameSessionId').value;
    const title = document.getElementById('renameSessionTitle').value.trim();
    if (!id || !title) return;
    try {
      await api({ action: 'rename_session', session_id: id, title });
      if (_sessionId === id) _sessionTitle = title;
      syncAgentModeUI();
      closeModal('renameSessionModal');
      await loadSessions(_sessionsPg.page);
      toast('Session renamed', 'success');
    } catch (e) { toast(e.message, 'error'); }
  }

  async function loadSession(id, silent = false) {
    if (!silent && id === _sessionId && _conversation.length > 0) return;
    try {
      const data = await api({ action: 'load_chat', session_id: id }, 'GET');

      if (data.data_state) {
        renderWorkingSet(data.data_state.session_nodes);
        renderReservations(data.data_state.reservations);
      }

      if (silent && _sessionId === id && Array.isArray(data.chat)) {
        const planChanged = JSON.stringify(data.plan || null) !== JSON.stringify(_plan || null);
        if (data.chat.length === _conversation.length && !planChanged && data.is_generating) {
          return;
        }
        if (data.chat.length > _conversation.length &&
            (_conversation.length === 0 || (data.chat[0]?.id === _conversation[0]?.id))) {
          _plan = data.plan || null;
          appendIncrementalMessages(data.chat);
          if (data.is_generating) addLoadingBubble();
          else stopWaitingLocal();
          return;
        }
      }

      _sessionId = id;
      const sess = _sessions.find(x => x.id === id);
      _sessionTitle = sess ? sess.title : 'Loaded KG Session';
      _conversation = data.chat || [];
      _plan = data.plan || null;

      if (data.settings) {
        _settings = Object.assign(_settings, data.settings);
        ensureModelOption(_settings.model || 'openai');
        document.getElementById('setLore').value = _settings.lore || '';
      }
      syncAgentModeUI();
      redrawConversation(!silent);
      renderSessionsList();

      const isActivelyGenerating = !!data.is_generating;
      const lastMsg = _conversation[_conversation.length - 1];
      const isRecent = lastMsg && (Date.now() - (lastMsg.ts || 0) < 30 * 60 * 1000);

      if (_isPolling && silent) {
        if (isActivelyGenerating) addLoadingBubble();
        else stopWaitingLocal();
      } else if (!silent) {
        closeFlyouts();
        if (isActivelyGenerating && isRecent) {
          addLoadingBubble();
          _isLoading = true;
          setMainButtonLoading(true);
          startPolling(_sessionId);
        } else {
          stopWaitingLocal();
        }
        toast('Session loaded', 'info', 1600);
      }
    } catch (e) {
      if (!silent) toast('Error: ' + e.message, 'error');
    }
  }

  async function deleteSession(e, id) {
    e.stopPropagation();
    if (!confirm('Delete this KG session?')) return;
    try {
      await api({ action: 'delete_session', session_id: id });
      _sessions = _sessions.filter(x => x.id !== id);
      if (_sessionId === id) newSession(true);
      else renderSessionsList();
      toast('Session deleted', 'success');
    } catch (e) { toast(e.message, 'error'); }
  }

  async function cloneSession(e, sessionId) {
    if (e) e.stopPropagation();
    const targetId = sessionId || _sessionId;
    if (!targetId) return;
    try {
      let msgs = _conversation;
      if (targetId !== _sessionId || !msgs.length) {
        const loaded = await api({ action: 'load_chat', session_id: targetId }, 'GET');
        msgs = loaded.chat || [];
      }
      if (!msgs.length) { toast('Cannot clone an empty session', 'error'); return; }
      const lastMsg = msgs[msgs.length - 1];
      const r = await api({ action: 'branch_chat', old_session_id: targetId, msg_id: lastMsg.id });
      toast('Session cloned!', 'success');
      await loadSessions(1);
      if (r.new_session_id) await loadSession(r.new_session_id);
    } catch (e) { toast('Clone failed: ' + e.message, 'error'); }
  }

  async function branchChat(msgId) {
    if (!confirm('Branch a new KG session from this message?')) return;
    try {
      const r = await api({ action: 'branch_chat', old_session_id: _sessionId, msg_id: msgId });
      toast('Session branched!', 'success');
      await loadSessions(1);
      if (r.new_session_id) await loadSession(r.new_session_id);
    } catch (e) { toast('Error: ' + e.message, 'error'); }
  }

  async function deleteMsg(msgId) {
    if (!confirm('Delete this message?')) return;
    try {
      await api({ action: 'delete_msg', session_id: _sessionId, msg_id: msgId });
      _conversation = _conversation.filter(m => String(m.id) !== String(msgId));
      stopWaitingLocal();
      redrawConversation(false);
      toast('Message deleted', 'info');
    } catch (e) { toast(e.message, 'error'); }
  }

  function newSession(force = false) {
    if (!force && _conversation.length > 0 && !confirm('Start a new KG Agent session?')) return;
    stopWaitingLocal();
    _conversation = [];
    _visibleStartIndex = 0;
    _plan = null;
    _sessionId = generateUUID();
    _sessionTitle = 'New KG Session';
    syncAgentModeUI();
    redrawConversation(true);
    renderWorkingSet([]);
    renderSessionsList();
    toast('New KG session started', 'info');
  }

  async function downloadChat() {
    if (_conversation.length === 0) { toast('Chat is empty', 'error'); return; }
    try {
      const data = await api({ action: 'export_chat', session_id: _sessionId }, 'GET');
      const blob = new Blob([data.export_text], { type: 'text/plain;charset=utf-8' });
      const url = URL.createObjectURL(blob);
      const a = document.createElement('a');
      a.href = url;
      a.download = `kg_agent_${_sessionId}.txt`;
      a.click();
      setTimeout(() => URL.revokeObjectURL(url), 1500);
      toast('Chat downloaded', 'success');
    } catch (e) { toast(e.message, 'error'); }
  }

  async function triggerDownload(btn) {
    const url = btn.getAttribute('data-url');
    const payloadRaw = btn.getAttribute('data-payload');
    const filename = btn.getAttribute('data-filename') || 'download';
    const origHtml = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '<i class="bi bi-hourglass-split"></i> Downloading...';
    try {
      let res;
      if (payloadRaw && payloadRaw !== 'null') {
        res = await fetch('/chatty_download.php', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: payloadRaw });
      } else if (url) {
        res = await fetch(url, { method: 'GET' });
      } else throw new Error('No download source.');
      if (!res.ok) throw new Error(await res.text() || ('HTTP ' + res.status));
      const blob = await res.blob();
      const blobUrl = URL.createObjectURL(blob);
      const a = document.createElement('a');
      a.style.display = 'none'; a.href = blobUrl; a.download = filename;
      document.body.appendChild(a); a.click();
      setTimeout(() => { URL.revokeObjectURL(blobUrl); a.remove(); }, 2000);
      toast('Download complete: ' + filename, 'success');
    } catch (e) {
      toast('Download failed: ' + e.message, 'error');
    } finally {
      btn.disabled = false; btn.innerHTML = origHtml;
    }
  }

  // ── Attachments & Utilities ────────────────────────────────────────────
  function attachFile(file) {
    if (file.size > 5 * 1024 * 1024) { toast(`File ${file.name} exceeds 5MB.`, 'error'); return; }
    const reader = new FileReader();
    reader.onload = e => { _attachedFiles.push({ name: file.name, content: e.target.result }); renderAttachedFiles(); };
    reader.readAsText(file);
  }

  function renderAttachedFiles() {
    const c = document.getElementById('attachedFilesContainer');
    if (!_attachedFiles.length) { c.style.display = 'none'; return; }
    c.style.display = 'flex';
    c.innerHTML = _attachedFiles.map((f, i) => `<div class="file-chip"><i class="bi bi-file-text"></i> ${escHtml(f.name)}<button onclick="KgAgent.removeFile(${i})"><i class="bi bi-x"></i></button></div>`).join('');
  }

  function removeFile(i) { _attachedFiles.splice(i, 1); renderAttachedFiles(); }

  function toggleFlyout(side) {
    const l = document.getElementById('flyoutLeft');
    const r = document.getElementById('flyoutRight');
    const bd = document.getElementById('flyoutBackdrop');
    const target = side === 'left' ? l : r;
    const other = side === 'left' ? r : l;
    const willOpen = !target.classList.contains('open');
    other.classList.remove('open');
    target.classList.toggle('open', willOpen);
    bd.classList.toggle('visible', willOpen);
  }

  function closeFlyouts() {
    document.getElementById('flyoutLeft').classList.remove('open');
    document.getElementById('flyoutRight').classList.remove('open');
    document.getElementById('flyoutBackdrop').classList.remove('visible');
  }

  function setLeftTab(tab) {
    document.querySelectorAll('.left-tab').forEach(t => t.classList.toggle('active', t.dataset.ltab === tab));
    document.querySelectorAll('.left-tab-content').forEach(c => c.classList.toggle('active', c.id === `ltab-${tab}`));
  }

  function closeModal(id) { document.getElementById(id).classList.remove('open'); }
  function copyMsg(btn) { navigator.clipboard?.writeText(btn.getAttribute('data-content')).then(() => toast('Copied', 'success', 1500)).catch(() => {}); }
  function copyCode(btn) {
    const code = btn.parentElement.querySelector('code')?.textContent || '';
    navigator.clipboard?.writeText(code).then(() => toast('Code copied', 'success', 1500)).catch(() => {});
  }
  function formatTime(ts) { return new Date(ts).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }); }
  function formatBytes(b) { return b < 1024 ? b + ' B' : (b < 1048576 ? (b / 1024).toFixed(1) + ' KB' : (b / 1048576).toFixed(1) + ' MB'); }
  function escHtml(s) { if (s === null || s === undefined) return ''; const d = document.createElement('div'); d.textContent = String(s); return d.innerHTML; }
  function escAttr(s) { return escHtml(s).replace(/"/g, '&quot;').replace(/'/g, '&#39;'); }
  function autoResizeTextarea(el) { el.style.height = 'auto'; el.style.height = Math.min(el.scrollHeight, 180) + 'px'; }

  function toast(msg, type = 'info', duration = 2600) {
    const el = document.createElement('div');
    el.className = `toast ${type}`;
    el.textContent = msg;
    el.onclick = () => el.remove();
    document.getElementById('toastContainer').appendChild(el);
    setTimeout(() => el.remove(), duration);
  }

  // ── Init ───────────────────────────────────────────────────────────────
  async function init() {
    await populateModelSelect();
    await loadToolsCatalog();
    await loadKgTree();

    try {
      const data = await api({ action: 'load_state' }, 'GET');
      if (data.success) {
        if (data.session_id) _sessionId = data.session_id;
        _sessions = data.sessions || [];
        const cur = _sessions.find(s => s.id === _sessionId);
        _sessionTitle = cur ? cur.title : 'New KG Session';

        if (data.settings) {
          _settings = Object.assign(_settings, data.settings);
          ensureModelOption(_settings.model || 'openai');
          document.getElementById('setLore').value = _settings.lore || '';
        }
        syncAgentModeUI();

        if (data.data_state) {
          renderWorkingSet(data.data_state.session_nodes);
          renderReservations(data.data_state.reservations);
        }

        _plan = data.plan || null;
        renderAgentPlan();

        if (Array.isArray(data.chat) && data.chat.length > 0) {
          _conversation = data.chat;
          redrawConversation(true);
          const isActivelyGenerating = !!data.is_generating;
          const lastMsg = _conversation[_conversation.length - 1];
          const isRecent = lastMsg && (Date.now() - (lastMsg.ts || 0) < 30 * 60 * 1000);
          if (isActivelyGenerating && isRecent) {
            addLoadingBubble();
            _isLoading = true;
            setMainButtonLoading(true);
            startPolling(_sessionId);
          }
        }
      }
      await loadSessions(1);
    } catch (e) { console.error('KG Agent init error:', e); }

    document.getElementById('sessionsListPagerPrev').addEventListener('click', () => { if (_sessionsPg.page > 1) loadSessions(_sessionsPg.page - 1); });
    document.getElementById('sessionsListPagerNext').addEventListener('click', () => { if (_sessionsPg.page < _sessionsPg.total_pages) loadSessions(_sessionsPg.page + 1); });
    document.getElementById('sessionsListPagerInput').addEventListener('change', e => {
      let p = parseInt(e.target.value, 10) || 1;
      p = Math.max(1, Math.min(_sessionsPg.total_pages, p));
      loadSessions(p);
    });

    document.querySelectorAll('.left-tab').forEach(btn => btn.addEventListener('click', () => setLeftTab(btn.dataset.ltab)));

    const chatInput = document.getElementById('chatInput');
    chatInput.addEventListener('input', () => autoResizeTextarea(chatInput));
    chatInput.addEventListener('keydown', e => {
      if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) { e.preventDefault(); handleSendOrStop(); }
    });

    document.getElementById('fileInput').addEventListener('change', e => {
      for (const f of e.target.files) attachFile(f);
      e.target.value = '';
    });

    document.querySelectorAll('.modal-overlay').forEach(ov => {
      ov.addEventListener('click', e => {
        if (e.target === ov) {
          if (ov.id === 'kgDetailsModal' || ov.id === 'miniGraphModal') closeIframeModal(ov.id);
          else ov.classList.remove('open');
        }
      });
    });

    document.addEventListener('keydown', e => {
      if (e.key === 'Escape') {
        closeFlyouts();
        document.querySelectorAll('.modal-overlay.open').forEach(m => {
          if (m.id === 'kgDetailsModal' || m.id === 'miniGraphModal') closeIframeModal(m.id);
          else m.classList.remove('open');
        });
      }
    });
  }

  return {
    init, handleSendOrStop, stopWaiting, retryMessage,
    toggleFlyout, closeFlyouts, openSettingsFlyout,
    quickToggleAgentMode, onSettingLiveChange, saveSettings,
    newSession, loadSession, deleteSession, cloneSession, branchChat, deleteMsg,
    openRenameSessionModal, saveRenameSession, downloadChat, triggerDownload,
    removeFile, copyMsg, copyCode, closeModal, loadEarlierMessages,
    loadKgTree, filterKgTree, toggleFolder, linkNode, unlinkNode,
    openEntityDetails, openMiniGraph, openMiniGraphCard, closeIframeModal,
    openToolsModal, showToolsListView, renderToolsList, toggleTool, deleteTool,
    seedDefaultTools, openToolEditor, onToolTypeChange, syncTypeConfigToJson,
    insertToolParamPreset, validateToolJsonFields, saveToolForm, deleteCurrentTool,
    escHtml
  };
})();

document.addEventListener('DOMContentLoaded', () => KgAgent.init());
</script>

<?php // echo $eruda ?? ''; ?>

</body>
</html>
