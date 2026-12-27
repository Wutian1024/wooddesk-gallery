(function () {
    'use strict';

    const form = document.getElementById('wdg-appearance-form');
    const preview = document.getElementById('wdg-appearance-preview');
    if (!form || !preview) return;

    form.querySelectorAll('select[data-wdg-field]').forEach((select) => {
        select.addEventListener('change', () => {
            preview.setAttribute(`data-wdg-${select.dataset.wdgField}`, select.value);
        });
    });
}());
