import 'bootstrap';

// DEC-025 design: side panels are native dialogs, opened by data-open="id", by #id in the address, or on load when the
// form inside came back with errors. Escape, the ✕ and a click outside close them.
const openPanel = (id) => {
    const panel = document.getElementById(id);
    if (!(panel instanceof HTMLDialogElement) || panel.open) return;
    document.querySelectorAll('dialog[open]').forEach((other) => other.close());
    panel.showModal();
};
document.addEventListener('click', (event) => {
    const opener = event.target.closest('[data-open]');
    if (opener) {
        event.preventDefault();
        openPanel(opener.dataset.open);
        return;
    }
    if (event.target.closest('[data-close]')) event.target.closest('dialog')?.close();
    if (event.target instanceof HTMLDialogElement) event.target.close();
});
const openFromAddress = () => { if (window.location.hash.length > 1) openPanel(decodeURIComponent(window.location.hash.slice(1))); };
window.addEventListener('hashchange', openFromAddress);
openFromAddress();
document.querySelectorAll('dialog[data-open-now]').forEach((panel) => openPanel(panel.id));

// A form sent from a side panel that comes back with errors reopens the same panel, with the reason on top.
document.addEventListener('submit', (event) => {
    const panel = event.target.closest?.('dialog.overlay');
    try { if (panel) sessionStorage.setItem('gaveta', panel.id); else sessionStorage.removeItem('gaveta'); } catch { /* private mode */ }
});
try {
    const last = document.getElementById(sessionStorage.getItem('gaveta') || '');
    const failure = document.querySelector('.notice.bad[role="alert"]');
    sessionStorage.removeItem('gaveta');
    if (last?.matches('dialog.overlay') && failure) {
        last.querySelector('.drawerContent').prepend(failure.cloneNode(true));
        openPanel(last.id);
    }
} catch { /* private mode */ }

// Management menu: on wide screens the button folds it (remembered on this browser), on narrow ones it slides in.
const shell = document.querySelector('[data-shell]');
if (shell) {
    const remember = (folded) => { try { localStorage.setItem('menu-recolhido', folded ? '1' : ''); } catch { /* private mode: not remembered */ } };
    try { shell.classList.toggle('fold', localStorage.getItem('menu-recolhido') === '1'); } catch { /* private mode */ }
    document.querySelectorAll('[data-rail-toggle]').forEach((button) => button.addEventListener('click', () => {
        if (window.matchMedia('(max-width: 1000px)').matches) {
            shell.classList.toggle('reveal');
        } else {
            remember(shell.classList.toggle('fold'));
        }
    }));
    shell.querySelector('.rail .current')?.scrollIntoView({ block: 'nearest' });
}

