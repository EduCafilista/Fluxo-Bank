/* Loaded before the stylesheets so the saved theme is applied before first paint. */
(() => {
    const root = document.documentElement;
    const storageKey = 'fluxo-theme';
    const systemTheme = typeof window.matchMedia === 'function'
        ? window.matchMedia('(prefers-color-scheme: dark)')
        : null;
    let preference = null;

    try {
        const saved = window.localStorage.getItem(storageKey);
        if (saved === 'light' || saved === 'dark') preference = saved;
    } catch {
        // Private browsing and storage restrictions must not disable the switch.
    }

    const preferredTheme = () => preference ?? (systemTheme?.matches ? 'dark' : 'light');

    const updateControls = () => {
        const dark = root.dataset.theme === 'dark';
        document.querySelectorAll('[data-toggle-theme]').forEach((button) => {
            button.setAttribute('aria-pressed', String(dark));
            button.setAttribute('title', dark ? 'Desativar modo escuro' : 'Ativar modo escuro');
        });
    };

    const applyTheme = (theme) => {
        root.dataset.theme = theme;
        root.classList.toggle('dark', theme === 'dark');
        const browserColor = document.querySelector('meta[name="theme-color"]');
        if (browserColor) browserColor.content = theme === 'dark' ? '#0d1524' : '#f7f9fc';
        updateControls();
    };

    applyTheme(preferredTheme());
    root.classList.add('theme-ready');

    document.addEventListener('click', (event) => {
        if (!(event.target instanceof Element) || !event.target.closest('[data-toggle-theme]')) return;
        preference = root.dataset.theme === 'dark' ? 'light' : 'dark';
        applyTheme(preference);
        try {
            window.localStorage.setItem(storageKey, preference);
        } catch {
            // Keep the selected theme in memory even when persistence is unavailable.
        }
    });

    const followSystem = () => {
        if (preference === null) applyTheme(preferredTheme());
    };
    if (systemTheme?.addEventListener) systemTheme.addEventListener('change', followSystem);
    else if (systemTheme?.addListener) systemTheme.addListener(followSystem);

    // Keep open tabs consistent, including when the stored preference is removed.
    window.addEventListener('storage', (event) => {
        if (event.key !== storageKey && event.key !== null) return;
        preference = event.newValue === 'light' || event.newValue === 'dark' ? event.newValue : null;
        applyTheme(preferredTheme());
    });

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', updateControls, { once: true });
    else updateControls();
})();
