const thanksDisclosure = document.querySelector('[data-thanks-disclosure]');
if (thanksDisclosure && typeof thanksDisclosure.showModal === 'function') {
    const key = 'orange-thanks-disclosure-v1:' + thanksDisclosure.dataset.thanksDisclosure;
    let acknowledged = false;
    try {
        acknowledged = localStorage.getItem(key) === 'yes';
    } catch {}

    if (!acknowledged) {
        thanksDisclosure.addEventListener('close', () => {
            if (thanksDisclosure.returnValue === 'acknowledged') {
                try {
                    localStorage.setItem(key, 'yes');
                } catch {}
            }
        });
        thanksDisclosure.showModal();
    }
}

const theme = document.querySelector('[data-theme-toggle]');
document.querySelectorAll('[data-open-dialog]').forEach(button => {
    button.addEventListener('click', () => {
        const dialog = document.getElementById(button.dataset.openDialog);
        if (!dialog) return;
        if (button.dataset.teamAction) {
            dialog.querySelector('[data-delete-team-form]').action = button.dataset.teamAction;
            dialog.querySelector('[data-delete-team-name]').textContent = button.dataset.teamName;
        }
        dialog.showModal();
    });
});
document.querySelectorAll('[data-close-dialog]').forEach(button => {
    button.addEventListener('click', () => button.closest('dialog').close());
});
document.querySelector('[data-reopen-dialog]')?.showModal();

const teamForm = document.querySelector('[data-team-form]');
if (teamForm) {
    const picker = teamForm.querySelector('[data-roster-search]');
    const classSelect = teamForm.querySelector('[data-team-class]');
    const rows = [...teamForm.querySelectorAll('[data-student-row]')];
    const roles = teamForm.querySelectorAll('[data-roster-role]');
    const syncRoster = () => {
        const query = picker.value.trim().toLocaleLowerCase();
        const selected = new Set();
        rows.forEach(row => {
            const checkbox = row.querySelector('input');
            checkbox.disabled = Boolean(classSelect?.value && classSelect.value !== row.dataset.class);
            if (checkbox.disabled) checkbox.checked = false;
            row.hidden = checkbox.disabled || !row.textContent.toLocaleLowerCase().includes(query);
            if (checkbox.checked) selected.add(checkbox.value);
        });
        roles.forEach(role => {
            [...role.options].forEach(option => {
                option.disabled = Boolean(option.value && !selected.has(option.value));
            });
            if (role.value && !selected.has(role.value)) role.value = '';
        });
    };
    picker.addEventListener('input', syncRoster);
    teamForm.addEventListener('change', syncRoster);
    syncRoster();
}

if (theme) {
    const root = document.documentElement;
    const syncTheme = () => {
        const dark = root.dataset.bsTheme === 'dark';
        theme.setAttribute('aria-pressed', String(dark));
        const label = dark ? 'المظهر الفاتح' : 'المظهر الداكن';
        theme.setAttribute('aria-label', label);
        theme.setAttribute('title', label);
    };
    syncTheme();
    theme.addEventListener('click', () => {
        root.dataset.bsTheme = root.dataset.bsTheme === 'dark' ? 'light' : 'dark';
        try {
            localStorage.setItem('orange-theme', root.dataset.bsTheme);
        } catch {}
        syncTheme();
    });
}

const menuToggle = document.querySelector('[data-menu-toggle]');
if (menuToggle) {
    function setMenu(open) {
        menuToggle.setAttribute('aria-expanded', String(open));
        menuToggle.setAttribute('aria-label', open ? 'إغلاق القائمة' : 'فتح القائمة');
    }
    menuToggle.addEventListener('click', () => setMenu(menuToggle.getAttribute('aria-expanded') === 'false'));
    document.addEventListener('keydown', event => {
        if (event.key === 'Escape' && menuToggle.getAttribute('aria-expanded') === 'true') {
            setMenu(false);
            menuToggle.focus();
        }
    });
}