// Sales chart of the home page (drawn as in the design). The same values are in the table under the chart.
document.querySelectorAll('[data-sales-chart]').forEach((canvas) => {
    const data = JSON.parse(canvas.dataset.salesChart);
    const hint = canvas.parentElement.querySelector('[data-chart-hint]');
    const money = (cents) => `${(cents / 100).toFixed(2).replace('.', ',')} MZN`;
    const peak = Math.max(...data.current, ...data.previous, 100);
    const unit = 10 ** Math.floor(Math.log10(peak));
    const top = [1, 1.2, 1.6, 2, 2.4, 3.2, 4, 6, 8, 10].map((step) => step * unit).find((limit) => limit >= peak);
    const draw = () => {
        const w = canvas.clientWidth;
        const h = canvas.clientHeight;
        if (!w || !h) return;
        const ratio = Math.max(1, window.devicePixelRatio || 1);
        canvas.width = Math.round(w * ratio);
        canvas.height = Math.round(h * ratio);
        const ctx = canvas.getContext('2d');
        ctx.scale(ratio, ratio);
        const left = top > 9900000 ? 58 : 48;
        const right = w - 23;
        const end = h - 29;
        const x = (index) => left + index * (right - left) / (data.labels.length - 1);
        const y = (value) => end - Math.max(0, value) / top * (end - 12);
        const line = (values) => {
            ctx.beginPath();
            ctx.moveTo(x(0), y(values[0]));
            for (let i = 1; i < values.length; i += 1) {
                const middle = (x(i) + x(i - 1)) / 2;
                ctx.bezierCurveTo(middle, y(values[i - 1]), middle, y(values[i]), x(i), y(values[i]));
            }
        };
        ctx.font = '12px RobotoLocal, Roboto, Arial, sans-serif';
        ctx.textBaseline = 'middle';
        ctx.fillStyle = '#65768b';
        ctx.strokeStyle = '#e5ebf1';
        for (let i = 0; i <= 4; i += 1) {
            const value = top * i / 4;
            ctx.textAlign = 'right';
            ctx.fillText(String(Math.round(value / 100)), left - 10, y(value));
            ctx.beginPath();
            ctx.moveTo(left, y(value));
            ctx.lineTo(right, y(value));
            ctx.stroke();
        }
        ctx.textAlign = 'center';
        data.labels.forEach((label, i) => { if (w > 410 || i % 2 === 0) ctx.fillText(label, x(i), h - 9); });
        line(data.current);
        ctx.lineTo(right, end);
        ctx.lineTo(left, end);
        ctx.closePath();
        ctx.fillStyle = 'rgba(23,118,231,.073)';
        ctx.fill();
        line(data.previous);
        ctx.setLineDash([5, 5]);
        ctx.strokeStyle = '#97abbe';
        ctx.lineWidth = 1.8;
        ctx.stroke();
        ctx.setLineDash([]);
        line(data.current);
        ctx.strokeStyle = '#126fd9';
        ctx.lineWidth = 2.7;
        ctx.stroke();
        data.current.forEach((value, i) => {
            ctx.beginPath();
            ctx.arc(x(i), y(value), 3.6, 0, Math.PI * 2);
            ctx.fillStyle = '#fff';
            ctx.fill();
            ctx.lineWidth = 2.1;
            ctx.stroke();
        });
        canvas.onpointermove = (event) => {
            const ratioX = (event.clientX - canvas.getBoundingClientRect().left - left) / (right - left);
            const i = Math.max(0, Math.min(data.labels.length - 1, Math.round(ratioX * (data.labels.length - 1))));
            hint.hidden = false;
            hint.textContent = `${data.labels[i]} · ${money(data.current[i])} · semana anterior ${money(data.previous[i])}`;
            hint.style.left = `${Math.min(w - hint.offsetWidth, Math.max(0, x(i) - hint.offsetWidth / 2))}px`;
            hint.style.top = `${Math.max(0, y(data.current[i]) - 46)}px`;
        };
        canvas.onpointerleave = () => { hint.hidden = true; };
    };
    draw();
    document.fonts?.ready.then(draw);
    window.addEventListener('resize', draw);
});

// POS: category tabs and search filter the same product buttons together.
const productFilter = document.querySelector('[data-pos-filter]');
const categoryTabs = document.querySelectorAll('[data-category-filter]');
const categoryTitle = document.querySelector('[data-category-title]');
const productCount = document.querySelector('[data-product-count]');
const filterEmpty = document.querySelector('[data-filter-empty]');
let activeCategory = '';
const filterProducts = () => {
    const query = (productFilter?.value || '').toLocaleLowerCase().trim();
    let shown = 0;
    document.querySelectorAll('[data-pos-product]').forEach((card) => {
        const inCategory = activeCategory === '' || card.dataset.category === activeCategory;
        card.hidden = !(inCategory && card.dataset.posProduct.includes(query));
        if (!card.hidden) shown += 1;
    });
    if (productCount) productCount.textContent = `${shown} ${shown === 1 ? 'produto' : 'produtos'}`;
    if (filterEmpty) filterEmpty.hidden = shown > 0;
};
productFilter?.addEventListener('input', filterProducts);
categoryTabs.forEach((tab) => tab.addEventListener('click', () => {
    activeCategory = tab.dataset.categoryFilter;
    categoryTabs.forEach((other) => {
        other.classList.toggle('on', other === tab);
        other.setAttribute('aria-pressed', String(other === tab));
    });
    if (categoryTitle) categoryTitle.textContent = tab.dataset.categoryLabel;
    filterProducts();
}));

