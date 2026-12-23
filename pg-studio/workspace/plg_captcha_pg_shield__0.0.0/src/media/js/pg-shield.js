(() => {
    'use strict';

    const initPgShield = () => {
        const wrappers = document.querySelectorAll('[data-pg-shield]');

        wrappers.forEach((wrapper) => {
            if (wrapper.dataset.pgInitialized === '1') {
                return;
            }
            wrapper.dataset.pgInitialized = '1';

            const widget = wrapper.querySelector('altcha-widget');
            if (!widget) {
                return;
            }

            const expectedName = widget.getAttribute('name') || 'altcha';

            widget.addEventListener('statechange', (event) => {
                const state = event.detail?.state;

                if (state === 'verified') {
                    const hiddenInput = widget.querySelector('input[type="hidden"]');
                    if (hiddenInput && expectedName !== 'altcha') {
                        hiddenInput.setAttribute('name', expectedName);
                    }
                }
            });
        });
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initPgShield);
    } else {
        initPgShield();
    }
})();
