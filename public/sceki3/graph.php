<?php
// public/sceki3/graph.php
// Embedded interactive Sigma.js KG Neighborhood Explorer for Scene Kitchen v3.
// Mobile-first touch support + low-memory WebGL settings for Android Chrome.
?>
<style>
.s3gr-topbar {
    flex-shrink: 0; display: flex; align-items: center; gap: 6px;
    padding: 8px 10px; border-bottom: 1px solid var(--border);
    background: var(--surface);
}
.s3gr-topbar input[type=search] {
    flex: 1; min-width: 0; padding: 7px 10px;
    background: var(--bg); border: 1px solid var(--border);
    border-radius: var(--radius); color: var(--text);
    font-family: var(--mono); font-size: 14px; outline: none;
}
.s3gr-topbar input[type=search]:focus { border-color: var(--purple); }
.s3gr-btn {
    flex-shrink: 0; min-height: 34px; padding: 5px 10px;
    background: transparent; border: 1px solid var(--border);
    border-radius: var(--radius); color: var(--text-dim);
    font-family: var(--mono); font-size: 0.72rem; font-weight: 700;
    cursor: pointer; display: inline-flex; align-items: center; gap: 4px;
}
.s3gr-btn:hover { border-color: var(--purple); color: var(--purple); }
.s3gr-btn.running { border-color: var(--amber); color: var(--amber); }
.s3gr-stats {
    font-family: var(--mono); font-size: 0.68rem; color: var(--text-dim);
    padding: 4px 10px; border-bottom: 1px solid var(--border);
    background: var(--surface); display: flex; gap: 12px; align-items: center;
    flex-wrap: wrap;
}
#s3gr-container {
    width: 100%; height: 100%; outline: none;
    touch-action: none;
}
#s3gr-node-panel {
    position: absolute; bottom: 10px; left: 10px; right: 10px; z-index: 40;
    background: var(--surface); border: 1px solid var(--border-glow);
    border-radius: var(--radius-lg); padding: 12px;
    box-shadow: 0 6px 24px rgba(0,0,0,0.55);
    display: none; flex-direction: column; gap: 8px;
}
@media (min-width: 640px) {
    #s3gr-node-panel {
        top: 10px; right: 10px; bottom: auto; left: auto; width: 240px;
    }
}
.s3gr-panel-close {
    position: absolute; top: 8px; right: 10px; background: none; border: none;
    color: var(--text-dim); font-size: 1.2rem; cursor: pointer; padding: 2px 6px;
}
.s3gr-panel-name { font-family: var(--mono); font-size: 0.85rem; font-weight: 700; color: var(--text-bright); padding-right: 24px; }
.s3gr-panel-meta { font-family: var(--mono); font-size: 0.68rem; color: var(--purple); text-transform: uppercase; }
.s3gr-panel-btn {
    width: 100%; min-height: 36px; padding: 7px 10px; border-radius: var(--radius);
    border: 1px solid var(--border); background: var(--card); color: var(--text);
    font-family: var(--mono); font-size: 0.74rem; font-weight: 700;
    cursor: pointer; text-align: left; display: flex; align-items: center; gap: 7px;
}
.s3gr-panel-btn:hover { border-color: var(--purple); color: var(--purple); }
.s3gr-panel-btn.primary { border-color: var(--amber); background: var(--amber-dim); color: var(--amber); }
.s3gr-panel-btn.added { border-color: var(--green); background: var(--green-dim); color: var(--green); }
</style>

