// Formats a moment in the given timezone; omitting timeZone uses the visitor's browser timezone.
export function formatClock(date, { locale, timeZone } = {}) {
    const zone = timeZone ?? new Intl.DateTimeFormat().resolvedOptions().timeZone;
    const part = (options) => new Intl.DateTimeFormat(locale, { timeZone: zone, ...options }).format(date);
    const offset = new Intl.DateTimeFormat(locale, { timeZone: zone, timeZoneName: 'shortOffset' })
        .formatToParts(date)
        .find((p) => p.type === 'timeZoneName')?.value;

    return {
        date: part({ weekday: 'short', month: 'short', day: 'numeric', year: 'numeric' }),
        time: part({ hour: 'numeric', minute: '2-digit' }),
        zone: offset ? `${zone} (${offset})` : zone,
        iso: date.toISOString(),
    };
}

export function startClock(root = document) {
    const clocks = root.querySelectorAll('[data-nav-clock]');
    if (clocks.length === 0) return;

    const render = () => {
        const now = formatClock(new Date());
        clocks.forEach((clock) => {
            clock.setAttribute('datetime', now.iso);
            clock.querySelector('[data-nav-clock-date]').textContent = now.date;
            clock.querySelector('[data-nav-clock-time]').textContent = now.time;
            clock.querySelector('[data-nav-clock-zone]').textContent = now.zone;
        });
    };

    render();
    // Ticking every second keeps the minute change prompt without aligning timers.
    setInterval(render, 1000);
}
