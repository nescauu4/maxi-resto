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
            status.textContent = 'Atualizado às ' + new Date().toLocaleTimeString('pt-PT', { hour: '2-digit', minute: '2-digit' }) + '.';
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
