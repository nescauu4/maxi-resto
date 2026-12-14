import 'bootstrap';

document.querySelector('[data-pos-filter]')?.addEventListener('input', (event) => {
    const query = event.target.value.toLocaleLowerCase().trim();
    document.querySelectorAll('[data-pos-product]').forEach((card) => { card.hidden = !card.dataset.posProduct.includes(query); });
});

document.querySelectorAll('[data-payment-form]').forEach((form) => {
    const method = form.querySelector('[data-payment-method]');
    const update = () => {
        const cash = method.value === 'cash';
        form.querySelector('[data-cash-fields]').hidden = !cash;
        form.querySelector('[data-digital-fields]').hidden = cash;
        form.elements.tendered.required = cash;
        form.elements.account_id.required = !cash;
        form.elements.external_reference.required = !cash;
        Array.from(form.elements.account_id.options).forEach((option) => { option.hidden = !!option.dataset.method && option.dataset.method !== method.value; });
        if (form.elements.account_id.selectedOptions[0]?.hidden) form.elements.account_id.value = '';
    };
    method.addEventListener('change', update);
    update();
});

