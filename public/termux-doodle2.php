<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Termux Digital Rain</title>
    <style>
        body, html { margin: 0; padding: 0; overflow: hidden; background: #000; font-family: monospace; }
        canvas { display: block; }
        .ui { position: absolute; bottom: 20px; right: 20px; color: #00ff00; z-index: 2; pointer-events: none; text-shadow: 0 0 5px #00ff00; font-size: 12px;}
    </style>
</head>
<body>
    <div class="ui">⚡ Stream Node #02 Installed via Engine</div>
    <canvas id="canvas2"></canvas>
    <script>
        const canvas = document.getElementById('canvas2');
        const ctx = canvas.getContext('2d');
        
        function resize() {
            canvas.width = window.innerWidth;
            canvas.height = window.innerHeight;
        }
        window.addEventListener('resize', resize);
        resize();

        const alphabet = "ｦｱｳｴｵｶｷｹｺｻｼｽｾｿﾀﾁﾂﾃﾄﾅﾆﾇﾈﾉﾊﾋﾌﾍﾎﾏﾐﾑﾒﾓﾔﾕﾖﾗﾘﾙﾚﾛﾜﾝ1234567890XYZ⚡🚀";
        const fontSize = 16;
        let columns = Math.floor(canvas.width / fontSize);
        let rainDrops = Array(columns).fill(1);

        window.addEventListener('resize', () => {
            columns = Math.floor(canvas.width / fontSize);
            rainDrops = Array(columns).fill(1);
        });

        // Interactive rippling effect when dragging fingers across the screen
        let flashX = null, flashY = null;
        const setFlash = (e) => {
            const t = e.touches ? e.touches[0] : e;
            flashX = Math.floor(t.clientX / fontSize);
            flashY = Math.floor(t.clientY / fontSize);
        };
        window.addEventListener('mousemove', setFlash);
        window.addEventListener('touchmove', setFlash);

        function draw() {
            ctx.fillStyle = 'rgba(0, 0, 0, 0.05)';
            ctx.fillRect(0, 0, canvas.width, canvas.height);
            
            ctx.font = fontSize + 'px monospace';
            
            for(let i = 0; i < rainDrops.length; i++) {
                const text = alphabet.charAt(Math.floor(Math.random() * alphabet.length));
                
                // If user is scrubbing over this column near the droplet row, highlight it hot pink/cyan
                if (i === flashX && Math.abs(rainDrops[i] - flashY) < 5) {
                    ctx.fillStyle = '#00ffff';
                } else {
                    ctx.fillStyle = rainDrops[i] * fontSize < 150 ? '#fff' : '#0f0'; // Glowing white head leading down to neon green
                }
                
                ctx.fillText(text, i * fontSize, rainDrops[i] * fontSize);
                
                if(rainDrops[i] * fontSize > canvas.height && Math.random() > 0.975) {
                    rainDrops[i] = 0;
                }
                rainDrops[i]++;
            }
            flashX = null; flashY = null; // Clear interactive vector frame
        }
        setInterval(draw, 30);
    </script>
</body>
</html>