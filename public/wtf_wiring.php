<?php
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/env_locals.php';
$userId = $_SESSION['user_id'] ?? null;
if (!$userId) { header('Location: /login.php'); exit; }
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no, viewport-fit=cover">
<title>WTF — Visual Workflow Wiring</title>
<link href="https://fonts.googleapis.com/css2?family=Space+Mono:ital,wght@0,400;0,700;1,400&family=Syne:wght@400;600;700;800&display=swap" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
<style>
*, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
:root {
  --bg: #0e0f12; --canvas: #15171c; --card: #1e2128; --border: #343948;
  --teal: #2dd4bf; --pink: #d946ef; --amber: #fb923c; --blue: #60a5fa; --purple: #a78bfa; --green: #4ade80; --red: #f05060;
  --text: #e5e7eb; --text-dim: #9aa3b2;
  --mono: 'Space Mono', monospace; --sans: 'Syne', system-ui, sans-serif;
}
html, body { width: 100%; height: 100dvh; background: var(--bg); color: var(--text); font-family: var(--sans); overflow: hidden; user-select: none; display: flex; flex-direction: column; }

.header {
  min-height: 52px; background: #17191f; border-bottom: 1px solid #262a33;
  display: flex; align-items: center; justify-content: space-between; gap: 6px;
  padding: 6px 10px; z-index: 100; flex-shrink: 0;
}
.header-title {
  font-family: var(--mono); font-size: 12px; font-weight: 700; color: var(--teal);
  white-space: nowrap; overflow: hidden; text-overflow: ellipsis; flex: 1; min-width: 0;
}
.header-actions { display: flex; align-items: center; gap: 5px; flex-shrink: 0; }

