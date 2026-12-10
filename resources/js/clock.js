// Many browsers ship without Khmer locale data and silently fall back to English,
// so the Khmer date is built from fixed names instead of Intl's 'km' locale.
const KHMER_WEEKDAYS = ['អាទិត្យ', 'ច័ន្ទ', 'អង្គារ', 'ពុធ', 'ព្រហស្បតិ៍', 'សុក្រ', 'សៅរ៍'];
const KHMER_MONTHS = ['មករា', 'កុម្ភៈ', 'មីនា', 'មេសា', 'ឧសភា', 'មិថុនា', 'កក្កដា', 'សីហា', 'កញ្ញា', 'តុលា', 'វិច្ឆិកា', 'ធ្នូ'];
const khmerDigits = (n) => String(n).replace(/\d/g, (d) => '០១២៣៤៥៦៧៨៩'[d]);

function khmerDate(date, timeZone) {
    const parts = Object.fromEntries(
        new Intl.DateTimeFormat('en-US', { timeZone, year: 'numeric', month: 'numeric', day: 'numeric' })
            .formatToParts(date)
            .map((p) => [p.type, Number(p.value)]),
    );
    const weekday = new Date(Date.UTC(parts.year, parts.month - 1, parts.day)).getUTCDay();

    return `${KHMER_WEEKDAYS[weekday]} ${khmerDigits(parts.day)} ${KHMER_MONTHS[parts.month - 1]} ${khmerDigits(parts.year)}`;
}

// Formats a moment in the given timezone; omitting timeZone uses the visitor's browser timezone.
// The date is always Khmer; the time and offset follow `locale`.
export function formatClock(date, { locale, timeZone } = {}) {
    const zone = timeZone ?? new Intl.DateTimeFormat().resolvedOptions().timeZone;
    const part = (options) => new Intl.DateTimeFormat(locale, { timeZone: zone, ...options }).format(date);
    const offset = new Intl.DateTimeFormat(locale, { timeZone: zone, timeZoneName: 'shortOffset' })
        .formatToParts(date)
        .find((p) => p.type === 'timeZoneName')?.value;

    return {
        date: khmerDate(date, zone),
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
