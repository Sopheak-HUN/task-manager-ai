import assert from 'node:assert/strict';
import test from 'node:test';
import { formatClock } from '../resources/js/clock.js';

// 23:30 UTC on Dec 9 is already Dec 10 in Phnom Penh but still Dec 9 in New York.
const moment = new Date('2026-12-09T23:30:00Z');

test('formats the date, time and zone in the requested timezone', () => {
    assert.deepEqual(formatClock(moment, { locale: 'en-US', timeZone: 'Asia/Phnom_Penh' }), {
        date: 'ព្រហស្បតិ៍ ១០ ធ្នូ ២០២៦',
        time: '៦:៣០ ព្រឹក',
        zone: 'Asia/Phnom_Penh (GMT+7)',
        iso: '2026-12-09T23:30:00.000Z',
    });
});

test('visitors in different timezones see their own local date and time', () => {
    const newYork = formatClock(moment, { locale: 'en-US', timeZone: 'America/New_York' });
    assert.equal(newYork.date, 'ពុធ ៩ ធ្នូ ២០២៦');
    assert.equal(newYork.time, '៦:៣០ ល្ងាច');
    assert.equal(newYork.zone, 'America/New_York (GMT-5)');
});

test('midnight and noon show as twelve with the right Khmer period', () => {
    const at = (iso) => formatClock(new Date(iso), { timeZone: 'UTC' }).time;
    assert.equal(at('2026-12-10T00:05:00Z'), '១២:០៥ ព្រឹក');
    assert.equal(at('2026-12-10T11:59:00Z'), '១១:៥៩ ព្រឹក');
    assert.equal(at('2026-12-10T12:00:00Z'), '១២:០០ ល្ងាច');
    assert.equal(at('2026-12-10T23:09:00Z'), '១១:០៩ ល្ងាច');
});

test('defaults to the runtime timezone when none is given', () => {
    const zone = new Intl.DateTimeFormat().resolvedOptions().timeZone;
    assert.ok(formatClock(moment, { locale: 'en-US' }).zone.startsWith(zone));
});