// "×N" before tapping a product adds N units at once; without JavaScript each tap adds one.
const multiplier = document.querySelector('[data-multiplier]');
if (multiplier) {
    const input = multiplier.querySelector('[data-multiplier-value]');
    const times = () => Math.min(99, Math.max(1, parseInt(input.value, 10) || 1));
    multiplier.hidden = false;
    input.addEventListener('focus', () => input.select());
    input.addEventListener('change', () => { input.value = String(times()); });
    document.addEventListener('submit', (event) => {
        const quantity = event.target.querySelector?.('[data-tile-quantity]');
        if (!quantity) return;
        quantity.value = String(Number(quantity.dataset.base) + times());
    });
}

// Decimal fields accept the comma people type; the server only takes a dot. Fields linked with form="…" count too.
document.addEventListener('submit', (event) => {
    Array.from(event.target.elements || []).forEach((input) => {
        if (input.matches?.('input[inputmode="decimal"]')) input.value = input.value.trim().replace(',', '.');
    });
});

const toCents = (value) => {
    const match = String(value).trim().replace(',', '.').match(/^(\d+)(?:\.(\d{0,2}))?$/);
    return match ? Number(match[1]) * 100 + Number((match[2] || '').padEnd(2, '0')) : null;
};
const showMoney = (cents) => `${Math.floor(cents / 100)},${String(cents % 100).padStart(2, '0')} MZN`;
const inputMoney = (cents) => `${Math.floor(cents / 100)}.${String(cents % 100).padStart(2, '0')}`;

