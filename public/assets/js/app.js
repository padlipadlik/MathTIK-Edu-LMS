(() => {
    const root = document.documentElement;
    const toggleBtn = document.getElementById('themeToggle');
    const saved = localStorage.getItem('mathtik_theme');

    if (saved === 'dark' || saved === 'light') {
        root.setAttribute('data-theme', saved);
    } else if (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches) {
        root.setAttribute('data-theme', 'dark');
    }

    if (toggleBtn) {
        const syncIcon = () => {
            const isDark = root.getAttribute('data-theme') === 'dark';
            toggleBtn.innerHTML = isDark
                ? '<i class="fa-solid fa-sun"></i>'
                : '<i class="fa-solid fa-moon"></i>';
        };
        syncIcon();
        toggleBtn.addEventListener('click', () => {
            const next = root.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
            root.setAttribute('data-theme', next);
            localStorage.setItem('mathtik_theme', next);
            syncIcon();
        });
    }
})();
