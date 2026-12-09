{{-- Run before styles load so a saved dark theme never flashes light. --}}
<script>
    (() => {
        const system = window.matchMedia('(prefers-color-scheme: dark)');
        let preference;

        try {
            preference = localStorage.getItem('theme');
        } catch {
            // Storage can be unavailable in privacy-restricted browsers.
        }

        const apply = () => {
            const dark = preference === 'dark' || (preference !== 'light' && system.matches);
            document.documentElement.classList.toggle('dark', dark);
            document.documentElement.style.colorScheme = dark ? 'dark' : 'light';
            document.querySelectorAll('[data-theme-toggle]').forEach((button) => {
                button.setAttribute('aria-pressed', String(dark));
            });
        };

        apply();
        document.addEventListener('DOMContentLoaded', apply);
        system.addEventListener('change', apply);
        window.addEventListener('storage', (event) => {
            if (event.key === 'theme' || event.key === null) {
                preference = event.newValue;
                apply();
            }
        });
        document.addEventListener('click', (event) => {
            if (!(event.target instanceof Element) || !event.target.closest('[data-theme-toggle]')) return;

            preference = document.documentElement.classList.contains('dark') ? 'light' : 'dark';
            try {
                localStorage.setItem('theme', preference);
            } catch {
                // The toggle still works for this page without storage.
            }
            apply();
        });
    })();
</script>
