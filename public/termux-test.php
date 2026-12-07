<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Termux Eye Candy</title>
    <style>
        body, html { margin: 0; padding: 0; overflow: hidden; background: #0a0a1a; font-family: monospace; }
        canvas { display: block; position: absolute; top: 0; left: 0; z-index: 1; }
        .ui { position: absolute; top: 20px; left: 20px; color: #00ffcc; z-index: 2; pointer-events: none; text-shadow: 0 0 5px #00ffcc; }
    </style>
</head>
<body>
    <div class="ui">
        <h2>🚀 Termux Multi-Engine Active</h2>
        <p>Tap/Move your finger to disrupt the field.</p>
    </div>
    <canvas id="canvas"></canvas>

    <script>
        const canvas = document.getElementById('canvas');
        const ctx = canvas.getContext('2d');
        let particles = [];

        function resize() {
            canvas.width = window.innerWidth;
            canvas.height = window.innerHeight;
        }
        window.addEventListener('resize', resize);
        resize();

        const mouse = { x: null, y: null, radius: 120 };
        const handleTouch = (e) => {
            const touch = e.touches[0];
            mouse.x = touch.clientX;
            mouse.y = touch.clientY;
        };
        window.addEventListener('mousemove', (e) => { mouse.x = e.clientX; mouse.y = e.clientY; });
        window.addEventListener('touchmove', handleTouch);
        window.addEventListener('touchstart', handleTouch);
        window.addEventListener('touchend', () => { mouse.x = null; mouse.y = null; });

        class Particle {
            constructor() {
                this.x = Math.random() * canvas.width;
                this.y = Math.random() * canvas.height;
                this.size = Math.random() * 2 + 1;
                this.baseX = this.x;
                this.baseY = this.y;
                this.density = (Math.random() * 30) + 10;
            }
            update() {
                if (mouse.x !== null && mouse.y !== null) {
                    let dx = mouse.x - this.x;
                    let dy = mouse.y - this.y;
                    let distance = Math.hypot(dx, dy);
                    if (distance < mouse.radius) {
                        let force = (mouse.radius - distance) / mouse.radius;
                        let directionX = (dx / distance) * force * this.density;
                        let directionY = (dy / distance) * force * this.density;
                        this.x -= directionX;
                        this.y -= directionY;
                        return;
                    }
                }
                if (this.x !== this.baseX) this.x += (this.baseX - this.x) * 0.08;
                if (this.y !== this.baseY) this.y += (this.baseY - this.y) * 0.08;
            }
            draw() {
                // Color shifts dynamically based on distance to mouse
                let hue = 160; 
                if (mouse.x !== null && mouse.y !== null) {
                    let d = Math.hypot(mouse.x - this.x, mouse.y - this.y);
                    if (d < 200) hue = 160 + (200 - d) * 0.5;
                }
                ctx.fillStyle = `hsla(${hue}, 100%, 60%, ${this.size / 3})`;
                ctx.shadowColor = `hsla(${hue}, 100%, 60%, 1)`;
                ctx.shadowBlur = mouse.x !== null ? 4 : 0;
                ctx.beginPath();
                ctx.arc(this.x, this.y, this.size * 1.5, 0, Math.PI * 2);
                ctx.closePath();
                ctx.fill();
                ctx.shadowBlur = 0; // Reset canvas shadows
            }
        }

        function init() {
            particles = [];
            const quantity = (canvas.width * canvas.height) / 4000;
            for (let i = 0; i < quantity; i++) {
                particles.push(new Particle());
            }
        }
        init();

        function animate() {
            ctx.fillStyle = 'rgba(10, 10, 26, 0.2)';
            ctx.fillRect(0, 0, canvas.width, canvas.height);
                        // Draw sleek network connection lines between close nodes
            for (let a = 0; a < particles.length; a++) {
                for (let b = a + 1; b < particles.length; b++) { // Optimized iterator threshold skipping self-check
                    let dist = Math.hypot(particles[a].x - particles[b].x, particles[a].y - particles[b].y);
                    if (dist < 60) {
                        ctx.strokeStyle = `rgba(0, 255, 204, ${(1 - dist/60) * 0.15})`;
                        ctx.lineWidth = 0.5;
                        ctx.beginPath();
                        ctx.moveTo(particles[a].x, particles[a].y);
                        ctx.lineTo(particles[b].x, particles[b].y);
                        ctx.stroke();
                    }
                }
            }
            particles.forEach(p => { p.update(); p.draw(); });
            requestAnimationFrame(animate);
        }
        animate();
    </script>
</body>
</html>