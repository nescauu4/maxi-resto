import 'bootstrap';

document.querySelector('[data-pos-filter]')?.addEventListener('input', (event) => {
    const query = event.target.value.toLocaleLowerCase().trim();
    document.querySelectorAll('[data-pos-product]').forEach((card) => { card.hidden = !card.dataset.posProduct.includes(query); });
});

document.querySelectorAll('[data-payment-form]').forEach((form) => {
    const method = form.querySelector('[data-payment-method]');
    const update = () => {
        const cash = method.value === 'cash';
        const cashFields = form.querySelector('[data-cash-fields]');
        if (cashFields) cashFields.hidden = !cash;
        form.querySelector('[data-digital-fields]').hidden = cash;
        if (form.elements.tendered) form.elements.tendered.required = cash;
        form.elements.account_id.required = !cash;
        form.elements.external_reference.required = !cash;
        Array.from(form.elements.account_id.options).forEach((option) => { option.hidden = !!option.dataset.method && option.dataset.method !== method.value; });
        if (form.elements.account_id.selectedOptions[0]?.hidden) form.elements.account_id.value = '';
    };
    method.addEventListener('change', update);
    update();
});


const kdsWrapper = document.querySelector('[data-kds-board-wrapper]');
if (kdsWrapper) {
    const soundButton = document.querySelector('[data-kds-sound]');
    const status = document.querySelector('[data-kds-status]');
    let audio = null;
    let soundOn = false;
    const tokens = (board) => new Set((board?.dataset.kdsEvents || '').split(' ').filter(Boolean));
    let known = tokens(kdsWrapper.querySelector('[data-kds-board]'));
    const beep = () => {
        audio ??= new AudioContext();
        const oscillator = audio.createOscillator();
        const gain = audio.createGain();
        oscillator.frequency.value = 880;
        gain.gain.setValueAtTime(0.25, audio.currentTime);
        gain.gain.exponentialRampToValueAtTime(0.001, audio.currentTime + 0.6);
        oscillator.connect(gain).connect(audio.destination);
        oscillator.start();
        oscillator.stop(audio.currentTime + 0.6);
    };
    const showSound = () => {
        soundButton.textContent = soundOn ? 'Som ligado' : 'Ativar som';
        soundButton.setAttribute('aria-pressed', String(soundOn));
    };
    // Browsers only allow sound after a click on the page, so the choice is made on each screen.
    soundButton.addEventListener('click', () => { soundOn = !soundOn; showSound(); if (soundOn) beep(); });
    document.querySelector('[data-kds-sound-test]').addEventListener('click', beep);
    const refresh = async (keepMessage = false) => {
        try {
            const response = await fetch(kdsWrapper.dataset.kdsUrl, { headers: { Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest' }, cache: 'no-store' });
            if (!response.ok || response.redirected) throw new Error(String(response.status));
            const html = await response.text();
            kdsWrapper.innerHTML = html;
            const current = tokens(kdsWrapper.querySelector('[data-kds-board]'));
            // One sound per new logical event (new ticket or new cancellation), never per refresh.
            if (soundOn && [...current].some((token) => !known.has(token))) beep();
            known = current;
            if (keepMessage === true && status.classList.contains('text-danger')) return;
            status.textContent = 'Atualizado às ' + new Date().toLocaleTimeString('pt-PT', { hour: '2-digit', minute: '2-digit', timeZone: 'Africa/Maputo' }) + '.';
            status.classList.remove('text-danger');
        } catch {
            status.textContent = 'Sem ligação ao servidor. A informação pode estar desatualizada.';
            status.classList.add('text-danger');
        }
    };
    // Kitchen actions are sent without leaving the page, so the sound choice and the screen stay as they are.
    kdsWrapper.addEventListener('submit', async (event) => {
        const form = event.target.closest('form');
        if (!form || form.hasAttribute('data-kds-print')) return;
        event.preventDefault();
        form.querySelector('button').disabled = true;
        try {
            const response = await fetch(form.action, { method: 'POST', body: new FormData(form), headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
            const body = await response.json().catch(() => ({}));
            if (response.ok) {
                status.classList.remove('text-danger');
            } else {
                status.textContent = body.message || 'A operação não foi registada. Tente de novo.';
                status.classList.add('text-danger');
            }
        } catch {
            status.textContent = 'Sem ligação ao servidor. A operação pode não ter sido registada; confirme no ecrã.';
            status.classList.add('text-danger');
        }
        await refresh(true);
    });
    setInterval(refresh, 10000);
}

document.querySelector('[data-print-now]')?.addEventListener('click', () => window.print());
if (document.querySelector('[data-auto-print]')) window.addEventListener('load', () => window.print());

// Discount fields stay disabled (not validated, not sent) unless the cashier chooses to apply one.
document.querySelectorAll('[data-discount-toggle]').forEach((toggle) => {
    const fields = toggle.closest('form').querySelector('[data-discount-fields]');
    toggle.addEventListener('change', () => { fields.disabled = !toggle.checked; fields.hidden = !toggle.checked; });
});

// MVL staff (MVL-01/MVL-05): operations go to the server with their own attempt key. Without an answer the screen says
// «envio por confirmar» and repeats the same attempt (same key), so the server returns the first result, never a copy.
const mvlStatus = document.querySelector('[data-mvl-status]');
if (mvlStatus) {
    const pending = document.querySelector('[data-mvl-pending]');
    const error = document.querySelector('[data-mvl-error]');
    const live = document.querySelector('[data-mvl-live]');
    let lastAttempt = null;
    const online = (ok) => {
        mvlStatus.textContent = ok ? 'Ligado ao servidor · ' + new Date().toLocaleTimeString('pt-PT', { hour: '2-digit', minute: '2-digit', timeZone: 'Africa/Maputo' }) : 'Sem ligação ao servidor. O que vê pode estar desatualizado.';
        mvlStatus.classList.toggle('text-danger', !ok);
    };
    const send = async (attempt) => {
        error.classList.add('d-none');
        attempt.button && (attempt.button.disabled = true);
        try {
            const response = await fetch(attempt.action, { method: 'POST', body: attempt.body, headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
            const body = await response.json().catch(() => ({}));
            online(true);
            pending.classList.add('d-none');
            lastAttempt = null;
            if (!response.ok) {
                const first = body.errors ? Object.values(body.errors)[0][0] : null;
                error.textContent = first || body.message || 'A operação não foi registada.';
                error.classList.remove('d-none');
                attempt.button && (attempt.button.disabled = false);
                return;
            }
            const target = body.type === 'service_account' && body.id ? attempt.base + '/mesas/' + body.id : window.location.href;
            window.location.assign(target);
        } catch {
            online(false);
            lastAttempt = attempt;
            pending.classList.remove('d-none');
            attempt.button && (attempt.button.disabled = false);
        }
    };
    document.addEventListener('submit', (event) => {
        const form = event.target.closest('[data-mvl-form]');
        if (!form) return;
        event.preventDefault();
        send({ action: form.action, body: new FormData(form), button: form.querySelector('button'), base: form.action.replace(/\/operacoes\/.*$/, '') });
    });
    document.querySelector('[data-mvl-retry]')?.addEventListener('click', () => { if (lastAttempt) send(lastAttempt); });
    const refresh = async () => {
        if (!live) {
            try { const r = await fetch(window.location.href, { method: 'HEAD', cache: 'no-store' }); online(r.ok); } catch { online(false); }
            return;
        }
        try {
            const response = await fetch(live.dataset.url, { headers: { Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest' }, cache: 'no-store' });
            if (!response.ok || response.redirected) throw new Error(String(response.status));
            live.innerHTML = await response.text();
            online(true);
        } catch {
            online(false);
        }
    };
    online(navigator.onLine);
    setInterval(refresh, 15000);
}

// MVL-D: the service worker only keeps layout files and a «sem ligação» page. It needs a secure context (HTTPS or the
// server itself); without one the pages simply work online, as before.
const pwaScope = document.querySelector('meta[name="pwa-scope"]');
if (pwaScope && 'serviceWorker' in navigator && window.isSecureContext) {
    navigator.serviceWorker.register(pwaScope.dataset.sw, { scope: pwaScope.content }).catch(() => {});
}

// Leaving the session also empties this site's caches on the phone; the server asks the same with Clear-Site-Data.
document.querySelectorAll('form[data-logout]').forEach((form) => {
    form.addEventListener('submit', async (event) => {
        if (!('caches' in window) || form.dataset.cleared) return;
        event.preventDefault();
        try {
            const keys = await caches.keys();
            await Promise.all(keys.filter((key) => key.startsWith('restaurante-')).map((key) => caches.delete(key)));
        } catch { /* the server-side header still applies */ }
        form.dataset.cleared = '1';
        form.submit();
    });
});

// MVL-06: connection check shown on /mvl/diagnostico.
const diagnostics = document.querySelector('[data-pwa-diagnostics]');
if (diagnostics) {
    const show = (name, text, bad = false) => {
        const cell = diagnostics.querySelector(`[data-diag="${name}"]`);
        cell.textContent = text;
        cell.classList.toggle('text-danger', bad);
    };
    const run = async () => {
        show('secure', window.isSecureContext ? 'Sim' : 'Não — o navegador não permite a aplicação neste endereço (falta HTTPS).', !window.isSecureContext);
        if (!('serviceWorker' in navigator)) {
            show('sw', 'Não suportado por este navegador.', true);
        } else if (!window.isSecureContext) {
            show('sw', 'Indisponível sem contexto seguro.', true);
        } else {
            const registration = await navigator.serviceWorker.getRegistration(diagnostics.dataset.scope).catch(() => null);
            show('sw', registration?.active ? 'Ativo' : (registration ? 'A instalar' : 'Não registado'), !registration);
        }
        const standalone = window.matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;
        show('standalone', standalone ? 'Sim' : 'Não (aberto no navegador)');
        show('online', navigator.onLine ? 'Com rede' : 'Sem rede', !navigator.onLine);
        const times = [];
        let drift = null;
        for (let i = 0; i < 3; i += 1) {
            const start = Date.now();
            try {
                const response = await fetch(diagnostics.dataset.ping, { headers: { Accept: 'application/json' }, cache: 'no-store' });
                const body = await response.json();
                const end = Date.now();
                times.push(end - start);
                drift = body.server_time - Math.round((start + end) / 2);
            } catch {
                break;
            }
        }
        if (times.length === 0) {
            show('latency', 'Sem resposta do servidor.', true);
            show('clock', 'Sem resposta do servidor.', true);
            return;
        }
        show('latency', `${Math.min(...times)}–${Math.max(...times)} ms (${times.length} medições)`, Math.max(...times) > 1000);
        const seconds = Math.round(Math.abs(drift) / 1000);
        show('clock', seconds < 2 ? 'Menos de 2 segundos' : `${seconds} s ${drift > 0 ? 'atrás do servidor' : 'à frente do servidor'}`, seconds >= 60);
    };
    diagnostics.querySelector('[data-diag-run]').addEventListener('click', run);
    run();
}
