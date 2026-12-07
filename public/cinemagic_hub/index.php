<?php
/**
 * SAGE Cinemagic Hub — Magazine Series Dashboard
 * public/cinemagic_hub/index.php
 */
session_start();
require_once __DIR__ . '/../bootstrap.php';
require_once PROJECT_ROOT . '/src/CinemagicHub/CinemagicHubManager.php';

use App\CinemagicHub\CinemagicHubManager;

$hub = new CinemagicHubManager($pdo);
?>
<!DOCTYPE html>
<html lang="en" data-theme="dark">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Cinemagic Magazine Hub · SAGE AI</title>
<script>
(function(){
    try { var t=localStorage.getItem('spw_theme'); if(t) document.documentElement.setAttribute('data-theme',t); } catch(e){}
})();
</script>
<style>
@import url('https://fonts.googleapis.com/css2?family=Space+Mono:ital,wght@0,400;0,700;1,400&family=Syne:wght@400;600;700;800&family=DM+Sans:ital,opsz,wght@0,9..40,300;0,9..40,400;0,9..40,500;1,9..40,300&display=swap');

:root {
    --bg-void:    #08080a;
    --bg-base:    #0d0d11;
    --bg-raised:  #131318;
    --bg-float:   #1a1a22;
    --bg-hover:   #1f1f28;
    --border:     rgba(255,255,255,0.06);
    --border-mid: rgba(255,255,255,0.10);
    --amber:      #f59e0b;
    --amber-dim:  #92400e;
    --amber-glow: rgba(245,158,11,0.12);
    --green:  #22c55e;
    --purple: #a855f7;
    --red:    #ef4444;
    --blue:   #3b82f6;
    --text-bright: #f0f0f4;
    --text-body:   #b0b0be;
    --text-muted:  #6b6b80;
    --text-dim:    #3a3a4e;
    --font-mono:    'Space Mono', monospace;
    --font-display: 'Syne', sans-serif;
    --font-body:    'DM Sans', sans-serif;
    --radius-sm: 4px; --radius: 8px; --radius-lg: 12px;
}
[data-theme="light"] {
    --bg-void:    #f4f4f6; --bg-base: #ffffff; --bg-raised: #f9f9fb;
    --bg-float:   #ffffff; --bg-hover: #f0f0f5;
    --border:     rgba(0,0,0,0.07); --border-mid: rgba(0,0,0,0.12);
    --text-bright: #0d0d14; --text-body: #3a3a50;
    --text-muted:  #7878a0; --text-dim: #c0c0d0;
    --amber-glow:  rgba(245,158,11,0.08);
}

*, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
html { font-size: 14px; }
html, body { touch-action: manipulation; }
body { font-family: var(--font-body); background: var(--bg-void); color: var(--text-body); min-height: 100vh; line-height: 1.6; overflow-x:hidden;}
input:not([type="checkbox"]):not([type="radio"]), select, textarea { font-size: 16px !important; }

.hub-layout { display: flex; flex-direction: column; height: 100vh; overflow: hidden; }

