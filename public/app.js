// Stock Audit — scanning without page reloads. No libraries, no build step.
(() => {
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content;

    // forms that start or send something: one tap only
    document.querySelectorAll('form[data-once]').forEach((f) => f.addEventListener('submit', (e) => {
        if (f.dataset.sent) { e.preventDefault(); return; }
        if (e.defaultPrevented) return;
        f.dataset.sent = '1';
        f.querySelectorAll('button[type=submit]').forEach((b) => { b.disabled = true; b.textContent = 'กำลังทำงาน…'; });
    }));

    const form = document.querySelector('form[data-scan]');
    if (!form) return;
    const input = form.querySelector('input[name=code]');
    const box = document.querySelector('[data-feedback]');
    const list = document.querySelector('[data-counted]');
    let busy = Promise.resolve();
    let hideTimer;

    const say = (text, kind) => {
        box.textContent = text;
        box.className = `feedback show ${kind}`;
        clearTimeout(hideTimer);
        hideTimer = setTimeout(() => box.classList.remove('show'), kind === 'ok' ? 2500 : 6000);
        if (navigator.vibrate) navigator.vibrate(kind === 'ok' ? 40 : [80, 60, 80]);
    };

    const mark = (res) => {
        let row = list.querySelector(`[data-v="${res.variant_id}"]`);
        if (!row) {
            row = document.createElement('li');
            row.dataset.v = res.variant_id;
            const name = document.createElement('div');
            name.className = 'name';
            name.textContent = res.name;
            const qty = document.createElement('span');
            qty.className = 'qty';
            qty.dataset.qty = '';
            row.append(name, qty);
            const done = document.querySelector('[data-done]');
            const todo = document.querySelector('[data-todo]');
            if (document.querySelector(`[data-todo-v="${res.variant_id}"]`)) {
                document.querySelector(`[data-todo-v="${res.variant_id}"]`).remove();
                todo.textContent = Math.max(0, Number(todo.textContent) - 1);
            }
            done.textContent = Number(done.textContent) + 1;
            const d = Number(done.textContent); const t = Number(todo.textContent);
            document.querySelector('[data-bar]').style.width = `${d + t ? Math.round((d * 100) / (d + t)) : 0}%`;
        }
        row.querySelector('[data-qty]').textContent = res.counted;
        list.prepend(row);
        list.querySelector('[data-empty]')?.setAttribute('hidden', '');
    };

    const send = (code) => {
        busy = busy.then(async () => {
            try {
                const r = await fetch(form.action, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
                    body: JSON.stringify({ code }),
                });
                const res = await r.json().catch(() => ({ ok: false, message: 'ระบบตอบกลับผิดพลาด' }));
                if (res.login) { window.location.href = '/login'; return; }
                if (r.status === 419) { say('หน้านี้เปิดนานเกินไป กำลังโหลดใหม่…', 'err'); setTimeout(() => location.reload(), 1200); return; }
                if (res.ok) { mark(res); say(res.message, 'ok'); } else { say(res.message || 'ไม่สำเร็จ', res.kind === 'duplicate' || res.kind === 'need_imei' ? 'warn' : 'err'); }
            } catch {
                say('ติดต่อไม่ได้ ตรวจสอบอินเทอร์เน็ตแล้วสแกนใหม่', 'err');
            }
        });
        return busy;
    };

    form.addEventListener('submit', (e) => {
        e.preventDefault();
        const code = input.value.trim();
        input.value = '';
        input.focus();
        if (code) send(code);
    });

    // phone camera (Chrome on Android has BarcodeDetector); each new code is counted once, the same code again after 2 s
    const camBtn = form.querySelector('[data-camera]');
    if ('BarcodeDetector' in window && navigator.mediaDevices?.getUserMedia) {
        camBtn.hidden = false;
        camBtn.addEventListener('click', async () => {
            const layer = document.createElement('div');
            layer.className = 'cam';
            layer.innerHTML = '<video playsinline muted></video><div class="bar"><span>เล็งกล้องไปที่บาร์โค้ด / IMEI</span><button type="button" class="btn btn-go">เสร็จ</button></div>';
            document.body.append(layer);
            const video = layer.querySelector('video');
            const label = layer.querySelector('span');
            let stream; let running = true; const last = new Map();
            const stop = () => { running = false; stream?.getTracks().forEach((t) => t.stop()); layer.remove(); input.focus(); };
            layer.querySelector('button').addEventListener('click', stop);
            try {
                stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } });
            } catch { stop(); say('เปิดกล้องไม่ได้ อนุญาตการใช้กล้องในเบราว์เซอร์ก่อน', 'err'); return; }
            video.srcObject = stream;
            await video.play();
            const detector = new window.BarcodeDetector({ formats: ['code_128', 'ean_13', 'ean_8', 'upc_a', 'upc_e', 'code_39', 'qr_code'] });
            const tick = async () => {
                if (!running) return;
                try {
                    for (const c of await detector.detect(video)) {
                        const v = c.rawValue.trim();
                        if (v && Date.now() - (last.get(v) || 0) > 2000) {
                            last.set(v, Date.now());
                            label.textContent = `นับ ${v}`;
                            send(v);
                        }
                    }
                } catch { /* a frame that could not be read */ }
                setTimeout(tick, 250);
            };
            tick();
        });
    }
})();
