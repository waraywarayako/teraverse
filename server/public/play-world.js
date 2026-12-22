const RETURN_DURATION_MS = 5000;

export function workerPose(worker, serverTimeMs, returnProgress = null) {
    const home = { x: 0.19 + worker.slot * 0.07, y: 0.76 };
    const field = { x: 0.48 + worker.slot * 0.12, y: 0.42 + worker.slot * 0.06 };
    if (returnProgress !== null) {
        const t = Math.max(0, Math.min(1, returnProgress));
        return {
            phase: 'carrying',
            x: field.x + (home.x - field.x) * t,
            y: field.y + (home.y - field.y) * t,
        };
    }
    if (worker.state !== 'busy' || worker.job === null) {
        return { phase: 'idle', ...home };
    }

    const started = Date.parse(worker.job.startedAtUtc);
    const ready = Date.parse(worker.job.readyAtUtc);
    if (!Number.isFinite(started) || !Number.isFinite(ready) || ready <= started) {
        return { phase: 'waiting', ...field };
    }
    const progress = Math.max(0, Math.min(1, (serverTimeMs - started) / (ready - started)));
    if (worker.activity === 'waiting-for-space') {
        return { phase: 'waiting for space', ...field };
    }
    if (worker.activity === 'ready' || progress >= 1) {
        return { phase: 'ready to collect', ...field };
    }
    if (progress < 0.05) {
        const t = progress / 0.05;
        return {
            phase: 'walking to field',
            x: home.x + (field.x - home.x) * t,
            y: home.y + (field.y - home.y) * t,
        };
    }
    return {
        phase: 'growing wheat',
        x: field.x + Math.sin(serverTimeMs / 650 + worker.slot) * 0.025,
        y: field.y + Math.cos(serverTimeMs / 850 + worker.slot) * 0.012,
    };
}

export function plotDetails(snapshot, x, y) {
    if (x < 0 || y < 0) return `Tile (${x}, ${y}) is outside the mapped territory.`;
    const tile = snapshot.tiles.find((item) => item.x === x && item.y === y);
    if (tile?.yours) {
        return `Your leased ${tile.terrain} plot at (${x}, ${y}). Rent paid through ${snapshot.plot.rentPaidUntilUtc} UTC; standing: ${snapshot.plot.rentStanding}.`;
    }
    if (tile) return `Leased ${tile.terrain} plot at (${x}, ${y}). Other player details are private.`;

    return `No plot record at (${x}, ${y}). The ground shown here is decorative, not available to lease.`;
}