const skeleton = document.querySelector('[data-navigation-skeleton]');
if (skeleton) {
    let showSkeleton;
    document.addEventListener('click', event => {
        const link = event.target.closest('.pagination a, .main-menu a, .admin-sections a, a[data-report-link]');
        if (!link || event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey ||
            event.shiftKey || event.altKey || link.target || link.origin !== location.origin || link.href === location.href) return;
        showSkeleton = setTimeout(() => { skeleton.hidden = false; }, 150);
    });
    window.addEventListener('pageshow', () => {
        clearTimeout(showSkeleton);
        skeleton.hidden = true;
    });
}

const monitor = document.querySelector('[data-progress]');
if (monitor) {
    let state = JSON.parse(monitor.dataset.initial);
    let synced = performance.now();
    const clock = document.querySelector('[data-clock]');
    const timerFace = document.querySelector('[data-timer-face]');
    const progress = document.querySelector('[data-result-progress]');
    const ready = document.querySelector('[data-own-ready]');
    const errorCount = document.querySelector('[data-report-issues]');
    const adminSignal = document.querySelector('[data-ai-signal]');
    const batchElapsed = document.querySelector('[data-batch-elapsed]');
    const releaseEarly = document.querySelector('[data-release-early]');
    let polling = false;

    function render() {
        if (releaseEarly) releaseEarly.hidden = state.released || !state.total || state.ready !== state.total;
        if (batchElapsed && state.batch?.startedAt) {
            const seconds = state.batch.elapsed + (state.batch.complete ? 0 : Math.floor((performance.now() - synced) / 1000));
            batchElapsed.textContent = [Math.floor(seconds / 60), seconds % 60].map(value => String(value).padStart(2, '0')).join(':');
        }
        if (clock && state.releaseAt) {
            const elapsed = Math.floor((performance.now() - synced) / 1000);
            const seconds = Math.max(0, state.releaseAt - state.serverTime - elapsed);
            clock.textContent = [Math.floor(seconds / 60), seconds % 60].map(value => String(value).padStart(2, '0')).join(':');
            if (timerFace) timerFace.style.setProperty('--time-left', Math.min(100, seconds / Math.max(1, state.waitSeconds) * 100) + '%');
            const wait = document.querySelector('[data-waiting]');
            if (wait) wait.hidden = state.released;
        }
        if (progress && state.total) {
            progress.hidden = false;
            progress.querySelector('[data-ready-count]').textContent = state.ready + ' / ' + state.total;
            progress.querySelector('progress').max = state.total;
            progress.querySelector('progress').value = state.ready;
        }
        if (ready) ready.hidden = !state.ownReady;
        if (adminSignal) {
            adminSignal.hidden = !(state.total && state.ready + state.needsReview === state.total);
            adminSignal.textContent = state.needsReview ? 'التحليل اكتمل · بقيت المراجعة البشرية' : 'جميع التقارير جاهزة';
        }
        if (errorCount) {
            errorCount.hidden = !state.failed && !state.needsReview;
            errorCount.textContent = 'تحتاج مراجعة: ' + state.needsReview + ' · تعذّر تحليلها: ' + state.failed;
        }
    }

    async function poll() {
        if (polling || document.hidden) return;
        polling = true;
        try {
            const response = await fetch(monitor.dataset.progress, { headers: { Accept: 'application/json' }, cache: 'no-store' });
            if (!response.ok) return;
            const fresh = await response.json();
            if (fresh.round !== state.round || Boolean(fresh.releaseAt) !== Boolean(state.releaseAt) ||
                fresh.batch?.startedAt !== state.batch?.startedAt) {
                window.location.reload();
                return;
            }
            state = fresh;
            synced = performance.now();
            render();
        } catch {
            // Keep the last server-confirmed state while the connection recovers.
        } finally {
            polling = false;
        }
    }

    render();
    setInterval(render, 1000);
    function schedulePoll() {
        setTimeout(async () => {
            await poll();
            schedulePoll();
        }, 6500 + Math.random() * 4500);
    }
    schedulePoll();
    document.addEventListener('visibilitychange', poll);
}

