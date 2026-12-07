<?php
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/env_locals.php';

$userId = $_SESSION['user_id'] ?? null;
if (!$userId) { header('Location: /login.php'); exit; }
$templateId = (int)($_GET['template_id'] ?? 0);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no, viewport-fit=cover">
<title>Splash — Comfy Mobile Wiring</title>
<link href="https://fonts.googleapis.com/css2?family=Space+Mono:ital,wght@0,400;0,700;1,400&family=Syne:wght@400;600;700;800&display=swap" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
<style>
*, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
:root {
  --bg: #0e0f12; --canvas: #15171c; --card: #1e2128; --border: #343948;
  --pink: #d946ef; --teal: #2dd4bf; --amber: #fb923c; --blue: #60a5fa; --purple: #a78bfa; --green: #4ade80; --red: #f05060;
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
  font-family: var(--mono); font-size: 12px; font-weight: 700; color: var(--pink);
  white-space: nowrap; overflow: hidden; text-overflow: ellipsis; flex: 1; min-width: 0;
}
.header-actions { display: flex; align-items: center; gap: 5px; overflow-x: auto; flex-shrink: 0; }
.header-actions::-webkit-scrollbar { height: 0; }

.btn-ui {
  min-height: 36px; min-width: 36px; padding: 0 10px; background: #23262f; border: 1px solid #2b2f3a;
  border-radius: 8px; color: #e5e7eb; font-family: var(--mono); font-size: 12px; font-weight: 700;
  cursor: pointer; display: inline-flex; align-items: center; justify-content: center; gap: 5px; white-space: nowrap;
}
.btn-ui:hover, .btn-ui.active { border-color: var(--pink); color: var(--pink); }
.btn-primary { background: var(--pink); border-color: var(--pink); color: #fff; }
.btn-primary:hover { filter: brightness(1.15); color: #fff; }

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
.node-card.selected { border: 2px solid var(--pink); box-shadow: 0 0 18px rgba(217,70,239,0.35); }
.node-header {
  height: 34px; padding: 0 10px; display: flex; align-items: center; gap: 6px;
  font-family: var(--mono); font-size: 12.5px; font-weight: 700; color: #101216;
  cursor: grab; border-top-left-radius: 8px; border-top-right-radius: 8px;
}
.node-body { padding: 8px 0 10px; display: flex; flex-direction: column; gap: 4px; }

.slot-row { display: flex; align-items: center; justify-content: space-between; min-height: 28px; padding: 0; }
.slot-group { display: flex; align-items: center; gap: 6px; min-width: 0; }
.slot-label { font-family: var(--mono); font-size: 11.5px; color: #d7dce6; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 110px; }
.slot-dot-wrap {
  width: 28px; height: 28px; display: flex; align-items: center; justify-content: center; cursor: crosshair; flex-shrink: 0;
}
.slot-dot-wrap.in { margin-left: -10px; }
.slot-dot-wrap.out { margin-right: -10px; }
.slot-dot { width: 16px; height: 16px; border-radius: 50%; border: 2px solid #0e0f12; transition: transform 0.15s, box-shadow 0.15s; pointer-events: none; }
.slot-dot-wrap.armed .slot-dot { transform: scale(1.35); box-shadow: 0 0 0 4px rgba(217,70,239,0.65); }

.slot-del {
  background: none; border: none; color: var(--text-dim); font-size: 12px; cursor: pointer; padding: 0 2px; line-height: 1;
}
.slot-del:hover { color: var(--red); }

.slot-actions { display: flex; gap: 6px; border-top: 1px solid #2a2e37; padding: 8px 10px 0; margin-top: 4px; }
.btn-slot-add {
  flex: 1; padding: 5px 0; font-family: var(--mono); font-size: 11px; background: #15171c;
  border: 1px solid #343948; border-radius: 5px; color: var(--text-dim); cursor: pointer;
}
.btn-slot-add:hover { border-color: var(--pink); color: var(--pink); }

.wire-helper-drawer {
  position: fixed; left: 0; right: 0; bottom: 0; background: #17191f; border-top: 1px solid #262a33;
  padding: 12px; z-index: 200; display: none; box-shadow: 0 -10px 30px rgba(0,0,0,0.6);
}
.wire-helper-drawer.open { display: block; }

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
.ai-modal-head { padding: 12px 14px; border-bottom: 1px solid #262a33; display: flex; justify-content: space-between; align-items: center; font-family: var(--mono); font-size: 13px; color: var(--pink); font-weight: 700; }
.ai-modal-body { padding: 14px; display: flex; flex-direction: column; gap: 10px; font-family: var(--mono); font-size: 12px; }
.ai-modal-foot { padding: 10px 14px; border-top: 1px solid #262a33; display: flex; justify-content: flex-end; gap: 8px; }
.ai-chip { padding: 4px 8px; border-radius: 12px; border: 1px solid #343948; background: #23262f; color: #c8d4e8; font-family: var(--mono); font-size: 10.5px; cursor: pointer; }
.ai-chip:hover { border-color: var(--pink); color: var(--pink); }
.ai-input { width: 100%; background: #0e0f12; border: 1px solid #343948; border-radius: 8px; color: #e5e7eb; padding: 8px 10px; font-family: var(--mono); font-size: 12px; }
.ai-input:focus { outline: none; border-color: var(--pink); }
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
  <span style="font-size:16px;">🪶</span>
  <div class="header-title" id="roomTitle">Splash Wiring</div>
  <div class="header-actions">
    <button class="btn-ui" style="border-color:var(--purple);color:var(--purple);" onclick="WG.openAiWireModal()">✨ AI</button>
    <button class="btn-ui btn-primary" id="btnSaveWiring" onclick="WG.saveWiring()"><i class="bi bi-floppy"></i> Save</button>
    <button class="btn-ui" onclick="WG.close()" title="Close"><i class="bi bi-x-lg"></i></button>
  </div>
</div>

<div class="hint-bar">
  <span id="hintStatus" style="flex:1;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">Drag or tap Output dot → Input dot to wire. Tap a wire to delete.</span>
  <button type="button" id="btnDisconnectArmed" class="hint-pill-btn" onclick="WG.disconnectArmed()">✂ Disconnect</button>
  <span id="zoomBadge" style="color:var(--pink);font-weight:700;flex-shrink:0;">85%</span>
</div>

<div class="viewport" id="viewport">
  <canvas class="grid-canvas" id="gridCanvas"></canvas>
  <svg class="wire-svg" id="wireSvg"><g id="wireGroup"></g></svg>
  <div class="node-layer" id="nodeLayer"></div>
</div>

<div class="bottom-bar">
  <button class="btn-ui" onclick="WG.fitVertical()" title="Fit upright screen">Fit ↕</button>
  <button class="btn-ui" onclick="WG.layoutVertical()" title="Re-arrange nodes vertically">Layout ↕</button>
  <button class="btn-ui" onclick="WG.zoom(-1)">−</button>
  <button class="btn-ui" onclick="WG.zoom(1)">+</button>
  <button class="btn-ui" id="btnHelper" onclick="WG.toggleWireHelper()">Wire Helper</button>
  <button class="btn-ui" id="btnUndoAiWire" style="display:none;border-color:var(--amber);color:var(--amber);" onclick="WG.undoAiWire()">Undo AI</button>
  <button class="btn-ui" onclick="WG.importWiringJson()">Import JSON</button>
  <button class="btn-ui" onclick="WG.resetLinear()">Reset Chain</button>
</div>

<div class="ai-modal-overlay" id="aiWireModal">
  <div class="ai-modal">
    <div class="ai-modal-head">
      <span>✨ AI Wire Assistant</span>
      <button class="btn-ui" style="min-height:28px;padding:0 8px;" onclick="WG.closeAiWireModal()"><i class="bi bi-x-lg"></i></button>
    </div>
    <div class="ai-modal-body">
      <div>
        <label style="color:var(--text-dim);display:block;margin-bottom:4px;">AI Model</label>
        <select id="aiWireModel" class="ai-input"></select>
      </div>
      <div>
        <label style="color:var(--text-dim);display:block;margin-bottom:4px;">Quick Presets</label>
        <div style="display:flex;gap:6px;flex-wrap:wrap;">
          <button type="button" class="ai-chip" onclick="WG.setAiPrompt('Auto-wire this entire room optimally based on each role\'s purpose so every writer/auditor/integrator gets only the exact upstream inputs it needs.')">Auto-wire optimally</button>
          <button type="button" class="ai-chip" onclick="WG.setAiPrompt('Wire all creative passes (OUTWRITE, WORTEX, INSPAT, EMO, DIA, PAGBUD) into both PAGER and PAGER2; wire PAGER, PAGER2, and ENHAUDIT into ENHINT; wire JSONCOMP, CONTAUDIT, and PAYVAL into VALINT.')">Wire Pagers &amp; Integrators</button>
        </div>
      </div>
      <div>
        <label style="color:var(--text-dim);display:block;margin-bottom:4px;">Wiring Instructions</label>
        <textarea id="aiWirePrompt" class="ai-input" style="min-height:115px;resize:vertical;line-height:1.45;" placeholder="Describe in plain English which steps should wire into which steps..."></textarea>
      </div>
      <div id="aiWireStatus" style="color:var(--text-dim);font-size:11px;"></div>
    </div>
    <div class="ai-modal-foot">
      <button class="btn-ui" onclick="WG.closeAiWireModal()">Cancel</button>
      <button class="btn-ui btn-primary" id="btnRunAiWire" onclick="WG.runAiWire()">✨ Generate Wiring</button>
    </div>
  </div>
</div>

<div class="wire-helper-drawer" id="wireHelper">
  <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px;">
    <strong style="font-family:var(--mono);font-size:13px;color:var(--pink);">Wire Helper</strong>
    <button class="btn-ui" style="min-height:28px;padding:0 8px;" onclick="WG.toggleWireHelper()">Close</button>
  </div>
  <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;font-family:var(--mono);font-size:12px;">
    <div>
      <label style="color:var(--text-dim);display:block;margin-bottom:3px;">From (Output)</label>
      <select id="whFrom" class="btn-ui" style="width:100%;text-align:left;" onchange="WG.updateWireHelperStatus()"></select>
    </div>
    <div>
      <label style="color:var(--text-dim);display:block;margin-bottom:3px;">To (Input)</label>
      <select id="whTo" class="btn-ui" style="width:100%;text-align:left;" onchange="WG.updateWireHelperStatus()"></select>
    </div>
  </div>
  <div id="whCurrentStatus" style="font-family:var(--mono);font-size:11px;color:var(--text-dim);margin-top:7px;"></div>
  <div style="display:flex;gap:8px;margin-top:8px;">
    <button class="btn-ui btn-primary" style="flex:1;" onclick="WG.connectHelper()">Connect ➜</button>
    <button class="btn-ui" id="btnWhDisconnect" style="border-color:var(--red);color:var(--red);" onclick="WG.disconnectHelper()">✂ Disconnect</button>
    <button class="btn-ui" id="btnWhUndo" onclick="WG.undo()" disabled style="opacity:0.45;" title="Undo last wiring change">↺ Undo</button>
  </div>
</div>

<script>
window.WG = (function() {
  const TPL_ID = <?= json_encode($templateId) ?>;
  let _template = null, _nodes = [], _links = [];
  let _scale = 0.85, _offset = [55, 24];
  let _drag = null, _wireDraft = null, _selectedNodeId = null, _armedSlot = null;
  let _activePointers = new Map(), _pinchStart = null;
  let _undoStack = [], _isDirty = false;
  const NODE_WIDTH = 270;

  function markDirty(dirty = true) {
    _isDirty = !!dirty;
    const btn = document.getElementById('btnSaveWiring');
    if (btn) btn.innerHTML = _isDirty ? '<i class="bi bi-floppy"></i> Save *' : '<i class="bi bi-floppy"></i> Save';
  }

  function updateUndoButton() {
    const btn = document.getElementById('btnWhUndo');
    if (!btn) return;
    btn.disabled = _undoStack.length === 0;
    btn.style.opacity = _undoStack.length === 0 ? '0.45' : '1';
  }

  function pushUndo() {
    _undoStack.push({
      nodes: JSON.parse(JSON.stringify(_nodes)),
      links: JSON.parse(JSON.stringify(_links))
    });
    if (_undoStack.length > 40) _undoStack.shift();
    updateUndoButton();
  }

  function undo() {
    if (!_undoStack.length) {
      setHint('Nothing to undo.');
      return;
    }
    const prev = _undoStack.pop();
    _nodes = prev.nodes;
    _links = prev.links;
    _armedSlot = null;
    updateUndoButton();
    markDirty(true);
    setHint('Undid last change. Tap Save to persist.');
    render();
  }

  const TYPE_COLORS = {
    source: '#d946ef', draft: '#fb923c', script: '#2dd4bf', characters: '#a78bfa',
    audit: '#60a5fa', sketches: '#facc15', text: '#4ade80'
  };

  async function init() {
    setupCanvas();
    setupEvents();
    await loadTemplate();
  }

  async function loadTemplate() {
    try {
      const res = await fetch(`/splash_api.php?action=get_template&id=${TPL_ID}`);
      const d = await res.json();
      _template = d.template;
      document.getElementById('roomTitle').textContent = _template.name;

      if (_template.wiring_json) {
        try {
          const w = JSON.parse(_template.wiring_json);
          _nodes = w.nodes || [];
          _links = w.links || [];
        } catch (e) {}
      }

      if (!_nodes.length) {
        buildDefaultVerticalNodes();
      } else {
        reconcileNodesWithRoles();
      }
      fitVertical(false);
      render();
    } catch (e) {
      alert('Error loading room template: ' + e.message);
    }
  }

  function reconcileNodesWithRoles() {
    const roles = _template.roles || [];
    const oldByRoleId = new Map();
    const oldByOrder = new Map();
    let srcNode = null;
    let maxY = 24;

    _nodes.forEach(n => {
      if (n.is_source || n.id === 0) {
        srcNode = n;
        srcNode.id = 0;
        srcNode.title = 'Source (WRISH)';
        if (!srcNode.outputs || !srcNode.outputs.length) srcNode.outputs = [{ name: 'source_wrish', type: 'source' }];
        return;
      }
      if (n.role_id) oldByRoleId.set(Number(n.role_id), n);
      const so = (n.sort_order !== undefined) ? Number(n.sort_order) : (Number(n.id) - 1);
      oldByOrder.set(so, n);
      maxY = Math.max(maxY, Number(n.y || 160));
    });

    if (!srcNode) {
      srcNode = { id: 0, title: 'Source (WRISH)', color: '#d946ef', is_source: true, x: 55, y: 24, inputs: [], outputs: [{ name: 'source_wrish', type: 'source' }] };
    }

    const idMap = new Map([[0, 0]]);
    const nextNodes = [srcNode];
    let nextY = maxY + 170;

    roles.forEach((r, idx) => {
      const nid = idx + 1;
      const old = (r.id && oldByRoleId.get(Number(r.id))) || oldByOrder.get(idx);
      if (old) {
        idMap.set(Number(old.id), nid);
        nextNodes.push({
          ...old,
          id: nid, role_id: r.id, sort_order: r.sort_order,
          title: `Role ${idx + 1}: ${r.role_name}`,
          inputs: (old.inputs && old.inputs.length) ? old.inputs : [{ name: 'input_draft', type: 'draft' }],
          outputs: (old.outputs && old.outputs.length) ? old.outputs : [{ name: 'output_draft', type: 'draft' }]
        });
      } else {
        const recSrc = parseInt(r.receive_source, 10) === 1;
        const inputs = idx === 0 ? [{ name: 'source_wrish', type: 'source' }] : [{ name: 'input_draft', type: 'draft' }];
        if (idx > 0 && recSrc) inputs.push({ name: 'source_wrish', type: 'source' });
        const nNode = {
          id: nid, role_id: r.id, sort_order: r.sort_order,
          title: `Role ${idx + 1}: ${r.role_name}`, color: '#2dd4bf',
          x: 55, y: nextY, inputs, outputs: [{ name: 'output_draft', type: 'draft' }]
        };
        nextNodes.push(nNode);
        nextY += nodeHeight(nNode) + 46;
      }
    });

    _nodes = nextNodes;
    _links = _links
      .filter(l => idMap.has(Number(l.from)) && idMap.has(Number(l.to)) && idMap.get(Number(l.from)) !== idMap.get(Number(l.to)))
      .map(l => ({ ...l, from: idMap.get(Number(l.from)), to: idMap.get(Number(l.to)) }));
  }

  function nodeHeight(n) {
    const rows = Math.max(n.inputs.length, n.outputs.length, 1);
    const footer = n.is_source ? 10 : 42;
    return 34 + 8 + (rows * 28) + ((rows - 1) * 4) + footer;
  }

  function buildDefaultVerticalNodes() {
    _nodes = [];
    _links = [];

    const srcNode = {
      id: 0, title: 'Source (WRISH)', color: '#d946ef', is_source: true, x: 55, y: 24,
      inputs: [], outputs: [{ name: 'source_wrish', type: 'source' }]
    };
    _nodes.push(srcNode);

    let curY = 24 + nodeHeight(srcNode) + 46;

    (_template.roles || []).forEach((r, idx) => {
      const nodeId = idx + 1;
      const recSrc = r.receive_source !== undefined ? (parseInt(r.receive_source, 10) === 1) : (idx === 0);
      const inputs = [];
      if (idx === 0) {
        inputs.push({ name: recSrc ? 'source_wrish' : 'input_draft', type: recSrc ? 'source' : 'draft' });
      } else {
        inputs.push({ name: 'input_draft', type: 'draft' });
        if (recSrc) inputs.push({ name: 'source_wrish', type: 'source' });
      }
      const node = {
        id: nodeId, role_id: r.id, sort_order: r.sort_order,
        title: `Role ${idx + 1}: ${r.role_name}`, color: '#2dd4bf',
        x: 55, y: curY,
        inputs,
        outputs: [{ name: 'output_draft', type: 'draft' }]
      };
      _nodes.push(node);

      if (idx === 0) {
        if (recSrc) {
          _links.push({ id: Date.now() + idx, from: 0, fromSlot: 0, to: nodeId, toSlot: 0 });
        }
      } else {
        _links.push({ id: Date.now() + idx * 2, from: nodeId - 1, fromSlot: 0, to: nodeId, toSlot: 0 });
        if (recSrc) {
          _links.push({ id: Date.now() + idx * 2 + 1, from: 0, fromSlot: 0, to: nodeId, toSlot: 1 });
        }
      }
      curY += nodeHeight(node) + 46;
    });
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

  function importWiringJson() {
    const raw = prompt('Paste wiring_json ({"nodes":[...],"links":[...]}):');
    if (!raw || !raw.trim()) return;
    try {
      const obj = JSON.parse(raw.trim());
      if (!Array.isArray(obj.nodes) || !Array.isArray(obj.links)) {
        alert('JSON must contain "nodes" and "links" arrays.');
        return;
      }
      pushUndo();
      _nodes = obj.nodes;
      _links = obj.links;
      _armedSlot = null;
      markDirty(true);
      fitVertical(true);
      setHint('Imported wiring JSON! Tap Save to persist.');
    } catch (e) {
      alert('Invalid JSON: ' + e.message);
    }
  }

  function resetLinear() {
    if (!confirm('Reset to default sequential vertical wiring?')) return;
    pushUndo();
    _armedSlot = null;
    buildDefaultVerticalNodes();
    markDirty(true);
    setHint('Reset to default chain. Tap Save to persist.');
    fitVertical(true);
  }

  function fitVertical(doRender = true) {
    const vp = document.getElementById('viewport');
    const vw = vp ? vp.clientWidth : window.innerWidth;
    // Leave generous left+right margins (total 380px logical width) so S-curves have clean breathing room
    _scale = Math.min(1.05, Math.max(0.55, (vw - 20) / 380));
    const scaledCardAndMargins = 380 * _scale;
    const extraX = Math.max(0, (vw - scaledCardAndMargins) / 2);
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

      // Two-finger pinch zoom
      if (_activePointers.size === 2) {
        const pts = Array.from(_activePointers.values());
        const dist = Math.hypot(pts[1].x - pts[0].x, pts[1].y - pts[0].y);
        _pinchStart = { dist, scale: _scale };
        _drag = null;
        return;
      }

      if (e.target.closest('button')) return;

      const dotWrap = e.target.closest('[data-slot]');
      if (dotWrap) {
        const nodeId = parseInt(dotWrap.dataset.node, 10);
        const slotIdx = parseInt(dotWrap.dataset.slot, 10);
        const kind = dotWrap.dataset.kind;
        const wPt = toWorld(e.clientX, e.clientY);
        _drag = { type: 'wire', fromNode: nodeId, fromSlot: slotIdx, kind, startClient: { x: e.clientX, y: e.clientY }, moved: false, cur: wPt };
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
      if (_activePointers.has(e.pointerId)) {
        _activePointers.set(e.pointerId, { x: e.clientX, y: e.clientY });
      }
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
        if (Math.hypot(e.clientX - _drag.startClient.x, e.clientY - _drag.startClient.y) > 8) {
          _drag.moved = true;
        }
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
          // Drag-to-wire release
          const dropEl = document.elementFromPoint(e.clientX, e.clientY);
          const dotWrap = dropEl?.closest('[data-slot]');
          if (dotWrap) {
            tryConnect(_drag.fromNode, _drag.fromSlot, _drag.kind, parseInt(dotWrap.dataset.node, 10), parseInt(dotWrap.dataset.slot, 10), dotWrap.dataset.kind);
          }
          _armedSlot = null;
        } else {
          // Tap-to-arm / Tap-to-connect (great for long upright scrolling!)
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
    pushUndo();
    const removeIds = new Set(matches.map(l => l.id));
    _links = _links.filter(l => !removeIds.has(l.id));
    _armedSlot = null;
    markDirty(true);
    setHint(`Disconnected ${matches.length} wire(s). Tap Save to persist.`);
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
      setHint('Connect an Output dot to an Input dot on a different node.');
      return;
    }
    const fromId = k1 === 'output' ? n1 : n2;
    const fromSlot = k1 === 'output' ? s1 : s2;
    const toId = k1 === 'input' ? n1 : n2;
    let toSlot = k1 === 'input' ? s1 : s2;

    pushUndo();

    // If wiring Source (WRISH) onto an input slot already wired from another role, add a dedicated source_wrish slot instead of overwriting
    if (fromId === 0) {
      const existingOther = _links.find(l => l.to === toId && l.toSlot === toSlot && l.from !== 0);
      if (existingOther) {
        const targetNode = _nodes.find(x => x.id === toId);
        if (targetNode) {
          let srcIdx = targetNode.inputs.findIndex(inp => inp.name === 'source_wrish' || inp.name === 'source_lore');
          if (srcIdx === -1) {
            targetNode.inputs.push({ name: 'source_wrish', type: 'source' });
            srcIdx = targetNode.inputs.length - 1;
          }
          toSlot = srcIdx;
        }
      }
    }

    _links = _links.filter(l => !(l.to === toId && l.toSlot === toSlot));
    _links.push({ id: Date.now() + Math.floor(Math.random() * 999), from: fromId, fromSlot, to: toId, toSlot });
    markDirty(true);
    setHint('Connected! Tap Save to persist.');
  }

  function toggleSourceWire(nodeId) {
    const node = _nodes.find(x => x.id === nodeId);
    if (!node || node.is_source) return;
    pushUndo();
    const existingIdx = _links.findIndex(l => l.from === 0 && l.to === nodeId);
    if (existingIdx !== -1) {
      const slotIdx = _links[existingIdx].toSlot;
      _links.splice(existingIdx, 1);
      if (node.inputs.length > 1 && node.inputs[slotIdx] && ['source_wrish', 'source_lore'].includes(node.inputs[slotIdx].name)) {
        removeCustomSlot(nodeId, 'input', slotIdx, true);
        markDirty(true);
        setHint('Disconnected Source (WRISH). Tap Save to persist.');
        return;
      }
      markDirty(true);
      setHint('Disconnected Source (WRISH). Tap Save to persist.');
      render();
      return;
    }

    const occupied = new Set(_links.filter(l => l.to === nodeId).map(l => l.toSlot));
    let targetSlot = node.inputs.findIndex((inp, idx) => ['source_wrish', 'source_lore'].includes(inp.name) && !occupied.has(idx));
    if (targetSlot === -1 && !occupied.has(0)) targetSlot = 0;
    if (targetSlot === -1) {
      node.inputs.push({ name: 'source_wrish', type: 'source' });
      targetSlot = node.inputs.length - 1;
    }
    _links.push({ id: Date.now() + Math.floor(Math.random() * 999), from: 0, fromSlot: 0, to: nodeId, toSlot: targetSlot });
    markDirty(true);
    setHint('Wired Source (WRISH) -> ' + node.title + '. Tap Save to persist.');
    render();
  }

  function setHint(msg) {
    const el = document.getElementById('hintStatus');
    if (el) el.textContent = msg;
  }

  function toWorld(clientX, clientY) {
    const vp = document.getElementById('viewport').getBoundingClientRect();
    return {
      x: (clientX - vp.left - _offset[0]) / _scale,
      y: (clientY - vp.top - _offset[1]) / _scale
    };
  }

  function updateTransform() {
    const layer = document.getElementById('nodeLayer');
    layer.style.transform = `translate(${_offset[0]}px, ${_offset[1]}px) scale(${_scale})`;
    const wg = document.getElementById('wireGroup');
    wg.setAttribute('transform', `translate(${_offset[0]}, ${_offset[1]}) scale(${_scale})`);
  }

  function render() {
    updateTransform();
    renderNodes();
    renderWires();
    updateWireHelperOptions();
    updateHintDisconnectPill();
    updateUndoButton();
  }

  function renderNodes() {
    const layer = document.getElementById('nodeLayer');
    layer.innerHTML = _nodes.map(n => {
      const isSel = n.id === _selectedNodeId;
      const rowsCount = Math.max(n.inputs.length, n.outputs.length, 1);
      let slotsHtml = '';
      for (let i = 0; i < rowsCount; i++) {
        const inp = n.inputs[i];
        const out = n.outputs[i];
        const armedIn = _armedSlot && _armedSlot.nodeId === n.id && _armedSlot.slotIdx === i && _armedSlot.kind === 'input';
        const armedOut = _armedSlot && _armedSlot.nodeId === n.id && _armedSlot.slotIdx === i && _armedSlot.kind === 'output';
        slotsHtml += `
          <div class="slot-row">
            <div class="slot-group">
              ${inp ? `<div class="slot-dot-wrap in ${armedIn ? 'armed' : ''}" data-slot="${i}" data-node="${n.id}" data-kind="input"><div class="slot-dot" style="background:${TYPE_COLORS[inp.type]||'#4ade80'};"></div></div><span class="slot-label" title="${inp.name}">${inp.name}</span>${i > 0 ? `<button class="slot-del" onclick="WG.removeCustomSlot(${n.id},'input',${i})" title="Remove slot">×</button>` : ''}` : ''}
            </div>
            <div class="slot-group">
              ${out ? `${(!n.is_source && i > 0) ? `<button class="slot-del" onclick="WG.removeCustomSlot(${n.id},'output',${i})" title="Remove slot">×</button>` : ''}<span class="slot-label" title="${out.name}">${out.name}</span><div class="slot-dot-wrap out ${armedOut ? 'armed' : ''}" data-slot="${i}" data-node="${n.id}" data-kind="output"><div class="slot-dot" style="background:${TYPE_COLORS[out.type]||'#4ade80'};"></div></div>` : ''}
            </div>
          </div>
        `;
      }

      return `
        <div class="node-card ${isSel ? 'selected' : ''}" data-id="${n.id}" style="left:${n.x}px; top:${n.y}px;">
          <div class="node-header" style="background:${n.color};">
            <span style="flex:1;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">${n.title}</span>
          </div>
          <div class="node-body">
            ${slotsHtml}
            ${!n.is_source ? (() => {
              const hasSrc = _links.some(l => l.from === 0 && l.to === n.id);
              return `
              <div class="slot-actions">
                <button class="btn-slot-add" style="${hasSrc ? 'border-color:var(--pink);color:var(--pink);' : ''}" onclick="WG.toggleSourceWire(${n.id})" title="Toggle Source (WRISH) wire">${hasSrc ? '✓ WRISH' : '+ WRISH'}</button>
                <button class="btn-slot-add" onclick="WG.addCustomSlot(${n.id}, 'input')">+ Input</button>
                <button class="btn-slot-add" onclick="WG.addCustomSlot(${n.id}, 'output')">+ Output</button>
              </div>`;
            })() : ''}
          </div>
        </div>
      `;
    }).join('');
  }

  function getSlotPos(nodeId, slotIdx, kind) {
    const n = _nodes.find(x => x.id === nodeId);
    if (!n) return { x: 0, y: 0 };
    const x = kind === 'input' ? n.x : n.x + NODE_WIDTH;
    const y = n.y + 34 + 8 + (slotIdx * 32) + 14;
    return { x, y };
  }

  function smartPath(fromNode, p1, toNode, p2) {
    // Classic horizontal Bezier when target is to the right
    if (p2.x >= p1.x + 24) {
      const dx = Math.max(45, (p2.x - p1.x) * 0.5);
      return `M ${p1.x} ${p1.y} C ${p1.x + dx} ${p1.y}, ${p2.x - dx} ${p2.y}, ${p2.x} ${p2.y}`;
    }
    // Upright / Vertical-stack smooth S-curve routing cleanly around node margins & through the vertical gap
    const outX = p1.x + 34;
    const inX = p2.x - 34;
    let gapY;
    if (fromNode && toNode) {
      const fromBot = fromNode.y + nodeHeight(fromNode);
      const toTop = toNode.y;
      gapY = (toTop > fromBot + 6) ? (fromBot + toTop) / 2 : (p1.y + p2.y) / 2;
    } else {
      gapY = (p1.y + p2.y) / 2;
    }
    return `M ${p1.x} ${p1.y} C ${outX} ${p1.y}, ${outX} ${gapY}, ${(outX + inX) / 2} ${gapY} S ${inX} ${p2.y}, ${p2.x} ${p2.y}`;
  }

  function renderWires() {
    const wg = document.getElementById('wireGroup');
    let svg = _links.map(l => {
      const fn = _nodes.find(x => x.id === l.from);
      const tn = _nodes.find(x => x.id === l.to);
      if (!fn || !tn) return '';
      const p1 = getSlotPos(l.from, l.fromSlot, 'output');
      const p2 = getSlotPos(l.to, l.toSlot, 'input');
      const slotType = fn.outputs[l.fromSlot]?.type || 'text';
      const stroke = TYPE_COLORS[slotType] || '#2dd4bf';
      const d = smartPath(fn, p1, tn, p2);
      return `
        <path d="${d}" fill="none" stroke="${stroke}" stroke-width="3" stroke-linecap="round" opacity="0.92"/>
        <path class="wire-hit" d="${d}" fill="none" stroke="transparent" stroke-width="18" onclick="WG.removeLink(${l.id})"/>
      `;
    }).join('');

    if (_wireDraft && _wireDraft.moved) {
      const p1 = getSlotPos(_wireDraft.fromNode, _wireDraft.fromSlot, _wireDraft.kind);
      const p2 = _wireDraft.cur;
      const fn = _wireDraft.kind === 'output' ? _nodes.find(x => x.id === _wireDraft.fromNode) : null;
      const tn = _wireDraft.kind === 'input' ? _nodes.find(x => x.id === _wireDraft.fromNode) : null;
      const d = _wireDraft.kind === 'output' ? smartPath(fn, p1, null, p2) : smartPath(null, p2, tn, p1);
      svg += `<path d="${d}" fill="none" stroke="#d946ef" stroke-width="3" stroke-dasharray="6,4" stroke-linecap="round"/>`;
    }

    wg.innerHTML = svg;
  }

  function addCustomSlot(nodeId, kind) {
    const name = prompt(`Enter ${kind} slot name (e.g. characters, sketches, script, audit_notes):`);
    if (!name) return;
    const clean = name.trim().toLowerCase().replace(/[^a-z0-9_-]/g, '_');
    if (!clean) return;
    pushUndo();
    const node = _nodes.find(n => n.id === nodeId);
    const typeGuess = clean.includes('char') ? 'characters' : (clean.includes('sketch') ? 'sketches' : (clean.includes('audit') ? 'audit' : (clean.includes('script') ? 'script' : 'text')));
    if (kind === 'input') node.inputs.push({ name: clean, type: typeGuess });
    else node.outputs.push({ name: clean, type: typeGuess });
    markDirty(true);
    render();
  }

  function removeCustomSlot(nodeId, kind, idx, skipUndo = false) {
    const node = _nodes.find(n => n.id === nodeId);
    if (!node) return;
    if (!skipUndo) pushUndo();
    if (kind === 'input') {
      node.inputs.splice(idx, 1);
      _links = _links.filter(l => !(l.to === nodeId && l.toSlot === idx))
        .map(l => (l.to === nodeId && l.toSlot > idx) ? { ...l, toSlot: l.toSlot - 1 } : l);
    } else {
      node.outputs.splice(idx, 1);
      _links = _links.filter(l => !(l.from === nodeId && l.fromSlot === idx))
        .map(l => (l.from === nodeId && l.fromSlot > idx) ? { ...l, fromSlot: l.fromSlot - 1 } : l);
    }
    markDirty(true);
    render();
  }

  function removeLink(linkId) {
    pushUndo();
    _links = _links.filter(l => l.id !== linkId);
    markDirty(true);
    setHint('Wire removed. Tap Save to persist.');
    render();
  }

  function zoom(delta) {
    _scale = Math.min(2.0, Math.max(0.35, _scale + (delta * 0.15)));
    render();
    drawGrid();
  }

  function toggleWireHelper() {
    const el = document.getElementById('wireHelper');
    el.classList.toggle('open');
    document.getElementById('btnHelper').classList.toggle('active', el.classList.contains('open'));
    if (el.classList.contains('open')) updateWireHelperStatus();
  }

  function updateWireHelperOptions() {
    const fSel = document.getElementById('whFrom');
    const tSel = document.getElementById('whTo');
    if (!fSel || !tSel) return;
    const prevFrom = fSel.value;
    const prevTo = tSel.value;
    let fOpts = '', tOpts = '';
    _nodes.forEach(n => {
      n.outputs.forEach((o, idx) => { fOpts += `<option value="${n.id}_${idx}">${n.title} → ${o.name}</option>`; });
      n.inputs.forEach((inp, idx) => { tOpts += `<option value="${n.id}_${idx}">${n.title} ← ${inp.name}</option>`; });
    });
    fSel.innerHTML = fOpts;
    tSel.innerHTML = tOpts;
    if (prevFrom && Array.from(fSel.options).some(o => o.value === prevFrom)) fSel.value = prevFrom;
    if (prevTo && Array.from(tSel.options).some(o => o.value === prevTo)) tSel.value = prevTo;
    updateWireHelperStatus();
  }

  function updateWireHelperStatus() {
    const st = document.getElementById('whCurrentStatus');
    const tSel = document.getElementById('whTo');
    const btnDisc = document.getElementById('btnWhDisconnect');
    if (!st || !tSel || !tSel.value) return;
    const [toNode, toSlot] = tSel.value.split('_').map(Number);
    const existing = _links.find(l => l.to === toNode && l.toSlot === toSlot);
    if (existing) {
      const srcN = _nodes.find(n => n.id === existing.from);
      const srcSlotName = srcN && srcN.outputs[existing.fromSlot] ? srcN.outputs[existing.fromSlot].name : 'out';
      st.innerHTML = `Currently wired from: <strong style="color:var(--pink);">${srcN ? srcN.title : ('Node ' + existing.from)} → ${srcSlotName}</strong>`;
      if (btnDisc) { btnDisc.disabled = false; btnDisc.style.opacity = '1'; }
    } else {
      st.textContent = 'Currently unwired (no incoming link on selected input).';
      if (btnDisc) { btnDisc.disabled = true; btnDisc.style.opacity = '0.45'; }
    }
  }

  function connectHelper() {
    const fVal = document.getElementById('whFrom').value;
    const tVal = document.getElementById('whTo').value;
    if (!fVal || !tVal) return;
    const [fromNode, fromSlot] = fVal.split('_').map(Number);
    const [toNode, toSlot] = tVal.split('_').map(Number);
    tryConnect(fromNode, fromSlot, 'output', toNode, toSlot, 'input');
    render();
  }

  function disconnectHelper() {
    const tVal = document.getElementById('whTo').value;
    if (!tVal) return;
    const [toNode, toSlot] = tVal.split('_').map(Number);
    const existing = _links.find(l => l.to === toNode && l.toSlot === toSlot);
    if (!existing) {
      setHint('Selected input has no wire to disconnect.');
      return;
    }
    pushUndo();
    _links = _links.filter(l => l.id !== existing.id);
    markDirty(true);
    setHint('Disconnected wire in UI. Tap Save to persist.');
    render();
  }

  let _aiBackup = null;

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
    st.textContent = `Asking ${model} to wire ${ _nodes.length } nodes...`;
    try {
      const res = await fetch('/splash_api.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'ai_wire', template_id: TPL_ID, model, instruction, nodes: _nodes, links: _links })
      });
      const d = await res.json();
      if (d.error) throw new Error(d.error);

      pushUndo();
      _aiBackup = { nodes: JSON.parse(JSON.stringify(_nodes)), links: JSON.parse(JSON.stringify(_links)) };
      _nodes = d.nodes;
      _links = d.links;
      markDirty(true);
      const undoBtn = document.getElementById('btnUndoAiWire');
      if (undoBtn) undoBtn.style.display = 'inline-flex';
      closeAiWireModal();
      fitVertical(true);
      setHint('✨ AI Wired: ' + (d.summary || 'Done! Tap Save to keep.'));
    } catch (e) {
      st.textContent = 'Error: ' + e.message;
    } finally {
      btn.disabled = false;
      btn.textContent = '✨ Generate Wiring';
    }
  }

  function undoAiWire() {
    if (!_aiBackup) return;
    pushUndo();
    _nodes = _aiBackup.nodes;
    _links = _aiBackup.links;
    _aiBackup = null;
    markDirty(true);
    const undoBtn = document.getElementById('btnUndoAiWire');
    if (undoBtn) undoBtn.style.display = 'none';
    fitVertical(true);
    setHint('Reverted AI Wire. Tap Save to persist.');
  }

  async function saveWiring() {
    try {
      const res = await fetch('/splash_api.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'save_wiring', template_id: TPL_ID, wiring: { nodes: _nodes, links: _links } })
      });
      const d = await res.json();
      if (d.success) {
        markDirty(false);
        setHint('Wiring saved!');
        if (window.parent && window.parent !== window) {
          window.parent.postMessage({ type: 'SPLASH_WIRING_SAVED' }, '*');
        } else {
          alert('Wiring saved!');
        }
      } else {
        alert('Failed saving wiring: ' + (d.error || 'Unknown error'));
      }
    } catch (e) {
      alert('Save failed: ' + e.message);
    }
  }

  function close() {
    if (window.parent && window.parent !== window) {
      window.parent.postMessage({ type: 'SPLASH_WIRING_CLOSED' }, '*');
    } else {
      window.close();
    }
  }

  return {
    init, fitVertical, layoutVertical, resetLinear, importWiringJson, zoom, toggleWireHelper,
    addCustomSlot, removeCustomSlot, toggleSourceWire, removeLink, connectHelper, disconnectArmed, disconnectHelper, undo, updateWireHelperStatus, openAiWireModal, closeAiWireModal, setAiPrompt, runAiWire, undoAiWire, saveWiring, close
  };
})();

document.addEventListener('DOMContentLoaded', () => WG.init());
</script>
</body>
</html>