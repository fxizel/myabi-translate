(() => {
    const form = document.querySelector('[data-export-form]');
    if (!form) return;

    const type = form.elements.type;
    const download = form.querySelector('button[type="submit"]');
    const unavailable = download.disabled;
    const count = form.querySelector('[data-export-count]');
    const termCounts = JSON.parse(form.dataset.termCounts);
    const number = new Intl.NumberFormat(document.documentElement.lang);
    const groups = form.querySelector('[data-export-groups]');
    const options = groups ? [...groups.querySelectorAll('[data-group-option]')].map(row => ({
        row,
        checkbox: row.querySelector('input'),
        count: row.querySelector('[data-group-count]'),
    })) : [];
    const tags = new Map([...form.querySelectorAll('[data-remove-group]')]
        .map(button => [button.dataset.removeGroup, button]));
    const clear = form.querySelector('[data-group-clear]');

    function render() {
        const byGroup = termCounts[type.value] ?? {};
        let selectedGroups = 0;
        let selectedTerms = 0;
        for (const option of options) {
            const terms = byGroup[option.checkbox.value] ?? 0;
            option.count.textContent = type.value ? number.format(terms) : '';
            tags.get(option.checkbox.value).hidden = !option.checkbox.checked;
            if (option.checkbox.checked) {
                selectedGroups++;
                selectedTerms += terms;
            }
        }
        if (clear) clear.disabled = selectedGroups === 0;
        const total = selectedGroups > 0 ? selectedTerms : Object.values(byGroup).reduce((sum, terms) => sum + terms, 0);
        const message = total === 1 ? form.dataset.countOne : form.dataset.countMany;
        count.textContent = !type.value ? '' : total === 0 ? form.dataset.noTerms : message.replace(':count', number.format(total));
        download.disabled = unavailable || Boolean(type.value && selectedGroups > 0 && total === 0);
    }

    if (groups) {
        const toggle = groups.querySelector('[data-group-toggle]');
        const picker = document.getElementById(toggle.getAttribute('aria-controls'));
        const search = picker.querySelector('[data-group-search]');
        const noGroups = picker.querySelector('[data-no-groups]');
        const normalize = value => value.normalize('NFD').replace(/\p{Diacritic}/gu, '').toLowerCase();

        function filterGroups() {
            const query = normalize(search.value.trim());
            for (const {row, checkbox} of options) {
                row.hidden = !normalize(checkbox.dataset.groupTitle).includes(query);
            }
            noGroups.hidden = options.some(({row}) => !row.hidden);
        }

        function togglePicker(open) {
            picker.hidden = !open;
            toggle.setAttribute('aria-expanded', String(open));
            if (open) {
                search.focus();
            } else {
                search.value = '';
                filterGroups();
                toggle.focus();
            }
        }

        toggle.addEventListener('click', () => togglePicker(picker.hidden));
        search.addEventListener('input', filterGroups);
        search.addEventListener('keydown', event => {
            if (event.key === 'Enter') event.preventDefault();
        });
        picker.addEventListener('keydown', event => {
            if (event.key !== 'Escape') return;
            event.preventDefault();
            togglePicker(false);
        });
        clear.addEventListener('click', () => {
            for (const {checkbox} of options) checkbox.checked = false;
            search.value = '';
            filterGroups();
            render();
            search.focus();
        });
        for (const {checkbox} of options) {
            checkbox.addEventListener('change', render);
            tags.get(checkbox.value).addEventListener('click', () => {
                checkbox.checked = false;
                render();
                toggle.focus();
            });
        }

        picker.hidden = true;
        groups.querySelector('[data-group-tools]').hidden = false;
        groups.querySelector('[data-group-controls]').hidden = false;
    }

    type.addEventListener('change', render);
    render();
})();