document.querySelectorAll('[data-payment-form]').forEach((form) => {
    const methods = form.querySelectorAll('[data-payment-method]');
    const chosen = () => form.querySelector('[data-payment-method]:checked')?.value ?? methods[0]?.value;
    const amount = form.querySelector('[data-pay-amount]') ?? form.elements.amount;
    const tendered = form.querySelector('[data-pay-tendered]');
    const changeRow = form.querySelector('[data-pay-change-row]');
    const change = form.querySelector('[data-pay-change]');
    const quick = form.querySelectorAll('[data-cash-round]');
    // Quick cash buttons follow the amount: exact, then rounded up to 100, 500 and 1000 (repeats hidden).
    const suggest = () => {
        const due = toCents(amount.value);
        const seen = new Set();
        quick.forEach((button) => {
            const step = Number(button.dataset.cashRound) * 100;
            if (due === null || due === 0) { button.hidden = step !== 0; return; }
            const value = step === 0 ? due : Math.ceil(due / step) * step;
            button.dataset.value = inputMoney(value);
            if (step !== 0) button.textContent = showMoney(value);
            button.hidden = step !== 0 && seen.has(value);
            seen.add(value);
        });
    };
    // Change shown here is only a preview; the server computes and records the real one.
    const preview = () => {
        if (!changeRow) return;
        const due = toCents(amount.value);
        const given = toCents(tendered.value);
        const show = chosen() === 'cash' && due !== null && given !== null && given >= due;
        changeRow.hidden = !show;
        if (show) change.textContent = showMoney(given - due);
        quick.forEach((button) => button.classList.toggle('on', button.dataset.value === tendered.value.replace(',', '.')));
    };
    const update = () => {
        const cash = chosen() === 'cash';
        form.querySelectorAll('[data-cash-fields]').forEach((fields) => { fields.hidden = !cash; });
        form.querySelectorAll('[data-digital-fields]').forEach((fields) => { fields.hidden = cash; });
        methods.forEach((method) => method.closest('.method')?.classList.toggle('on', method.checked));
        if (form.elements.tendered) form.elements.tendered.required = cash;
        form.elements.account_id.required = !cash;
        form.elements.external_reference.required = !cash;
        Array.from(form.elements.account_id.options).forEach((option) => { option.hidden = !!option.dataset.method && option.dataset.method !== chosen(); });
        if (form.elements.account_id.selectedOptions[0]?.hidden) form.elements.account_id.value = '';
        preview();
    };
    methods.forEach((method) => method.addEventListener('change', update));
    amount.addEventListener('input', () => { suggest(); preview(); });
    tendered?.addEventListener('input', preview);
    quick.forEach((button) => button.addEventListener('click', () => { tendered.value = button.dataset.value; preview(); }));
    suggest();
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
        document.querySelector('[data-kds-sound-label]').textContent = soundOn ? 'Som ligado' : 'Ativar som';
        soundButton.setAttribute('aria-pressed', String(soundOn));
    };
    // Browsers only allow sound after a click on the page, so the choice is made on each screen.
    soundButton.addEventListener('click', () => { soundOn = !soundOn; showSound(); if (soundOn) beep(); });
    document.querySelector('[data-kds-sound-test]').addEventListener('click', beep);
    // «Ativos» shows the three columns, «Por entregar» only the ready ones; the choice survives each refresh.
    const showView = (view) => {
        kdsWrapper.dataset.view = view;
        document.querySelectorAll('.kTab[data-kds-view], .stationLinks [data-kds-view]').forEach((button) => {
            const on = button.dataset.kdsView === view;
            button.classList.toggle(button.classList.contains('kTab') ? 'selected' : 'active', on);
            button.setAttribute('aria-pressed', String(on));
        });
        const board = kdsWrapper.querySelector('[data-kds-board]');
        document.querySelector('[data-kds-count="queue"]').textContent = board.dataset.active;
        document.querySelector('[data-kds-count="ready"]').textContent = board.dataset.ready;
    };
    document.addEventListener('click', (event) => {
        const button = event.target.closest('[data-kds-view]');
        if (button && button !== kdsWrapper) showView(button.dataset.kdsView);
    });
    const refresh = async (keepMessage = false) => {
        try {
            const response = await fetch(kdsWrapper.dataset.kdsUrl, { headers: { Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest' }, cache: 'no-store' });
            if (!response.ok || response.redirected) throw new Error(String(response.status));
            const html = await response.text();
            kdsWrapper.innerHTML = html;
            showView(kdsWrapper.dataset.view);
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

// Tables screen: hall buttons change the map and tapping a table shows its panel, as in the design.
const tableMap = document.querySelector('[data-table-map]');
if (tableMap) {
    const halls = tableMap.querySelectorAll('[data-hall]');
    const hallButtons = document.querySelectorAll('[data-hall-button]');
    const tables = tableMap.querySelectorAll('[data-table]');
    const panels = document.querySelectorAll('[data-table-panel]');
    const pick = (code) => {
        tables.forEach((table) => {
            table.classList.toggle('picked', table.dataset.table === code);
            table.setAttribute('aria-pressed', String(table.dataset.table === code));
        });
        panels.forEach((panel) => { panel.hidden = panel.dataset.tablePanel !== code; });
    };
    const showHall = (id) => {
        halls.forEach((hall) => { hall.hidden = hall.dataset.hall !== id; });
        hallButtons.forEach((button) => {
            button.classList.toggle('on', button.dataset.hallButton === id);
            button.setAttribute('aria-pressed', String(button.dataset.hallButton === id));
        });
        const visible = Array.from(tables).filter((table) => table.closest('[data-hall]').dataset.hall === id);
        pick((visible.find((table) => table.classList.contains('taken') || table.classList.contains('ask')) || visible[0])?.dataset.table);
    };
    hallButtons.forEach((button) => button.addEventListener('click', () => showHall(button.dataset.hallButton)));
    tables.forEach((table) => table.addEventListener('click', () => {
        pick(table.dataset.table);
        if (window.matchMedia('(max-width: 800px)').matches) document.querySelector('.roomDetail').scrollIntoView({ block: 'nearest' });
    }));
    if (halls.length) showHall(halls[0].dataset.hall);
}

// Catalogue list: the ticks under the filters show or hide columns on this screen only.
document.querySelectorAll('[data-column]').forEach((tick) => tick.addEventListener('change', () => {
    document.querySelectorAll(`[data-columns] tr > :nth-child(${tick.dataset.column})`).forEach((cell) => { cell.hidden = !tick.checked; });
}));

// Customer menu: the «+» beside a product adds one to its quantity.
document.querySelectorAll('[data-step-up]').forEach((button) => button.addEventListener('click', () => {
    const input = document.getElementById(button.dataset.stepUp);
    input.value = String((Number(input.value.replace(',', '.')) || 0) + 1);
}));
