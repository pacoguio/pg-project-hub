document.addEventListener('DOMContentLoaded', () => {
    const closeAllPickers = (except = null) => {
        document.querySelectorAll('[data-pg-icon-dropdown]').forEach((dd) => {
            if (dd !== except) {
                dd.setAttribute('hidden', '');
            }
        });
    };

    document.addEventListener('click', (e) => {
        const trigger = e.target.closest('[data-pg-icon-trigger]');
        if (trigger) {
            e.preventDefault();
            const picker = trigger.closest('[data-pg-icon-picker]');
            const dropdown = picker.querySelector('[data-pg-icon-dropdown]');
            const isHidden = dropdown.hasAttribute('hidden');
            closeAllPickers(dropdown);
            if (isHidden) {
                dropdown.removeAttribute('hidden');
                const search = dropdown.querySelector('[data-pg-icon-search]');
                if (search) {
                    search.value = '';
                    dropdown.querySelectorAll('[data-pg-icon-option]').forEach(opt => opt.hidden = false);
                    search.focus();
                }
            } else {
                dropdown.setAttribute('hidden', '');
            }
            return;
        }

        const option = e.target.closest('[data-pg-icon-option]');
        if (option) {
            e.preventDefault();
            const picker = option.closest('[data-pg-icon-picker]');
            const input = picker.querySelector('[data-pg-icon-input]');
            const preview = picker.querySelector('[data-pg-icon-preview]');
            const label = picker.querySelector('[data-pg-icon-label]');
            const dropdown = picker.querySelector('[data-pg-icon-dropdown]');

            const iconClass = option.getAttribute('data-pg-icon-option') || '';
            const iconTitle = option.getAttribute('data-pg-icon-title') || 'Sin icono';

            input.value = iconClass;
            input.dispatchEvent(new Event('change', { bubbles: true }));

            preview.innerHTML = iconClass
                ? `<i class="${iconClass}"></i>`
                : '<span class="text-muted small">—</span>';
            label.textContent = iconTitle;

            picker.querySelectorAll('[data-pg-icon-option]').forEach(el => el.classList.remove('is-selected'));
            option.classList.add('is-selected');
            dropdown.setAttribute('hidden', '');
            return;
        }

        if (!e.target.closest('[data-pg-icon-picker]')) {
            closeAllPickers();
        }
    });

    document.addEventListener('input', (e) => {
        const search = e.target.closest('[data-pg-icon-search]');
        if (!search) return;
        const term = search.value.toLowerCase().trim();
        const dropdown = search.closest('[data-pg-icon-dropdown]');
        dropdown.querySelectorAll('[data-pg-icon-option]').forEach((opt) => {
            const text = (opt.getAttribute('data-pg-icon-title') || '').toLowerCase();
            const cls = (opt.getAttribute('data-pg-icon-option') || '').toLowerCase();
            opt.hidden = !(text.includes(term) || cls.includes(term));
        });
    });
});