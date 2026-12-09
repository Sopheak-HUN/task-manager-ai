import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { runInNewContext } from 'node:vm';

const script = readFileSync(new URL('../resources/views/components/theme-script.blade.php', import.meta.url), 'utf8')
    .match(/<script>([\s\S]*)<\/script>/)[1];

function page({ saved = null, systemDark = false, blockedStorage = false } = {}) {
    const document = new EventTarget();
    const window = new EventTarget();
    const system = new EventTarget();
    const classes = new Set();
    const attributes = new Map();
    class Element {
        closest() { return this; }
        setAttribute(name, value) { attributes.set(name, value); }
    }
    const button = new Element();
    document.documentElement = {
        style: {},
        classList: {
            toggle(name, enabled) { enabled ? classes.add(name) : classes.delete(name); },
            contains(name) { return classes.has(name); },
        },
    };
    document.querySelectorAll = () => [button];
    system.matches = systemDark;
    window.matchMedia = () => system;
    const storage = new Map([['theme', saved]]);
    runInNewContext(script, {
        document, window, Element,
        localStorage: {
            getItem(key) {
                if (blockedStorage) throw new Error('Storage blocked');
                return storage.get(key);
            },
            setItem(key, value) {
                if (blockedStorage) throw new Error('Storage blocked');
                storage.set(key, value);
            },
        },
    });
    return {
        dark: () => classes.has('dark'),
        pressed: () => attributes.get('aria-pressed'),
        saved: () => storage.get('theme'),
        toggle() {
            const event = new Event('click');
            Object.defineProperty(event, 'target', { value: button });
            document.dispatchEvent(event);
        },
        system(value) {
            system.matches = value;
            system.dispatchEvent(new Event('change'));
        },
    };
}

test('follows the system until a choice is saved, then persists the override on reload', () => {
    const first = page({ systemDark: true });
    assert.equal(first.dark(), true);
    first.system(false);
    assert.equal(first.dark(), false);
    first.toggle();
    assert.equal(first.dark(), true);
    assert.equal(first.pressed(), 'true');
    assert.equal(page({ saved: first.saved(), systemDark: false }).dark(), true);
    first.toggle();
    assert.equal(first.pressed(), 'false');
    assert.equal(page({ saved: first.saved(), systemDark: true }).dark(), false);
});

test('a blocked storage API does not prevent switching themes', () => {
    const current = page({ systemDark: false, blockedStorage: true });
    current.toggle();
    assert.equal(current.dark(), true);
    current.system(false);
    assert.equal(current.dark(), true);
});