<div class="forge-modal-overlay" id="s3GraphModal">
    <div class="forge-modal" style="width:100%; max-width:960px; height:90dvh;">
        <div class="forge-modal-header">
            <div class="forge-modal-title" style="display:flex; align-items:center; gap:8px; min-width:0;">
                <i class="bi bi-diagram-3-fill"></i>
                <span id="s3gr-modal-title" style="overflow:hidden; text-overflow:ellipsis; white-space:nowrap;">KG Endurant Graph</span>
            </div>
            <div style="display:flex; align-items:center; gap:8px; flex-shrink:0;">
                <label style="font-family:var(--mono); font-size:0.72rem; color:var(--text-dim); display:flex; align-items:center; gap:5px;">
                    Hops
                    <select id="s3gr-hops" style="background:var(--bg); border:1px solid var(--border); color:var(--text); border-radius:4px; padding:4px 6px; font-family:var(--mono);">
                        <option value="1">1</option>
                        <option value="2" selected>2</option>
                        <option value="3">3</option>
                        <option value="4">4</option>
                    </select>
                </label>
                <button class="forge-modal-close" onclick="ScekiGraph.close()"><i class="bi bi-x"></i></button>
            </div>
        </div>

        <div class="s3gr-topbar">
            <input type="search" id="s3gr-search" placeholder="Filter nodes…">
            <button class="s3gr-btn" id="s3gr-btn-layout"><i class="bi bi-play-fill"></i> Layout</button>
            <button class="s3gr-btn" id="s3gr-btn-reset" title="Reset Camera"><i class="bi bi-arrows-collapse"></i></button>
        </div>

        <div class="s3gr-stats">
            <span><strong id="s3gr-stat-nodes">0</strong> nodes</span>
            <span><strong id="s3gr-stat-edges">0</strong> edges</span>
            <span id="s3gr-layout-src" style="color:var(--teal);"></span>
            <span id="s3gr-focal-badge" style="color:var(--amber);"></span>
        </div>

        <div style="flex:1; position:relative; min-height:0; background:var(--bg); border-radius:0 0 var(--radius-lg) var(--radius-lg); overflow:hidden;">
            <div id="s3gr-container"></div>
            <div id="s3gr-node-panel">
                <button class="s3gr-panel-close" onclick="ScekiGraph.closePanel()">×</button>
                <div class="s3gr-panel-name" id="s3gr-panel-name">—</div>
                <div class="s3gr-panel-meta" id="s3gr-panel-meta">—</div>
                <div id="s3gr-panel-actions" style="display:flex; flex-direction:column; gap:6px;"></div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/graphology/0.25.4/graphology.umd.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/graphology-library@0.7.1/dist/graphology-library.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/sigma.js/2.4.0/sigma.min.js"></script>