.topbar { flex-shrink: 0; height: 52px; background: var(--bg-base); border-bottom: 1px solid var(--border); display: flex; align-items: center; padding: 0 16px; gap: 12px; z-index: 100; position:relative; }
.hamburger { display: none; background: transparent; border: none; color: var(--text-bright); width: 32px; height: 32px; align-items: center; justify-content: center; cursor: pointer; padding: 0;}
.hamburger svg { width: 24px; height: 24px; stroke: currentColor; stroke-width: 2; fill: none; }
.topbar-brand { display: flex; align-items: center; gap: 10px; text-decoration: none; }
.brand-icon { width: 28px; height: 28px; background: linear-gradient(135deg, var(--amber), #f97316); border-radius: 6px; display: flex; align-items: center; justify-content: center; flex-shrink: 0;}
.brand-icon svg { width: 16px; height: 16px; fill: #000; }
.brand-text { display: flex; flex-direction: column; }
.brand-name { font-family: var(--font-display); font-weight: 800; font-size: 14px; color: var(--text-bright); line-height:1.1;}
.brand-sub  { font-family: var(--font-mono); font-size: 9px; color: var(--amber); letter-spacing: 0.12em; text-transform: uppercase; }
.topbar-right { margin-left: auto; display: flex; gap: 8px; }

.btn-icon { width: 32px; height: 32px; border-radius: var(--radius); background: transparent; border: 1px solid var(--border); cursor: pointer; display: flex; align-items: center; justify-content: center; color: var(--text-muted); transition: all 0.15s; }
.btn-icon:hover { background: var(--bg-hover); color: var(--text-bright); border-color: var(--border-mid); }
.btn-icon svg { width: 16px; height: 16px; stroke: currentColor; fill: none; stroke-width: 1.5; }
.btn-primary { display: inline-flex; align-items: center; justify-content:center; gap: 6px; padding: 8px 16px; background: var(--amber); color: #000; font-family: var(--font-mono); font-size: 11px; font-weight: 700; text-transform: uppercase; border: none; border-radius: var(--radius); cursor: pointer; transition: 0.15s; text-decoration:none; white-space:nowrap; }
.btn-primary:hover { background: #fbbf24; transform: translateY(-1px); }
.btn-secondary { display: inline-flex; align-items: center; justify-content:center; gap: 6px; padding: 8px 14px; background: var(--bg-raised); color: var(--text-body); font-family: var(--font-mono); font-size: 11px; border: 1px solid var(--border); border-radius: var(--radius); cursor: pointer; transition: 0.15s; text-decoration:none; white-space:nowrap; }
.btn-secondary:hover { border-color: var(--border-mid); color: var(--text-bright); background: var(--bg-hover); }

.content-wrapper { display: flex; flex: 1; overflow: hidden; position: relative; }

.sidebar { width: 280px; background: var(--bg-base); border-right: 1px solid var(--border); display: flex; flex-direction: column; overflow: hidden; flex-shrink:0; z-index: 200; }
.sidebar-overlay { display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.5); backdrop-filter: blur(2px); z-index: 150; opacity: 0; transition: opacity 0.3s; }
.sidebar-top { padding: 14px 16px 8px; flex-shrink: 0; }
.sidebar-label { font-family: var(--font-mono); font-size: 10px; letter-spacing: 0.15em; text-transform: uppercase; color: var(--text-dim); font-weight: 700; margin-bottom: 8px; display:flex; justify-content:space-between; align-items:center; }
.sidebar-series-areas { display: flex; flex-direction: column; flex: 1; min-height: 0; overflow: hidden; }
.sidebar-series-pane { display: flex; flex-direction: column; flex: 1; min-height: 0; overflow: hidden; }
.sidebar-series-pane + .sidebar-series-pane { border-top: 1px solid var(--border); }
.sidebar-pane-hdr { padding: 8px 16px 6px; font-family: var(--font-mono); font-size: 9px; letter-spacing: 0.15em; text-transform: uppercase; color: var(--text-muted); font-weight: 700; display: flex; justify-content: space-between; align-items: center; flex-shrink: 0; background: var(--bg-base); }
.sidebar-pane-list { display: flex; flex-direction: column; overflow-y: auto; flex: 1; min-height: 0; }
.sidebar-series-row { display: flex; align-items: stretch; position: relative; transition: background 0.12s; }
.sidebar-series-row:hover { background: var(--bg-hover); }
.sidebar-series-row.is-active { background: var(--amber-glow); }
.sidebar-series-row.is-active::before { content: ''; position: absolute; left: 0; top: 4px; bottom: 4px; width: 3px; background: var(--amber); border-radius: 0 3px 3px 0; }
.sidebar-series-row .nav-item { flex: 1; min-width: 0; padding: 9px 12px 9px 4px; background: transparent !important; }
.sidebar-series-row .nav-item.active::before { display: none; }
.series-drag-handle { width: 30px; display: flex; align-items: center; justify-content: center; color: var(--text-dim); cursor: grab; touch-action: none; user-select: none; -webkit-user-select: none; flex-shrink: 0; transition: color 0.15s; }
.sidebar-series-row:hover .series-drag-handle, .series-drag-handle:active { color: var(--amber); }
.series-drag-handle:active { cursor: grabbing; }
.series-drag-handle svg { width: 14px; height: 14px; fill: currentColor; pointer-events: none; }
.sidebar-series-row.dragging-placeholder { opacity: 0.22; background: var(--amber-glow); }

.nav-item { display: flex; align-items: center; gap: 9px; padding: 12px 16px; color: var(--text-muted); text-decoration: none; font-size: 13px; border: none; background: none; width: 100%; text-align: left; cursor: pointer; transition: all 0.12s; position: relative; font-family: var(--font-body); border-bottom: 1px solid transparent; }
.nav-item svg { width: 16px; height: 16px; stroke: currentColor; fill: none; stroke-width: 1.5; flex-shrink: 0; }
.nav-item:hover { background: var(--bg-hover); color: var(--text-bright); }
.nav-item.active { color: var(--amber); background: var(--amber-glow); }
.nav-item.active::before { content: ''; position: absolute; left: 0; top: 4px; bottom: 4px; width: 3px; background: var(--amber); border-radius: 0 3px 3px 0; }
.nav-badge { margin-left: auto; font-family: var(--font-mono); font-size: 9px; padding: 2px 6px; background: var(--bg-float); border: 1px solid var(--border); border-radius: 20px; color: var(--text-muted); }
.nav-item.active .nav-badge { background: var(--amber-dim); border-color: var(--amber); color: var(--amber); }

.main-content { flex: 1; overflow-y: auto; padding: 24px; display: flex; flex-direction: column; gap: 24px; position:relative; }
.view { display: none; flex-direction: column; gap: 24px; }
.view.active { display: flex; }

.covers-grid { display: grid; grid-template-columns: repeat(2, 1fr); gap: 16px; }
.cover-card { display: flex; flex-direction: column; background: var(--bg-raised); border: 1px solid var(--border); border-radius: var(--radius-lg); overflow: hidden; text-decoration: none; transition: transform 0.15s, border-color 0.15s; }
.cover-card:hover { transform: translateY(-2px); border-color: var(--amber); box-shadow: 0 8px 24px rgba(0,0,0,0.4); }
.cover-image { width: 100%; aspect-ratio: 2/3; object-fit: cover; background: var(--bg-void); border-bottom: 1px solid var(--border); display: block; color: transparent; }
.cover-title { padding: 12px 8px; font-family: var(--font-display); font-size: 13px; font-weight: 700; color: var(--text-bright); text-align: center; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.cover-footer { display: flex; align-items: center; gap: 3px; padding: 0 6px; height: 44px; }
.cover-footer-title { flex: 1; min-width: 0; font-family: var(--font-display); font-size: 13px; font-weight: 700; color: var(--text-bright); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.cover-action-btn { width: 26px; height: 26px; border-radius: var(--radius-sm); background: var(--bg-float); border: 1px solid var(--border); color: var(--text-muted); display: flex; align-items: center; justify-content: center; cursor: pointer; flex-shrink: 0; padding: 0; transition: all 0.15s; }
.cover-action-btn:hover { background: var(--bg-hover); border-color: var(--border-mid); color: var(--text-bright); }
.cover-action-btn.publish { color: var(--green); border-color: rgba(34,197,94,0.3); }
.cover-action-btn.publish:hover { background: rgba(34,197,94,0.15); border-color: var(--green); }
.cover-action-btn.unpublish { color: var(--amber); border-color: rgba(245,158,11,0.3); }
.cover-action-btn.unpublish:hover { background: rgba(245,158,11,0.15); border-color: var(--amber); }
.cover-action-btn.pause { color: var(--blue); border-color: rgba(59,130,246,0.3); }
.cover-action-btn.pause:hover { background: rgba(59,130,246,0.15); border-color: var(--blue); }
.cover-action-btn.resume { color: var(--amber); border-color: rgba(245,158,11,0.4); background: var(--amber-glow); }
.cover-action-btn.resume:hover { background: rgba(245,158,11,0.22); border-color: var(--amber); }
.cover-paused-badge { position: absolute; top: 8px; right: 8px; z-index: 10; padding: 3px 7px; border-radius: 4px; background: rgba(13,13,17,0.86); border: 1px solid var(--amber); color: var(--amber); font-family: var(--font-mono); font-size: 9px; font-weight: 700; letter-spacing: 0.1em; pointer-events: none; }
.cover-card.is-paused .cover-image { opacity: 0.58; filter: grayscale(25%); }
.cover-action-btn svg { width: 14px; height: 14px; stroke: currentColor; fill: none; stroke-width: 2; }
.cover-media-wrap { position: relative; display: block; }
.cover-drag-handle { position: absolute; top: 8px; left: 8px; z-index: 10; width: 30px; height: 30px; border-radius: 6px; background: rgba(13,13,17,0.78); border: 1px solid rgba(255,255,255,0.16); backdrop-filter: blur(6px); -webkit-backdrop-filter: blur(6px); color: var(--text-bright); display: flex; align-items: center; justify-content: center; cursor: grab; touch-action: none; user-select: none; -webkit-user-select: none; transition: color 0.15s, border-color 0.15s, background 0.15s; }
.cover-drag-handle:hover, .cover-drag-handle:active { color: var(--amber); border-color: var(--amber); background: rgba(13,13,17,0.92); }
.cover-drag-handle:active { cursor: grabbing; }
.cover-drag-handle svg { width: 14px; height: 14px; fill: currentColor; pointer-events: none; }
.cover-card.dragging-placeholder { opacity: 0.22; border-style: dashed; border-color: var(--amber); }
@media (min-width: 600px) {
    .covers-grid { grid-template-columns: repeat(auto-fill, minmax(180px, 1fr)); }
}

.card { background: var(--bg-raised); border: 1px solid var(--border); border-radius: var(--radius-lg); overflow: hidden; }
.card-hdr { display: flex; align-items: center; justify-content: space-between; padding: 16px 20px; border-bottom: 1px solid var(--border); flex-wrap:wrap; gap:12px; }
.card-title { font-family: var(--font-display); font-size: 15px; font-weight: 700; color: var(--text-bright); }
.card-actions { display:flex; gap:8px; flex-wrap:wrap; }
.card-body { padding: 20px; display: flex; flex-direction: column; gap: 16px;}

.form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; }
.form-group { display: flex; flex-direction: column; gap: 6px; }
.form-label { font-family: var(--font-mono); font-size: 10px; letter-spacing: 0.1em; text-transform: uppercase; color: var(--text-muted); }
.form-control { background: var(--bg-float); border: 1px solid var(--border); border-radius: var(--radius); padding: 12px 14px; font-family: var(--font-body); font-size: 16px; color: var(--text-bright); outline: none; transition: 0.15s; resize: vertical; width:100%; box-sizing:border-box;}
.form-control:focus { border-color: var(--amber); }
select.form-control { cursor: pointer; }

/* ── Flat seasons list (original behaviour) ─────────────────────────────── */
.assigned-season { display: flex; justify-content: space-between; align-items: center; padding: 12px 16px; background: var(--bg-float); border: 1px solid var(--border); border-radius: var(--radius); transition: 0.1s; gap:10px; }
.assigned-season:hover { border-color: var(--border-mid); background: var(--bg-hover); }
.assigned-season-title { font-size:14px; font-weight:600; color:var(--text-bright); line-height:1.3; }

/* ── Series Seasons layer ────────────────────────────────────────────────── */
.series-season-block { background: var(--bg-float); border: 1px solid var(--border); border-radius: var(--radius); overflow: hidden; }
.series-season-hdr { display: flex; align-items: center; gap: 10px; padding: 10px 14px; border-bottom: 1px solid var(--border); background: var(--bg-raised); }
.series-season-hdr-title { font-family: var(--font-mono); font-size: 11px; font-weight: 700; color: var(--amber); letter-spacing: 0.08em; text-transform: uppercase; flex: 1; }
.series-season-hdr input.season-title-input { background: transparent; border: none; font-family: var(--font-mono); font-size: 11px; font-weight: 700; color: var(--amber); letter-spacing: 0.08em; text-transform: uppercase; flex: 1; outline: none; min-width: 0; }
.series-season-hdr input.season-title-input:focus { border-bottom: 1px solid var(--amber); }
.series-season-body { padding: 10px 14px; display: flex; flex-direction: column; gap: 6px; min-height: 40px; }
.season-cinemagic-row { display: flex; align-items: center; justify-content: space-between; gap: 8px; padding: 8px 10px; background: var(--bg-raised); border: 1px solid var(--border); border-radius: var(--radius-sm); }
.season-cinemagic-name { font-size: 13px; color: var(--text-bright); flex: 1; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.season-add-row { display: flex; gap: 8px; margin-top: 8px; padding-top: 10px; border-top: 1px solid var(--border); }
.season-empty { font-size: 12px; color: var(--text-muted); font-style: italic; padding: 4px 0; }

/* toggle switch */
.toggle-wrap { display: flex; align-items: center; gap: 10px; }
.toggle-label { font-family: var(--font-mono); font-size: 11px; color: var(--text-muted); }
.toggle-switch { position: relative; display: inline-block; width: 36px; height: 20px; flex-shrink: 0; }
.toggle-switch input { opacity: 0; width: 0; height: 0; }
.toggle-slider { position: absolute; inset: 0; background: var(--bg-float); border: 1px solid var(--border); border-radius: 20px; cursor: pointer; transition: 0.2s; }
.toggle-slider:before { content: ''; position: absolute; width: 14px; height: 14px; left: 2px; top: 2px; background: var(--text-muted); border-radius: 50%; transition: 0.2s; }
input:checked + .toggle-slider { background: var(--amber-glow); border-color: var(--amber); }
input:checked + .toggle-slider:before { background: var(--amber); transform: translateX(16px); }

.sb-picker-backdrop { position: fixed; inset: 0; background: rgba(0,0,0,0.7); z-index: 300000; display: none; align-items: flex-end; justify-content: center; }
.sb-picker-backdrop.active { display: flex; }
#assetPickerBackdrop { z-index: 300010; }
.sb-picker-sheet { width: 100%; max-width: 800px; background: var(--bg-raised); border: 1px solid var(--border); border-bottom: none; border-radius: 14px 14px 0 0; padding: 0 0 max(16px,env(safe-area-inset-bottom)); max-height: 85vh; display: flex; flex-direction: column; box-shadow: 0 -8px 40px rgba(0,0,0,0.6); animation: slideUp 0.22s ease; }
@keyframes slideUp { from { transform: translateY(60px); opacity: 0; } to { transform: translateY(0); opacity: 1; } }
.sb-picker-handle { text-align: center; padding: 10px 0 4px; cursor: pointer; }
.sb-picker-handle-bar { display: inline-block; width: 40px; height: 4px; background: var(--border); border-radius: 2px; }
.sb-picker-header { padding: 6px 16px 10px; display: flex; align-items: center; justify-content: space-between; border-bottom: 1px solid var(--border); flex-shrink: 0; }
.sb-picker-title { font-size: 14px; font-weight: 700; color: var(--text-bright); text-transform: uppercase; letter-spacing: 1px; display: flex; align-items: center; gap: 8px; }
.sb-picker-close { background: transparent; border: 1px solid var(--border); color: var(--text-muted); border-radius: 4px; width: 26px; height: 26px; cursor: pointer; display: flex; align-items: center; justify-content: center; font-size: 14px; }
.sb-picker-close:hover { color: var(--text-bright); border-color: var(--text-bright); }
.sb-picker-filters { padding: 10px 16px; border-bottom: 1px solid var(--border); flex-shrink: 0; display: flex; flex-direction: column; gap: 8px; }

.asset-picker-tabs { display: flex; gap: 4px; background: var(--bg-float); padding: 3px; border-radius: var(--radius); }
.asset-tab { flex: 1; padding: 5px 8px; background: transparent; border: none; border-radius: var(--radius-sm); font-family: var(--font-mono); font-size: 10px; color: var(--text-muted); cursor: pointer; transition: all 0.15s; letter-spacing: 0.06em; }
.asset-tab.active { background: var(--bg-raised); color: var(--amber); }

.container-list { display: flex; flex-direction: column; gap: 4px; overflow-y: auto; max-height: 150px; margin-top: 8px; border-top: 1px solid var(--border); padding-top: 8px; }
.container-item { padding: 6px 10px; border-radius: 4px; border: 1px solid transparent; background: var(--bg-float); cursor: pointer; transition: 0.15s; }
.container-item:hover { background: var(--bg-hover); border-color: var(--border); }
.container-item.active { background: var(--amber-glow); border-color: var(--amber); }
.container-item-name { font-size: 12px; font-weight: 600; color: var(--text-bright); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.container-item-meta { font-size: 10px; color: var(--text-muted); display: flex; justify-content: space-between; margin-top: 2px; }

.picker-grid-frames { display: grid; grid-template-columns: repeat(auto-fill, minmax(100px, 1fr)); gap: 8px; padding: 10px; overflow-y: auto; flex: 1; }
.picker-grid-frames .f-card { min-height:120px; aspect-ratio: 1; border: 2px solid var(--border); border-radius: 4px; overflow: hidden; position: relative; cursor: pointer; transition: 0.15s; background: var(--bg-void); }
.picker-grid-frames .f-card:hover { border-color: var(--amber); }
.picker-grid-frames .f-card.selected { border-color: var(--amber); box-shadow: 0 0 0 1px var(--amber); }
.picker-grid-frames .f-card img { width: 100%; height: 100%; object-fit: cover; }
.picker-grid-frames .f-label { position: absolute; bottom: 0; left: 0; right: 0; background: rgba(0,0,0,0.7); font-size: 10px; padding: 2px 4px; text-align: center; color: #fff; font-family: var(--font-mono); pointer-events: none; }
.asset-check { position: absolute; top: 5px; left: 5px; width: 16px; height: 16px; background: var(--amber); border-radius: 50%; display: none; align-items: center; justify-content: center; z-index: 5; }
.f-card.selected .asset-check { display: flex; }
.asset-check svg { width: 10px; height: 10px; stroke: #000; fill: none; stroke-width: 2.5; }

.spinner { width: 20px; height: 20px; border: 2px solid var(--border); border-top-color: var(--amber); border-radius: 50%; animation: spin 0.6s linear infinite; margin: 20px auto; }
@keyframes spin { to { transform: rotate(360deg); } }

.cli-log-box { background: #050608; border: 1px solid var(--border-mid); border-radius: var(--radius); padding: 12px 14px; font-family: var(--font-mono); font-size: 11px; line-height: 1.55; height: 46vh; min-height: 220px; overflow-y: auto; color: #9ca3af; white-space: pre-wrap; word-break: break-word; }
.cli-line-header { color: var(--amber); font-weight: 700; margin-top: 6px; }
.cli-line-header:first-child { margin-top: 0; }
.cli-line-success { color: var(--green); font-weight: 700; margin-top: 6px; }
.cli-line-error { color: var(--red); font-weight: 700; margin-top: 4px; }
.cli-line-info { color: #9ca3af; }
#rolloutStatusModalBackdrop { z-index: 300020; }
#toast-container { position: fixed; bottom: 20px; right: 20px; z-index: 9999; display: flex; flex-direction: column; gap: 8px; }
.toast { background: var(--bg-float); border: 1px solid var(--border-mid); border-radius: var(--radius); padding: 12px 20px; font-size: 13px; color: var(--text-bright); box-shadow: 0 10px 30px rgba(0,0,0,0.5); animation: slideIn 0.2s ease; }
.toast.success { border-left: 3px solid var(--green); }
.toast.error   { border-left: 3px solid var(--red); }
@keyframes slideIn { from { transform: translateX(100%); opacity: 0; } to { transform: translateX(0); opacity: 1; } }

/* PDF Export view */
.pdf-job-row { display:flex; align-items:center; gap:12px; padding:12px 16px; background:var(--bg-float); border:1px solid var(--border); border-radius:var(--radius); flex-wrap:wrap; }
.pdf-job-row + .pdf-job-row { margin-top:6px; }
.pdf-status-badge { font-family:var(--font-mono); font-size:9px; letter-spacing:0.1em; text-transform:uppercase; padding:3px 8px; border-radius:20px; flex-shrink:0; }
.pdf-status-badge.pending    { background:var(--bg-raised); color:var(--text-muted); border:1px solid var(--border); }
.pdf-status-badge.processing { background:rgba(59,130,246,0.15); color:var(--blue); border:1px solid var(--blue); }
.pdf-status-badge.done       { background:rgba(34,197,94,0.15);  color:var(--green); border:1px solid var(--green); }
.pdf-status-badge.error      { background:rgba(239,68,68,0.15);  color:var(--red);   border:1px solid var(--red); }

@media (max-width: 960px) {
    .hamburger { display: flex; }
    .brand-text { display: none; }
    .sidebar { position: fixed; left: -280px; top: 52px; bottom: 0; transition: left 0.3s ease; border-right: none; box-shadow: 4px 0 20px rgba(0,0,0,0.5); }
    .sidebar.open { left: 0; }
    .sidebar-overlay.active { display: block; opacity: 1; }
    .main-content { padding: 16px; gap: 16px; }
    .card-hdr { flex-direction: column; align-items: flex-start; }
    .card-actions { width: 100%; }
    .card-actions button { flex: 1; }
    .form-row { grid-template-columns: 1fr; gap: 12px; }
}
@media (max-width: 480px) {
    .assigned-season { flex-direction: column; align-items: flex-start; }
    .assigned-season button { align-self: flex-end; }
    .season-add-row { flex-direction: column; }
}
</style>
</head>
<body>

<div class="hub-layout">

<header class="topbar">
    <button class="hamburger" onclick="toggleSidebar()">
        <svg viewBox="0 0 24 24"><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="18" x2="21" y2="18"/></svg>
    </button>
    <a class="topbar-brand" href="index.php">
        <div class="brand-icon">
            <svg viewBox="0 0 16 16"><path d="M8 1l1.8 3.6 4 .6-2.9 2.8.7 4L8 10l-3.6 1.9.7-4L2.2 5.2l4-.6z"/></svg>
        </div>
        <div class="brand-text">
            <div class="brand-name">Magazine Hub</div>
            <div class="brand-sub">Series Manager</div>
        </div>
    </a>
    <div class="topbar-right">
        <button class="btn-icon" title="Refresh Dashboard" onclick="refreshCurrent()">
            <svg viewBox="0 0 24 24"><polyline points="23 4 23 10 17 10"/><path d="M20.49 15a9 9 0 1 1-2.12-9.36L23 10"/></svg>
        </button>
    </div>
</header>

<div class="content-wrapper">
    <div class="sidebar-overlay" id="sidebar-overlay" onclick="toggleSidebar()"></div>

    <nav class="sidebar" id="sidebar">
        <div class="sidebar-top" style="border-bottom:1px solid var(--border); padding-bottom:12px;">
            <button style="display: none;" class="btn-primary" id="btn-rollout-all-published" onclick="rolloutAllPublished()" style="width:100%; justify-content:center;" title="Rollout all published series to GitHub Pages">
                <svg viewBox="0 0 24 24" style="width:14px;height:14px;stroke:currentColor;fill:none;stroke-width:2;"><path d="M9 19c-5 1.5-5-2.5-7-3m14 6v-3.87a3.37 3.37 0 0 0-.94-2.61c3.14-.35 6.44-1.54 6.44-7A5.44 5.44 0 0 0 20 4.77 5.07 5.07 0 0 0 19.91 1S18.73.65 16 2.48a13.38 13.38 0 0 0-7 0C6.27.65 5.09 1 5.09 1A5.07 5.07 0 0 0 5 4.77a5.44 5.44 0 0 0-1.5 3.78c0 5.42 3.3 6.61 6.44 7A3.37 3.37 0 0 0 9 18.13V22"/></svg>
                Rollout All Published
            </button>
            <label class="toggle-wrap" style="margin-top:10px; cursor:pointer;" title="After git push succeeds, sparse-purge rolled-out cinemagic_hub/{series} folders from local phone storage">
                <span class="toggle-switch">
                    <input type="checkbox" id="purge-after-push-cb" checked onchange="savePurgePref()">
                    <span class="toggle-slider"></span>
                </span>
                <span class="toggle-label" style="font-size:10px;">Purge local files after push</span>
            </label>
        </div>
        <div class="sidebar-top">
            <div class="sidebar-label">Overview</div>
            <button class="nav-item active" data-view="dashboard" onclick="switchDashboard('published', this)">
                <svg viewBox="0 0 24 24"><rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/></svg>
                Dashboard
            </button>
            <button class="nav-item" data-view="drafts" onclick="switchDashboard('draft', this)">
                <svg viewBox="0 0 24 24"><path d="M12 20h9"/><path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"/></svg>
                Drafts
            </button>
            <button class="nav-item" data-view="sitemaps" onclick="switchView('sitemaps', this)">
                <svg viewBox="0 0 24 24"><path d="M21 2l-2 2m-7.61 7.61a5.5 5.5 0 1 1-7.778 7.778 5.5 5.5 0 0 1 7.777-7.777zm0 0L15.5 7.5m0 0l3 3L22 7l-3-3m-3.5 3.5L19 4"/></svg>
                Sitemaps
            </button>
            <button class="nav-item" data-view="pdf-browser" onclick="switchView('pdf-browser', this); loadGallerySeriesSelect();">
                <svg viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
                PDF Browser
            </button>
            <button class="nav-item" onclick="openLangManager()">
                <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><path d="M2 12h20"/><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/></svg>
                System Languages
            </button>
        </div>
        <div class="sidebar-top" style="border-top:1px solid var(--border); border-bottom:1px solid var(--border); padding-bottom:14px;">
            <div class="sidebar-label">
                Magazine Series
                <button class="btn-icon" style="width:28px;height:28px;" onclick="openSeriesEditor()" title="New Series">
                    <svg viewBox="0 0 24 24" style="width:16px;height:16px;"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                </button>
            </div>
        </div>
        <div class="sidebar-series-areas">
            <div class="sidebar-series-pane">
                <div class="sidebar-pane-hdr">
                    <span>Published</span>
                    <span id="sidebar-pub-count" style="color:var(--green);">0</span>
                </div>
                <div id="sidebar-series-published" class="sidebar-pane-list"></div>
            </div>
            <div class="sidebar-series-pane">
                <div class="sidebar-pane-hdr">
                    <span>Drafts</span>
                    <span id="sidebar-draft-count" style="color:var(--amber);">0</span>
                </div>
                <div id="sidebar-series-drafts" class="sidebar-pane-list"></div>
            </div>
        </div>
    </nav>

    <main class="main-content" id="main-content">

        <!-- Dashboard View -->
        <div class="view active" id="view-dashboard">
            <div class="covers-grid" id="dashboard-covers"></div>
        </div>

        <!-- Sitemaps View -->
        <div class="view" id="view-sitemaps">
            <div class="card">
                <div class="card-hdr">
                    <div class="card-title">Sitemaps &amp; Indexing</div>
                </div>
                <div class="card-body">
                    <p style="font-size:13px; color:var(--text-muted); margin-bottom:16px;">
                        Generate the Global XML Sitemap for Google. To merge multiple SAGE systems, download the local JSON from your other systems and import it here.
                    </p>
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">Production Base URL</label>
                            <input type="text" class="form-control" id="sitemap-base-url" placeholder="https://petersebring.com/">
                        </div>
                    </div>
                    <div style="display:flex; gap:12px; margin-top:8px;">
                        <button class="btn-secondary" onclick="downloadLocalSitemap()">Download Local URLs (JSON)</button>
                        <button class="btn-primary" onclick="downloadGlobalSitemap()">Generate Global sitemap.xml</button>
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="card-hdr">
                    <div class="card-title">External Merged Sitemaps</div>
                    <button class="btn-secondary" onclick="openSitemapImport()">Import JSON</button>
                </div>
                <div class="card-body" id="sitemap-imports-list">
                    <div class="spinner"></div>
                </div>
            </div>
        </div>

        <!-- PDF Browser View -->
        <div class="view" id="view-pdf-browser">
            <div class="card">
                <div class="card-hdr">
                    <div class="card-title">Magazine PDFs</div>
                    <button class="btn-icon" onclick="syncPendingPdfJobsBackground(true)" title="Sync & Refresh">
                        <svg viewBox="0 0 24 24"><polyline points="23 4 23 10 17 10"/><path d="M20.49 15a9 9 0 1 1-2.12-9.36L23 10"/></svg>
                    </button>
                </div>
                <div class="card-body">
                    <p style="font-size:13px;color:var(--text-muted);line-height:1.6;margin-bottom:12px;">
                        Browse and download the latest compiled PDFs for your magazine series.
                    </p>
                    <div class="form-group">
                        <select class="form-control" id="gallery-series-select" onchange="loadGalleryPdfs()">
                            <option value="">— Select a series —</option>
                        </select>
                    </div>
                    <div id="gallery-pdf-list" style="margin-top:12px;">
                        <div style="color:var(--text-dim);font-size:12px;font-family:var(--font-mono);">Select a series above.</div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Series Editor View -->
        <div class="view" id="view-series-editor">
            <div class="card">
                <div class="card-hdr">
                    <div class="card-title" id="editor-title">Edit Series</div>
                    <div class="card-actions">
                        <button class="btn-secondary" id="btn-preview" onclick="previewSeries()" style="display:none;" title="Preview Magazine Series">
                            <svg viewBox="0 0 24 24" style="width:14px;height:14px;"><circle cx="12" cy="12" r="3"/><path d="M12 5C7 5 3.14 8.68 2 12c1.14 3.32 5 7 10 7s8.86-3.68 10-7c-1.14-3.32-5-7-10-7z"/></svg>
                            Preview
                        </button>
                        <button class="btn-secondary" id="btn-export" onclick="exportSeries()" style="display:none;" title="Download Standalone ZIP">
                            <svg viewBox="0 0 24 24" style="width:14px;height:14px;"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                        </button>
                        <button class="btn-secondary" id="btn-rollout" onclick="rolloutSeries()" style="display:none;" title="Rollout to GitHub Pages">
                            <svg viewBox="0 0 24 24" style="width:14px;height:14px;"><path d="M9 19c-5 1.5-5-2.5-7-3m14 6v-3.87a3.37 3.37 0 0 0-.94-2.61c3.14-.35 6.44-1.54 6.44-7A5.44 5.44 0 0 0 20 4.77 5.07 5.07 0 0 0 19.91 1S18.73.65 16 2.48a13.38 13.38 0 0 0-7 0C6.27.65 5.09 1 5.09 1A5.07 5.07 0 0 0 5 4.77a5.44 5.44 0 0 0-1.5 3.78c0 5.42 3.3 6.61 6.44 7A3.37 3.37 0 0 0 9 18.13V22"/></svg>
                        </button>
                        <button class="btn-secondary" id="btn-pdf-export" onclick="openPdfExportView()" style="display:none;" title="Export PDF Issues">
                            <svg viewBox="0 0 24 24" style="width:14px;height:14px;stroke:currentColor;fill:none;stroke-width:1.5;"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
                            PDF
                        </button>
                        <button class="btn-secondary" id="btn-mp4-export" onclick="openMp4ExportView()" style="display:none;" title="Export MP4 Scroll">
                            <svg viewBox="0 0 24 24" style="width:14px;height:14px;stroke:currentColor;fill:none;stroke-width:1.5;"><rect x="2" y="2" width="20" height="20" rx="2.18" ry="2.18"></rect><line x1="7" y1="2" x2="7" y2="22"></line><line x1="17" y1="2" x2="17" y2="22"></line><line x1="2" y1="12" x2="22" y2="12"></line><line x1="2" y1="7" x2="7" y2="7"></line><line x1="2" y1="17" x2="7" y2="17"></line><line x1="17" y1="17" x2="22" y2="17"></line><line x1="17" y1="7" x2="22" y2="7"></line></svg>
                            MP4
                        </button>
                        <button class="btn-primary" onclick="saveSeries()">Save</button>
                        <button class="btn-icon" style="color:var(--red);" onclick="deleteSeries()" id="btn-delete" style="display:none;" title="Delete Series">
                            <svg viewBox="0 0 24 24"><path d="M3 6h18M19 6v14a2 2 0 01-2 2H7a2 2 0 01-2-2V6m3 0V4a2 2 0 012-2h4a2 2 0 012 2v2"/></svg>
                        </button>
                    </div>
                </div>
                <div class="card-body">
                    <input type="hidden" id="series-id">
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">Magazine Title</label>
                            <input type="text" class="form-control" id="series-title" placeholder="e.g. The Anima Chronicles">
                        </div>
                        <div class="form-group" style="display:grid; grid-template-columns: 1fr 100px; gap: 16px;">
                            <div style="display:flex; flex-direction:column; gap:6px;">
                                <label class="form-label">Status</label>
                                <select class="form-control" id="series-status">
                                    <option value="draft">Draft</option>
                                    <option value="published">Published</option>
                                    <option value="archived">Archived</option>
                                </select>
                            </div>
                            <div style="display:flex; flex-direction:column; gap:6px;">
                                <label class="form-label">Sort Order</label>
                                <input type="number" class="form-control" id="series-sort" value="0">
                            </div>
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">Cover Image URL</label>
                            <div style="display:flex;gap:8px;">
                                <input type="text" class="form-control" id="series-cover" placeholder="/img/cover.jpg" style="flex:1;">
                                <button type="button" class="btn-secondary" onclick="openAssetPickerSheet('series')">Select Frame</button>
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Magazine HTML Template</label>
                            <select class="form-control" id="series-template">
                                <option value="default">Classic Elegance (Centered)</option>
                                <option value="hero_backdrop">Cinematic Immersive (Backdrop)</option>
                            </select>
                            
                            <label class="form-label" style="margin-top:12px;">PDF Layout Template</label>
                            <select class="form-control" id="series-pdf-layout">
                                <option value="sgtac">SGTAC (Dark Base, Gold Accents)</option>
                                <option value="light_minimal">Light Minimal (White Base, Clean)</option>
                                <option value="manga_classic">Manga Classic (Cream Base, Bold Black)</option>
                                <option value="anime_bleed" selected>Anime Full Bleed (Black, No Margins)</option>
                            </select>

                            <label class="form-label" style="margin-top:12px;">PDF Page Size</label>
                            <select class="form-control" id="series-pdf-page-size">
                                <option value="A4">Standard A4 (Upright)</option>
                                <option value="A4_landscape">Standard A4 (Landscape)</option>
                                <option value="A4_auto" selected>A4 Auto (Mixed Orientation)</option>
                                <option value="square">A4 Width Square (210x210mm)</option>
                            </select>
                            
                            <label class="toggle-wrap" style="margin-top:12px;" title="Render upright images full height in PDF exports">
                                <span class="toggle-switch">
                                    <input type="checkbox" id="series-pdf-upright" checked>
                                    <span class="toggle-slider"></span>
                                </span>
                                <span class="toggle-label">PDF: Full-Page Upright Images</span>
                            </label>
                            
                            <label class="toggle-wrap" style="margin-top:6px;" title="Render landscape images full height/width in PDF exports">
                                <span class="toggle-switch">
                                    <input type="checkbox" id="series-pdf-landscape" checked>
                                    <span class="toggle-slider"></span>
                                </span>
                                <span class="toggle-label">PDF: Full-Page Landscape Images</span>
                            </label>
                            
                            <label class="toggle-wrap" style="margin-top:6px;" title="Do not render standard text blocks below images">
                                <span class="toggle-switch">
                                    <input type="checkbox" id="series-pdf-disable-texts" checked>
                                    <span class="toggle-slider"></span>
                                </span>
                                <span class="toggle-label">PDF: Disable Text Blocks</span>
                            </label>

                            <label class="toggle-wrap" style="margin-top:6px;" title="Do not render Fuki/Speech bubbles on images">
                                <span class="toggle-switch">
                                    <input type="checkbox" id="series-pdf-disable-fuki" checked>
                                    <span class="toggle-slider"></span>
                                </span>
                                <span class="toggle-label">PDF: Disable Fuki Texts</span>
                            </label>

                            <!-- WEB SWITCHES -->
                            <label class="toggle-wrap" style="margin-top:16px; border-top: 1px solid var(--border); padding-top: 12px;" title="Do not render standard text blocks in the web reader">
                                <span class="toggle-switch">
                                    <input type="checkbox" id="series-web-disable-texts" checked>
                                    <span class="toggle-slider"></span>
                                </span>
                                <span class="toggle-label">Web: Disable Text Blocks</span>
                            </label>

                            <label class="toggle-wrap" style="margin-top:6px;" title="Do not render Fuki/Speech bubbles in the web reader">
                                <span class="toggle-switch">
                                    <input type="checkbox" id="series-web-disable-fuki" checked>
                                    <span class="toggle-slider"></span>
                                </span>
                                <span class="toggle-label">Web: Disable Fuki Texts</span>
                            </label>

                            <label class="toggle-wrap" style="margin-top:16px; border-top: 1px solid var(--border); padding-top: 12px;" title="Require 18+ adult confirmation on the series landing page">
                                <span class="toggle-switch">
                                    <input type="checkbox" id="series-is-adult">
                                    <span class="toggle-slider"></span>
                                </span>
                                <span class="toggle-label">18+ Adult Warning</span>
                            </label>
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">Landing Page Script Name (Optional)</label>
                            <input type="text" class="form-control" id="series-script" placeholder="e.g. index_faust">
                        </div>
                        <div class="form-group">
                            <label class="form-label">SEO Keywords</label>
                            <input type="text" class="form-control" id="series-seo-kw" placeholder="mag, comic, story...">
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="form-label">SEO Description</label>
                        <textarea class="form-control" id="series-seo-desc" rows="2" placeholder="Meta description..."></textarea>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Supported Languages</label>
                        <div id="series-lang-checkboxes" style="display:flex;gap:12px;flex-wrap:wrap;padding:4px 0;"></div>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Asset URL Prefix (Optional)</label>
                        <input type="text" class="form-control" id="series-prefix" placeholder="https://cdn.example.com/assets/">
                        <small style="color:var(--text-muted);font-size:11px;margin-top:2px;">If empty, standalone export uses local relative assets.</small>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Synopsis / Description</label>
                        <textarea class="form-control" id="series-desc" rows="4" placeholder="Overview of the series..."></textarea>
                    </div>
                </div>
            </div>

            <!-- ── Seasons / Cinemagics assignment card ─────────────────────── -->
            <div class="card" id="seasons-card" style="display:none;">
                <div class="card-hdr">
                    <div class="card-title" id="seasons-card-title">Assigned Cinemagics</div>
                    <div style="display:flex;align-items:center;gap:12px;flex-wrap:wrap;">
                        <!-- seasons layer toggle -->
                        <label class="toggle-wrap" title="Enable an extra Season grouping layer above Cinemagics">
                            <span class="toggle-label">Season Grouping</span>
                            <span class="toggle-switch">
                                <input type="checkbox" id="has-seasons-toggle" onchange="onHasSeasonsChange()">
                                <span class="toggle-slider"></span>
                            </span>
                        </label>
                        <button class="btn-secondary" onclick="openEpisodeMetaModal()" id="btn-ep-meta" style="display:none;">Edit Episode Meta</button>
                    </div>
                </div>

                <!-- FLAT view (has_seasons = 0) -->
                <div class="card-body" id="seasons-flat-body">
                    <div id="assigned-seasons-list" style="display:flex; flex-direction:column; gap:8px;"></div>
                    <div style="display:flex; gap:10px; align-items:center; margin-top:16px; border-top:1px solid var(--border); padding-top:16px; flex-wrap:wrap;">
                        <select class="form-control" id="unassigned-seasons" style="flex:1; min-width:200px;">
                            <option value="">— Select an unassigned Cinemagic to attach —</option>
                        </select>
                        <button class="btn-secondary" onclick="assignSeason()">+ Add</button>
                    </div>
                </div>

                <!-- LAYERED view (has_seasons = 1) -->
                <div class="card-body" id="seasons-layered-body" style="display:none;">
                    <div id="series-seasons-list" style="display:flex;flex-direction:column;gap:12px;"></div>
                    <button class="btn-secondary" onclick="addSeriesSeason()" style="margin-top:8px;align-self:flex-start;">
                        + Add Season
                    </button>
                </div>
            </div>
        </div>

        <!-- PDF Export View -->
        <div class="view" id="view-pdf-export">
            <div class="card">
                <div class="card-hdr">
                    <div class="card-title">
                        PDF Export &mdash; <span id="pdf-series-label" style="color:var(--amber);">…</span>
                    </div>
                    <div class="card-actions">
                        <button class="btn-secondary" id="btn-pdf-back" onclick="backFromPdfExport()">
                            ← Back to Series
                        </button>
                    </div>
                </div>
                <div class="card-body">
                    <p style="font-size:13px;color:var(--text-muted);line-height:1.6;">
                        Select an episode (Sequence) and export it as a styled PDF per language.
                        Images are packaged directly on the server and sent to PyAPI.
                        Each selected language is stored directly as an individual PDF.
                    </p>

                    <div class="form-group">
                        <label class="form-label">PyAPI Base URL</label>
                        <input type="text" class="form-control" id="pdf-pyapi-url"
                               value="http://localhost:8009"
                               placeholder="http://localhost:8009">
                        <small style="color:var(--text-muted);font-size:11px;margin-top:2px;">
                            Persisted in localStorage. Default is local port 8009.
                        </small>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Episode / Issue (Sequence)</label>
                        <select class="form-control" id="pdf-sequence-select">
                            <option value="">— Loading… —</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Languages to Export</label>
                        <div id="pdf-lang-checkboxes" style="display:flex;gap:12px;flex-wrap:wrap;padding:4px 0;"></div>
                    </div>

                    <button class="btn-primary" onclick="submitPdfExportJob()" id="pdf-submit-btn"
                            style="width:100%;justify-content:center;margin-top:4px;">
                        <svg viewBox="0 0 24 24" style="width:14px;height:14px;stroke:currentColor;fill:none;stroke-width:2;"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
                        Generate PDF Export
                    </button>
                </div>
            </div>

            <div class="card">
                <div class="card-hdr">
                    <div class="card-title">Export Jobs</div>
                    <button class="btn-icon" onclick="syncPendingPdfJobsBackground(true)" title="Sync & Refresh jobs">
                        <svg viewBox="0 0 24 24"><polyline points="23 4 23 10 17 10"/><path d="M20.49 15a9 9 0 1 1-2.12-9.36L23 10"/></svg>
                    </button>
                </div>
                <div class="card-body" id="pdf-jobs-list">
                    <div style="color:var(--text-muted);font-size:13px;">No jobs yet.</div>
                </div>
            </div>
        </div>
        
        
        <!-- MP4 Export View -->
        <div class="view" id="view-mp4-export">
            <div class="card">
                <div class="card-hdr">
                    <div class="card-title">
                        MP4 Export &mdash; <span id="mp4-series-label" style="color:var(--amber);">…</span>
                    </div>
                    <div class="card-actions">
                        <button class="btn-secondary" id="btn-mp4-back" onclick="backFromMp4Export()">
                            ← Back to Series
                        </button>
                    </div>
                </div>
                <div class="card-body">
                    <p style="font-size:13px;color:var(--text-muted);line-height:1.6;">
                        Select an episode to export as a vertical scrolling MP4. Images are stitched together dynamically. To save disk space, only the newest MP4 is kept per episode.
                    </p>

                    <div class="form-group">
                        <label class="form-label">PyAPI Base URL</label>
                        <input type="text" class="form-control" id="mp4-pyapi-url"
                               value="http://localhost:8009"
                               placeholder="http://localhost:8009">
                    </div>

                    <div class="form-group">
                        <label class="form-label">Episode / Issue (Sequence)</label>
                        <select class="form-control" id="mp4-sequence-select">
                            <option value="">— Loading… —</option>
                        </select>
                    </div>

                    <button class="btn-primary" onclick="submitMp4ExportJob()" id="mp4-submit-btn"
                            style="width:100%;justify-content:center;margin-top:4px;">
                        <svg viewBox="0 0 24 24" style="width:14px;height:14px;stroke:currentColor;fill:none;stroke-width:2;"><rect x="2" y="2" width="20" height="20" rx="2.18" ry="2.18"></rect><line x1="7" y1="2" x2="7" y2="22"></line><line x1="17" y1="2" x2="17" y2="22"></line><line x1="2" y1="12" x2="22" y2="12"></line><line x1="2" y1="7" x2="7" y2="7"></line><line x1="2" y1="17" x2="7" y2="17"></line><line x1="17" y1="17" x2="22" y2="17"></line><line x1="17" y1="7" x2="22" y2="7"></line></svg>
                        Generate MP4 Export
                    </button>
                </div>
            </div>

            <div class="card">
                <div class="card-hdr">
                    <div class="card-title">Export Jobs</div>
                    <button class="btn-icon" onclick="refreshMp4Jobs()" title="Refresh jobs">
                        <svg viewBox="0 0 24 24"><polyline points="23 4 23 10 17 10"/><path d="M20.49 15a9 9 0 1 1-2.12-9.36L23 10"/></svg>
                    </button>
                </div>
                <div class="card-body" id="mp4-jobs-list">
                    <div style="color:var(--text-muted);font-size:13px;">No jobs yet.</div>
                </div>
            </div>
        </div>
        
        
        
        

    </main>
</div>
</div>

<!-- Export Modal Bottom Sheet -->
<div class="sb-picker-backdrop" id="exportModalBackdrop" onmousedown="if(event.target===this) closeExportModal()">
    <div class="sb-picker-sheet" style="max-width:400px; margin:auto; padding-bottom: 20px;">
        <div class="sb-picker-handle" onclick="closeExportModal()"><div class="sb-picker-handle-bar"></div></div>
        <div class="sb-picker-header">
            <div class="sb-picker-title">Export Series</div>
            <button class="sb-picker-close" onclick="closeExportModal()">✕</button>
        </div>
        <div style="padding:20px; display:flex; flex-direction:column; gap:12px;">
            <button class="btn-primary" onclick="triggerSeriesExport(0)" style="padding:12px; font-size:13px; justify-content:center;">
                <svg viewBox="0 0 24 24" style="width:16px;height:16px;stroke:currentColor;fill:none;"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                Full Export (Includes all Images & PDFs)
            </button>
            <button class="btn-secondary" onclick="triggerSeriesExport(1)" style="padding:12px; font-size:13px; justify-content:center;">
                <svg viewBox="0 0 24 24" style="width:16px;height:16px;stroke:currentColor;fill:none;"><path d="M13 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V9z"/><polyline points="13 2 13 9 20 9"/></svg>
                Lightweight Export (HTML & JS only)
            </button>
        </div>
    </div>
</div>

<!-- Asset Picker Bottom Sheet -->
<div class="sb-picker-backdrop" id="assetPickerBackdrop" onmousedown="onPickerBackdropClick(event)">
    <div class="sb-picker-sheet">
        <div class="sb-picker-handle" onclick="closeAssetPickerSheet()"><div class="sb-picker-handle-bar"></div></div>
        <div class="sb-picker-header">
            <div class="sb-picker-title">Select Cover Frame</div>
            <button class="sb-picker-close" onclick="closeAssetPickerSheet()">✕</button>
        </div>
        <div class="sb-picker-filters">
            <div class="asset-picker-tabs">
                <button class="asset-tab active" onclick="switchPickerTab('sequences', this)">Sequences</button>
                <button class="asset-tab" onclick="switchPickerTab('cinemagics', this)">Cinemagics</button>
            </div>
            <div>
                <div style="display:flex;gap:6px;margin-bottom:6px;">
                    <input type="text" id="picker-container-search" class="form-control" placeholder="Search…" oninput="debounceContainerSearch()" style="flex:1;padding:6px 10px;font-size:16px;">
                    <div style="display:flex;align-items:center;gap:4px;flex-shrink:0;">
                        <button class="btn-icon" style="width:28px;height:28px;" onclick="changeContainerPage(-1)">←</button>
                        <input type="number" id="picker-container-page" value="1" style="width:46px;text-align:center;background:var(--bg-raised);border:1px solid var(--border);color:var(--amber);border-radius:4px;font-size:16px;height:32px;" onchange="containerCurPage=parseInt(this.value)||1;loadContainers(currentPickerTab)">
                        <span style="font-size:10px;color:var(--text-muted);" id="picker-container-total">/ 1</span>
                        <button class="btn-icon" style="width:28px;height:28px;" onclick="changeContainerPage(1)">→</button>
                    </div>
                </div>
                <div id="picker-container-list" class="container-list"></div>
            </div>
        </div>
        <div id="picker-asset-grid" class="picker-grid-frames">
            <div class="spinner" style="grid-column:1/-1;"></div>
        </div>
        <div style="padding:12px 16px;border-top:1px solid var(--border);display:flex;justify-content:space-between;align-items:center;">
            <span id="picker-selection-count" style="font-size:12px;color:var(--text-muted);">0 selected</span>
            <button class="btn-primary" onclick="confirmAssetSelection()">Confirm Selection</button>
        </div>
    </div>
</div>

<!-- Language Manager Bottom Sheet -->
<div class="sb-picker-backdrop" id="langManagerBackdrop" onmousedown="if(event.target===this) closeLangManager()">
    <div class="sb-picker-sheet" style="max-width:500px; margin:auto;">
        <div class="sb-picker-handle" onclick="closeLangManager()"><div class="sb-picker-handle-bar"></div></div>
        <div class="sb-picker-header">
            <div class="sb-picker-title">System Languages</div>
            <button class="sb-picker-close" onclick="closeLangManager()">✕</button>
        </div>
        <div style="padding:16px;">
            <div style="display:flex;gap:8px;margin-bottom:16px;">
                <input type="text" id="lang-code" placeholder="Code (en)" class="form-control" maxlength="2" style="width:80px;text-transform:lowercase;">
                <input type="text" id="lang-name" placeholder="Language Name" class="form-control" style="flex:1;">
                <button class="btn-primary" onclick="saveLanguage()">Save</button>
            </div>
            <div id="lang-list" style="display:flex;flex-direction:column;gap:8px;max-height:40vh;overflow-y:auto;"></div>
        </div>
    </div>
</div>

<!-- Episode Meta Bottom Sheet Modal -->
<div class="sb-picker-backdrop" id="epMetaBackdrop" onmousedown="if(event.target===this) closeEpisodeMetaModal()">
    <div class="sb-picker-sheet" style="max-width:600px; margin:auto; padding-bottom: 20px;">
        <div class="sb-picker-handle" onclick="closeEpisodeMetaModal()"><div class="sb-picker-handle-bar"></div></div>
        <div class="sb-picker-header">
            <div class="sb-picker-title">Episode Metadata</div>
            <button class="sb-picker-close" onclick="closeEpisodeMetaModal()">✕</button>
        </div>
        <div style="padding:16px; display:flex; flex-direction:column; gap:16px; overflow-y:auto; max-height: 60vh;">
            <div class="form-group">
                <label class="form-label">Select Episode</label>
                <select class="form-control" id="ep-meta-select" onchange="loadEpisodeMeta()"></select>
            </div>
            
            <div id="ep-meta-fields" style="display:none; flex-direction:column; gap:16px;">
                <input type="hidden" id="ep-meta-cinemagic-id">
                <div class="form-group">
                    <label class="form-label">Cover Image URL</label>
                    <div style="display:flex;gap:8px;">
                        <input type="text" class="form-control" id="ep-cover" placeholder="/img/ep_cover.jpg" style="flex:1;">
                        <button type="button" class="btn-secondary" onclick="openAssetPickerSheet('episode')">Select</button>
                    </div>
                </div>
                <div class="form-group">
                    <label class="form-label">SEO Keywords</label>
                    <input type="text" class="form-control" id="ep-seo-kw" placeholder="Comma separated keywords...">
                </div>
                <div class="form-group">
                    <label class="form-label">SEO Description</label>
                    <textarea class="form-control" id="ep-seo-desc" rows="2" placeholder="Meta description..."></textarea>
                </div>
                
                <div class="form-group">
                    <div style="display:flex; justify-content:space-between; align-items:center;">
                        <label class="form-label">Social & Newsletter Links</label>
                        <button class="btn-secondary" style="padding:4px 8px; font-size:10px;" onclick="addSocialLinkRow()">+ Add Link</button>
                    </div>
                    <div id="ep-social-list" style="display:flex; flex-direction:column; gap:8px; margin-top:8px;"></div>
                </div>
                <button class="btn-primary" onclick="saveEpisodeMeta()">Save Episode Meta</button>
            </div>
        </div>
    </div>
</div>

<!-- Rollout Status CLI Modal -->
<div class="sb-picker-backdrop" id="rolloutStatusModalBackdrop" onmousedown="if(event.target===this && !_rolloutModalRunning) closeRolloutStatusModal()">
    <div class="sb-picker-sheet" style="max-width:700px; margin:auto; border-radius:14px; border-bottom:1px solid var(--border); padding-bottom:16px;">
        <div class="sb-picker-header" style="padding:14px 16px;">
            <div class="sb-picker-title" style="min-width:0; flex:1;">
                <span id="rollout-modal-spinner" class="spinner" style="width:14px;height:14px;margin:0;flex-shrink:0;"></span>
                <span id="rollout-modal-title" style="white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">GitHub Rollout</span>
            </div>
            <div style="display:flex;align-items:center;gap:8px;flex-shrink:0;">
                <span id="rollout-modal-badge" class="pdf-status-badge processing">RUNNING</span>
                <button class="sb-picker-close" id="rollout-modal-x" onclick="closeRolloutStatusModal()" disabled>✕</button>
            </div>
        </div>
        <div style="padding:14px 16px 0;">
            <div id="rollout-status-log" class="cli-log-box"></div>
            <div style="display:flex;justify-content:space-between;align-items:center;margin-top:12px;gap:12px;">
                <div style="font-family:var(--font-mono);font-size:11px;color:var(--text-muted);display:flex;gap:12px;">
                    <span id="rollout-modal-steps">0 steps</span>
                    <span id="rollout-modal-elapsed">00:00</span>
                </div>
                <button class="btn-primary" id="rollout-modal-close-btn" onclick="closeRolloutStatusModal()" disabled>Running…</button>
            </div>
        </div>
    </div>
</div>

<div id="toast-container"></div>

<script>
let currentPickerTab   = 'sequences';
let tempSelectedAsset  = null;
let pickerTarget       = 'series'; 
let containerCurPage   = 1;
let containerTotalPages = 1;
let selectedContainerId = null;
let containerSearchTimer = null;
let systemLanguages = [];

// Layered seasons state
let seriesSeasonsData    = [];   // [{id, title, sort_order, cinemagics:[...]}, ...]
let unassignedCinemagics = [];   // cinemagics in this series but not yet in any season

const pdfExport = {
    seriesId:    0,
    seriesTitle: '',
    seriesLangs: [],
    activeJobs:  {},
};

document.addEventListener('DOMContentLoaded', () => {
    refreshCurrent();
    initLangs();
    syncPendingPdfJobsBackground(false);
    initSidebarSeriesDrag('sidebar-series-published');
    initSidebarSeriesDrag('sidebar-series-drafts');
    initDashboardGridDrag();
    initPurgePref();
    
    let savedPy = localStorage.getItem('sage_pyapi_url');
    if (!savedPy) {
        savedPy = 'http://localhost:8009';
        localStorage.setItem('sage_pyapi_url', savedPy);
    }
    const pyInput = document.getElementById('pdf-pyapi-url');
    if (pyInput) {
        pyInput.value = savedPy;
        pyInput.addEventListener('change', function() {
            localStorage.setItem('sage_pyapi_url', this.value.trim() || 'http://localhost:8009');
        });
    }
    
    const savedBase = localStorage.getItem('sage_sitemap_base');
    if (savedBase) document.getElementById('sitemap-base-url').value = savedBase;
    document.getElementById('sitemap-base-url').addEventListener('change', function() {
        localStorage.setItem('sage_sitemap_base', this.value.trim());
    });
});

function toggleSidebar() {
    const sb = document.getElementById('sidebar');
    const ov = document.getElementById('sidebar-overlay');
    sb.classList.toggle('open');
    ov.classList.toggle('active');
}

let dashboardStatus = 'published';

function switchDashboard(status, btn = null) {
    dashboardStatus = status === 'draft' ? 'draft' : 'published';
    switchView('dashboard', btn);
    loadDashboard();
}

function switchView(view, btn = null) {
    document.querySelectorAll('.view').forEach(v => v.classList.remove('active'));
    document.querySelectorAll('.nav-item').forEach(n => n.classList.remove('active'));
    document.querySelectorAll('.sidebar-series-row').forEach(r => r.classList.remove('is-active'));
    document.getElementById('view-' + view).classList.add('active');
    if (btn) {
        btn.classList.add('active');
        const row = btn.closest('.sidebar-series-row');
        if (row) row.classList.add('is-active');
    }
    if (window.innerWidth <= 960) {
        document.getElementById('sidebar').classList.remove('open');
        document.getElementById('sidebar-overlay').classList.remove('active');
    }
    if (view === 'sitemaps') loadSitemapImports();
}

function refreshCurrent() {
    loadDashboard();
    loadSidebar();
}

async function loadDashboard() {
    const action = dashboardStatus === 'draft'
        ? 'get_draft_magazines_for_local'
        : 'get_published_magazines_for_local';
    const data = await api({ action });
    if (data.success) {
        const grid = document.getElementById('dashboard-covers');
        if (!data.magazines || data.magazines.length === 0) {
            const label = dashboardStatus === 'draft' ? 'draft' : 'published';
            grid.innerHTML = `<div style="grid-column:1/-1; padding:40px; text-align:center; color:var(--text-muted); font-size:13px;">No ${label} magazines found.</div>`;
            return;
        }
        const isDraft = dashboardStatus === 'draft';
        grid.innerHTML = data.magazines.map(m => {
            const coverMedia = m.resolved_cover
                ? `<img src="${escHtml(m.resolved_cover)}" class="cover-image" alt="${escHtml(m.title)} Cover" loading="lazy">`
                : `<div class="cover-image" style="display:flex;align-items:center;justify-content:center;color:var(--text-dim);font-family:var(--font-mono);font-size:11px;">NO COVER</div>`;

            const isPaused = !isDraft && Number(m.is_paused || 0) === 1;
            const pauseBtn = !isDraft
                ? (isPaused
                    ? `<button type="button" class="cover-action-btn resume" title="Resume (Include in Rollout & Content Hub)" onclick="quickTogglePauseSeries(${m.id}, 0, this)">
                            <svg viewBox="0 0 24 24"><polygon points="5 3 19 12 5 21 5 3"/></svg>
                       </button>`
                    : `<button type="button" class="cover-action-btn pause" title="Pause (Keep in Dashboard, exclude from Rollout & Content Hub)" onclick="quickTogglePauseSeries(${m.id}, 1, this)">
                            <svg viewBox="0 0 24 24"><rect x="6" y="4" width="4" height="16"/><rect x="14" y="4" width="4" height="16"/></svg>
                       </button>`)
                : '';

            const statusBtn = isDraft
                ? `<button type="button" class="cover-action-btn publish" title="Publish Immediately" onclick="quickSetSeriesStatus(${m.id}, 'published', this)">
                        <svg viewBox="0 0 24 24"><polyline points="20 6 9 17 4 12"/></svg>
                   </button>`
                : `<button type="button" class="cover-action-btn unpublish" title="Unpublish (Move to Drafts)" onclick="quickSetSeriesStatus(${m.id}, 'draft', this)">
                        <svg viewBox="0 0 24 24"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>
                   </button>`;

            const pausedBadge = isPaused ? '<span class="cover-paused-badge">PAUSED</span>' : '';

            return `<div class="cover-card${isPaused ? ' is-paused' : ''}" data-id="${m.id}">
                <div class="cover-media-wrap">
                    <span class="cover-drag-handle" title="Drag to reorder" aria-label="Drag to reorder">
                        <svg viewBox="0 0 16 16"><circle cx="5.5" cy="3.5" r="1.25"/><circle cx="10.5" cy="3.5" r="1.25"/><circle cx="5.5" cy="8" r="1.25"/><circle cx="10.5" cy="8" r="1.25"/><circle cx="5.5" cy="12.5" r="1.25"/><circle cx="10.5" cy="12.5" r="1.25"/></svg>
                    </span>
                    ${pausedBadge}
                    <a href="api.php?action=preview_series&id=${m.id}" target="_blank" title="Preview ${escHtml(m.title)}" style="display:block;text-decoration:none;">
                        ${coverMedia}
                    </a>
                </div>
                <div class="cover-footer">
                    <span class="cover-footer-title" title="${escHtml(m.title)}">${escHtml(m.title)}</span>
                    <button type="button" class="cover-action-btn" title="Edit Series" onclick="openSeriesEditor(${m.id})">
                        <svg viewBox="0 0 24 24"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>
                    </button>
                    ${pauseBtn}
                    ${statusBtn}
                </div>
            </div>`;
        }).join('');
    }
}

async function quickTogglePauseSeries(id, nextPaused, btn) {
    if (btn) btn.disabled = true;
    const title = btn?.closest('.cover-footer')?.querySelector('.cover-footer-title')?.textContent?.trim() || `#${id}`;
    const res = await api({ action: 'set_series_paused', id, is_paused: nextPaused });
    if (res.success) {
        toast(nextPaused ? `Paused "${title}"` : `Resumed "${title}"`, 'success');
        refreshCurrent();
    } else {
        if (btn) btn.disabled = false;
        toast(res.error || 'Pause update failed', 'error');
    }
}

async function quickSetSeriesStatus(id, status, btn) {
    if (btn) btn.disabled = true;
    const title = btn?.closest('.cover-footer')?.querySelector('.cover-footer-title')?.textContent?.trim() || `#${id}`;
    const res = await api({ action: 'set_series_status', id, status });
    if (res.success) {
        toast(status === 'published' ? `Published "${title}"` : `Moved "${title}" to Drafts`, 'success');
        refreshCurrent();
    } else {
        if (btn) btn.disabled = false;
        toast(res.error || 'Status update failed', 'error');
    }
}

async function loadSidebar() {
    const data = await api({ action: 'get_series_list' });
    if (!data.success) return;

    const editingSeries = document.getElementById('view-series-editor')?.classList.contains('active');
    const activeId = editingSeries ? document.getElementById('series-id')?.value : null;

    const renderSeriesItems = (items) => {
        if (!items.length) {
            return '<div style="padding:10px 16px;font-size:11px;color:var(--text-dim);font-style:italic;">None</div>';
        }
        return items.map(s => {
            const isActive = activeId && String(s.id) === String(activeId);
            return `<div class="sidebar-series-row${isActive ? ' is-active' : ''}" data-id="${s.id}">
                <span class="series-drag-handle" title="Drag to reorder" aria-label="Drag to reorder">
                    <svg viewBox="0 0 16 16"><circle cx="5.5" cy="3.5" r="1.25"/><circle cx="10.5" cy="3.5" r="1.25"/><circle cx="5.5" cy="8" r="1.25"/><circle cx="10.5" cy="8" r="1.25"/><circle cx="5.5" cy="12.5" r="1.25"/><circle cx="10.5" cy="12.5" r="1.25"/></svg>
                </span>
                <button type="button" class="nav-item${isActive ? ' active' : ''}" data-id="${s.id}" onclick="openSeriesEditor(${s.id}, this)">
                    <svg viewBox="0 0 24 24"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/></svg>
                    <span style="flex:1;text-align:left;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">${escHtml(s.title)}</span>
                    <span class="nav-badge" style="${s.status === 'published' && Number(s.is_paused || 0) === 1 ? 'color:var(--amber);border-color:var(--amber-dim);' : ''}">${s.status === 'published' ? (Number(s.is_paused || 0) === 1 ? 'PAU' : 'PUB') : 'DRF'}</span>
                </button>
            </div>`;
        }).join('');
    };

    const published = data.series.filter(s => s.status === 'published');
    const drafts    = data.series.filter(s => s.status === 'draft');

    document.getElementById('sidebar-pub-count').textContent   = published.length;
    document.getElementById('sidebar-draft-count').textContent = drafts.length;
    document.getElementById('sidebar-series-published').innerHTML = renderSeriesItems(published);
    document.getElementById('sidebar-series-drafts').innerHTML    = renderSeriesItems(drafts);
}

function initDashboardGridDrag() {
    const grid = document.getElementById('dashboard-covers');
    if (!grid || grid.dataset.dragInit === '1') return;
    grid.dataset.dragInit = '1';

    const getOrderIds = () => Array.from(grid.querySelectorAll('.cover-card')).map(c => Number(c.dataset.id));

    grid.addEventListener('pointerdown', (e) => {
        const handle = e.target.closest('.cover-drag-handle');
        if (!handle) return;
        if (e.pointerType === 'mouse' && e.button !== 0) return;

        const card = handle.closest('.cover-card');
        if (!card) return;

        e.preventDefault();
        e.stopPropagation();

        const rect = card.getBoundingClientRect();
        const offsetX = e.clientX - rect.left;
        const offsetY = e.clientY - rect.top;
        const origOrder = getOrderIds();

        const clone = card.cloneNode(true);
        clone.classList.remove('dragging-placeholder');
        clone.style.cssText = `position:fixed;left:${rect.left}px;top:${rect.top}px;width:${rect.width}px;height:${rect.height}px;z-index:99999;pointer-events:none;border:1px solid var(--amber);box-shadow:0 16px 40px rgba(0,0,0,0.7);opacity:0.94;transform:scale(1.03);transition:none;`;
        document.body.appendChild(clone);
        card.classList.add('dragging-placeholder');

        const scroller = document.getElementById('main-content');

        const onMove = (ev) => {
            ev.preventDefault();
            clone.style.left = (ev.clientX - offsetX) + 'px';
            clone.style.top  = (ev.clientY - offsetY) + 'px';

            if (scroller) {
                const sRect = scroller.getBoundingClientRect();
                const edge = 52;
                if (ev.clientY < sRect.top + edge) {
                    scroller.scrollTop -= Math.max(4, (sRect.top + edge - ev.clientY) * 0.45);
                } else if (ev.clientY > sRect.bottom - edge) {
                    scroller.scrollTop += Math.max(4, (ev.clientY - (sRect.bottom - edge)) * 0.45);
                }
            }

            const siblings = Array.from(grid.querySelectorAll('.cover-card')).filter(c => c !== card);
            let targetCard = null;
            for (const sib of siblings) {
                const r = sib.getBoundingClientRect();
                if (ev.clientX >= r.left && ev.clientX <= r.right && ev.clientY >= r.top && ev.clientY <= r.bottom) {
                    targetCard = sib;
                    break;
                }
            }

            if (!targetCard) return;

            const isAfter = Boolean(card.compareDocumentPosition(targetCard) & Node.DOCUMENT_POSITION_FOLLOWING);
            const insertRef = isAfter ? targetCard.nextSibling : targetCard;
            if (card.nextSibling === insertRef) return;

            // FLIP First: measure visual positions of siblings before DOM swap
            const oldRects = new Map();
            siblings.forEach(s => oldRects.set(s, s.getBoundingClientRect()));

            grid.insertBefore(card, insertRef);

            // Reset any running transforms to measure true final grid slots
            siblings.forEach(s => {
                s.style.transition = 'none';
                s.style.transform = 'none';
            });
            void grid.offsetHeight;

            const moved = [];
            siblings.forEach(s => {
                const oldR = oldRects.get(s);
                const newR = s.getBoundingClientRect();
                const dx = oldR.left - newR.left;
                const dy = oldR.top - newR.top;
                if (Math.abs(dx) > 1 || Math.abs(dy) > 1) {
                    s.style.transform = `translate(${dx}px, ${dy}px)`;
                    moved.push(s);
                } else {
                    s.style.transform = '';
                    s.style.transition = '';
                }
            });

            if (moved.length) {
                void grid.offsetHeight;
                moved.forEach(s => {
                    s.style.transition = 'transform 180ms cubic-bezier(0.2, 0, 0, 1)';
                    s.style.transform = '';
                });
            }
        };

        const onUp = async () => {
            window.removeEventListener('pointermove', onMove);
            window.removeEventListener('pointerup', onUp);
            window.removeEventListener('pointercancel', onUp);

            clone.remove();
            card.classList.remove('dragging-placeholder');
            setTimeout(() => {
                grid.querySelectorAll('.cover-card').forEach(c => {
                    c.style.transition = '';
                    c.style.transform = '';
                });
            }, 200);

            const newOrder = getOrderIds();
            if (newOrder.join(',') !== origOrder.join(',')) {
                const res = await api({ action: 'reorder_series', ids: JSON.stringify(newOrder) });
                if (res.success) {
                    const editingId = Number(document.getElementById('series-id')?.value || 0);
                    if (editingId && res.orders && res.orders[editingId] !== undefined) {
                        document.getElementById('series-sort').value = res.orders[editingId];
                    }
                    loadSidebar();
                    toast('Order saved', 'success');
                } else {
                    toast(res.error || 'Reorder failed', 'error');
                    loadDashboard();
                }
            }
        };

        window.addEventListener('pointermove', onMove, { passive: false });
        window.addEventListener('pointerup', onUp);
        window.addEventListener('pointercancel', onUp);
    });
}

function initSidebarSeriesDrag(containerId) {
    const container = document.getElementById(containerId);
    if (!container || container.dataset.dragInit === '1') return;
    container.dataset.dragInit = '1';

    const getOrderIds = () => Array.from(container.querySelectorAll('.sidebar-series-row')).map(r => Number(r.dataset.id));

    container.addEventListener('pointerdown', (e) => {
        const handle = e.target.closest('.series-drag-handle');
        if (!handle) return;
        if (e.pointerType === 'mouse' && e.button !== 0) return;

        const row = handle.closest('.sidebar-series-row');
        if (!row) return;

        e.preventDefault();
        e.stopPropagation();

        const rect = row.getBoundingClientRect();
        const offsetY = e.clientY - rect.top;
        const origOrder = getOrderIds();

        const clone = row.cloneNode(true);
        clone.classList.remove('dragging-placeholder');
        clone.style.cssText = `position:fixed;left:${rect.left}px;top:${rect.top}px;width:${rect.width}px;height:${rect.height}px;z-index:99999;pointer-events:none;background:var(--bg-float);border:1px solid var(--amber);border-radius:var(--radius-sm);box-shadow:0 10px 28px rgba(0,0,0,0.65);opacity:0.95;transform:scale(1.02);`;
        document.body.appendChild(clone);
        row.classList.add('dragging-placeholder');

        const onMove = (ev) => {
            ev.preventDefault();
            clone.style.top = (ev.clientY - offsetY) + 'px';

            const cRect = container.getBoundingClientRect();
            const edge = 28;
            if (ev.clientY < cRect.top + edge) {
                container.scrollTop -= Math.max(2, (cRect.top + edge - ev.clientY) * 0.35);
            } else if (ev.clientY > cRect.bottom - edge) {
                container.scrollTop += Math.max(2, (ev.clientY - (cRect.bottom - edge)) * 0.35);
            }

            const siblings = Array.from(container.querySelectorAll('.sidebar-series-row')).filter(r => r !== row);
            let afterEl = null;
            for (const sib of siblings) {
                const sRect = sib.getBoundingClientRect();
                if (ev.clientY < sRect.top + sRect.height / 2) {
                    afterEl = sib;
                    break;
                }
            }
            if (row.nextElementSibling !== afterEl) {
                container.insertBefore(row, afterEl);
            }
        };

        const onUp = async () => {
            window.removeEventListener('pointermove', onMove);
            window.removeEventListener('pointerup', onUp);
            window.removeEventListener('pointercancel', onUp);

            clone.remove();
            row.classList.remove('dragging-placeholder');

            const newOrder = getOrderIds();
            if (newOrder.join(',') !== origOrder.join(',')) {
                const res = await api({ action: 'reorder_series', ids: JSON.stringify(newOrder) });
                if (res.success) {
                    const editingId = Number(document.getElementById('series-id')?.value || 0);
                    if (editingId && res.orders && res.orders[editingId] !== undefined) {
                        document.getElementById('series-sort').value = res.orders[editingId];
                    }
                    if (document.getElementById('view-dashboard')?.classList.contains('active')) {
                        loadDashboard();
                    }
                    toast('Order saved', 'success');
                } else {
                    toast(res.error || 'Reorder failed', 'error');
                    loadSidebar();
                }
            }
        };

        window.addEventListener('pointermove', onMove, { passive: false });
        window.addEventListener('pointerup', onUp);
        window.addEventListener('pointercancel', onUp);
    });
}

// ── Sitemaps ────────────────────────────────────────────────────────
function getSitemapBaseUrl() {
    const u = document.getElementById('sitemap-base-url').value.trim();
    if (!u) { toast('Please enter a Base URL first', 'error'); return null; }
    return u;
}

function downloadLocalSitemap() {
    const b = getSitemapBaseUrl();
    if (!b) return;
    window.location.href = `api.php?action=download_local_sitemap_json&base_url=${encodeURIComponent(b)}`;
}

function downloadGlobalSitemap() {
    const b = getSitemapBaseUrl();
    if (!b) return;
    window.location.href = `api.php?action=download_global_sitemap_xml&base_url=${encodeURIComponent(b)}`;
}

async function loadSitemapImports() {
    const list = document.getElementById('sitemap-imports-list');
    list.innerHTML = '<div class="spinner"></div>';
    const res = await api({ action: 'get_sitemap_imports' });
    if (!res.success) return;
    
    if (!res.imports.length) {
        list.innerHTML = '<div style="color:var(--text-muted);font-size:13px;">No external sitemaps imported yet.</div>';
        return;
    }
    
    list.innerHTML = res.imports.map(i => `
        <div style="display:flex;justify-content:space-between;align-items:center;padding:10px 14px;background:var(--bg-float);border:1px solid var(--border);border-radius:6px;margin-bottom:8px;">
            <div>
                <strong style="color:var(--text-bright);font-size:14px;">${escHtml(i.system_name)}</strong>
                <div style="font-size:11px;color:var(--text-muted);margin-top:2px;">Imported: ${i.created_at}</div>
            </div>
            <button class="btn-icon" style="color:var(--red);" onclick="deleteSitemapImport(${i.id}, '${escHtml(i.system_name)}')">
                <svg viewBox="0 0 24 24"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
            </button>
        </div>
    `).join('');
}

function openSitemapImport() {
    const input = document.createElement('input');
    input.type = 'file';
    input.accept = 'application/json';
    input.onchange = e => {
        const file = e.target.files[0];
        if (!file) return;
        const reader = new FileReader();
        reader.onload = async ev => {
            try {
                const jsonStr = ev.target.result;
                const arr = JSON.parse(jsonStr);
                if (!Array.isArray(arr)) throw new Error("JSON must be an array of URLs");
                const name = prompt("Enter a system name for these URLs (e.g. 'SAGE Node 2'):");
                if (!name) return;
                const res = await api({ action: 'import_sitemap_json', system_name: name, urls_json: jsonStr });
                if (res.success) {
                    toast('Sitemap imported successfully!', 'success');
                    loadSitemapImports();
                } else {
                    toast(res.error || 'Import failed', 'error');
                }
            } catch (err) {
                toast('Invalid JSON format: ' + err.message, 'error');
            }
        };
        reader.readAsText(file);
    };
    input.click();
}

async function deleteSitemapImport(id, name) {
    if (!confirm(`Delete imported sitemap for "${name}"?`)) return;
    const res = await api({ action: 'delete_sitemap_import', id });
    if (res.success) loadSitemapImports();
}

// ── Languages ────────────────────────────────────────────────────────────────
async function initLangs() {
    const res = await api({ action: 'get_languages' });
    if (res.success) {
        systemLanguages = res.languages;
        if (document.getElementById('series-id').value) renderLangCheckboxes();
    }
}

function renderLangCheckboxes(selectedCsv = null) {
    const supported = selectedCsv !== null
        ? selectedCsv.split(',')
        : Array.from(document.querySelectorAll('.lang-cb:checked')).map(cb => cb.value);
    document.getElementById('series-lang-checkboxes').innerHTML = systemLanguages.map(l => `
        <label style="display:flex;align-items:center;gap:6px;font-size:13px;cursor:pointer;background:var(--bg-float);padding:6px 12px;border-radius:6px;border:1px solid var(--border);">
            <input type="checkbox" value="${l.code}" class="lang-cb"
                   ${supported.includes(l.code) || l.code === 'en' ? 'checked' : ''}
                   ${l.code === 'en' ? 'disabled' : ''}>
            ${escHtml(l.name)}
        </label>
    `).join('');
}

function openLangManager() {
    document.getElementById('langManagerBackdrop').classList.add('active');
    loadLanguages();
}

function closeLangManager() {
    document.getElementById('langManagerBackdrop').classList.remove('active');
    initLangs();
}

async function loadLanguages() {
    const res = await api({ action: 'get_languages' });
    if (res.success) {
        document.getElementById('lang-list').innerHTML = res.languages.map(l => `
            <div style="display:flex;justify-content:space-between;align-items:center;padding:8px 12px;background:var(--bg-float);border:1px solid var(--border);border-radius:4px;">
                <div><strong style="color:var(--amber);text-transform:uppercase;margin-right:8px;">${l.code}</strong> ${escHtml(l.name)}</div>
                ${l.is_main == 1
                    ? '<span style="font-size:10px;color:var(--text-muted);font-weight:bold;">MAIN</span>'
                    : `<button class="btn-icon" style="color:var(--red);width:26px;height:26px;" onclick="deleteLanguage('${l.code}')"><svg viewBox="0 0 24 24"><path d="M3 6h18M19 6v14a2 2 0 01-2 2H7a2 2 0 01-2-2V6m3 0V4a2 2 0 012-2h4a2 2 0 012 2v2"/></svg></button>`}
            </div>
        `).join('');
    }
}

async function saveLanguage() {
    const code = document.getElementById('lang-code').value.trim();
    const name = document.getElementById('lang-name').value.trim();
    if (code.length !== 2 || !name) return toast('Invalid 2-letter code or name', 'warn');
    const res = await api({ action: 'save_language', code, name });
    if (res.success) {
        document.getElementById('lang-code').value = '';
        document.getElementById('lang-name').value = '';
        loadLanguages();
        toast('Language saved', 'success');
    } else toast(res.error || 'Save failed', 'error');
}

async function deleteLanguage(code) {
    if (!confirm('Delete this system language?')) return;
    const res = await api({ action: 'delete_language', code });
    if (res.success) { loadLanguages(); toast('Language deleted', 'info'); }
}

// ── Series Editor ─────────────────────────────────────────────────────────────
async function openSeriesEditor(id = null, btn = null) {
    if (!btn && id) btn = document.querySelector(`.nav-item[data-id="${id}"]`);
    switchView('series-editor', btn);

    const actionEls = ['btn-preview', 'btn-export', 'btn-rollout', 'btn-delete', 'seasons-card', 'btn-pdf-export', 'btn-mp4-export', 'btn-ep-meta'];

    if (!id) {
        document.getElementById('editor-title').textContent = 'New Magazine Series';
        document.getElementById('series-id').value         = '';
        document.getElementById('series-title').value      = '';
        document.getElementById('series-status').value     = 'draft';
        document.getElementById('series-sort').value       = '0';
        document.getElementById('series-prefix').value     = '';
        document.getElementById('series-cover').value      = '';
        document.getElementById('series-template').value   = 'default';
        document.getElementById('series-desc').value       = '';
        document.getElementById('series-script').value     = '';
        document.getElementById('series-seo-kw').value     = '';
        document.getElementById('series-seo-desc').value   = '';
        
        document.getElementById('series-pdf-layout').value = 'anime_bleed';
        document.getElementById('series-pdf-page-size').value = 'A4_auto';
        document.getElementById('has-seasons-toggle').checked = false;

        document.getElementById('series-pdf-upright').checked = true;
        document.getElementById('series-pdf-landscape').checked = true;
        document.getElementById('series-pdf-disable-texts').checked = true;
        document.getElementById('series-pdf-disable-fuki').checked = true;
        document.getElementById('series-web-disable-texts').checked = true;
        document.getElementById('series-web-disable-fuki').checked = true;
        document.getElementById('series-is-adult').checked = false;

        renderLangCheckboxes('en');
        actionEls.forEach(e => document.getElementById(e).style.display = 'none');
    } else {
        document.getElementById('editor-title').textContent = 'Edit Magazine Series';
        const data = await api({ action: 'get_series_details', id });
        if (!data.success) return toast(data.error, 'error');

        const s = data.series;
        document.getElementById('series-id').value       = s.id;
        document.getElementById('series-title').value    = s.title;
        document.getElementById('series-status').value   = s.status;
        document.getElementById('series-sort').value     = s.sort_order || 0;
        document.getElementById('series-prefix').value   = s.asset_url_prefix || '';
        document.getElementById('series-cover').value    = s.cover_image_url || '';
        document.getElementById('series-template').value = s.template || 'default';
        document.getElementById('series-desc').value     = s.description || '';
        document.getElementById('series-script').value   = s.landing_page_script || '';
        document.getElementById('series-seo-kw').value   = s.seo_keywords || '';
        
        document.getElementById('series-seo-desc').value = s.seo_description || '';
        document.getElementById('series-pdf-layout').value = s.pdf_layout || 'anime_bleed';
        document.getElementById('series-pdf-page-size').value = s.pdf_page_size || 'A4_auto';

        const hasSeasonsLayer = parseInt(s.has_seasons || 0) === 1;

        document.getElementById('has-seasons-toggle').checked = hasSeasonsLayer;
        document.getElementById('series-pdf-upright').checked = parseInt(s.pdf_full_upright || 0) === 1;
        document.getElementById('series-pdf-landscape').checked = parseInt(s.pdf_full_landscape || 0) === 1;
        document.getElementById('series-pdf-disable-texts').checked = parseInt(s.pdf_disable_texts || 0) === 1;
        document.getElementById('series-pdf-disable-fuki').checked = parseInt(s.pdf_disable_fuki || 0) === 1;
        document.getElementById('series-web-disable-texts').checked = parseInt(s.web_disable_texts || 0) === 1;
        document.getElementById('series-web-disable-fuki').checked = parseInt(s.web_disable_fuki || 0) === 1;
        document.getElementById('series-is-adult').checked = parseInt(s.is_adult_18_plus || 0) === 1;

        renderLangCheckboxes(s.supported_languages || 'en');
        renderSeasonsArea(data, hasSeasonsLayer, s.id);

        actionEls.forEach(e => document.getElementById(e).style.display = '');
    }
}

// Called when the toggle changes — immediately saves + re-renders without full reload
async function onHasSeasonsChange() {
    const sid = document.getElementById('series-id').value;
    if (!sid) return; // new series, not saved yet

    const hasSeasonsLayer = document.getElementById('has-seasons-toggle').checked ? 1 : 0;

    // Persist the flag immediately
    const data = await api({ action: 'get_series_details', id: sid });
    if (!data.success) return;

    await saveSeries(true); // silent save to persist the toggle
    renderSeasonsArea(data, hasSeasonsLayer === 1, parseInt(sid));
    await reloadSeasonsData(parseInt(sid), hasSeasonsLayer === 1);
}

// Re-renders the entire seasons card area based on current mode
function renderSeasonsArea(data, hasSeasonsLayer, seriesId) {
    const flatBody    = document.getElementById('seasons-flat-body');
    const layeredBody = document.getElementById('seasons-layered-body');
    const cardTitle   = document.getElementById('seasons-card-title');

    if (hasSeasonsLayer) {
        cardTitle.textContent = 'Seasons & Cinemagics';
        flatBody.style.display    = 'none';
        layeredBody.style.display = '';

        seriesSeasonsData    = data.series_seasons || [];
        unassignedCinemagics = data.unseasoned_cinemagics || [];
        renderLayeredSeasons(seriesId);
    } else {
        cardTitle.textContent = 'Assigned Cinemagics';
        flatBody.style.display    = '';
        layeredBody.style.display = 'none';

        const list = document.getElementById('assigned-seasons-list');
        const seasons = data.seasons || [];
        list.innerHTML = seasons.map(ss => `
            <div class="assigned-season">
                <div class="assigned-season-title">#${ss.id} — ${escHtml(ss.name)}</div>
                <div style="display:flex;gap:4px;">
                    <button class="btn-icon" style="width:36px;height:36px;" title="Set Cover" onclick="openCinemagicCoverPicker(${seriesId}, ${ss.id})">
                        <svg viewBox="0 0 24 24"><rect x="3" y="3" width="16" height="16" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>
                    </button>
                    <button class="btn-icon" style="color:var(--red);width:36px;height:36px;" title="Remove"
                            onclick="removeSeason(${seriesId}, ${ss.id})">
                        <svg viewBox="0 0 24 24"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
                    </button>
                </div>
            </div>
        `).join('');
        if (!seasons.length)
            list.innerHTML = '<div style="font-size:13px;color:var(--text-muted);padding:10px 0;">No Cinemagics attached yet.</div>';

        loadUnassignedSeasons(seriesId);
    }
}

async function reloadSeasonsData(seriesId, hasSeasonsLayer) {
    const data = await api({ action: 'get_series_details', id: seriesId });
    if (!data.success) return;
    renderSeasonsArea(data, hasSeasonsLayer, seriesId);
}

// ── Layered seasons rendering ──────────────────────────────────────────────────
function renderLayeredSeasons(seriesId) {
    const container = document.getElementById('series-seasons-list');

    if (!seriesSeasonsData.length) {
        container.innerHTML = '<div style="font-size:13px;color:var(--text-muted);padding:4px 0;">No seasons yet. Add one below.</div>';
        return;
    }

    container.innerHTML = seriesSeasonsData.map(season => `
        <div class="series-season-block" data-season-id="${season.id}">
            <div class="series-season-hdr">
                <input class="season-title-input" type="text" value="${escHtml(season.title)}"
                       onblur="saveSeasonTitle(${seriesId}, ${season.id}, this.value)"
                       title="Click to rename season">
                <button class="btn-icon" style="color:var(--red);width:28px;height:28px;flex-shrink:0;"
                        onclick="deleteSeriesSeason(${seriesId}, ${season.id})" title="Delete season">
                    <svg viewBox="0 0 24 24"><path d="M3 6h18M19 6v14a2 2 0 01-2 2H7a2 2 0 01-2-2V6m3 0V4a2 2 0 012-2h4a2 2 0 012 2v2"/></svg>
                </button>
            </div>
            <div class="series-season-body">
                ${(season.cinemagics || []).length === 0
                    ? '<div class="season-empty">No Cinemagics in this season.</div>'
                    : (season.cinemagics || []).map(cm => `
                        <div class="season-cinemagic-row">
                            <span class="season-cinemagic-name">#${cm.id} — ${escHtml(cm.name)}</span>
                            <div style="display:flex;gap:4px;">
                                <button class="btn-icon" style="width:28px;height:28px;flex-shrink:0;" title="Set Cover" onclick="openCinemagicCoverPicker(${seriesId}, ${cm.id})">
                                    <svg viewBox="0 0 24 24"><rect x="3" y="3" width="16" height="16" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>
                                </button>
                                <button class="btn-icon" style="color:var(--red);width:28px;height:28px;flex-shrink:0;"
                                        onclick="removeCinemagicFromSeason(${seriesId}, ${cm.id})" title="Remove">
                                    <svg viewBox="0 0 24 24"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
                                </button>
                            </div>
                        </div>
                    `).join('')
                }
                <div class="season-add-row">
                    <select class="form-control season-cm-select" style="flex:1;padding:7px 10px;">
                        <option value="">— Add Cinemagic to this season —</option>
                        ${buildUnassignedOptions()}
                    </select>
                    <button class="btn-secondary" onclick="assignCinemagicToSeason(${seriesId}, ${season.id}, this)">+ Add</button>
                </div>
            </div>
        </div>
    `).join('');
}

function buildUnassignedOptions() {
    return unassignedCinemagics.map(cm =>
        `<option value="${cm.id}">#${cm.id} — ${escHtml(cm.name)}</option>`
    ).join('');
}

async function addSeriesSeason() {
    const sid = document.getElementById('series-id').value;
    if (!sid) { toast('Save the series first', 'error'); return; }
    const res = await api({ action: 'save_series_season', series_id: sid, title: 'New Season' });
    if (res.success) {
        await reloadSeasonsData(parseInt(sid), true);
    } else toast(res.error || 'Failed', 'error');
}

async function saveSeasonTitle(seriesId, seasonId, newTitle) {
    if (!newTitle.trim()) return;
    await api({ action: 'save_series_season', series_id: seriesId, id: seasonId, title: newTitle.trim() });
}

async function deleteSeriesSeason(seriesId, seasonId) {
    if (!confirm('Delete this season? Cinemagics will be detached but not deleted.')) return;
    const res = await api({ action: 'delete_series_season', series_id: seriesId, season_id: seasonId });
    if (res.success) {
        toast('Season deleted', 'info');
        await reloadSeasonsData(seriesId, true);
    } else toast(res.error || 'Failed', 'error');
}

async function assignCinemagicToSeason(seriesId, seasonId, btn) {
    const select = btn.previousElementSibling;
    const cmId = parseInt(select.value);
    if (!cmId) { toast('Select a Cinemagic first', 'error'); return; }
    const res = await api({ action: 'assign_cinemagic_to_series_season', series_id: seriesId, cinemagic_id: cmId, season_id: seasonId });
    if (res.success) {
        await reloadSeasonsData(seriesId, true);
    } else toast(res.error || 'Failed', 'error');
}

async function removeCinemagicFromSeason(seriesId, cmId) {
    if (!confirm('Remove this Cinemagic from the series?')) return;
    const res = await api({ action: 'remove_cinemagic_from_series_season', series_id: seriesId, cinemagic_id: cmId });
    if (res.success) {
        toast('Removed', 'info');
        await reloadSeasonsData(seriesId, true);
    } else toast(res.error || 'Failed', 'error');
}

// ── PDF Browser Logic ─────────────────────────────────────────────────────────

let _bgPdfSyncTimer = null;
let _bgPdfSyncRunning = false;

async function syncPendingPdfJobsBackground(manual = false) {
    if (_bgPdfSyncRunning) return;
    _bgPdfSyncRunning = true;
    clearTimeout(_bgPdfSyncTimer);
    try {
        const res = await api({ action: 'sync_pending_pdf_jobs' });
        if (!res || !res.success) return;

        const collectedCount = (res.collected || []).length;
        if (collectedCount > 0) {
            toast(`Collected ${collectedCount} finished PDF export${collectedCount === 1 ? '' : 's'}!`, 'success');
        } else if (manual && res.active === 0 && res.errors === 0) {
            toast('PDF jobs are up to date.', 'success');
        }

        if (collectedCount > 0 || res.errors > 0 || manual) {
            if (document.getElementById('view-pdf-export')?.classList.contains('active')) {
                await refreshPdfJobs();
            }
            if (document.getElementById('view-pdf-browser')?.classList.contains('active')) {
                await loadGalleryPdfs();
            }
        }

        if ((res.active || 0) > 0) {
            _bgPdfSyncTimer = setTimeout(() => syncPendingPdfJobsBackground(false), 5000);
        }
    } finally {
        _bgPdfSyncRunning = false;
    }
}

async function loadGallerySeriesSelect() {
    syncPendingPdfJobsBackground(false);
    initSidebarSeriesDrag('sidebar-series-published');
    initSidebarSeriesDrag('sidebar-series-drafts');
    initDashboardGridDrag();
    initPurgePref();
    const data = await api({ action: 'get_series_list' });
    const sel = document.getElementById('gallery-series-select');
    if (!sel) return;
    if (!data.success || !data.series.length) {
        sel.innerHTML = '<option value="">— No series found —</option>';
        return;
    }
    const currentVal = sel.value || (pdfExport.seriesId ? String(pdfExport.seriesId) : '');
    sel.innerHTML = '<option value="">— Select a series —</option>' +
        data.series.map(s => `<option value="${s.id}">${escHtml(s.title)}</option>`).join('');
    if (currentVal) {
        sel.value = currentVal;
        loadGalleryPdfs();
    }
}

async function loadGalleryPdfs() {
    const sid = document.getElementById('gallery-series-select').value;
    const listEl = document.getElementById('gallery-pdf-list');
    if (!sid) { listEl.innerHTML = '<div style="color:var(--text-dim);font-size:12px;font-family:var(--font-mono);">Select a series above.</div>'; return; }

    listEl.innerHTML = '<div class="spinner"></div>';
    const data = await api({ action: 'get_cinemagic_pdfs', series_id: sid });
    if (!data.success || !data.pdfs.length) {
        listEl.innerHTML = '<div style="color:var(--text-dim);font-size:12px;font-family:var(--font-mono);">No exported PDFs found for this series. Generate them first via PDF Export.</div>';
        return;
    }

    listEl.innerHTML = data.pdfs.map(p => `
        <div class="pdf-row" style="display:flex;align-items:center;gap:10px;padding:10px 14px;background:var(--bg-float);border:1px solid var(--border);border-radius:var(--radius);margin-bottom:6px;flex-wrap:wrap;">
            <span class="pdf-name" style="font-family:var(--font-mono);font-size:11px;color:var(--text-bright);flex:1;word-break:break-all;line-height:1.4;">
                <strong style="color:var(--text-bright);">${escHtml(p.sequence_name)}</strong>
                <span style="color:var(--amber);font-size:10px;font-weight:700;"> [${escHtml(p.lang)}]</span><br>
                <span style="font-size:10px;color:var(--text-dim);">${escHtml(p.filename)}</span>
            </span>
            <span class="pdf-size" style="font-size:11px;color:var(--text-dim);flex-shrink:0;">${fmtBytes(p.size)}</span>
            <a class="btn-primary" style="padding:5px 14px;font-size:10px;text-decoration:none;" href="api.php?action=download_pdf&path=${encodeURIComponent(p.rel_path)}" download>Download PDF</a>
        </div>
    `).join('');
}

function fmtBytes(b) {
    if (b < 1024) return b + ' B';
    if (b < 1048576) return (b/1024).toFixed(1) + ' KB';
    return (b/1048576).toFixed(1) + ' MB';
}

// ── Flat seasons (original) ────────────────────────────────────────────────────
async function loadUnassignedSeasons(seriesId) {
    const data = await api({ action: 'get_unassigned_seasons', series_id: seriesId });
    if (!data.success) return;
    document.getElementById('unassigned-seasons').innerHTML =
        '<option value="">— Select an unassigned Cinemagic to attach —</option>' +
        data.seasons.map(ss => `<option value="${ss.id}">#${ss.id} — ${escHtml(ss.name)}</option>`).join('');
}

async function saveSeries(silent = false) {
    const langs = Array.from(document.querySelectorAll('.lang-cb:checked')).map(cb => cb.value).join(',');
    const hasSeasonsLayer = document.getElementById('has-seasons-toggle').checked ? 1 : 0;
    const pdfFullUpright  = document.getElementById('series-pdf-upright').checked ? 1 : 0;
    const pdfFullLandscape = document.getElementById('series-pdf-landscape').checked ? 1 : 0;
    const pdfDisableTexts = document.getElementById('series-pdf-disable-texts').checked ? 1 : 0;
    const pdfDisableFuki  = document.getElementById('series-pdf-disable-fuki').checked ? 1 : 0;
    const webDisableTexts = document.getElementById('series-web-disable-texts').checked ? 1 : 0;
    const webDisableFuki  = document.getElementById('series-web-disable-fuki').checked ? 1 : 0;
    const isAdult18Plus   = document.getElementById('series-is-adult').checked ? 1 : 0;
    const pdfLayout       = document.getElementById('series-pdf-layout').value;
    const pdfPageSize     = document.getElementById('series-pdf-page-size').value;
    const payload = {
        action:              'save_series',
        id:                  document.getElementById('series-id').value,
        title:               document.getElementById('series-title').value.trim(),
        description:         document.getElementById('series-desc').value.trim(),
        status:              document.getElementById('series-status').value,
        sort_order:          document.getElementById('series-sort').value,
        cover_image_url:     document.getElementById('series-cover').value.trim(),
        template:            document.getElementById('series-template').value,
        supported_languages: langs,
        asset_url_prefix:    document.getElementById('series-prefix').value.trim(),
        landing_page_script: document.getElementById('series-script').value.trim(),
        seo_keywords:        document.getElementById('series-seo-kw').value.trim(),
        seo_description:     document.getElementById('series-seo-desc').value.trim(),
        has_seasons:         hasSeasonsLayer,
        pdf_full_upright:    pdfFullUpright,
        pdf_full_landscape:  pdfFullLandscape,
        pdf_disable_texts:   pdfDisableTexts,
        pdf_disable_fuki:    pdfDisableFuki,
        pdf_layout:          pdfLayout,
        pdf_page_size:       pdfPageSize,
        web_disable_texts:   webDisableTexts,
        web_disable_fuki:    webDisableFuki,
        is_adult_18_plus:    isAdult18Plus,
    };

    if (!payload.title) return toast('Title required', 'error');
    const data = await api(payload);
    if (data.success) {
        if (!silent) toast('Series saved successfully', 'success');
        refreshCurrent();
        if (!payload.id) openSeriesEditor(data.id);
    } else toast(data.error || 'Failed to save', 'error');
}

async function deleteSeries() {
    const id = document.getElementById('series-id').value;
    if (!id || !confirm('Permanently delete this Series? Seasons and Episodes will NOT be deleted.')) return;
    const data = await api({ action: 'delete_series', id });
    if (data.success) {
        toast('Series deleted', 'info');
        refreshCurrent();
        switchView('dashboard', document.querySelector('.nav-item[data-view="dashboard"]'));
    }
}

async function assignSeason() {
    const sid = document.getElementById('series-id').value;
    const cid = document.getElementById('unassigned-seasons').value;
    if (!cid) return toast('Please select a season first', 'error');
    const data = await api({ action: 'assign_season', series_id: sid, cinemagic_id: cid });
    if (data.success) { toast('Season attached', 'success'); openSeriesEditor(sid); }
}

async function removeSeason(sid, cid) {
    if (!confirm('Detach this season from the series?')) return;
    const data = await api({ action: 'remove_season', series_id: sid, cinemagic_id: cid });
    if (data.success) { toast('Season removed', 'info'); openSeriesEditor(sid); }
}

function previewSeries() {
    const id = document.getElementById('series-id').value;
    window.open(`api.php?action=preview_series&id=${id}`, '_blank');
}

function exportSeries() {
    document.getElementById('exportModalBackdrop').classList.add('active');
}

function closeExportModal() {
    document.getElementById('exportModalBackdrop').classList.remove('active');
}

function triggerSeriesExport(excludeAssets) {
    const id = document.getElementById('series-id').value;
    window.location.href = `api.php?action=export_series_zip&id=${id}&exclude_assets=${excludeAssets}`;
    closeExportModal();
}

let _rolloutModalRunning = false;
let _rolloutTimerHandle  = null;
let _rolloutStartMs      = 0;
let _rolloutStepCount    = 0;

function formatElapsed(ms) {
    const sec = Math.floor(ms / 1000);
    const m = String(Math.floor(sec / 60)).padStart(2, '0');
    const s = String(sec % 60).padStart(2, '0');
    return `${m}:${s}`;
}

function openRolloutStatusModal(title) {
    _rolloutModalRunning = true;
    _rolloutStepCount = 0;
    _rolloutStartMs = Date.now();

    document.getElementById('rollout-modal-title').textContent = title;
    const badge = document.getElementById('rollout-modal-badge');
    badge.className = 'pdf-status-badge processing';
    badge.textContent = 'RUNNING';

    document.getElementById('rollout-modal-spinner').style.display = 'inline-block';
    document.getElementById('rollout-modal-x').disabled = true;
    const closeBtn = document.getElementById('rollout-modal-close-btn');
    closeBtn.disabled = true;
    closeBtn.textContent = 'Running…';

    document.getElementById('rollout-modal-steps').textContent = '0 steps';
    document.getElementById('rollout-modal-elapsed').textContent = '00:00';
    document.getElementById('rollout-status-log').innerHTML = '';

    clearInterval(_rolloutTimerHandle);
    _rolloutTimerHandle = setInterval(() => {
        document.getElementById('rollout-modal-elapsed').textContent = formatElapsed(Date.now() - _rolloutStartMs);
    }, 500);

    document.getElementById('rolloutStatusModalBackdrop').classList.add('active');
}

function appendRolloutLog(msg, level = 'info') {
    const box = document.getElementById('rollout-status-log');
    if (!box) return;
    const nearBottom = (box.scrollHeight - box.scrollTop - box.clientHeight) < 48;

    const line = document.createElement('div');
    line.className = `cli-line-${level}`;
    line.textContent = msg;
    box.appendChild(line);

    _rolloutStepCount++;
    document.getElementById('rollout-modal-steps').textContent = `${_rolloutStepCount} step${_rolloutStepCount === 1 ? '' : 's'}`;

    if (nearBottom) {
        box.scrollTop = box.scrollHeight;
    }
}

function finishRolloutStatusModal(ok) {
    _rolloutModalRunning = false;
    clearInterval(_rolloutTimerHandle);
    document.getElementById('rollout-modal-elapsed').textContent = formatElapsed(Date.now() - _rolloutStartMs);
    document.getElementById('rollout-modal-spinner').style.display = 'none';

    const badge = document.getElementById('rollout-modal-badge');
    badge.className = `pdf-status-badge ${ok ? 'done' : 'error'}`;
    badge.textContent = ok ? 'QUEUED' : 'ERROR';

    document.getElementById('rollout-modal-x').disabled = false;
    const closeBtn = document.getElementById('rollout-modal-close-btn');
    closeBtn.disabled = false;
    closeBtn.textContent = 'Done';
}

function closeRolloutStatusModal() {
    if (_rolloutModalRunning) return;
    document.getElementById('rolloutStatusModalBackdrop').classList.remove('active');
}

function handleRolloutStreamLine(line) {
    const trimmed = line.trim();
    if (!trimmed) return;
    let pkt;
    try {
        pkt = JSON.parse(trimmed);
    } catch (e) {
        appendRolloutLog(trimmed, 'info');
        return;
    }
    if (pkt.type === 'log') {
        appendRolloutLog(pkt.msg, pkt.level || 'info');
    } else if (pkt.type === 'done') {
        const res = pkt.result || {};
        if (res.success) {
            const msg = res.count !== undefined
                ? `Rolled out ${res.count} published series to GitHub sync queue!`
                : 'Rollout queued to Forge Jobs!';
            appendRolloutLog(`✓ ${msg}`, 'success');
            finishRolloutStatusModal(true);
            toast(msg, 'success');
        } else {
            const err = res.error || 'Rollout failed';
            appendRolloutLog(`✗ ${err}`, 'error');
            finishRolloutStatusModal(false);
            toast(err, 'error');
        }
    }
}

async function runStreamingRollout(modalTitle, formParams) {
    openRolloutStatusModal(modalTitle);
    const body = new FormData();
    Object.entries(formParams).forEach(([k, v]) => body.append(k, v));

    try {
        const resp = await fetch('api.php', { method: 'POST', body });
        if (!resp.ok) throw new Error(`HTTP ${resp.status}`);

        if (!resp.body || !resp.body.getReader) {
            const txt = await resp.text();
            txt.split('\n').forEach(handleRolloutStreamLine);
            if (_rolloutModalRunning) finishRolloutStatusModal(true);
            return;
        }

        const reader = resp.body.getReader();
        const decoder = new TextDecoder();
        let buffer = '';

        while (true) {
            const { value, done } = await reader.read();
            if (done) break;
            buffer += decoder.decode(value, { stream: true });
            const lines = buffer.split('\n');
            buffer = lines.pop();
            for (const l of lines) handleRolloutStreamLine(l);
        }
        if (buffer.trim()) handleRolloutStreamLine(buffer);
        if (_rolloutModalRunning) finishRolloutStatusModal(true);
    } catch (err) {
        appendRolloutLog(`✗ ${err.message}`, 'error');
        finishRolloutStatusModal(false);
        toast(err.message || 'Rollout failed', 'error');
    }
}

function initPurgePref() {
    const cb = document.getElementById('purge-after-push-cb');
    if (!cb) return;
    try {
        const saved = localStorage.getItem('sage_cm_purge_after_push');
        cb.checked = saved === null ? true : saved === '1';
    } catch (e) {}
}

function savePurgePref() {
    const cb = document.getElementById('purge-after-push-cb');
    if (!cb) return;
    try { localStorage.setItem('sage_cm_purge_after_push', cb.checked ? '1' : '0'); } catch (e) {}
}

function isPurgeAfterPush() {
    const cb = document.getElementById('purge-after-push-cb');
    return cb ? cb.checked : true;
}

async function rolloutSeries() {
    const id = document.getElementById('series-id').value;
    const title = document.getElementById('series-title').value.trim() || `Series #${id}`;
    if (!confirm('Rollout this Magazine Series to GitHub Pages repository?')) return;
    await runStreamingRollout(`Rollout — ${title}`, {
        action: 'rollout_series_stream',
        id,
        purge_after_push: isPurgeAfterPush() ? '1' : '0',
    });
}

async function rolloutAllPublished() {
    const purge = isPurgeAfterPush();
    const promptMsg = purge
        ? 'Auto-purge is ON: rolling out ALL active published series at once will temporarily fetch their remote Git folders before pushing and purging.\n\nContinue? (Usually rolling out individual series is faster.)'
        : 'Rollout ALL active (non-paused) published Magazine Series to GitHub Pages?';
    if (!confirm(promptMsg)) return;
    if (window.innerWidth <= 960 && document.getElementById('sidebar')?.classList.contains('open')) {
        toggleSidebar();
    }
    const btn = document.getElementById('btn-rollout-all-published');
    const origHtml = btn.innerHTML;
    btn.disabled = true;
    btn.textContent = 'Rolling out…';
    try {
        await runStreamingRollout('Rollout All Published Series', {
            action: 'rollout_all_published_stream',
            purge_after_push: purge ? '1' : '0',
        });
    } finally {
        btn.disabled = false;
        btn.innerHTML = origHtml;
    }
}

// ── Episode Meta Modal ────────────────────────────────────────────────────────
async function openEpisodeMetaModal() {
    const sid = document.getElementById('series-id').value;
    if (!sid) return;

    document.getElementById('epMetaBackdrop').classList.add('active');
    document.getElementById('ep-meta-fields').style.display = 'none';
    
    const sel = document.getElementById('ep-meta-select');
    sel.innerHTML = '<option value="">— Loading... —</option>';
    
    const res = await api({ action: 'get_series_episodes', series_id: sid });
    if (!res.success || !res.episodes || !res.episodes.length) {
        sel.innerHTML = '<option value="">— No episodes attached —</option>';
        return;
    }
    
    sel.innerHTML = '<option value="">— Select Episode —</option>' +
        res.episodes.map(ep => `<option value="${ep.id}" data-cid="${ep.cinemagic_id}">${escHtml(ep.season_name)}: ${escHtml(ep.name)}</option>`).join('');
}

function closeEpisodeMetaModal() {
    document.getElementById('epMetaBackdrop').classList.remove('active');
}

async function loadEpisodeMeta() {
    const sel = document.getElementById('ep-meta-select');
    const seqId = sel.value;
    const opt = sel.options[sel.selectedIndex];
    const cid = opt ? opt.getAttribute('data-cid') : null;
    
    if (!seqId || !cid) {
        document.getElementById('ep-meta-fields').style.display = 'none';
        return;
    }
    
    document.getElementById('ep-meta-cinemagic-id').value = cid;
    
    const res = await api({ action: 'get_episode_meta', cinemagic_id: cid, sequence_id: seqId });
    const meta = res.success ? (res.meta || {}) : {};
    
    document.getElementById('ep-cover').value    = meta.cover_image_url || '';
    document.getElementById('ep-seo-kw').value   = meta.seo_keywords || '';
    document.getElementById('ep-seo-desc').value = meta.seo_description || '';
    
    const list = document.getElementById('ep-social-list');
    list.innerHTML = '';
    
    let socials = [];
    try { socials = meta.social_links ? JSON.parse(meta.social_links) : []; } catch(e){}
    
    if (!socials.length) {
        socials = [
            { type: 'instagram', url: 'https://www.instagram.com/starlightguardianscom/' },
            { type: 'youtube', url: 'https://www.youtube.com/@starlightguardianscom' },
            { type: 'newsletter', url: 'https://petersebring.com/newsletter.php' }
        ];
    }
    
    if (socials.length) {
        socials.forEach(s => addSocialLinkRow(s.type, s.url));
    }
    
    document.getElementById('ep-meta-fields').style.display = 'flex';
}

function addSocialLinkRow(type = 'instagram', url = '') {
    const list = document.getElementById('ep-social-list');
    const row = document.createElement('div');
    row.className = 'social-row';
    row.style.display = 'flex'; row.style.gap = '8px';
    row.innerHTML = `
        <select class="form-control social-type" style="width:120px;">
            <option value="instagram" ${type==='instagram'?'selected':''}>Instagram</option>
            <option value="youtube" ${type==='youtube'?'selected':''}>YouTube</option>
            <option value="facebook" ${type==='facebook'?'selected':''}>Facebook</option>
            <option value="twitter" ${type==='twitter'?'selected':''}>Twitter/X</option>
            <option value="newsletter" ${type==='newsletter'?'selected':''}>Newsletter</option>
        </select>
        <input type="text" class="form-control social-url" placeholder="https://..." value="${escHtml(url)}" style="flex:1;">
        <button class="btn-icon" style="color:var(--red);" onclick="this.parentElement.remove()">
            <svg viewBox="0 0 24 24"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
        </button>
    `;
    list.appendChild(row);
}

async function saveEpisodeMeta() {
    const seqId = document.getElementById('ep-meta-select').value;
    const cid   = document.getElementById('ep-meta-cinemagic-id').value;
    if (!seqId || !cid) return;
    
    const socials = [];
    document.querySelectorAll('.social-row').forEach(row => {
        const type = row.querySelector('.social-type').value;
        const url  = row.querySelector('.social-url').value.trim();
        if (url) socials.push({ type, url });
    });
    
    const payload = {
        action: 'save_episode_meta',
        cinemagic_id: cid,
        sequence_id: seqId,
        cover_image_url: document.getElementById('ep-cover').value.trim(),
        seo_keywords:    document.getElementById('ep-seo-kw').value.trim(),
        seo_description: document.getElementById('ep-seo-desc').value.trim(),
        social_links:    JSON.stringify(socials)
    };
    
    const res = await api(payload);
    if (res.success) {
        toast('Episode meta saved!', 'success');
    } else {
        toast(res.error || 'Failed to save', 'error');
    }
}

// ── PDF Export ────────────────────────────────────────────────────────────────
async function openPdfExportView() {
    const id    = parseInt(document.getElementById('series-id').value);
    const title = document.getElementById('series-title').value.trim();
    const langs = Array.from(document.querySelectorAll('.lang-cb:checked')).map(cb => cb.value);

    pdfExport.seriesId    = id;
    pdfExport.seriesTitle = title;
    pdfExport.seriesLangs = langs;

    document.getElementById('pdf-series-label').textContent = title;

    document.getElementById('pdf-lang-checkboxes').innerHTML = systemLanguages
        .filter(l => langs.includes(l.code))
        .map(l => `
            <label style="display:flex;align-items:center;gap:6px;font-size:13px;cursor:pointer;
                          background:var(--bg-float);padding:6px 12px;border-radius:6px;border:1px solid var(--border);">
                <input type="checkbox" value="${l.code}" class="pdf-lang-cb" checked>
                ${escHtml(l.name)}
            </label>
        `).join('');

    await loadPdfEpisodeList(id);
    await refreshPdfJobs();
    switchView('pdf-export');
}

function backFromPdfExport() {
    const btn = document.querySelector(`.nav-item[data-id="${pdfExport.seriesId}"]`);
    openSeriesEditor(pdfExport.seriesId, btn);
}

async function loadPdfEpisodeList(seriesId) {
    const sel = document.getElementById('pdf-sequence-select');
    sel.innerHTML = '<option value="">— Loading… —</option>';
    const selMp4 = document.getElementById('mp4-sequence-select');
    if (selMp4) selMp4.innerHTML = '<option value="">— Loading… —</option>';

    const res = await api({ action: 'get_series_episodes', series_id: seriesId });
    
    if (!res.success || !res.episodes || !res.episodes.length) {
        sel.innerHTML = '<option value="">— No episodes attached to this series —</option>';
        if (selMp4) selMp4.innerHTML = '<option value="">— No episodes attached to this series —</option>';
        return;
    }

    const optionsHtml = '<option value="">— Select Episode / Issue —</option>' +
        res.episodes.map(ep => `<option value="${ep.id}">${escHtml(ep.season_name)}: ${escHtml(ep.name)} (#${ep.id})</option>`).join('');
    
    sel.innerHTML = optionsHtml;
    if (selMp4) selMp4.innerHTML = optionsHtml;
}

async function submitPdfExportJob() {
    const pyapiUrl = document.getElementById('pdf-pyapi-url').value.trim().replace(/\/$/, '') || 'http://localhost:8009';

    const seqId = parseInt(document.getElementById('pdf-sequence-select').value);
    if (!seqId) return toast('Select an episode first', 'error');

    const langs = Array.from(document.querySelectorAll('.pdf-lang-cb:checked')).map(cb => cb.value);
    if (!langs.length) return toast('Select at least one language', 'error');

    const btn = document.getElementById('pdf-submit-btn');
    btn.disabled = true;
    btn.textContent = 'Submitting to PyAPI...';

    try {
        const res = await api({
            action:      'submit_pdf_export_job',
            series_id:   pdfExport.seriesId,
            sequence_id: seqId,
            languages:   langs.join(','),
            pyapi_url:   pyapiUrl
        });

        if (!res.success) throw new Error(res.error || 'Submission failed on server');

        const pyJobId = res.pyapi_job_id;
        const jobDbId = res.job_db_id;

        toast(`Job submitted — ID: ${pyJobId.slice(0, 8)}…`, 'success');

        pdfExport.activeJobs[pyJobId] = { job_db_id: jobDbId, pyapi_url: pyapiUrl, ready: false };
        schedulePdfPoll(pyJobId);
        await refreshPdfJobs();

    } catch (err) {
        toast('Export failed: ' + err.message, 'error');
    } finally {
        btn.disabled = false;
        btn.textContent = 'Generate PDF Export';
    }
}

function schedulePdfPoll(pyJobId) {
    setTimeout(() => pollPdfJob(pyJobId), 3000);
}

async function pollPdfJob(pyJobId) {
    const info = pdfExport.activeJobs[pyJobId];
    if (!info) return;
    try {
        const res = await api({
            action:       'poll_pyapi_job',
            job_db_id:    info.job_db_id,
            pyapi_job_id: pyJobId,
            pyapi_url:    info.pyapi_url
        });

        if (!res.success) throw new Error(res.error || 'Server proxy poll failed');

        await refreshPdfJobs();

        if (res.status === 'done') {
            info.ready = true;
            toast('PDF export ready! Download below.', 'success');
        } else if (res.status === 'error') {
            toast('PDF job error: ' + (res.error_message || 'unknown'), 'error');
            delete pdfExport.activeJobs[pyJobId];
        } else {
            schedulePdfPoll(pyJobId);
        }
    } catch (e) {
        console.warn('Poll error', pyJobId, e);
        schedulePdfPoll(pyJobId);
    }
}

async function refreshPdfJobs() {
    if (!pdfExport.seriesId) return;
    const data = await api({ action: 'get_pdf_jobs', series_id: pdfExport.seriesId });
    const container = document.getElementById('pdf-jobs-list');
    if (!data.success || !data.jobs || !data.jobs.length) {
        container.innerHTML = '<div style="color:var(--text-muted);font-size:13px;">No jobs yet.</div>';
        return;
    }

    container.innerHTML = data.jobs.map(job => {
        const pyJobId = job.pyapi_job_id || Object.entries(pdfExport.activeJobs).find(([, v]) => v.job_db_id == job.id)?.[0];
        
        if ((job.status === 'pending' || job.status === 'processing') && job.pyapi_job_id) {
            const pyapiUrl = job.pyapi_url || document.getElementById('pdf-pyapi-url').value.trim() || 'http://localhost:8009';
            if (!pdfExport.activeJobs[job.pyapi_job_id]) {
                pdfExport.activeJobs[job.pyapi_job_id] = {
                    job_db_id: job.id,
                    pyapi_url: pyapiUrl,
                    ready: false
                };
                schedulePdfPoll(job.pyapi_job_id);
            }
        }

        const isActive = !!pyJobId && (job.status === 'pending' || job.status === 'processing');

        let downloadButtons = '';
        if (job.status === 'done') {
            const langs = (job.languages || 'en').split(',').map(l => l.trim()).filter(Boolean);
            const buttons = langs.map(l => {
                const pdfRel = `media/magazines/series_${job.series_id}/magazine_seq${job.sequence_id}_${l}.pdf`;
                return `<a class="btn-primary" style="padding:4px 10px;font-size:10px;text-decoration:none;" 
                           href="api.php?action=download_pdf&path=${encodeURIComponent(pdfRel)}" 
                           download>PDF (${escHtml(l.toUpperCase())})</a>`;
            }).join(' ');

            downloadButtons = `<div style="display:flex;gap:6px;flex-wrap:wrap;align-items:center;margin-top:6px;">
                ${buttons}
            </div>`;
        }

        return `<div class="pdf-job-row" style="flex-direction:column;align-items:stretch;gap:8px;">
            <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap;">
                <div style="flex:1;min-width:0;">
                    <div style="font-size:12px;font-weight:600;color:var(--text-bright);
                                white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">
                        Seq #${job.sequence_id} &middot; ${escHtml(job.languages)}
                    </div>
                    <div style="font-size:10px;color:var(--text-muted);margin-top:2px;">${escHtml(job.created_at)}</div>
                    ${job.error_message
                        ? `<div style="font-size:10px;color:var(--red);margin-top:2px;">${escHtml(job.error_message)}</div>`
                        : ''}
                </div>
                <div style="display:flex;align-items:center;gap:8px;">
                    <span class="pdf-status-badge ${job.status}">${job.status.toUpperCase()}</span>
                    ${isActive
                        ? `<div class="spinner" style="width:16px;height:16px;margin:0;"></div>`
                        : ''}
                </div>
            </div>
            ${downloadButtons}
        </div>`;
    }).join('');
}

// ── MP4 Export ────────────────────────────────────────────────────────────────
const mp4Export = {
    seriesId:    0,
    seriesTitle: '',
    activeJobs:  {},
};

async function openMp4ExportView() {
    const id    = parseInt(document.getElementById('series-id').value);
    const title = document.getElementById('series-title').value.trim();

    mp4Export.seriesId    = id;
    mp4Export.seriesTitle = title;

    document.getElementById('mp4-series-label').textContent = title;
    
    let savedPy = localStorage.getItem('sage_pyapi_url') || 'http://localhost:8009';
    document.getElementById('mp4-pyapi-url').value = savedPy;

    await loadPdfEpisodeList(id); 
    await refreshMp4Jobs();
    switchView('mp4-export');
}

function backFromMp4Export() {
    const btn = document.querySelector(`.nav-item[data-id="${mp4Export.seriesId}"]`);
    openSeriesEditor(mp4Export.seriesId, btn);
}

async function submitMp4ExportJob() {
    const pyapiUrl = document.getElementById('mp4-pyapi-url').value.trim().replace(/\/$/, '') || 'http://localhost:8009';
    localStorage.setItem('sage_pyapi_url', pyapiUrl); // keep in sync

    const seqId = parseInt(document.getElementById('mp4-sequence-select').value);
    if (!seqId) return toast('Select an episode first', 'error');

    const btn = document.getElementById('mp4-submit-btn');
    btn.disabled = true;
    btn.textContent = 'Submitting to PyAPI...';

    try {
        const res = await api({
            action:      'submit_mp4_export_job',
            series_id:   mp4Export.seriesId,
            sequence_id: seqId,
            pyapi_url:   pyapiUrl
        });

        if (!res.success) throw new Error(res.error || 'Submission failed on server');

        const pyJobId = res.pyapi_job_id;
        const jobDbId = res.job_db_id;

        toast(`Job submitted — ID: ${pyJobId.slice(0, 8)}…`, 'success');

        mp4Export.activeJobs[pyJobId] = { job_db_id: jobDbId, pyapi_url: pyapiUrl, ready: false };
        scheduleMp4Poll(pyJobId);
        await refreshMp4Jobs();

    } catch (err) {
        toast('Export failed: ' + err.message, 'error');
    } finally {
        btn.disabled = false;
        btn.textContent = 'Generate MP4 Export';
    }
}

function scheduleMp4Poll(pyJobId) {
    setTimeout(() => pollMp4Job(pyJobId), 4000);
}

async function pollMp4Job(pyJobId) {
    const info = mp4Export.activeJobs[pyJobId];
    if (!info) return;
    try {
        const res = await api({
            action:       'poll_pyapi_mp4_job',
            job_db_id:    info.job_db_id,
            pyapi_job_id: pyJobId,
            pyapi_url:    info.pyapi_url
        });

        if (!res.success) throw new Error(res.error || 'Server proxy poll failed');

        await refreshMp4Jobs();

        if (res.status === 'done') {
            info.ready = true;
            toast('MP4 export ready! Download below.', 'success');
        } else if (res.status === 'error') {
            toast('MP4 job error: ' + (res.error_message || 'unknown'), 'error');
            delete mp4Export.activeJobs[pyJobId];
        } else {
            scheduleMp4Poll(pyJobId);
        }
    } catch (e) {
        console.warn('Poll error', pyJobId, e);
        scheduleMp4Poll(pyJobId);
    }
}

async function refreshMp4Jobs() {
    if (!mp4Export.seriesId) return;
    const data = await api({ action: 'get_mp4_jobs', series_id: mp4Export.seriesId });
    const container = document.getElementById('mp4-jobs-list');
    if (!data.success || !data.jobs || !data.jobs.length) {
        container.innerHTML = '<div style="color:var(--text-muted);font-size:13px;">No jobs yet.</div>';
        return;
    }

    container.innerHTML = data.jobs.map(job => {
        const pyJobId = job.pyapi_job_id || Object.entries(mp4Export.activeJobs).find(([, v]) => v.job_db_id == job.id)?.[0];
        
        if ((job.status === 'pending' || job.status === 'processing') && job.pyapi_job_id) {
            const pyapiUrl = job.pyapi_url || document.getElementById('mp4-pyapi-url').value.trim() || 'http://localhost:8009';
            if (!mp4Export.activeJobs[job.pyapi_job_id]) {
                mp4Export.activeJobs[job.pyapi_job_id] = {
                    job_db_id: job.id,
                    pyapi_url: pyapiUrl,
                    ready: false
                };
                scheduleMp4Poll(job.pyapi_job_id);
            }
        }

        const isActive = !!pyJobId && (job.status === 'pending' || job.status === 'processing');

        let downloadButtons = '';
        if (job.status === 'done' && job.result_mp4) {
            const mp4Rel = job.result_mp4;
            downloadButtons = `<div style="display:flex;gap:6px;flex-wrap:wrap;align-items:center;margin-top:6px;">
                <a class="btn-primary" style="padding:4px 10px;font-size:10px;text-decoration:none;" 
                   href="api.php?action=download_pdf&path=${encodeURIComponent(mp4Rel)}" 
                   download>Download MP4</a>
                <button class="btn-icon" style="color:var(--red); width:26px; height:26px; padding:0; border:1px solid var(--red); background:rgba(239,68,68,0.1);" 
                        onclick="deleteMp4File(${job.id})" title="Delete MP4 to save disk space">
                    <svg viewBox="0 0 24 24" style="width:12px;height:12px;"><path d="M3 6h18M19 6v14a2 2 0 01-2 2H7a2 2 0 01-2-2V6m3 0V4a2 2 0 012-2h4a2 2 0 012 2v2"/></svg>
                </button>
            </div>`;
        }

        return `<div class="pdf-job-row" style="flex-direction:column;align-items:stretch;gap:8px;">
            <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap;">
                <div style="flex:1;min-width:0;">
                    <div style="font-size:12px;font-weight:600;color:var(--text-bright);
                                white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">
                        Seq #${job.sequence_id}
                    </div>
                    <div style="font-size:10px;color:var(--text-muted);margin-top:2px;">${escHtml(job.created_at)}</div>
                    ${job.error_message
                        ? `<div style="font-size:10px;color:var(--red);margin-top:2px;">${escHtml(job.error_message)}</div>`
                        : ''}
                </div>
                <div style="display:flex;align-items:center;gap:8px;">
                    <span class="pdf-status-badge ${job.status}">${job.status.toUpperCase()}</span>
                    ${isActive
                        ? `<div class="spinner" style="width:16px;height:16px;margin:0;"></div>`
                        : ''}
                </div>
            </div>
            ${downloadButtons}
        </div>`;
    }).join('');
}


async function deleteMp4File(jobDbId) {
    if (!confirm('Delete this MP4 file from the server to save disk space?')) return;
    const res = await api({ action: 'delete_mp4_file', job_db_id: jobDbId });
    if (res.success) {
        toast('MP4 file deleted.', 'success');
        refreshMp4Jobs();
    } else {
        toast(res.error || 'Failed to delete MP4', 'error');
    }
}

// ── Asset Picker ──────────────────────────────────────────────────────────────
let activeCmForCover = null;

function openCinemagicCoverPicker(seriesId, cmId) {
    activeCmForCover = { seriesId, cmId };
    openAssetPickerSheet('cinemagic_cover');
}

function openAssetPickerSheet(target = 'series') {
    pickerTarget = target;
    tempSelectedAsset = null;
    document.getElementById('assetPickerBackdrop').classList.add('active');
    containerCurPage = 1; selectedContainerId = null;
    document.getElementById('picker-container-search').value = '';
    loadContainers(currentPickerTab);
}

function closeAssetPickerSheet() { document.getElementById('assetPickerBackdrop').classList.remove('active'); }

function onPickerBackdropClick(e) {
    if (e.target === document.getElementById('assetPickerBackdrop')) closeAssetPickerSheet();
}

function switchPickerTab(type, btn) {
    document.querySelectorAll('.asset-tab').forEach(t => t.classList.remove('active'));
    btn.classList.add('active');
    currentPickerTab = type;
    document.getElementById('picker-asset-grid').innerHTML = '';
    containerCurPage = 1; selectedContainerId = null;
    document.getElementById('picker-container-search').value = '';
    loadContainers(type);
}

function debounceContainerSearch() {
    clearTimeout(containerSearchTimer);
    containerSearchTimer = setTimeout(() => { containerCurPage = 1; loadContainers(currentPickerTab); }, 300);
}

function changeContainerPage(d) {
    const n = containerCurPage + d;
    if (n >= 1 && n <= containerTotalPages) { containerCurPage = n; loadContainers(currentPickerTab); }
}

async function loadContainers(type) {
    const list   = document.getElementById('picker-container-list');
    const search = document.getElementById('picker-container-search').value.trim();
    list.innerHTML = '<div style="padding:8px;text-align:center;"><div class="spinner" style="margin:0 auto;width:14px;height:14px;border-width:2px;"></div></div>';

    const action = type === 'sequences' ? 'search_sequences' : 'search_cinemagics';
    const data   = await api({ action, q: search, page: containerCurPage });
    if (!data.success) return;

    containerTotalPages = data.pages || 1;
    document.getElementById('picker-container-page').value = containerCurPage;
    document.getElementById('picker-container-total').textContent = `/ ${containerTotalPages}`;

    list.innerHTML = '';
    if (!data.items?.length) {
        list.innerHTML = '<div style="padding:8px;text-align:center;font-size:10px;color:var(--text-muted)">None found</div>';
        document.getElementById('picker-asset-grid').innerHTML = '';
        return;
    }
    data.items.forEach(item => {
        const itemEl = document.createElement('div');
        itemEl.className = 'container-item' + (item.id == selectedContainerId ? ' active' : '');
        itemEl.onclick   = () => selectContainer(item.id, itemEl, type);
        const count = item.frame_count ?? item.seq_count ?? 0;
        itemEl.innerHTML = `
            <div class="container-item-name">${escHtml(item.name)}</div>
            <div class="container-item-meta">
                <span>${escHtml(item.meta || '')}</span>
                <span>${count} ${type === 'cinemagics' ? 'seq' : 'fr'}</span>
            </div>`;
        list.appendChild(itemEl);
    });
    if (!selectedContainerId && data.items.length > 0)
        selectContainer(data.items[0].id, list.querySelector('.container-item'), type);
}

function selectContainer(id, elItem, type) {
    document.querySelectorAll('.container-item').forEach(i => i.classList.remove('active'));
    if (elItem) elItem.classList.add('active');
    selectedContainerId = id;
    loadContainerFrames(type, id);
}

async function loadContainerFrames(type, containerId) {
    const grid = document.getElementById('picker-asset-grid');
    grid.innerHTML = '<div class="spinner" style="grid-column:1/-1"></div>';

    if (type === 'cinemagics') {
        grid.innerHTML = '<div style="grid-column:1/-1;padding:20px;text-align:center;color:var(--text-muted);font-size:12px;">Use Sequences tab to pick frames.</div>';
        return;
    }

    const data = await api({ action: 'get_sequence_frames', sequence_id: containerId });
    if (!data.success || !data.assets.length) {
        grid.innerHTML = '<div style="grid-column:1/-1;padding:40px 20px;text-align:center;color:var(--text-muted);font-size:13px;">No frames found</div>';
        return;
    }

    grid.innerHTML = data.assets.map(a =>
        `<div class="f-card" data-url="${escHtml(a.url)}" onclick="toggleAssetSelection(this)">
            <div class="asset-check"><svg viewBox="0 0 24 24"><polyline points="20 6 9 17 4 12"/></svg></div>
            ${a.url ? `<img src="${escHtml(a.url)}" loading="lazy">` : ''}
            <div class="f-label">${escHtml(a.name) || '#' + a.id}</div>
        </div>`
    ).join('');
    updatePickerCount();
}

function toggleAssetSelection(itemEl) {
    const url = itemEl.getAttribute('data-url');
    if (!url) return;
    document.querySelectorAll('.f-card.selected').forEach(e => e.classList.remove('selected'));
    tempSelectedAsset = url;
    itemEl.classList.add('selected');
    updatePickerCount();
}

function updatePickerCount() {
    document.getElementById('picker-selection-count').textContent =
        tempSelectedAsset ? '1 selected' : '0 selected';
}

function confirmAssetSelection() {
    if (tempSelectedAsset) {
        if (pickerTarget === 'series') document.getElementById('series-cover').value = tempSelectedAsset;
        if (pickerTarget === 'episode') document.getElementById('ep-cover').value = tempSelectedAsset;
        if (pickerTarget === 'cinemagic_cover') {
            saveCinemagicCover(activeCmForCover.seriesId, activeCmForCover.cmId, tempSelectedAsset);
        }
    }
    closeAssetPickerSheet();
}

async function saveCinemagicCover(seriesId, cmId, coverUrl) {
    const res = await api({ action: 'save_cinemagic_cover', series_id: seriesId, cinemagic_id: cmId, cover_image_url: coverUrl });
    if (res.success) {
        toast('Cinemagic Cover saved successfully!', 'success');
        await reloadSeasonsData(seriesId, document.getElementById('has-seasons-toggle').checked);
    } else {
        toast(res.error || 'Failed to save cover', 'error');
    }
}

// ── Core API helper ───────────────────────────────────────────────────────────
async function api(payload) {
    try {
        const body = new FormData();
        Object.entries(payload).forEach(([k, v]) => body.append(k, v));
        const r = await fetch('api.php', { method: 'POST', body });
        return await r.json();
    } catch (e) { return { success: false, error: e.message }; }
}

function toast(msg, type = 'info') {
    const t = document.createElement('div');
    t.className = `toast ${type}`;
    t.textContent = msg;
    document.getElementById('toast-container').appendChild(t);
    setTimeout(() => t.remove(), 3500);
}

function escHtml(s) {
    return String(s ?? '').replace(/&/g, '&amp;').replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
}

function fmtBytes(b) {
    if (b < 1024) return b + ' B';
    if (b < 1048576) return (b/1024).toFixed(1) + ' KB';
    return (b/1048576).toFixed(1) + ' MB';
}
</script>

<?php echo $eruda ?? ''; ?>

</body>
</html>