function drawWorld(canvas, snapshot, serverTimeMs, returning, reducedMotion, zoomed, selected) {
    const context = canvas.getContext('2d');
    if (!context || !snapshot.plot) return;

    const size = 160;
    const left = 20;
    const top = 44;
    const centerX = snapshot.viewport.x;
    const centerY = snapshot.viewport.y;
    const occupied = new Map(snapshot.tiles.map((tile) => [`${tile.x},${tile.y}`, tile]));
    context.fillStyle = '#183c35';
    context.fillRect(0, 0, canvas.width, canvas.height);
    context.fillStyle = '#f8ebc4';
    context.font = 'bold 19px system-ui, sans-serif';
    context.fillText('STARTER TERRITORY', 24, 26);
    context.font = '12px system-ui, sans-serif';
    context.fillStyle = '#d2e4d3';
    context.fillText(`View (${centerX}, ${centerY})`, 690, 26);

    context.save();
    if (zoomed) {
        context.translate(420, 284);
        context.scale(2.8, 2.8);
        context.translate(-420, -284);
    }

    for (let row = 0; row < 3; row++) {
        for (let col = 0; col < 5; col++) {
            const worldX = centerX + col - 2;
            const worldY = centerY + row - 1;
            const x = left + col * size;
            const y = top + row * size;
            const tile = occupied.get(`${worldX},${worldY}`);
            const yours = tile?.yours === true;
            context.fillStyle = yours ? '#d9b76a' : tile ? '#89b77a' : '#aacb91';
            context.fillRect(x + 2, y + 2, size - 4, size - 4);
            context.strokeStyle = yours ? '#fff0a3' : '#739566';
            context.lineWidth = yours ? 4 : 1;
            context.strokeRect(x + 2, y + 2, size - 4, size - 4);

            if (tile) {
                context.fillStyle = yours ? '#805b31' : '#597647';
                for (let furrow = 0; furrow < 5; furrow++) {
                    const fy = y + 35 + furrow * 19;
                    context.fillRect(x + 11, fy, size - 22, 5);
                    for (let crop = 0; crop < 13; crop++) {
                        context.fillStyle = yours ? '#67a052' : '#609756';
                        context.fillRect(x + 15 + crop * 10, fy - 5, 4, 5);
                    }
                    context.fillStyle = yours ? '#805b31' : '#597647';
                }
                context.fillStyle = yours ? '#243d37' : '#405f4e';
                context.fillRect(x + 7, y + 6, size - 14, 18);
                context.fillStyle = '#fff6d9';
                context.font = 'bold 12px system-ui, sans-serif';
                context.fillText(yours ? 'YOUR FARM' : 'LEASED', x + 12, y + 20);
                if (yours) {
                    context.fillStyle = '#744f33';
                    context.fillRect(x + 10, y + 121, 34, 25);
                    context.fillStyle = '#d4a76a';
                    context.fillRect(x + 7, y + 114, 40, 9);
                }
            } else {
                const speck = Math.abs(worldX * 37 + worldY * 53) % 5;
                context.fillStyle = '#92bc7e';
                context.fillRect(x + 19 + speck * 11, y + 25, 6, 3);
                context.fillRect(x + 58 - speck * 5, y + 69, 5, 3);
            }
            if (selected?.x === worldX && selected?.y === worldY) {
                context.strokeStyle = '#fff1a1';
                context.lineWidth = 5;
                context.strokeRect(x + 5, y + 5, size - 10, size - 10);
            }
        }
    }

    for (const worker of snapshot.workers) {
        const returnStarted = returning.get(worker.slot);
        const returnProgress = returnStarted === undefined || reducedMotion
            ? null : (Date.now() - returnStarted) / RETURN_DURATION_MS;
        const pose = workerPose(worker, serverTimeMs, returnProgress !== null && returnProgress < 1
            ? returnProgress : null);
        const px = left + (snapshot.plot.x - centerX + 2) * size + pose.x * size;
        const py = top + (snapshot.plot.y - centerY + 1) * size + pose.y * size;
        context.fillStyle = '#19352f';
        context.fillRect(px - 8, py - 18, 16, 7);
        context.fillStyle = worker.slot % 2 === 0 ? '#3f7292' : '#b35f45';
        context.fillRect(px - 8, py - 11, 16, 17);
        context.fillStyle = '#e2b27f';
        context.fillRect(px - 5, py - 13, 10, 5);
        context.fillStyle = '#263c38';
        context.fillRect(px - 7, py + 6, 5, 8);
        context.fillRect(px + 2, py + 6, 5, 8);
        if (pose.phase === 'carrying') {
            context.fillStyle = '#e8cc70';
            context.fillRect(px + 8, py - 2, 9, 9);
        }
        context.fillStyle = '#fff6d9';
        context.font = 'bold 12px system-ui, sans-serif';
        context.fillText(String(worker.slot), px - 3, py - 21);
    }
    context.restore();
}