.btn-ui {
  min-height: 36px; min-width: 36px; padding: 0 10px; background: #23262f; border: 1px solid #2b2f3a;
  border-radius: 8px; color: #e5e7eb; font-family: var(--mono); font-size: 12px; font-weight: 700;
  cursor: pointer; display: inline-flex; align-items: center; justify-content: center; gap: 5px; white-space: nowrap;
}
.btn-ui:hover, .btn-ui.active { border-color: var(--teal); color: var(--teal); }
.btn-primary { background: var(--teal); border-color: var(--teal); color: #061310; }
.btn-primary:hover { filter: brightness(1.1); color: #061310; }

.hint-bar {
  background: #17191f; border-bottom: 1px solid #262a33; padding: 5px 10px;
  font-family: var(--mono); font-size: 11px; color: var(--text-dim); flex-shrink: 0;
  display: flex; align-items: center; justify-content: space-between; gap: 8px;
}

.viewport { flex: 1; min-height: 0; position: relative; overflow: hidden; background: var(--canvas); touch-action: none; cursor: grab; }
.viewport:active { cursor: grabbing; }
canvas.grid-canvas { position: absolute; inset: 0; width: 100%; height: 100%; pointer-events: none; }
svg.wire-svg { position: absolute; inset: 0; width: 100%; height: 100%; overflow: visible; pointer-events: none; }
svg.wire-svg path.wire-hit { pointer-events: stroke; cursor: pointer; }

.node-layer { position: absolute; left: 0; top: 0; width: 1px; height: 1px; transform-origin: 0 0; pointer-events: none; }
.node-card {
  position: absolute; width: 270px; background: var(--card); border: 1px solid var(--border);
  border-radius: 10px; box-shadow: 0 10px 30px rgba(0,0,0,0.5); pointer-events: auto; touch-action: none;
}
.node-card.selected { border: 2px solid var(--teal); box-shadow: 0 0 18px rgba(45,212,191,0.35); }
.node-header {
  height: 34px; padding: 0 10px; display: flex; align-items: center; justify-content: space-between; gap: 6px;
  font-family: var(--mono); font-size: 12px; font-weight: 700; color: #101216;
  cursor: grab; border-top-left-radius: 8px; border-top-right-radius: 8px;
}
.node-badge { font-size: 10px; background: rgba(0,0,0,0.2); color: #101216; padding: 2px 6px; border-radius: 99px; flex-shrink: 0; }
.node-body { padding: 8px 0 10px; display: flex; flex-direction: column; gap: 4px; }

.slot-row { display: flex; align-items: center; justify-content: space-between; min-height: 28px; }
.slot-group { display: flex; align-items: center; gap: 6px; min-width: 0; }
.slot-label { font-family: var(--mono); font-size: 11px; color: #d7dce6; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 125px; }
.slot-dot-wrap {
  width: 28px; height: 28px; display: flex; align-items: center; justify-content: center; cursor: crosshair; flex-shrink: 0;
}
.slot-dot-wrap.in { margin-left: -10px; }
.slot-dot-wrap.out { margin-right: -10px; }
.slot-dot { width: 16px; height: 16px; border-radius: 50%; border: 2px solid #0e0f12; transition: transform 0.15s, box-shadow 0.15s; pointer-events: none; }
.slot-dot-wrap.armed .slot-dot { transform: scale(1.35); box-shadow: 0 0 0 4px rgba(45,212,191,0.7); }

.slot-actions { display: flex; gap: 6px; border-top: 1px solid #2a2e37; padding: 8px 10px 0; margin-top: 4px; }
.btn-slot-add {
  flex: 1; padding: 5px 0; font-family: var(--mono); font-size: 11px; background: #15171c;
  border: 1px solid #343948; border-radius: 5px; color: var(--text-dim); cursor: pointer; text-align: center;
}
.btn-slot-add:hover { border-color: var(--teal); color: var(--teal); }

.node-passive-note { padding: 2px 12px; font-family: var(--mono); font-size: 10.5px; color: var(--text-dim); }
.node-warn-box {
  margin: 6px 10px 2px; padding: 6px 8px; border-radius: 6px;
  border: 1px solid rgba(251,146,60,0.55); background: rgba(251,146,60,0.12);
  color: var(--amber); font-family: var(--mono); font-size: 10px; line-height: 1.35;
}

.drawer {
  position: fixed; left: 0; right: 0; bottom: 0; background: #17191f; border-top: 1px solid #262a33;
  padding: 12px; z-index: 200; display: none; box-shadow: 0 -10px 30px rgba(0,0,0,0.65); max-height: 50dvh; overflow-y: auto;
}
.drawer.open { display: block; }
.manifest-row { display: flex; align-items: center; gap: 6px; flex-wrap: wrap; padding: 6px 8px; background: #1e2128; border: 1px solid #2b2f3a; border-radius: 6px; margin-bottom: 6px; font-family: var(--mono); font-size: 11px; }

.bottom-bar {
  background: #17191f; border-top: 1px solid #262a33; padding: 6px 8px;
  display: flex; gap: 6px; overflow-x: auto; flex-shrink: 0; z-index: 100;
}
.bottom-bar::-webkit-scrollbar { height: 0; }
.ai-modal-overlay {
  position: fixed; inset: 0; background: rgba(0,0,0,0.78); backdrop-filter: blur(3px);
  z-index: 400; display: none; align-items: center; justify-content: center; padding: 14px;
}
.ai-modal-overlay.open { display: flex; }
.ai-modal {
  width: 100%; max-width: 540px; background: #17191f; border: 1px solid #343948;
  border-radius: 12px; display: flex; flex-direction: column; overflow: hidden; box-shadow: 0 20px 60px rgba(0,0,0,0.7);
}
.ai-modal-head { padding: 12px 14px; border-bottom: 1px solid #262a33; display: flex; justify-content: space-between; align-items: center; font-family: var(--mono); font-size: 13px; color: var(--teal); font-weight: 700; }
.ai-modal-body { padding: 14px; display: flex; flex-direction: column; gap: 10px; font-family: var(--mono); font-size: 12px; }
.ai-modal-foot { padding: 10px 14px; border-top: 1px solid #262a33; display: flex; justify-content: flex-end; gap: 8px; }
.ai-chip { padding: 4px 8px; border-radius: 12px; border: 1px solid #343948; background: #23262f; color: #c8d4e8; font-family: var(--mono); font-size: 10.5px; cursor: pointer; }
.ai-chip:hover { border-color: var(--teal); color: var(--teal); }
.ai-input { width: 100%; background: #0e0f12; border: 1px solid #343948; border-radius: 8px; color: #e5e7eb; padding: 8px 10px; font-family: var(--mono); font-size: 12px; }
.ai-input:focus { outline: none; border-color: var(--teal); }
.hint-pill-btn {
  padding: 3px 9px; border-radius: 999px; border: 1px solid var(--red);
  background: rgba(240,80,96,0.14); color: var(--red); font-family: var(--mono);
  font-size: 10.5px; font-weight: 700; cursor: pointer; white-space: nowrap; flex-shrink: 0;
  display: none; align-items: center; gap: 4px; touch-action: manipulation;
}
.hint-pill-btn:hover { background: var(--red); color: #fff; }
</style>
</head>
<body>

<div class="header">
  <span style="font-size:16px;color:var(--teal);"><i class="bi bi-bezier2"></i></span>
  <div class="header-title" id="wfTitle">WTF Visual Wiring</div>
  <div class="header-actions">
    <button class="btn-ui" style="border-color:var(--purple);color:var(--purple);" onclick="WTFW.openAiWireModal()">✨ AI</button>
    <button class="btn-ui btn-primary" onclick="WTFW.applyWiring()"><i class="bi bi-check2-circle"></i> Apply</button>
    <button class="btn-ui" onclick="WTFW.close()" title="Cancel"><i class="bi bi-x-lg"></i></button>
  </div>
</div>

<div class="hint-bar">
  <span id="hintStatus" style="flex:1;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">Drag or tap Output dot → Input dot to wire. Tap wire to disconnect.</span>
  <button type="button" id="btnDisconnectArmed" class="hint-pill-btn" onclick="WTFW.disconnectArmed()">✂ Disconnect</button>
  <span id="zoomBadge" style="color:var(--teal);font-weight:700;flex-shrink:0;">85%</span>
</div>

<div class="viewport" id="viewport">
  <canvas class="grid-canvas" id="gridCanvas"></canvas>
  <svg class="wire-svg" id="wireSvg"><g id="wireGroup"></g></svg>
  <div class="node-layer" id="nodeLayer"></div>
</div>

<div class="bottom-bar">
  <button class="btn-ui" onclick="WTFW.fitVertical()">Fit ↕</button>
  <button class="btn-ui" onclick="WTFW.layoutVertical()">Layout ↕</button>
  <button class="btn-ui" onclick="WTFW.zoom(-1)">−</button>
  <button class="btn-ui" onclick="WTFW.zoom(1)">+</button>
  <button class="btn-ui" id="btnUndoAiWire" style="display:none;border-color:var(--amber);color:var(--amber);" onclick="WTFW.undoAiWire()">Undo AI</button>
  <button class="btn-ui" id="btnHelper" onclick="WTFW.toggleDrawer('wireHelper')">Wire Helper</button>
  <button class="btn-ui" id="btnManifest" onclick="WTFW.toggleDrawer('manifestDrawer')">Bindings (<span id="bindCount">0</span>)</button>
</div>

<div class="ai-modal-overlay" id="aiWireModal">
  <div class="ai-modal">
    <div class="ai-modal-head">
      <span>✨ AI Wire Assistant</span>
      <button class="btn-ui" style="min-height:28px;padding:0 8px;" onclick="WTFW.closeAiWireModal()"><i class="bi bi-x-lg"></i></button>
    </div>
    <div class="ai-modal-body">
      <div>
        <label style="color:var(--text-dim);display:block;margin-bottom:4px;">AI Model</label>
        <select id="aiWireModel" class="ai-input"></select>
      </div>
      <div>
        <label style="color:var(--text-dim);display:block;margin-bottom:4px;">Quick Presets</label>
        <div style="display:flex;gap:6px;flex-wrap:wrap;">
          <button type="button" class="ai-chip" onclick="WTFW.setAiPrompt('Wire prompt directly into Step 1 source input, then chain every step sequentially.')">Wire prompt -> Step 1 -> chain</button>
          <button type="button" class="ai-chip" onclick="WTFW.setAiPrompt('Chain every step with data ports sequentially from Step 1 to the end.')">Chain sequentially</button>
        </div>
      </div>
      <div>
        <label style="color:var(--text-dim);display:block;margin-bottom:4px;">Wiring Instructions</label>
        <textarea id="aiWirePrompt" class="ai-input" style="min-height:115px;resize:vertical;line-height:1.45;" placeholder="Describe which workflow step outputs should wire into which inputs..."></textarea>
      </div>
      <div id="aiWireStatus" style="color:var(--text-dim);font-size:11px;"></div>
    </div>
    <div class="ai-modal-foot">
      <button class="btn-ui" onclick="WTFW.closeAiWireModal()">Cancel</button>
      <button class="btn-ui btn-primary" id="btnRunAiWire" onclick="WTFW.runAiWire()">✨ Generate Wiring</button>
    </div>
  </div>
</div>

<div class="drawer" id="wireHelper">
  <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px;">
    <strong style="font-family:var(--mono);font-size:13px;color:var(--teal);">Wire Helper</strong>
    <button class="btn-ui" style="min-height:28px;padding:0 8px;" onclick="WTFW.toggleDrawer('wireHelper')">Close</button>
  </div>
  <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;font-family:var(--mono);font-size:12px;">
    <div>
      <label style="color:var(--text-dim);display:block;margin-bottom:3px;">From (Output)</label>
      <select id="whFrom" class="btn-ui" style="width:100%;text-align:left;"></select>
    </div>
    <div>
      <label style="color:var(--text-dim);display:block;margin-bottom:3px;">To (Input Port)</label>
      <select id="whTo" class="btn-ui" style="width:100%;text-align:left;"></select>
    </div>
  </div>
  <div style="display:flex;gap:8px;margin-top:10px;">
    <button class="btn-ui btn-primary" style="flex:1;" onclick="WTFW.connectHelper()">Connect ➜</button>
    <button class="btn-ui" onclick="WTFW.disconnectLast()">Undo Wire</button>
  </div>
</div>

<div class="drawer" id="manifestDrawer">
  <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px;">
    <strong style="font-family:var(--mono);font-size:13px;color:var(--teal);">Context Key Bindings</strong>
    <button class="btn-ui" style="min-height:28px;padding:0 8px;" onclick="WTFW.toggleDrawer('manifestDrawer')">Close</button>
  </div>
  <div id="manifestList"></div>
</div>

<script>
window.WTFW = (function() {
  let _nodes = [], _links = [], _initialConnectedInputs = new Set();
  let _scale = 0.85, _offset = [55, 24];
  let _drag = null, _wireDraft = null, _selectedNodeId = null, _armedSlot = null;
  let _activePointers = new Map(), _pinchStart = null;
  const NODE_WIDTH = 270;

  const HANDLER_COLORS = {
    source: '#d946ef',
    wrish_run: '#a78bfa',
    splash_run: '#d946ef',
    swarmish_run: '#fb923c',
    agentish_run: '#2dd4bf',
    continuity_ingest: '#4ade80',
    md_doc: '#38bdf8',
    frame_batch: '#f472b6',
    comic_publish: '#22d3a0',
    sqlish_run: '#60a5fa',
    scheduler_task: '#94a3b8',
    sub_workflow: '#cbd5e1',
    manual: '#f5a623',
    noop_delay: '#64748b'
  };

  function init() {
    setupCanvas();
    setupEvents();
    window.addEventListener('message', (e) => {
      if (e.data && e.data.type === 'WTF_WIRING_INIT') {
        loadFromSteps(e.data.title || 'Workflow', e.data.steps || [], e.data.sourceUiPos || null);
      }
    });
    if (window.parent && window.parent !== window) {
      window.parent.postMessage({ type: 'WTF_WIRING_READY' }, '*');
    }
  }

  function isSharedInput(inp) {
    return !!(inp && (inp.role === 'shared' || inp.name === 'shared' || String(inp.name || '').startsWith('shared_')));
  }

  function hasSwarmishSharedWarning(n) {
    if (!n || n.handler !== 'swarmish_run') return false;
    return !n.inputs.some((inp, idx) => {
      if (!isSharedInput(inp)) return false;
      if (_links.some(l => l.to === n.id && l.toSlot === idx)) return true;
      const wasWired = _initialConnectedInputs.has(`${n.id}_${idx}`);
      const isManaged = (inp.key || '').startsWith('wire_') || inp.key === 'prompt' || inp.key === 'source_text';
      return !!inp.key && !wasWired && !isManaged;
    });
  }

  function nodeHeight(n) {
    const rows = Math.max(n.inputs.length, n.outputs.length, 1);
    const footer = n.is_source ? 42 : ((n.inputs.length === 0 && n.outputs.length === 0) ? 10 : 42);
    const warnH = hasSwarmishSharedWarning(n) ? 44 : 0;
    return 34 + 8 + (rows * 28) + ((rows - 1) * 4) + footer + warnH;
  }

  function loadFromSteps(title, steps, sourceUiPos = null) {
    document.getElementById('wfTitle').textContent = title;
    _nodes = [];
    _links = [];
    _initialConnectedInputs.clear();

    let curY = 24;
    let hasAnySavedPos = false;
    const hasSrcPos = !!(sourceUiPos && Number.isFinite(Number(sourceUiPos.x)) && Number.isFinite(Number(sourceUiPos.y)));
    if (hasSrcPos) hasAnySavedPos = true;

    // ── NODE 0: Dedicated Start / Run Context Node (matching Splash) ────────
    const srcNode = {
      id: 0,
      index: -1,
      is_source: true,
      title: 'Start / Run Context',
      handler: 'source',
      color: '#d946ef',
      x: hasSrcPos ? Math.round(Number(sourceUiPos.x)) : 55,
      y: hasSrcPos ? Math.round(Number(sourceUiPos.y)) : curY,
      inputs: [],
      outputs: [
        { name: 'prompt', key: 'prompt', color: '#d946ef' }
      ]
    };
    _nodes.push(srcNode);
    curY = Math.max(curY, srcNode.y + nodeHeight(srcNode) + 46);

    // ── STEP NODES 1..N ─────────────────────────────────────────────────────
    steps.forEach((st, idx) => {
      const inputs = [];
      const outputs = [];
      const h = st.handler;
      const nodeId = idx + 1; // 1-based to avoid collision with Node 0

      const srcKeys = String(st.sourceKey || '').split(',').map(s => s.trim()).filter(Boolean);
      if (Array.isArray(st.extraSourceKeys)) {
        st.extraSourceKeys.forEach(ek => { const k = String(ek || '').trim(); if (k && !srcKeys.includes(k)) srcKeys.push(k); });
      }
      if (h === 'swarmish_run') {
        inputs.push({ name: 'split_input', key: srcKeys[0] || '', color: '#fb923c', extra: false, role: 'split' });
        const sharedKeys = String(st.sharedKey || '').split(',').map(s => s.trim()).filter(Boolean);
        inputs.push({ name: 'shared_1', key: sharedKeys[0] || '', color: '#a78bfa', extra: false, role: 'shared' });
        for (let sIdx = 1; sIdx < sharedKeys.length; sIdx++) {
          inputs.push({ name: `shared_${sIdx + 1}`, key: sharedKeys[sIdx], color: '#a78bfa', extra: true, role: 'shared' });
        }
      } else {
        if (['wrish_run', 'sqlish_run', 'splash_run', 'agentish_run', 'continuity_ingest', 'frame_batch', 'comic_publish'].includes(h) || (h === 'md_doc' && st.mdMode && st.mdMode !== 'load')) {
          inputs.push({ name: 'source', key: srcKeys[0] || '', color: '#fb923c', extra: false });
          for (let kIdx = 1; kIdx < srcKeys.length; kIdx++) {
            inputs.push({ name: `in_${kIdx + 1}`, key: srcKeys[kIdx], color: '#fb923c', extra: true });
          }
        }
        if (h === 'agentish_run') {
          inputs.push({ name: 'shared', key: st.sharedKey || '', color: '#a78bfa', extra: false, role: 'shared' });
        }
      }
      if (['wrish_run', 'splash_run', 'swarmish_run', 'agentish_run', 'continuity_ingest', 'md_doc', 'frame_batch'].includes(h)) {
        outputs.push({ name: 'writeback', key: st.writebackKey || '', color: '#2dd4bf' });
      }

      const hasNodePos = !!(st.uiPos && Number.isFinite(Number(st.uiPos.x)) && Number.isFinite(Number(st.uiPos.y)));
      if (hasNodePos) hasAnySavedPos = true;
      const node = {
        id: nodeId,
        index: st.index,
        title: `${idx + 1}. ${st.label}`,
        handler: h,
        color: HANDLER_COLORS[h] || '#94a3b8',
        x: hasNodePos ? Math.round(Number(st.uiPos.x)) : 55,
        y: hasNodePos ? Math.round(Number(st.uiPos.y)) : curY,
        inputs,
        outputs
      };
      _nodes.push(node);
      curY = Math.max(curY, node.y + nodeHeight(node) + 46);
    });

    // ── INFER EXISTING CONNECTIONS (including from Node 0 context ports) ────
    _nodes.forEach(inNode => {
      if (inNode.is_source) return;
      inNode.inputs.forEach((inp, inSlot) => {
        if (!inp.key) return;
        const matchKey = (inp.key === 'source_text') ? 'prompt' : inp.key;
        let outNode = _nodes.find(n => n.id !== inNode.id && n.outputs.some(o => o.key === matchKey));
        if (!outNode && !matchKey.startsWith('wire_')) {
          srcNode.outputs.push({ name: matchKey, key: matchKey, color: '#2dd4bf' });
          outNode = srcNode;
        }
        if (outNode) {
          const outSlot = outNode.outputs.findIndex(o => o.key === matchKey);
          _links.push({
            id: Date.now() + Math.floor(Math.random() * 10000) + _links.length,
            from: outNode.id, fromSlot: outSlot,
            to: inNode.id, toSlot: inSlot,
            key: matchKey
          });
          _initialConnectedInputs.add(`${inNode.id}_${inSlot}`);
        }
      });
    });

    if (hasAnySavedPos) {
      fitToNodes(true);
    } else {
      fitVertical(true);
    }
  }

  function fitToNodes(doRender = true) {
    if (!_nodes.length) { fitVertical(doRender); return; }
    const vp = document.getElementById('viewport');
    const vw = vp ? vp.clientWidth : window.innerWidth;
    let minX = Infinity, maxX = -Infinity, minY = Infinity;
    _nodes.forEach(n => {
      minX = Math.min(minX, n.x);
      maxX = Math.max(maxX, n.x + NODE_WIDTH);
      minY = Math.min(minY, n.y);
    });
    const spanW = Math.max(380, (maxX - minX) + 110);
    _scale = Math.min(1.05, Math.max(0.35, (vw - 20) / spanW));
    const contentLeft = minX - 55;
    const extraX = Math.max(10, (vw - spanW * _scale) / 2);
    _offset = [Math.round(extraX - contentLeft * _scale), Math.round(20 - (minY - 24) * _scale)];
    if (doRender) { render(); drawGrid(); }
  }

  function layoutVertical() {
    let curY = 24;
    _nodes.forEach(n => {
      n.x = 55;
      n.y = curY;
      curY += nodeHeight(n) + 46;
    });
    fitVertical(true);
  }

  function fitVertical(doRender = true) {
    const vp = document.getElementById('viewport');
    const vw = vp ? vp.clientWidth : window.innerWidth;
    _scale = Math.min(1.05, Math.max(0.55, (vw - 20) / 380));
    const extraX = Math.max(0, (vw - 380 * _scale) / 2);
    _offset = [Math.round(extraX), 20];
    if (doRender) { render(); drawGrid(); }
  }

  function setupCanvas() {
    const cv = document.getElementById('gridCanvas');
    const vp = document.getElementById('viewport');
    function resize() {
      const dpr = Math.min(window.devicePixelRatio || 1, 2);
      cv.width = vp.clientWidth * dpr;
      cv.height = vp.clientHeight * dpr;
      drawGrid();
    }
    window.addEventListener('resize', resize);
    setTimeout(resize, 20);
  }

  function drawGrid() {
    const cv = document.getElementById('gridCanvas');
    const ctx = cv.getContext('2d');
    const dpr = Math.min(window.devicePixelRatio || 1, 2);
    const w = cv.width, h = cv.height;
    ctx.clearRect(0, 0, w, h);
    ctx.fillStyle = '#252935';
    const step = 26 * _scale * dpr;
    const ox = ((_offset[0] * dpr) % step + step) % step;
    const oy = ((_offset[1] * dpr) % step + step) % step;
    for (let x = ox; x < w; x += step) {
      for (let y = oy; y < h; y += step) {
        ctx.beginPath();
        ctx.arc(x, y, 1.3 * dpr, 0, Math.PI * 2);
        ctx.fill();
      }
    }
    const zb = document.getElementById('zoomBadge');
    if (zb) zb.textContent = Math.round(_scale * 100) + '%';
  }

  function setupEvents() {
    const vp = document.getElementById('viewport');

    vp.addEventListener('pointerdown', (e) => {
      _activePointers.set(e.pointerId, { x: e.clientX, y: e.clientY });
      if (_activePointers.size === 2) {
        const pts = Array.from(_activePointers.values());
        _pinchStart = { dist: Math.hypot(pts[1].x - pts[0].x, pts[1].y - pts[0].y), scale: _scale };
        _drag = null;
        return;
      }
      if (e.target.closest('button')) return;

      const dotWrap = e.target.closest('[data-slot]');
      if (dotWrap) {
        const nodeId = parseInt(dotWrap.dataset.node, 10);
        const slotIdx = parseInt(dotWrap.dataset.slot, 10);
        const kind = dotWrap.dataset.kind;
        _drag = { type: 'wire', fromNode: nodeId, fromSlot: slotIdx, kind, startClient: { x: e.clientX, y: e.clientY }, moved: false, cur: toWorld(e.clientX, e.clientY) };
        _wireDraft = _drag;
        vp.setPointerCapture(e.pointerId);
        return;
      }

      const head = e.target.closest('.node-header');
      if (head) {
        const card = head.closest('.node-card');
        const id = parseInt(card.dataset.id, 10);
        _selectedNodeId = id;
        const node = _nodes.find(n => n.id === id);
        _drag = { type: 'node', id, startX: node.x, startY: node.y, ptrX: e.clientX, ptrY: e.clientY };
        vp.setPointerCapture(e.pointerId);
        render();
        return;
      }

      if (!e.target.closest('.wire-hit')) {
        _selectedNodeId = null;
        _drag = { type: 'pan', ox: _offset[0], oy: _offset[1], ptrX: e.clientX, ptrY: e.clientY, moved: false };
        vp.setPointerCapture(e.pointerId);
        render();
      }
    });

    vp.addEventListener('pointermove', (e) => {
      if (_activePointers.has(e.pointerId)) _activePointers.set(e.pointerId, { x: e.clientX, y: e.clientY });
      if (_activePointers.size === 2 && _pinchStart) {
        const pts = Array.from(_activePointers.values());
        const dist = Math.hypot(pts[1].x - pts[0].x, pts[1].y - pts[0].y);
        _scale = Math.min(2.0, Math.max(0.35, _pinchStart.scale * (dist / _pinchStart.dist)));
        updateTransform();
        drawGrid();
        return;
      }
      if (!_drag) return;
      if (_drag.type === 'pan') {
        const dx = e.clientX - _drag.ptrX, dy = e.clientY - _drag.ptrY;
        if (Math.hypot(dx, dy) > 4) _drag.moved = true;
        _offset[0] = _drag.ox + dx;
        _offset[1] = _drag.oy + dy;
        updateTransform();
        drawGrid();
      } else if (_drag.type === 'node') {
        const dx = (e.clientX - _drag.ptrX) / _scale;
        const dy = (e.clientY - _drag.ptrY) / _scale;
        const n = _nodes.find(x => x.id === _drag.id);
        n.x = Math.round(_drag.startX + dx);
        n.y = Math.round(_drag.startY + dy);
        render();
      } else if (_drag.type === 'wire') {
        if (Math.hypot(e.clientX - _drag.startClient.x, e.clientY - _drag.startClient.y) > 8) _drag.moved = true;
        _drag.cur = toWorld(e.clientX, e.clientY);
        renderWires();
      }
    });

    const onEnd = (e) => {
      _activePointers.delete(e.pointerId);
      if (_activePointers.size < 2) _pinchStart = null;
      if (!_drag) return;
      if (_drag.type === 'wire') {
        if (_drag.moved) {
          const dropEl = document.elementFromPoint(e.clientX, e.clientY);
          const dotWrap = dropEl?.closest('[data-slot]');
          if (dotWrap) tryConnect(_drag.fromNode, _drag.fromSlot, _drag.kind, parseInt(dotWrap.dataset.node, 10), parseInt(dotWrap.dataset.slot, 10), dotWrap.dataset.kind);
          _armedSlot = null;
        } else {
          handleSlotTap(_drag.fromNode, _drag.fromSlot, _drag.kind);
        }
      } else if (_drag.type === 'pan' && !_drag.moved && _armedSlot) {
        _armedSlot = null;
        setHint('Selection cleared.');
      }
      _drag = null;
      _wireDraft = null;
      render();
    };

    vp.addEventListener('pointerup', onEnd);
    vp.addEventListener('pointercancel', onEnd);
  }

  function getArmedLinks() {
    if (!_armedSlot) return [];
    if (_armedSlot.kind === 'input') {
      return _links.filter(l => l.to === _armedSlot.nodeId && l.toSlot === _armedSlot.slotIdx);
    }
    return _links.filter(l => l.from === _armedSlot.nodeId && l.fromSlot === _armedSlot.slotIdx);
  }

  function updateHintDisconnectPill() {
    const btn = document.getElementById('btnDisconnectArmed');
    if (!btn) return;
    const matches = getArmedLinks();
    if (!_armedSlot || matches.length === 0) {
      btn.style.display = 'none';
      return;
    }
    btn.style.display = 'inline-flex';
    btn.textContent = matches.length > 1 ? `✂ Disconnect (${matches.length})` : '✂ Disconnect';
  }

  function disconnectArmed() {
    if (!_armedSlot) return;
    const matches = getArmedLinks();
    if (!matches.length) {
      updateHintDisconnectPill();
      return;
    }
    const removeIds = new Set(matches.map(l => l.id));
    _links = _links.filter(l => !removeIds.has(l.id));
    _armedSlot = null;
    setHint(`Disconnected ${matches.length} wire(s). Tap Apply to save.`);
    render();
  }

  function handleSlotTap(nodeId, slotIdx, kind) {
    if (!_armedSlot) {
      _armedSlot = { nodeId, slotIdx, kind };
      const n = _nodes.find(x => x.id === nodeId);
      const slotName = kind === 'input' ? n.inputs[slotIdx].name : n.outputs[slotIdx].name;
      setHint(`Armed ${n.title} [${slotName}] — tap target dot to connect.`);
    } else if (_armedSlot.nodeId === nodeId && _armedSlot.slotIdx === slotIdx && _armedSlot.kind === kind) {
      _armedSlot = null;
      setHint('Drag or tap Output dot → Input dot to wire.');
    } else {
      tryConnect(_armedSlot.nodeId, _armedSlot.slotIdx, _armedSlot.kind, nodeId, slotIdx, kind);
      _armedSlot = null;
    }
  }

  function tryConnect(n1, s1, k1, n2, s2, k2) {
    if (n1 === n2 || k1 === k2) {
      setHint('Connect an Output dot to an Input dot on a different step.');
      return;
    }
    const fromId = k1 === 'output' ? n1 : n2;
    const fromSlot = k1 === 'output' ? s1 : s2;
    const toId = k1 === 'input' ? n1 : n2;
    const toSlot = k1 === 'input' ? s1 : s2;

    const fromNode = _nodes.find(x => x.id === fromId);
    let linkKey = '';
    if (fromNode && fromNode.is_source) {
      linkKey = fromNode.outputs[fromSlot]?.key || fromNode.outputs[fromSlot]?.name || 'prompt';
    } else if (fromNode) {
      linkKey = fromNode.outputs[fromSlot]?.key || `wire_step${fromNode.index}_out`;
      if (!fromNode.outputs[fromSlot]?.key) fromNode.outputs[fromSlot].key = linkKey;
    }

    _links = _links.filter(l => !(l.to === toId && l.toSlot === toSlot));
    _links.push({ id: Date.now() + Math.floor(Math.random() * 999), from: fromId, fromSlot, to: toId, toSlot, key: linkKey });
    setHint(`Wired ${linkKey}! Tap Apply when done.`);
  }

  function toggleSourceWire(nodeId) {
    const node = _nodes.find(x => x.id === nodeId);
    if (!node || node.is_source) return;

    const existingIdx = _links.findIndex(l => l.from === 0 && l.to === nodeId);
    if (existingIdx !== -1) {
      const slotIdx = _links[existingIdx].toSlot;
      _links.splice(existingIdx, 1);
      if (node.inputs[slotIdx] && node.inputs[slotIdx].extra) {
        removeInputSlot(nodeId, slotIdx);
      } else {
        render();
      }
      setHint('Disconnected Prompt from ' + node.title + '.');
      return;
    }

    if (node.inputs.length === 0) {
      setHint('This step has no input ports.');
      return;
    }
    const occupied = new Set(_links.filter(l => l.to === nodeId).map(l => l.toSlot));
    let targetSlot = -1;
    if (node.handler === 'swarmish_run') {
      targetSlot = node.inputs.findIndex((inp, idx) => isSharedInput(inp) && !occupied.has(idx));
      if (targetSlot === -1) {
        const count = node.inputs.filter(inp => isSharedInput(inp)).length + 1;
        node.inputs.push({ name: `shared_${count}`, key: '', color: '#a78bfa', extra: true, role: 'shared' });
        targetSlot = node.inputs.length - 1;
      }
    } else {
      targetSlot = node.inputs.findIndex((inp, idx) => !isSharedInput(inp) && !occupied.has(idx));
      if (targetSlot === -1) {
        const count = node.inputs.filter(inp => !isSharedInput(inp)).length + 1;
        node.inputs.push({ name: `in_${count}`, key: '', color: '#d946ef', extra: true });
        targetSlot = node.inputs.length - 1;
      }
    }
    _links.push({ id: Date.now() + Math.floor(Math.random() * 999), from: 0, fromSlot: 0, to: nodeId, toSlot: targetSlot, key: 'prompt' });
    setHint(`Wired Prompt -> ${node.title}. Tap Apply to save.`);
    render();
  }

  function addInputSlot(nodeId) {
    const node = _nodes.find(n => n.id === nodeId);
    if (!node || node.is_source) return;
    if (node.handler === 'swarmish_run') {
      const count = node.inputs.filter(inp => isSharedInput(inp)).length + 1;
      node.inputs.push({ name: `shared_${count}`, key: '', color: '#a78bfa', extra: true, role: 'shared' });
      render();
      setHint(`Added shared worker input port shared_${count} on ${node.title}.`);
      return;
    }
    const count = node.inputs.filter(inp => !isSharedInput(inp)).length + 1;
    node.inputs.push({ name: `in_${count}`, key: '', color: '#fb923c', extra: true });
    render();
    setHint(`Added incoming input port in_${count} on ${node.title}.`);
  }

  function removeInputSlot(nodeId, idx) {
    const node = _nodes.find(n => n.id === nodeId);
    if (!node || !node.inputs[idx] || !node.inputs[idx].extra) return;
    node.inputs.splice(idx, 1);
    if (node.handler === 'swarmish_run') {
      let sNum = 1;
      node.inputs.forEach(inp => {
        if (isSharedInput(inp)) inp.name = `shared_${sNum++}`;
      });
    }
    _links = _links.filter(l => !(l.to === nodeId && l.toSlot === idx))
      .map(l => (l.to === nodeId && l.toSlot > idx) ? { ...l, toSlot: l.toSlot - 1 } : l);
    render();
  }

  function addSourcePort() {
    const name = prompt('Enter context key name to expose from Run Context (e.g. story_idea, continuity_json):');
    if (!name || !name.trim()) return;
    const clean = name.trim().replace(/[^a-zA-Z0-9_.-]/g, '_');
    const srcNode = _nodes.find(n => n.id === 0);
    if (!srcNode) return;
    if (clean === 'source_text' || srcNode.outputs.some(o => o.name === clean || o.key === clean)) {
      alert(`Port "${clean === 'source_text' ? 'prompt' : clean}" already exists on Start Context.`);
      return;
    }
    srcNode.outputs.push({ name: clean, key: clean, color: '#2dd4bf' });
    render();
    setHint(`Added context output port "${clean}".`);
  }

  function setHint(msg) {
    const el = document.getElementById('hintStatus');
    if (el) el.textContent = msg;
  }

  function toWorld(clientX, clientY) {
    const vp = document.getElementById('viewport').getBoundingClientRect();
    return { x: (clientX - vp.left - _offset[0]) / _scale, y: (clientY - vp.top - _offset[1]) / _scale };
  }

  function updateTransform() {
    document.getElementById('nodeLayer').style.transform = `translate(${_offset[0]}px, ${_offset[1]}px) scale(${_scale})`;
    document.getElementById('wireGroup').setAttribute('transform', `translate(${_offset[0]}, ${_offset[1]}) scale(${_scale})`);
  }

  function render() {
    updateTransform();
    renderNodes();
    renderWires();
    updateHelpersAndManifest();
    updateHintDisconnectPill();
  }

  function renderNodes() {
    const layer = document.getElementById('nodeLayer');
    layer.innerHTML = _nodes.map(n => {
      const isSel = n.id === _selectedNodeId;
      const rowsCount = Math.max(n.inputs.length, n.outputs.length, 1);
      let bodyHtml = '';
      if (n.inputs.length === 0 && n.outputs.length === 0) {
        bodyHtml = `<div class="node-passive-note">${esc(n.handler)} (no context ports)</div>`;
      } else {
        for (let i = 0; i < rowsCount; i++) {
          const inp = n.inputs[i];
          const out = n.outputs[i];
          const armedIn = _armedSlot && _armedSlot.nodeId === n.id && _armedSlot.slotIdx === i && _armedSlot.kind === 'input';
          const armedOut = _armedSlot && _armedSlot.nodeId === n.id && _armedSlot.slotIdx === i && _armedSlot.kind === 'output';
          const inHint = inp?.key ? ` (${inp.key})` : '';
          const outHint = out?.key ? ` (${out.key})` : '';
          bodyHtml += `
            <div class="slot-row">
              <div class="slot-group">
                ${inp ? `<div class="slot-dot-wrap in ${armedIn ? 'armed' : ''}" data-slot="${i}" data-node="${n.id}" data-kind="input"><div class="slot-dot" style="background:${inp.color};"></div></div><span class="slot-label" title="${esc(inp.name + inHint)}">${esc(inp.name)}${inp.key ? `<span style="color:var(--amber);"> · ${esc(inp.key)}</span>` : ''}</span>${inp.extra ? `<button style="background:none;border:none;color:var(--text-dim);font-size:12px;cursor:pointer;padding:0 4px;" onclick="WTFW.removeInputSlot(${n.id},${i})" title="Remove input">×</button>` : ''}` : ''}
              </div>
              <div class="slot-group">
                ${out ? `<span class="slot-label" title="${esc(out.name + outHint)}">${esc(out.name)}</span><div class="slot-dot-wrap out ${armedOut ? 'armed' : ''}" data-slot="${i}" data-node="${n.id}" data-kind="output"><div class="slot-dot" style="background:${out.color};"></div></div>` : ''}
              </div>
            </div>
          `;
        }
      }

      let actionsHtml = '';
      if (n.is_source) {
        actionsHtml = `
          <div class="slot-actions">
            <button class="btn-slot-add" onclick="WTFW.addSourcePort()">+ Port (Key)</button>
          </div>
        `;
      } else if (n.inputs.length > 0) {
        const hasPrompt = _links.some(l => l.from === 0 && l.to === n.id);
        const addBtnLabel = n.handler === 'swarmish_run' ? '+ Shared' : '+ Input';
        const addBtnTitle = n.handler === 'swarmish_run'
          ? 'Add another shared worker context port (Phase 2)'
          : 'Add another incoming input port';
        actionsHtml = `
          <div class="slot-actions">
            <button class="btn-slot-add" style="${hasPrompt ? 'border-color:var(--pink);color:var(--pink);' : ''}" onclick="WTFW.toggleSourceWire(${n.id})" title="Toggle prompt wire into this step">${hasPrompt ? '✓ Prompt' : '+ Prompt'}</button>
            <button class="btn-slot-add" onclick="WTFW.addInputSlot(${n.id})" title="${addBtnTitle}">${addBtnLabel}</button>
          </div>
        `;
      }

      const warnHtml = hasSwarmishSharedWarning(n)
        ? `<div class="node-warn-box"><i class="bi bi-exclamation-triangle-fill"></i> Nothing wired to Shared — Step 2 workers will receive only the split item (no shared context).</div>`
        : '';

      return `
        <div class="node-card ${isSel ? 'selected' : ''}" data-id="${n.id}" style="left:${n.x}px; top:${n.y}px;">
          <div class="node-header" style="background:${n.color};">
            <span style="flex:1;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">${esc(n.title)}</span>
            <span class="node-badge">${n.is_source ? 'START' : esc(n.handler.replace('_run',''))}</span>
          </div>
          <div class="node-body">
            ${bodyHtml}
            ${warnHtml}
            ${actionsHtml}
          </div>
        </div>
      `;
    }).join('');
  }

  function getSlotPos(nodeId, slotIdx, kind) {
    const n = _nodes.find(x => x.id === nodeId);
    if (!n) return { x: 0, y: 0 };
    return {
      x: kind === 'input' ? n.x : n.x + NODE_WIDTH,
      y: n.y + 34 + 8 + (slotIdx * 32) + 14
    };
  }

  function smartPath(fromNode, p1, toNode, p2) {
    if (p2.x >= p1.x + 24) {
      const dx = Math.max(45, (p2.x - p1.x) * 0.5);
      return `M ${p1.x} ${p1.y} C ${p1.x + dx} ${p1.y}, ${p2.x - dx} ${p2.y}, ${p2.x} ${p2.y}`;
    }
    const outX = p1.x + 34, inX = p2.x - 34;
    let gapY;
    if (fromNode && toNode) {
      const fromBot = fromNode.y + nodeHeight(fromNode), toTop = toNode.y;
      gapY = (toTop > fromBot + 6) ? (fromBot + toTop) / 2 : (p1.y + p2.y) / 2;
    } else {
      gapY = (p1.y + p2.y) / 2;
    }
    return `M ${p1.x} ${p1.y} C ${outX} ${p1.y}, ${outX} ${gapY}, ${(outX + inX) / 2} ${gapY} S ${inX} ${p2.y}, ${p2.x} ${p2.y}`;
  }

  function renderWires() {
    const wg = document.getElementById('wireGroup');
    let svg = _links.map(l => {
      const fn = _nodes.find(x => x.id === l.from), tn = _nodes.find(x => x.id === l.to);
      if (!fn || !tn) return '';
      const p1 = getSlotPos(l.from, l.fromSlot, 'output'), p2 = getSlotPos(l.to, l.toSlot, 'input');
      const stroke = fn.is_source ? (fn.outputs[l.fromSlot]?.color || '#d946ef') : (tn.inputs[l.toSlot]?.color || '#2dd4bf');
      const d = smartPath(fn, p1, tn, p2);
      return `
        <path d="${d}" fill="none" stroke="${stroke}" stroke-width="3" stroke-linecap="round" opacity="0.92"/>
        <path class="wire-hit" d="${d}" fill="none" stroke="transparent" stroke-width="18" onclick="WTFW.removeLink(${l.id})"/>
      `;
    }).join('');

    if (_wireDraft && _wireDraft.moved) {
      const p1 = getSlotPos(_wireDraft.fromNode, _wireDraft.fromSlot, _wireDraft.kind), p2 = _wireDraft.cur;
      const fn = _wireDraft.kind === 'output' ? _nodes.find(x => x.id === _wireDraft.fromNode) : null;
      const tn = _wireDraft.kind === 'input' ? _nodes.find(x => x.id === _wireDraft.fromNode) : null;
      const d = _wireDraft.kind === 'output' ? smartPath(fn, p1, null, p2) : smartPath(null, p2, tn, p1);
      svg += `<path d="${d}" fill="none" stroke="#2dd4bf" stroke-width="3" stroke-dasharray="6,4" stroke-linecap="round"/>`;
    }
    wg.innerHTML = svg;
  }

  function removeLink(linkId) {
    _links = _links.filter(l => l.id !== linkId);
    setHint('Wire disconnected.');
    render();
  }

  function zoom(delta) {
    _scale = Math.min(2.0, Math.max(0.35, _scale + (delta * 0.15)));
    render();
    drawGrid();
  }

  function toggleDrawer(id) {
    ['wireHelper', 'manifestDrawer'].forEach(d => {
      const el = document.getElementById(d);
      if (d === id) el.classList.toggle('open');
      else el.classList.remove('open');
    });
    document.getElementById('btnHelper').classList.toggle('active', document.getElementById('wireHelper').classList.contains('open'));
    document.getElementById('btnManifest').classList.toggle('active', document.getElementById('manifestDrawer').classList.contains('open'));
  }

  function updateHelpersAndManifest() {
    const fSel = document.getElementById('whFrom'), tSel = document.getElementById('whTo');
    let fOpts = '', tOpts = '';
    _nodes.forEach(n => {
      n.outputs.forEach((o, idx) => { fOpts += `<option value="${n.id}_${idx}">${esc(n.title)} → ${esc(o.name)}</option>`; });
      if (!n.is_source) {
        n.inputs.forEach((inp, idx) => { tOpts += `<option value="${n.id}_${idx}">${esc(n.title)} ← ${esc(inp.name)}</option>`; });
      }
    });
    if (fSel) fSel.innerHTML = fOpts;
    if (tSel) tSel.innerHTML = tOpts;

    document.getElementById('bindCount').textContent = _links.length;
    const ml = document.getElementById('manifestList');
    if (!_links.length) {
      ml.innerHTML = '<div style="color:var(--text-dim);font-family:var(--mono);font-size:11px;padding:6px;">No active connections wired yet.</div>';
    } else {
      ml.innerHTML = _links.map(l => {
        const fn = _nodes.find(x => x.id === l.from), tn = _nodes.find(x => x.id === l.to);
        if (!fn || !tn) return '';
        const outName = fn.outputs[l.fromSlot]?.name || 'out';
        const inName = tn.inputs[l.toSlot]?.name || 'source';
        return `<div class="manifest-row">
          <span style="color:var(--amber);font-weight:700;">${esc(l.key)}</span>
          <span>${esc(fn.title)}.${esc(outName)} → ${esc(tn.title)}.${esc(inName)}</span>
          <button class="btn-ui" style="min-height:24px;padding:0 6px;margin-left:auto;" onclick="WTFW.removeLink(${l.id})">×</button>
        </div>`;
      }).join('');
    }
  }

  function connectHelper() {
    if (!document.getElementById('whFrom').value || !document.getElementById('whTo').value) return;
    const [fromNode, fromSlot] = document.getElementById('whFrom').value.split('_').map(Number);
    const [toNode, toSlot] = document.getElementById('whTo').value.split('_').map(Number);
    tryConnect(fromNode, fromSlot, 'output', toNode, toSlot, 'input');
    render();
  }

  function disconnectLast() {
    _links.pop();
    render();
  }

  let _aiBackupLinks = null;

  async function populateAiModels() {
    const sel = document.getElementById('aiWireModel');
    if (!sel || sel.options.length > 0) return;
    let models = [];
    try {
      const r = await fetch('https://gen.pollinations.ai/text/models');
      const d = await r.json();
      const arr = Array.isArray(d) ? d : (Array.isArray(d.data) ? d.data : []);
      models = arr.map(x => x.name || x.id).filter(Boolean);
    } catch (e) {
      models = ['openai/gpt-5.4-mini', 'deepseek/deepseek-v4.1-flash-1017', 'qwen/qwen3.8-flash', 'openai'];
    }
    sel.innerHTML = models.map(m => `<option value="${m}">${m}</option>`).join('');
    const saved = localStorage.getItem('spw_ai_wire_model');
    if (saved && models.includes(saved)) sel.value = saved;
    else if (models.includes('openai/gpt-5.4-mini')) sel.value = 'openai/gpt-5.4-mini';
    else if (models.includes('deepseek/deepseek-v4.1-flash-1017')) sel.value = 'deepseek/deepseek-v4.1-flash-1017';
    sel.addEventListener('change', () => localStorage.setItem('spw_ai_wire_model', sel.value));
  }

  async function openAiWireModal() {
    document.getElementById('aiWireModal').classList.add('open');
    document.getElementById('aiWireStatus').textContent = '';
    await populateAiModels();
  }

  function closeAiWireModal() {
    document.getElementById('aiWireModal').classList.remove('open');
  }

  function setAiPrompt(txt) {
    document.getElementById('aiWirePrompt').value = txt;
  }

  async function runAiWire() {
    const model = document.getElementById('aiWireModel').value;
    const instruction = document.getElementById('aiWirePrompt').value.trim();
    const btn = document.getElementById('btnRunAiWire');
    const st = document.getElementById('aiWireStatus');
    if (!instruction) { st.textContent = 'Enter wiring instructions first.'; return; }

    btn.disabled = true;
    btn.textContent = '⏳ Wiring...';
    st.textContent = `Asking ${model} to wire ${_nodes.length} nodes...`;
    try {
      const res = await fetch('/wtf_api.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'ai_wire', model, instruction, nodes: _nodes, links: _links })
      });
      const d = await res.json();
      if (d.error) throw new Error(d.error);

      _aiBackupLinks = JSON.parse(JSON.stringify(_links));
      _links = d.links || [];
      _links.forEach(l => {
        const fn = _nodes.find(x => x.id === l.from);
        if (fn && !fn.is_source && fn.outputs[l.fromSlot] && !fn.outputs[l.fromSlot].key && l.key) {
          fn.outputs[l.fromSlot].key = l.key;
        }
      });
      const undoBtn = document.getElementById('btnUndoAiWire');
      if (undoBtn) undoBtn.style.display = 'inline-flex';
      closeAiWireModal();
      render();
      setHint('✨ AI Wired: ' + (d.summary || 'Done! Tap Apply to save.'));
    } catch (e) {
      st.textContent = 'Error: ' + e.message;
    } finally {
      btn.disabled = false;
      btn.textContent = '✨ Generate Wiring';
    }
  }

  function undoAiWire() {
    if (!_aiBackupLinks) return;
    _links = _aiBackupLinks;
    _aiBackupLinks = null;
    const undoBtn = document.getElementById('btnUndoAiWire');
    if (undoBtn) undoBtn.style.display = 'none';
    render();
    setHint('Reverted AI Wire.');
  }

  function applyWiring() {
    // Build clean per-step input/output assignment map (only for real workflow steps, not Node 0)
    const srcNode = _nodes.find(n => n.is_source);
    const sourceUiPos = srcNode ? { x: Math.round(srcNode.x), y: Math.round(srcNode.y) } : null;
    const stepNodes = _nodes.filter(n => !n.is_source);
    const assignments = stepNodes.map(n => ({
      index: n.index,
      handler: n.handler,
      sourceKey: undefined,
      sharedKey: undefined,
      writebackKey: undefined,
      uiPos: { x: Math.round(n.x), y: Math.round(n.y) }
    }));

    stepNodes.forEach(n => {
      if (n.outputs[0] && (n.outputs[0].key || '').startsWith('wire_')) {
        assignments[n.index].writebackKey = '';
      }
    });

    const stepSourceLists = new Map();
    const stepSharedLists = new Map();
    stepNodes.forEach(n => {
      stepSourceLists.set(n.index, []);
      stepSharedLists.set(n.index, []);
    });

    // Apply active links
    _links.forEach(l => {
      const fn = _nodes.find(x => x.id === l.from);
      const tn = _nodes.find(x => x.id === l.to);
      if (!fn || !tn || tn.is_source) return;

      const key = l.key || fn.outputs[l.fromSlot]?.key || (fn.is_source ? (fn.outputs[l.fromSlot]?.name || 'prompt') : `wire_step${fn.index}_out`);
      if (!fn.is_source) {
        assignments[fn.index].writebackKey = key;
      }
      const inpObj = tn.inputs[l.toSlot];
      if (isSharedInput(inpObj)) {
        stepSharedLists.get(tn.index).push(key);
      } else {
        stepSourceLists.get(tn.index).push(key);
      }
    });

    stepNodes.forEach(n => {
      let hasSourceSlot = false;
      let hasSharedSlot = false;
      n.inputs.forEach((inp, idx) => {
        const isWired = _links.some(l => l.to === n.id && l.toSlot === idx);
        const wasWired = _initialConnectedInputs.has(`${n.id}_${idx}`);
        const isManaged = (inp.key || '').startsWith('wire_') || inp.key === 'prompt' || inp.key === 'source_text';

        if (isSharedInput(inp)) {
          hasSharedSlot = true;
          if (!isWired && inp.key && !wasWired && !isManaged) {
            stepSharedLists.get(n.index).push(inp.key);
          }
          return;
        }
        hasSourceSlot = true;
        if (!isWired && inp.key && !wasWired && !isManaged) {
          stepSourceLists.get(n.index).push(inp.key);
        }
      });
      if (hasSourceSlot) {
        assignments[n.index].sourceKey = Array.from(new Set(stepSourceLists.get(n.index).filter(Boolean))).join(', ');
      }
      if (hasSharedSlot) {
        assignments[n.index].sharedKey = Array.from(new Set(stepSharedLists.get(n.index).filter(Boolean))).join(', ');
      }
    });

    if (window.parent && window.parent !== window) {
      window.parent.postMessage({ type: 'WTF_WIRING_APPLY', assignments, sourceUiPos }, '*');
    }
  }

  function close() {
    if (window.parent && window.parent !== window) {
      window.parent.postMessage({ type: 'WTF_WIRING_CLOSED' }, '*');
    } else {
      window.close();
    }
  }

  function esc(s) { if (s === null || s === undefined) return ''; const d = document.createElement('div'); d.textContent = String(s); return d.innerHTML; }

  return {
    init, fitVertical, layoutVertical, zoom, toggleDrawer,
    removeLink, connectHelper, disconnectArmed, disconnectLast, openAiWireModal, closeAiWireModal, setAiPrompt, runAiWire, undoAiWire, applyWiring, close,
    toggleSourceWire, addSourcePort, addInputSlot, removeInputSlot
  };
})();

document.addEventListener('DOMContentLoaded', () => WTFW.init());
</script>
</body>
</html>