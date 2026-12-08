(() => {
    'use strict';
    const form = document.querySelector('[data-meal-form]');
    const items = form.querySelector('[data-items]');
    const add = form.querySelector('[data-add-food]');
    const prototype = form.querySelector('[data-new-food]');
    const energy = form.querySelector('[data-energy]');
    const maxItems = Number(form.dataset.maxItems);
    const format = new Intl.NumberFormat(document.documentElement.lang || 'es', {maximumFractionDigits: 2});
    const bases = new WeakMap();

    // Keep the last manually confirmed ratio, not each rounded intermediate result.
    function remember(row) {
        const amount = row.querySelector('[name="amount[]"]').valueAsNumber;
        const kcal = row.querySelector('[name="kcal[]"]').valueAsNumber;
        if (amount > 0 && Number.isFinite(kcal) && kcal >= 0) {
            bases.set(row, {amount, kcal});
        } else {
            bases.delete(row);
        }
    }

    function total() {
        let cents = 0;
        for (const input of items.querySelectorAll('[name="kcal[]"]')) {
            if (Number.isFinite(input.valueAsNumber)) cents += Math.round(input.valueAsNumber * 100);
        }
        energy.value = format.format(cents / 100);
    }

    function syncRows() {
        const count = items.childElementCount;
        for (let i = 0; i < count; ++i) {
            const row = items.children[i];
            row.querySelector('[data-item-number]').textContent = String(i + 1);
            row.querySelector('[data-remove-food]').hidden = count === 1;
        }
        add.hidden = false;
        add.disabled = count >= maxItems;
        total();
    }

    for (const row of items.children) remember(row);
    syncRows();
    add.addEventListener('click', () => {
        if (items.childElementCount >= maxItems) return;
        const row = prototype.content.firstElementChild.cloneNode(true);
        items.append(row);
        syncRows();
        row.querySelector('[name="food[]"]').focus();
    });
    items.addEventListener('click', event => {
        const button = event.target.closest('[data-remove-food]');
        if (!button || items.childElementCount <= 1) return;
        const row = button.closest('[data-meal-item]');
        const neighbor = row.nextElementSibling || row.previousElementSibling;
        row.remove();
        syncRows();
        neighbor.querySelector('[name="food[]"]').focus();
    });
    items.addEventListener('input', event => {
        const input = event.target;
        const row = input.closest('[data-meal-item]');
        if (input.name === 'amount[]') {
            const base = bases.get(row);
            if (base && input.valueAsNumber > 0) {
                const scaled = base.kcal * input.valueAsNumber / base.amount;
                row.querySelector('[name="kcal[]"]').value = Number(scaled.toFixed(2));
            } else if (!base) {
                remember(row);
            }
        } else if (input.name === 'kcal[]') {
            remember(row);
        } else {
            return;
        }
        total();
    });

    const photo = document.getElementById('photo-form');
    if (!photo) return;
    const picker = photo.elements.namedItem('photo');
    const disclosure = picker.closest('details');
    disclosure.hidden = false;
    const status = disclosure.querySelector('[data-photo-status]');
    const button = disclosure.querySelector('button');
    const tr = (es, en) => document.documentElement.lang === 'en' ? en : es;
    photo.addEventListener('submit', async event => {
        event.preventDefault();
        if (button.disabled) return;
        if (picker.files[0]?.size > 6 * 1024 * 1024) {
            status.textContent = tr('Elige una foto de hasta 6 MB.', 'Choose a photo up to 6 MB.');
            return;
        }
        const body = new FormData(photo);
        button.disabled = picker.disabled = true;
        status.textContent = tr('Estimando los alimentos y sus porciones…', 'Estimating foods and portions…');
        try {
            const response = await fetch(photo.action, {method: 'POST', body});
            if (response.redirected) throw new Error(tr('La sesión terminó. Inicia sesión de nuevo.', 'Your session ended. Sign in again.'));
            const draft = await response.json();
            if (!response.ok) throw new Error(draft.error);
            // Reuse completely blank rows only. Never overwrite a user's partial entry.
            const empty = [...items.children].filter(row => [...row.querySelectorAll('input')].every(el => !el.value));
            if (items.childElementCount - empty.length + draft.items.length > maxItems) {
                throw new Error(tr('No hay espacio para todos los alimentos. Quita algunas filas.', 'Not enough room for all foods. Remove some rows.'));
            }
            for (const item of draft.items) {
                const row = empty.shift() ?? items.appendChild(prototype.content.firstElementChild.cloneNode(true));
                for (const key of ['food', 'amount', 'unit', 'kcal']) row.querySelector(`[name="${key}[]"]`).value = item[key];
                remember(row);
            }
            const name = form.elements.namedItem('name');
            if (!name.value.trim()) name.value = draft.name;
            syncRows();
            picker.value = '';
            status.textContent = tr('Estimación lista. Revisa alimentos, porciones y kcal antes de registrar. El aceite y las salsas pueden no verse.', 'Estimate ready. Check foods, portions and kcal before logging. Oil and sauces may not be visible.');
        } catch (error) {
            status.textContent = error instanceof TypeError || error instanceof SyntaxError ? tr('No hubo respuesta. Puedes seguir registrando a mano.', 'No response. You can continue logging manually.') : error.message;
        } finally {
            picker.disabled = button.disabled = false;
        }
    });
})();