function startWorld() {
    const canvas = document.getElementById('play-world');
    const status = document.getElementById('world-status');
    const details = document.getElementById('plot-details');
    const zoomButton = document.getElementById('world-zoom');
    const panControls = document.getElementById('world-pan');
    if (!(canvas instanceof HTMLCanvasElement) || !status || !details || !zoomButton || !panControls) return;

    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    let zoomed = window.matchMedia('(max-width: 600px)').matches;
    zoomButton.setAttribute('aria-pressed', String(zoomed));
    zoomButton.textContent = zoomed ? 'Show nearby land' : 'Zoom into farm';
    const returning = new Map();
    let snapshot = null;
    let clockOffsetMs = 0;
    let animationTimer = null;
    let pollTimer = null;
    let camera = null;
    let selected = null;
    let requestSequence = 0;

    function updateControls() {
        panControls.hidden = zoomed;
        if (!snapshot?.viewport) return;
        const view = snapshot.viewport;
        for (const button of panControls.querySelectorAll('button')) {
            const x = view.x + Number(button.dataset.panX);
            const y = view.y + Number(button.dataset.panY);
            button.disabled = zoomed || x < view.minX || x > view.maxX || y < view.minY || y > view.maxY;
        }
        if (!selected || Math.abs(selected.x - view.x) > 2 || Math.abs(selected.y - view.y) > 1) {
            selected = { x: snapshot.plot.x, y: snapshot.plot.y };
        }
        details.textContent = plotDetails(snapshot, selected.x, selected.y);
    }

    function render() {
        animationTimer = null;
        if (document.hidden || !snapshot) return;
        const now = Date.now();
        for (const [slot, started] of returning) {
            if (now - started >= RETURN_DURATION_MS) returning.delete(slot);
        }
        drawWorld(canvas, snapshot, now + clockOffsetMs, returning, reducedMotion, zoomed, selected);
        if (!reducedMotion && (snapshot.workers.some((worker) => worker.state === 'busy') || returning.size > 0)) {
            animationTimer = window.setTimeout(render, 100);
        }
    }

    async function refresh() {
        if (pollTimer !== null) window.clearTimeout(pollTimer);
        if (document.hidden) return;
        const sequence = ++requestSequence;
        try {
            const url = new URL(canvas.dataset.stateUrl, window.location.href);
            if (camera) {
                url.searchParams.set('x', String(camera.x));
                url.searchParams.set('y', String(camera.y));
            }
            const response = await fetch(url, {
                credentials: 'same-origin',
                headers: { Accept: 'application/json' },
                cache: 'no-store',
            });
            if (!response.ok) throw new Error(`World request failed: ${response.status}`);
            const next = await response.json();
            if (sequence !== requestSequence) return;
            for (const worker of next.workers) {
                if (worker.recentCompletedAtUtc !== null) {
                    const elapsed = Date.parse(next.serverNowUtc) - Date.parse(worker.recentCompletedAtUtc);
                    if (elapsed >= 0 && elapsed < RETURN_DURATION_MS) {
                        returning.set(worker.slot, Date.now() - elapsed);
                    }
                }
            }
            snapshot = next;
            camera = { x: next.viewport.x, y: next.viewport.y };
            clockOffsetMs = Date.parse(next.serverNowUtc) - Date.now();
            status.textContent = next.workers.map((worker) => `Worker ${worker.slot}: ${worker.activity.replaceAll('-', ' ')}`).join(' · ') || 'No workers assigned.';
            updateControls();
            if (animationTimer !== null) window.clearTimeout(animationTimer);
            render();
        } catch {
            if (sequence === requestSequence) status.textContent = 'World sync unavailable. Refresh the page to retry.';
        } finally {
            if (!document.hidden && sequence === requestSequence) {
                pollTimer = window.setTimeout(refresh,
                    snapshot?.workers.some((worker) => worker.state === 'busy') ? 5000 : 15000);
            }
        }
    }

    function pan(dx, dy) {
        if (zoomed || !snapshot?.viewport) return;
        const view = snapshot.viewport;
        const x = Math.max(view.minX, Math.min(view.maxX, camera.x + dx));
        const y = Math.max(view.minY, Math.min(view.maxY, camera.y + dy));
        if (x === camera.x && y === camera.y) return;
        camera = { x, y };
        refresh();
    }

    document.addEventListener('visibilitychange', () => {
        if (document.hidden && animationTimer !== null) window.clearTimeout(animationTimer);
        if (document.hidden && pollTimer !== null) window.clearTimeout(pollTimer);
        if (!document.hidden) refresh();
    });
    zoomButton.addEventListener('click', () => {
        zoomed = !zoomed;
        zoomButton.setAttribute('aria-pressed', String(zoomed));
        zoomButton.textContent = zoomed ? 'Show nearby land' : 'Zoom into farm';
        if (zoomed && snapshot) selected = { x: snapshot.plot.x, y: snapshot.plot.y };
        if (zoomed && snapshot && (camera.x !== snapshot.plot.x || camera.y !== snapshot.plot.y)) {
            camera = { x: snapshot.plot.x, y: snapshot.plot.y };
            refresh();
        }
        updateControls();
        if (animationTimer !== null) window.clearTimeout(animationTimer);
        render();
    });
    for (const button of panControls.querySelectorAll('button')) {
        button.addEventListener('click', () => pan(Number(button.dataset.panX), Number(button.dataset.panY)));
    }
    canvas.addEventListener('click', (event) => {
        if (!snapshot?.viewport) return;
        const rect = canvas.getBoundingClientRect();
        let x = (event.clientX - rect.left) * canvas.width / rect.width;
        let y = (event.clientY - rect.top) * canvas.height / rect.height;
        if (zoomed) {
            x = (x - 420) / 2.8 + 420;
            y = (y - 284) / 2.8 + 284;
        }
        const col = Math.floor((x - 20) / 160);
        const row = Math.floor((y - 44) / 160);
        if (col < 0 || col > 4 || row < 0 || row > 2) return;
        selected = { x: snapshot.viewport.x + col - 2, y: snapshot.viewport.y + row - 1 };
        updateControls();
        if (animationTimer !== null) window.clearTimeout(animationTimer);
        render();
    });
    canvas.addEventListener('keydown', (event) => {
        const directions = { ArrowUp: [0, -1], ArrowLeft: [-1, 0], ArrowRight: [1, 0], ArrowDown: [0, 1] };
        if (directions[event.key] && !zoomed) {
            event.preventDefault();
            pan(...directions[event.key]);
        }
    });
    refresh();
}

if (typeof document !== 'undefined') startWorld();
