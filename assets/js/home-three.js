/* ============================================================================
   DISHARI OS — 4-ACT 3D SHATTERING & MORPHING STAGE (THREE.JS GLSL + GSAP)
   Developed by Zero Core
============================================================================ */

document.addEventListener('DOMContentLoaded', () => {
    const beats = [
        document.getElementById('beat-1'),
        document.getElementById('beat-2'),
        document.getElementById('beat-3'),
        document.getElementById('beat-4')
    ];
    const dots = document.querySelectorAll('.p-dot');

    if (beats[0]) beats[0].classList.add('active');
    if (dots[0]) dots[0].classList.add('active');

    // ------------------------------------------------------------------------
    // CLICKABLE PROGRESS DOTS (SMOOTH JUMP TO ACT)
    // ------------------------------------------------------------------------
    dots.forEach((dot, idx) => {
        dot.style.cursor = 'pointer';
        dot.style.pointerEvents = 'auto';
        dot.addEventListener('click', () => {
            const stage = document.getElementById('scroll-stage');
            if (!stage) return;
            const stageTop = stage.offsetTop;
            const scrollable = stage.offsetHeight - window.innerHeight;
            const targetY = stageTop + scrollable * ((idx + 0.15) / 4);
            window.scrollTo({ top: targetY, behavior: 'smooth' });
        });
    });

    // ------------------------------------------------------------------------
    // 2G LITE MODE & BILINGUAL (EN / বাংলা) TOGGLES
    // ------------------------------------------------------------------------
    let isLiteMode = false;
    let animateLoop = null;

    const liteBtn = document.getElementById('toggle2GLite');
    if (liteBtn) {
        liteBtn.addEventListener('click', () => {
            isLiteMode = !isLiteMode;
            document.body.classList.toggle('lite-mode', isLiteMode);
            const stateEl = document.getElementById('liteState');
            if (stateEl) stateEl.textContent = isLiteMode ? 'ON' : 'OFF';
            if (!isLiteMode && typeof animateLoop === 'function') {
                animateLoop();
            }
        });
    }

    const toggleLang = document.getElementById('toggleLang');
    if (toggleLang) {
        toggleLang.addEventListener('click', () => {
            const next = toggleLang.dataset.lang === 'en' ? 'bn' : 'en';
            toggleLang.dataset.lang = next;
            toggleLang.textContent = next === 'en' ? 'বাংলা' : 'English';
            document.querySelectorAll('[data-en][data-bn]').forEach((el) => {
                el.textContent = el.dataset[next];
            });
        });
    }

    // ------------------------------------------------------------------------
    // CROSS-BROWSER CANVAS HELPERS
    // ------------------------------------------------------------------------
    function drawRoundedRect(ctx, x, y, w, h, r) {
        ctx.beginPath();
        ctx.moveTo(x + r, y);
        ctx.lineTo(x + w - r, y);
        ctx.quadraticCurveTo(x + w, y, x + w, y + r);
        ctx.lineTo(x + w, y + h - r);
        ctx.quadraticCurveTo(x + w, y + h, x + w - r, y + h);
        ctx.lineTo(x + r, y + h);
        ctx.quadraticCurveTo(x, y + h, x, y + h - r);
        ctx.lineTo(x, y + r);
        ctx.quadraticCurveTo(x, y, x + r, y);
        ctx.closePath();
    }

    function drawCartoonStudent(ctx, x, y, shirtColor, accentColor, badgeText) {
        ctx.save();
        ctx.translate(x, y);
        ctx.lineWidth = 7;
        ctx.strokeStyle = '#09090B';

        ctx.fillStyle = shirtColor;
        drawRoundedRect(ctx, -92, -38, 184, 200, 46);
        ctx.fill();
        ctx.stroke();

        ctx.fillStyle = '#F6C39B';
        ctx.beginPath();
        ctx.arc(0, -120, 78, 0, Math.PI * 2);
        ctx.fill();
        ctx.stroke();

        ctx.fillStyle = '#18181B';
        ctx.beginPath();
        ctx.arc(0, -136, 80, Math.PI, 0);
        ctx.fill();

        ctx.fillStyle = '#09090B';
        ctx.beginPath();
        ctx.arc(-26, -118, 8.5, 0, Math.PI * 2);
        ctx.fill();
        ctx.beginPath();
        ctx.arc(26, -118, 8.5, 0, Math.PI * 2);
        ctx.fill();

        ctx.beginPath();
        ctx.arc(0, -100, 21, 0.15 * Math.PI, 0.85 * Math.PI);
        ctx.stroke();

        ctx.fillStyle = accentColor;
        drawRoundedRect(ctx, -62, 24, 124, 90, 16);
        ctx.fill();
        ctx.stroke();

        ctx.fillStyle = '#FFFFFF';
        ctx.font = '800 28px "Syne", sans-serif';
        ctx.textAlign = 'center';
        ctx.fillText(badgeText, 0, 79);

        ctx.restore();
    }

    function generateArtworkTexture(sceneIndex) {
        const c = document.createElement('canvas');
        c.width = 1024;
        c.height = 1024;
        const ctx = c.getContext('2d');

        ctx.fillStyle = '#F8FAFC';
        ctx.fillRect(0, 0, 1024, 1024);

        ctx.strokeStyle = '#E2E8F0';
        ctx.lineWidth = 2;
        for (let i = 64; i < 1024; i += 64) {
            ctx.beginPath(); ctx.moveTo(i, 0); ctx.lineTo(i, 1024); ctx.stroke();
            ctx.beginPath(); ctx.moveTo(0, i); ctx.lineTo(1024, i); ctx.stroke();
        }

        if (sceneIndex === 0) {
            const splash = (x, y, r, color) => {
                ctx.fillStyle = color;
                ctx.beginPath(); ctx.arc(x, y, r, 0, Math.PI * 2); ctx.fill();
                for (let d = -r * 0.6; d <= r * 0.6; d += 38) {
                    ctx.fillRect(x + d, y, 12, r + Math.abs(Math.sin(d)) * 85);
                }
            };
            splash(310, 360, 185, 'rgba(16, 185, 129, 0.22)');
            splash(710, 440, 205, 'rgba(37, 99, 235, 0.20)');
            splash(512, 680, 170, 'rgba(244, 63, 94, 0.18)');

            ctx.save();
            ctx.translate(512, 175);
            ctx.rotate(-0.035);
            ctx.font = '900 74px "Syne", sans-serif';
            ctx.textAlign = 'center';
            ctx.fillStyle = '#09090B';
            ctx.fillText('দিশারী • DISHARI', 5, 5);
            const g = ctx.createLinearGradient(-300, 0, 300, 0);
            g.addColorStop(0, '#10B981');
            g.addColorStop(0.5, '#2563EB');
            g.addColorStop(1, '#F43F5E');
            ctx.fillStyle = g;
            ctx.fillText('দিশারী • DISHARI', 0, 0);
            ctx.restore();

            drawCartoonStudent(ctx, 355, 625, '#10B981', '#F59E0B', 'NCTB');
            drawCartoonStudent(ctx, 675, 645, '#F43F5E', '#3B82F6', 'AI');

        } else if (sceneIndex === 1) {
            ctx.fillStyle = '#ECFDF5';
            ctx.beginPath(); ctx.arc(512, 520, 365, 0, Math.PI * 2); ctx.fill();

            [115, 205, 295].forEach((rad) => {
                ctx.strokeStyle = '#10B981';
                ctx.lineWidth = 3;
                ctx.beginPath(); ctx.arc(512, 525, rad, 0, Math.PI * 2); ctx.stroke();
            });

            ctx.fillStyle = 'rgba(37, 99, 235, 0.22)';
            ctx.strokeStyle = '#2563EB';
            ctx.lineWidth = 6;
            ctx.beginPath();
            ctx.moveTo(512, 245);
            ctx.lineTo(755, 415);
            ctx.lineTo(675, 725);
            ctx.lineTo(345, 705);
            ctx.lineTo(275, 405);
            ctx.closePath();
            ctx.fill();
            ctx.stroke();

            drawCartoonStudent(ctx, 512, 585, '#2563EB', '#10B981', '0.98');

            ctx.font = '800 50px "Syne", sans-serif';
            ctx.fillStyle = '#09090B';
            ctx.textAlign = 'center';
            ctx.fillText('NCTB GROUNDED • 100%', 512, 145);

        } else if (sceneIndex === 2) {
            ctx.fillStyle = '#EFF6FF';
            ctx.fillRect(90, 110, 844, 804);

            const nodes = [
                { x: 260, y: 340, label: 'MATH', color: '#10B981' },
                { x: 760, y: 340, label: 'ICT', color: '#2563EB' },
                { x: 260, y: 740, label: 'BIO', color: '#F59E0B' },
                { x: 760, y: 740, label: 'CHEM', color: '#F43F5E' }
            ];
            ctx.strokeStyle = '#09090B';
            ctx.lineWidth = 5;
            nodes.forEach((n) => {
                ctx.beginPath(); ctx.moveTo(512, 540); ctx.lineTo(n.x, n.y); ctx.stroke();
            });

            nodes.forEach((n) => {
                ctx.fillStyle = n.color;
                ctx.beginPath(); ctx.arc(n.x, n.y, 64, 0, Math.PI * 2); ctx.fill();
                ctx.stroke();
                ctx.fillStyle = '#FFF';
                ctx.font = '800 28px "Syne", sans-serif';
                ctx.textAlign = 'center';
                ctx.fillText(n.label, n.x, n.y + 10);
            });

            drawCartoonStudent(ctx, 512, 575, '#10B981', '#2563EB', 'O*NET');

            ctx.font = '800 48px "Syne", sans-serif';
            ctx.fillStyle = '#09090B';
            ctx.textAlign = 'center';
            ctx.fillText('CAREER NAVIGATOR GRAPH', 512, 185);

        } else {
            ctx.fillStyle = '#FFFBEB';
            ctx.fillRect(140, 160, 744, 704);
            ctx.strokeStyle = '#09090B';
            ctx.lineWidth = 8;
            ctx.strokeRect(140, 160, 744, 704);

            ctx.fillStyle = '#09090B';
            ctx.fillRect(140, 160, 744, 110);
            ctx.fillStyle = '#FFFFFF';
            ctx.font = '800 42px "Syne", sans-serif';
            ctx.textAlign = 'left';
            ctx.fillText('VERIFIED SKILL PASSPORT', 185, 230);

            drawCartoonStudent(ctx, 350, 580, '#F59E0B', '#10B981', 'PASS');

            ctx.fillStyle = '#09090B';
            const qrX = 560, qrY = 360, cell = 24;
            for (let r = 0; r < 11; r++) {
                for (let col = 0; col < 11; col++) {
                    if ((r * 7 + col * 13) % 3 === 0 || (r < 3 && col < 3) || (r > 7 && col < 3) || (r < 3 && col > 7)) {
                        ctx.fillRect(qrX + col * cell, qrY + r * cell, cell - 4, cell - 4);
                    }
                }
            }

            ctx.fillStyle = '#059669';
            ctx.font = '700 30px "Plus Jakarta Sans", sans-serif';
            ctx.fillText('SHA-256 VERIFIED ✓', 560, 685);
        }

        ctx.strokeStyle = '#09090B';
        ctx.lineWidth = 14;
        ctx.strokeRect(7, 7, 1010, 1010);

        const tex = new THREE.CanvasTexture(c);
        tex.needsUpdate = true;
        return tex;
    }

    // ------------------------------------------------------------------------
    // VANILLA FALLBACK
    // ------------------------------------------------------------------------
    function updateBeatsFallback() {
        const stage = document.getElementById('scroll-stage');
        if (!stage) return;
        const rect = stage.getBoundingClientRect();
        const total = stage.offsetHeight - window.innerHeight;
        if (total <= 0) return;
        const p = Math.min(1, Math.max(0, -rect.top / total));
        const segment = Math.min(3, Math.floor(p * 4));
        beats.forEach((b, idx) => b && b.classList.toggle('active', idx === segment));
        dots.forEach((d, idx) => d.classList.toggle('active', idx === segment));
    }

    const canvas = document.getElementById('shatter-canvas');
    if (!canvas || typeof THREE === 'undefined' || typeof gsap === 'undefined' || typeof ScrollTrigger === 'undefined') {
        window.addEventListener('scroll', updateBeatsFallback, { passive: true });
        return;
    }

    // ------------------------------------------------------------------------
    // THREE.JS WEBGL DUAL-TEXTURE MORPH + RADIAL SHOCKWAVE SHATTER
    // ------------------------------------------------------------------------
    gsap.registerPlugin(ScrollTrigger);

    const scene = new THREE.Scene();
    const camera = new THREE.PerspectiveCamera(45, window.innerWidth / window.innerHeight, 0.1, 100);
    camera.position.set(0, 0, 8.2);

    const renderer = new THREE.WebGLRenderer({ canvas, alpha: true, antialias: true });
    renderer.setSize(window.innerWidth, window.innerHeight);
    renderer.setPixelRatio(Math.min(window.devicePixelRatio, 2));

    const textures = [
        generateArtworkTexture(0),
        generateArtworkTexture(1),
        generateArtworkTexture(2),
        generateArtworkTexture(3)
    ];

    const cols = 24, rows = 24, planeSize = 5.2;
    const tileW = planeSize / cols, tileH = planeSize / rows;
    const maxRadius = Math.hypot(planeSize * 0.5, planeSize * 0.5);

    const geometry = new THREE.BufferGeometry();
    const positions = [], uvs = [], centers = [], randomDirs = [], radials = [];

    for (let iy = 0; iy < rows; iy++) {
        for (let ix = 0; ix < cols; ix++) {
            const x0 = -planeSize / 2 + ix * tileW;
            const y0 = -planeSize / 2 + iy * tileH;
            const x1 = x0 + tileW, y1 = y0 + tileH;
            const u0 = ix / cols, v0 = iy / rows;
            const u1 = (ix + 1) / cols, v1 = (iy + 1) / rows;
            const cx = (x0 + x1) * 0.5, cy = (y0 + y1) * 0.5;

            const distNorm = Math.hypot(cx, cy) / maxRadius;
            const angle = Math.atan2(cy, cx) + (Math.random() - 0.5) * 1.15;
            const speed = 1.6 + (1.0 - distNorm * 0.4) * 2.8 + Math.random() * 1.4;
            const rx = Math.cos(angle) * speed;
            const ry = Math.sin(angle) * speed;
            const rz = (Math.random() - 0.15) * 4.8;

            const quad = [
                [x0, y0, u0, v0], [x1, y0, u1, v0], [x1, y1, u1, v1],
                [x0, y0, u0, v0], [x1, y1, u1, v1], [x0, y1, u0, v1]
            ];
            quad.forEach(([vx, vy, vu, vv]) => {
                positions.push(vx, vy, 0);
                uvs.push(vu, vv);
                centers.push(cx, cy, 0);
                randomDirs.push(rx, ry, rz);
                radials.push(distNorm);
            });
        }
    }

    geometry.setAttribute('position', new THREE.Float32BufferAttribute(positions, 3));
    geometry.setAttribute('uv', new THREE.Float32BufferAttribute(uvs, 2));
    geometry.setAttribute('aCenter', new THREE.Float32BufferAttribute(centers, 3));
    geometry.setAttribute('aRandom', new THREE.Float32BufferAttribute(randomDirs, 3));
    geometry.setAttribute('aRadial', new THREE.Float32BufferAttribute(radials, 1));

    const uniforms = {
        uTexA: { value: textures[0] },
        uTexB: { value: textures[1] },
        uBlend: { value: 0.0 },
        uShatter: { value: 0.0 },
        uTime: { value: 0.0 },
        uMouse: { value: new THREE.Vector2(0, 0) }
    };

    const material = new THREE.ShaderMaterial({
        uniforms,
        transparent: true,
        side: THREE.DoubleSide,
        vertexShader: `
            attribute vec3 aCenter;
            attribute vec3 aRandom;
            attribute float aRadial;
            uniform float uShatter;
            uniform float uTime;
            uniform vec2 uMouse;
            varying vec2 vUv;
            varying float vShardForce;

            mat3 rotate3D(vec3 axis, float angle) {
                axis = normalize(axis);
                float s = sin(angle);
                float c = cos(angle);
                float oc = 1.0 - c;
                return mat3(
                    oc * axis.x * axis.x + c,           oc * axis.x * axis.y - axis.z * s,  oc * axis.z * axis.x + axis.y * s,
                    oc * axis.x * axis.y + axis.z * s,  oc * axis.y * axis.y + c,           oc * axis.y * axis.z - axis.x * s,
                    oc * axis.z * axis.x - axis.y * s,  oc * axis.y * axis.z + axis.x * s,  oc * axis.z * axis.z + c
                );
            }

            void main() {
                vUv = uv;

                float wave = smoothstep(aRadial * 0.32, 1.0, uShatter);
                vShardForce = wave;

                vec3 localPos = position - aCenter;
                localPos *= (1.0 - wave * 0.14);

                float spinAngle = wave * (aRandom.z * 1.45);
                localPos = rotate3D(normalize(aRandom + 0.001), spinAngle) * localPos;

                vec3 displacedCenter = aCenter + aRandom * wave * 1.32;
                displacedCenter.z += sin(uTime * 1.8 + aCenter.x * 1.4 + aCenter.y * 1.4) * 0.045;
                displacedCenter.y += cos(uTime * 1.3 + aCenter.x) * 0.025;

                float dist = distance(aCenter.xy, uMouse * 2.6);
                displacedCenter.z += smoothstep(1.5, 0.0, dist) * 0.28 * (1.0 - wave);

                gl_Position = projectionMatrix * modelViewMatrix * vec4(displacedCenter + localPos, 1.0);
            }
        `,
        fragmentShader: `
            uniform sampler2D uTexA;
            uniform sampler2D uTexB;
            uniform float uBlend;
            varying vec2 vUv;
            varying float vShardForce;

            void main() {
                vec4 colA = texture2D(uTexA, vUv);
                vec4 colB = texture2D(uTexB, vUv);
                vec4 mixed = mix(colA, colB, uBlend);

                vec3 prismTint = vec3(0.92, 0.99, 0.96);
                mixed.rgb = mix(mixed.rgb, mixed.rgb * prismTint + vec3(0.03, 0.06, 0.08), vShardForce * 0.55);

                gl_FragColor = mixed;
            }
        `
    });

    const muralMesh = new THREE.Mesh(geometry, material);
    scene.add(muralMesh);

    function positionMural() {
        camera.aspect = window.innerWidth / window.innerHeight;
        camera.updateProjectionMatrix();
        renderer.setSize(window.innerWidth, window.innerHeight);
        if (window.innerWidth >= 960) {
            muralMesh.position.set(1.9, 0, 0);
            muralMesh.scale.setScalar(1);
        } else {
            muralMesh.position.set(0, 1.25, -0.6);
            muralMesh.scale.setScalar(0.62);
        }
    }
    window.addEventListener('resize', positionMural);
    positionMural();

    const targetMouse = new THREE.Vector2(0, 0);
    window.addEventListener('mousemove', (e) => {
        targetMouse.x = (e.clientX / window.innerWidth) * 2 - 1;
        targetMouse.y = -(e.clientY / window.innerHeight) * 2 + 1;
    });

    let targetProgress = 0;
    let smoothProgress = 0;

    ScrollTrigger.create({
        trigger: '#scroll-stage',
        start: 'top top',
        end: 'bottom bottom',
        scrub: true,
        onUpdate: (self) => {
            targetProgress = self.progress;
        }
    });

    const clock = new THREE.Clock();
    animateLoop = function animate() {
        if (isLiteMode) return;
        requestAnimationFrame(animate);

        const elapsed = clock.getElapsedTime();
        uniforms.uTime.value = elapsed;
        uniforms.uMouse.value.lerp(targetMouse, 0.08);

        smoothProgress += (targetProgress - smoothProgress) * 0.085;

        const scaled = Math.min(2.9999, Math.max(0, smoothProgress * 3.0));
        const idxA = Math.floor(scaled);
        const idxB = Math.min(3, idxA + 1);
        const t = scaled - idxA;

        const bell = Math.sin(t * Math.PI);
        const shatterAmount = Math.pow(bell, 2.2);
        const blendAmount = t * t * (3.0 - 2.0 * t);

        uniforms.uTexA.value = textures[idxA];
        uniforms.uTexB.value = textures[idxB];
        uniforms.uShatter.value = shatterAmount;
        uniforms.uBlend.value = blendAmount;

        const baseRotY = Math.sin(smoothProgress * Math.PI * 2) * 0.16;
        muralMesh.rotation.y += ((baseRotY + uniforms.uMouse.value.x * 0.14) - muralMesh.rotation.y) * 0.08;
        muralMesh.rotation.x += ((-uniforms.uMouse.value.y * 0.10) - muralMesh.rotation.x) * 0.08;

        const activeAct = Math.min(3, Math.round(scaled));
        beats.forEach((b, idx) => {
            if (b) b.classList.toggle('active', idx === activeAct);
        });
        dots.forEach((d, idx) => {
            d.classList.toggle('active', idx === activeAct);
        });

        renderer.render(scene, camera);
    };
    animateLoop();
});