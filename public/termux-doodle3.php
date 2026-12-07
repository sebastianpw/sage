<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Termux Horizon Vector Grid</title>
    <style>
        body, html { margin: 0; padding: 0; overflow: hidden; background: #020208; font-family: monospace; }
        canvas { display: block; position: absolute; top: 0; left: 0; }
        .ui { position: absolute; top: 20px; right: 20px; color: #ff0055; text-shadow: 0 0 5px #ff0055; font-size: 11px; pointer-events: none;}
    </style>
</head>
<body>
    <div class="ui">⚡ Stream Node #03 // Vector Mesh Grid Live</div>
    <canvas id="canvas3"></canvas>
    <script>
        const canvas = document.getElementById('canvas3');
        const ctx = canvas.getContext('2d');
        
        function resize() {
            canvas.width = window.innerWidth;
            canvas.height = window.innerHeight;
        }
        window.addEventListener('resize', resize);
        resize();

        const mouse = { x: null, y: null, radius: 150 };
        const touchHandler = (e) => {
            mouse.x = e.touches[0].clientX;
            mouse.y = e.touches[0].clientY;
        };
        window.addEventListener('mousemove', (e) => { mouse.x = e.clientX; mouse.y = e.clientY; });
        window.addEventListener('touchmove', touchHandler);
        window.addEventListener('touchend', () => { mouse.x = null; mouse.y = null; });

        function drawGrid() {
            ctx.fillStyle = 'rgba(2, 2, 8, 0.3)';
            ctx.fillRect(0, 0, canvas.width, canvas.height);
            
            ctx.strokeStyle = '#ff0055';
            ctx.lineWidth = 0.5;

            const spacing = 40;
            const cols = Math.ceil(canvas.width / spacing) + 1;
            const rows = Math.ceil(canvas.height / spacing) + 1;

            // Horizontal Grid Lines
            for (let y = 0; y < rows; y++) {
                ctx.beginPath();
                for (let x = 0; x < cols; x++) {
                    let cx = x * spacing;
                    let cy = y * spacing;

                    if (mouse.x !== null && mouse.y !== null) {
                        let dx = mouse.x - cx;
                        let dy = mouse.y - cy;
                        let dist = Math.hypot(dx, dy);
                        if (dist < mouse.radius) {
                            let force = (mouse.radius - dist) / mouse.radius;
                            cx += (dx / dist) * force * 25;
                            cy += (dy / dist) * force * 25;
                        }
                    }

                    if (x === 0) ctx.moveTo(cx, cy);
                    else ctx.lineTo(cx, cy);
                }
                ctx.stroke();
            }

            // Vertical Grid Lines
            for (let x = 0; x < cols; x++) {
                ctx.beginPath();
                for (let y = 0; y < rows; y++) {
                    let cx = x * spacing;
                    let cy = y * spacing;

                    if (mouse.x !== null && mouse.y !== null) {
                        let dx = mouse.x - cx;
                        let dy = mouse.y - cy;
                        let dist = Math.hypot(dx, dy);
                        if (dist < mouse.radius) {
                            let force = (mouse.radius - dist) / mouse.radius;
                            cx += (dx / dist) * force * 25;
                            cy += (dy / dist) * force * 25;
                        }
                    }

                    if (y === 0) ctx.moveTo(cx, cy);
                    else ctx.lineTo(cx, cy);
                }
                ctx.stroke();
            }
            requestAnimationFrame(drawGrid);
        }
        drawGrid();
    </script>
</body>
</html>