<script>
const ScekiGraph = (() => {
    'use strict';

    const TYPE_COLORS = {
        character:    '#3b82f6',
        location:     '#10b981',
        style:        '#f59e0b',
        artifact:     '#a78bfa',
        vehicle:      '#06b6d4',
        concept:      '#f97316',
        relationship: '#ec4899',
        note:         '#64748b',
    };

    let graph = null, renderer = null;
    let seedId = null, selectedId = null, hoveredId = null;
    let isRunning = false, loopId = null, searchMatches = null;
    let dragNode = null, dragStartX = 0, dragStartY = 0, dragFrame = null;

    function colorFor(t) { return TYPE_COLORS[t] || '#888888'; }
    function mutedColor() { return document.documentElement.getAttribute('data-theme') === 'light' ? '#e2e8f0' : '#1c2535'; }
    function labelColor() { return document.documentElement.getAttribute('data-theme') === 'light' ? '#111827' : '#c8d4e8'; }

    function open(nodeId, hops = null) {
        seedId = parseInt(nodeId, 10);
        const hopsEl = document.getElementById('s3gr-hops');
        const h = hops !== null ? hops : parseInt(hopsEl.value, 10) || 2;
        hopsEl.value = String(h);

        document.getElementById('s3GraphModal').classList.add('open');
        load(seedId, h);
    }

    function close() {
        document.getElementById('s3GraphModal').classList.remove('open');
        stopLayout();
        if (renderer) { renderer.kill(); renderer = null; }
        if (graph) graph.clear();
        closePanel();
    }

    function load(nodeId, hops) {
        const container = document.getElementById('s3gr-container');
        container.innerHTML = '<div style="display:flex;align-items:center;justify-content:center;height:100%;font-family:var(--mono);font-size:0.78rem;color:var(--text-dim);">Loading KG neighborhood…</div>';

        $.post('api.php', { action: 'fetch_mini_graph', node_id: nodeId, hops }, function(res) {
            if (!res.ok) {
                container.innerHTML = `<div style="padding:20px;color:var(--red);font-family:var(--mono);">${Forge.escHtml(res.error || 'Failed')}</div>`;
                return;
            }
            build(res.nodes || [], res.edges || []);
        }, 'json');
    }

    function build(nodes, edges) {
        if (renderer) { renderer.kill(); renderer = null; }
        graph = new graphology.MultiDirectedGraph();

        const hasPrecomputed = nodes.some(n => n.x !== undefined && n.y !== undefined);

        nodes.forEach(n => {
            const id = String(n.id);
            const label = n.tag_name ? `${n.name} {${n.tag_name}}` : n.name;
            graph.addNode(id, {
                x: n.x !== undefined ? n.x : Math.random() * 100,
                y: n.y !== undefined ? n.y : Math.random() * 100,
                size: id === String(seedId) ? 11 : 6,
                label,
                raw_name: n.name,
                tag_name: n.tag_name || null,
                node_type: n.node_type || 'note',
                color: colorFor(n.node_type),
            });
        });

        const valid = new Set(graph.nodes());
        edges.forEach(e => {
            const s = String(e.source), t = String(e.target);
            if (valid.has(s) && valid.has(t) && s !== t) {
                try {
                    graph.addDirectedEdge(s, t, {
                        label: e.relationship || '',
                        size: 1,
                        color: mutedColor(),
                    });
                } catch (_) {}
            }
        });

        graph.forEachNode(n => {
            const isSeed = n === String(seedId);
            const deg = graph.degree(n);
            graph.setNodeAttribute(n, 'size', isSeed ? 12 : 5 + Math.sqrt(deg) * 1.6);
            if (isSeed) {
                const name = graph.getNodeAttribute(n, 'raw_name');
                document.getElementById('s3gr-modal-title').textContent = `KG — ${name}`;
                document.getElementById('s3gr-focal-badge').textContent = `⦿ ${name}`;
            }
        });

        document.getElementById('s3gr-stat-nodes').textContent = graph.order;
        document.getElementById('s3gr-stat-edges').textContent = graph.size;

        const container = document.getElementById('s3gr-container');
        container.innerHTML = '';
        renderer = new Sigma(graph, container, {
            renderEdgeLabels: graph.size < 160,
            defaultEdgeType: 'arrow',
            allowInvalidContainer: true,
            labelColor: { color: labelColor() },
            edgeLabelColor: { color: labelColor() },
            edgeLabelSize: 8,
            pixelRatio: Math.min(window.devicePixelRatio || 1, 1.5),
        });

        renderer.setSetting('nodeReducer', (node, data) => {
            const res = { ...data };
            if (searchMatches && !searchMatches.has(node)) {
                res.color = mutedColor(); res.label = ''; return res;
            }
            if (node === String(seedId)) res.highlighted = true;
            if (hoveredId && hoveredId !== node && !graph.hasEdge(node, hoveredId) && !graph.hasEdge(hoveredId, node)) {
                res.color = mutedColor();
            } else if (selectedId && selectedId !== node && !graph.hasEdge(node, selectedId) && !graph.hasEdge(selectedId, node)) {
                res.color = mutedColor();
            }
            return res;
        });

        renderer.setSetting('edgeReducer', (edge, data) => {
            const res = { ...data };
            const s = graph.source(edge), t = graph.target(edge);
            if ((hoveredId && s !== hoveredId && t !== hoveredId) || (selectedId && s !== selectedId && t !== selectedId)) {
                res.hidden = true;
            }
            return res;
        });

        // Desktop + Android Chrome touch drag / tap support
        renderer.on('downNode', e => {
            dragNode = e.node;
            const ne = (e.event && e.event.original) ? e.event.original : (e.event || {});
            dragStartX = ne.touches ? ne.touches[0].clientX : (ne.clientX || 0);
            dragStartY = ne.touches ? ne.touches[0].clientY : (ne.clientY || 0);
            renderer.getCamera().disable();
        });

        renderer.getMouseCaptor().on('mousemovebody', e => {
            if (!dragNode || !renderer) return;
            e.preventSigmaDefault();
            if (dragFrame) cancelAnimationFrame(dragFrame);
            dragFrame = requestAnimationFrame(() => {
                const pos = renderer.viewportToGraph(e);
                graph.setNodeAttribute(dragNode, 'x', pos.x);
                graph.setNodeAttribute(dragNode, 'y', pos.y);
                dragFrame = null;
            });
        });

        container.ontouchmove = e => {
            if (!dragNode || !renderer) return;
            e.preventDefault();
            const rect = container.getBoundingClientRect();
            const t = e.touches[0];
            if (dragFrame) cancelAnimationFrame(dragFrame);
            dragFrame = requestAnimationFrame(() => {
                const pos = renderer.viewportToGraph({ x: t.clientX - rect.left, y: t.clientY - rect.top });
                graph.setNodeAttribute(dragNode, 'x', pos.x);
                graph.setNodeAttribute(dragNode, 'y', pos.y);
                dragFrame = null;
            });
        };

        renderer.on('clickNode', ({ node }) => openPanel(node));
        renderer.on('clickStage', () => closePanel());
        renderer.on('enterNode', ({ node }) => { hoveredId = node; renderer.refresh(); });
        renderer.on('leaveNode', () => { hoveredId = null; renderer.refresh(); });

        const layoutBadge = document.getElementById('s3gr-layout-src');
        if (hasPrecomputed) {
            if (layoutBadge) layoutBadge.textContent = '⚡ PyAPI Layout';
            setTimeout(() => {
                if (renderer) renderer.getCamera().animatedReset({ duration: 250 });
            }, 80);
        } else {
            if (layoutBadge) layoutBadge.textContent = 'JS FA2';
            startLayout(true);
        }
    }

    function releaseNode(e) {
        if (!dragNode || !renderer) return;
        if (dragFrame) { cancelAnimationFrame(dragFrame); dragFrame = null; }
        const endX = e.changedTouches ? e.changedTouches[0].clientX : (e.clientX || dragStartX);
        const endY = e.changedTouches ? e.changedTouches[0].clientY : (e.clientY || dragStartY);
        const dist = Math.hypot(endX - dragStartX, endY - dragStartY);
        if (dist < 8) openPanel(dragNode);
        renderer.getCamera().enable();
        dragNode = null;
    }

    function openPanel(nodeId) {
        if (!graph || !graph.hasNode(nodeId)) return;
        selectedId = nodeId;
        const attrs = graph.getNodeAttributes(nodeId);
        document.getElementById('s3gr-panel-name').textContent = attrs.raw_name;
        document.getElementById('s3gr-panel-meta').textContent = (attrs.node_type || 'note') + (attrs.tag_name ? ` • {${attrs.tag_name}}` : ' • unmapped');

        const act = document.getElementById('s3gr-panel-actions');
        act.innerHTML = '';

        const numId = parseInt(nodeId, 10);
        const inScene = Sceki3.hasEndurant(numId);

        const addBtn = document.createElement('button');
        addBtn.className = 's3gr-panel-btn ' + (inScene ? 'added' : 'primary');
        addBtn.innerHTML = inScene ? '<i class="bi bi-check-lg"></i> In Scene Forge' : '<i class="bi bi-plus-lg"></i> Add to Scene Forge';
        if (!inScene) {
            addBtn.onclick = () => {
                Sceki3.addEndurantById(numId);
                openPanel(nodeId);
            };
        }
        act.appendChild(addBtn);

        const recBtn = document.createElement('button');
        recBtn.className = 's3gr-panel-btn';
        recBtn.innerHTML = '<i class="bi bi-crosshair2"></i> Re-center Graph Here';
        recBtn.onclick = () => open(numId);
        act.appendChild(recBtn);

        const kgBtn = document.createElement('button');
        kgBtn.className = 's3gr-panel-btn';
        kgBtn.innerHTML = '<i class="bi bi-box-arrow-up-right"></i> Open in KG View';
        kgBtn.onclick = () => window.open('../kg_view.php?node_id=' + numId, '_blank');
        act.appendChild(kgBtn);

        document.getElementById('s3gr-node-panel').style.display = 'flex';
        if (renderer) renderer.refresh();
    }

    function closePanel() {
        selectedId = null;
        const p = document.getElementById('s3gr-node-panel');
        if (p) p.style.display = 'none';
        if (renderer) renderer.refresh();
    }

    function startLayout(autoStop = false) {
        if (!graph || !renderer || isRunning) return;
        isRunning = true;
        const btn = document.getElementById('s3gr-btn-layout');
        btn.innerHTML = '<i class="bi bi-stop-fill"></i> Stop';
        btn.classList.add('running');
        const settings = { barnesHutOptimize: graph.order > 80, strongGravityMode: true, gravity: 0.05, scalingRatio: 8, slowDown: 8 };
        (function step() {
            graphologyLibrary.layoutForceAtlas2.assign(graph, { iterations: 1, settings });
            renderer.refresh();
            if (isRunning) loopId = requestAnimationFrame(step);
        })();
        if (autoStop) setTimeout(stopLayout, 1800);
    }

    function stopLayout() {
        if (!isRunning) return;
        cancelAnimationFrame(loopId);
        isRunning = false;
        const btn = document.getElementById('s3gr-btn-layout');
        if (btn) {
            btn.innerHTML = '<i class="bi bi-play-fill"></i> Layout';
            btn.classList.remove('running');
        }
    }

    document.addEventListener('DOMContentLoaded', () => {
        window.addEventListener('mouseup', releaseNode);
        window.addEventListener('touchend', releaseNode);
        document.getElementById('s3gr-btn-layout').addEventListener('click', () => isRunning ? stopLayout() : startLayout(false));
        document.getElementById('s3gr-btn-reset').addEventListener('click', () => renderer && renderer.getCamera().animatedReset({ duration: 300 }));
        document.getElementById('s3gr-hops').addEventListener('change', function() {
            if (seedId) open(seedId, parseInt(this.value, 10) || 2);
        });
        document.getElementById('s3gr-search').addEventListener('input', e => {
            const q = e.target.value.trim().toLowerCase();
            if (!q || !graph) { searchMatches = null; }
            else {
                searchMatches = new Set();
                graph.forEachNode((n, a) => {
                    if ((a.label || '').toLowerCase().includes(q)) searchMatches.add(n);
                });
            }
            if (renderer) renderer.refresh();
        });
    });

    return { open, close, closePanel };
})();
</script>