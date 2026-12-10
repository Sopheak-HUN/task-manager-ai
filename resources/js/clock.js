// Many browsers ship without Khmer locale data and silently fall back to English,
// so the Khmer date and time are built from fixed names instead of Intl's 'km' locale.
const KHMER_WEEKDAYS = ['អាទិត្យ', 'ច័ន្ទ', 'អង្គារ', 'ពុធ', 'ព្រហស្បតិ៍', 'សុក្រ', 'សៅរ៍'];
const KHMER_MONTHS = ['មករា', 'កុម្ភៈ', 'មីនា', 'មេសា', 'ឧសភា', 'មិថុនា', 'កក្កដា', 'សីហា', 'កញ្ញា', 'តុលា', 'វិច្ឆិកា', 'ធ្នូ'];
const khmerDigits = (n) => String(n).replace(/\d/g, (d) => '០១២៣៤៥៦៧៨៩'[d]);

function localParts(date, timeZone) {
    return Object.fromEntries(
        new Intl.DateTimeFormat('en-US', {
            timeZone, year: 'numeric', month: 'numeric', day: 'numeric', hour: 'numeric', minute: 'numeric', hourCycle: 'h23',
        })
            .formatToParts(date)
            .filter((p) => p.type !== 'literal')
            .map((p) => [p.type, Number(p.value)]),
    );
}

function khmerDate({ year, month, day }) {
    const weekday = new Date(Date.UTC(year, month - 1, day)).getUTCDay();

    return `${KHMER_WEEKDAYS[weekday]} ${khmerDigits(day)} ${KHMER_MONTHS[month - 1]} ${khmerDigits(year)}`;
}

// 12-hour clock with ព្រឹក (morning, AM) and ល្ងាច (evening, PM), as in CLDR's Khmer data.
function khmerTime({ hour, minute }) {
    const hour12 = hour % 12 || 12;

    return `${khmerDigits(hour12)}:${khmerDigits(String(minute).padStart(2, '0'))} ${hour < 12 ? 'ព្រឹក' : 'ល្ងាច'}`;
}

// Formats a moment in the given timezone; omitting timeZone uses the visitor's browser timezone.
// The date and time are always Khmer; the UTC offset follows `locale`.
export function formatClock(date, { locale, timeZone } = {}) {
    const zone = timeZone ?? new Intl.DateTimeFormat().resolvedOptions().timeZone;
    const local = localParts(date, zone);
    const offset = new Intl.DateTimeFormat(locale, { timeZone: zone, timeZoneName: 'shortOffset' })
        .formatToParts(date)
        .find((p) => p.type === 'timeZoneName')?.value;

    return {
        date: khmerDate(local),
        time: khmerTime(local),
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
