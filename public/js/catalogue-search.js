(() => {
    'use strict';
    document.querySelectorAll('[data-catalogue-search]').forEach(form => {
        const mode = form.elements.search_mode;
        const query = form.elements.q;
        const sort = form.elements.sort;
        const help = form.querySelector('[data-search-help]');
        const recent = form.querySelector('[data-sort-recent]');
        let usualSort = sort.value;
        const update = () => {
            const text = query.value.trim();
            const approximate = mode.value === 'approximate';
            const modeHelp = help.getAttribute(`data-mode-${mode.value.replace('_', '-')}`);
            const quoted = text.length >= 2 && text.startsWith('"') && text.endsWith('"');
            help.textContent = (mode.value === 'text' || approximate) && quoted ? help.dataset.quoted
                : approximate && text && Array.from(text.replace(/\s/gu, '')).length < 3 ? help.dataset.short : modeHelp;
            if (approximate !== sort.disabled) {
                if (approximate) {
                    usualSort = sort.value;
                    sort.value = 'updated';
                } else {
                    sort.value = usualSort;
                }
                sort.disabled = approximate;
            }
            recent.textContent = approximate ? recent.dataset.relevanceLabel : recent.dataset.usualLabel;
        };
        mode.addEventListener('change', update);
        query.addEventListener('input', update);
        update();
    });
})();
