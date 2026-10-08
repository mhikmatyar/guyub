import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { describe, expect, it } from 'vitest';

// Kontras token warna (DESIGN.md §2; QA UI-07 s.d. UI-09 "kontras sesuai token"): pasangan teks/latar
// yang dipakai aplikasi harus memenuhi WCAG AA (4,5:1) di tema terang maupun gelap.

const css = readFileSync(fileURLToPath(new URL('../../css/app.css', import.meta.url)), 'utf8');

function tokens(selector) {
    const start = css.indexOf(selector);
    const block = css.slice(css.indexOf('{', start) + 1, css.indexOf('}', start));

    return Object.fromEntries([...block.matchAll(/--([a-z0-9-]+):\s*(#[0-9a-f]{6})\s*;/gi)].map(([, name, value]) => [name, value]));
}

function luminance(hex) {
    const channel = (index) => {
        const value = parseInt(hex.slice(1 + index * 2, 3 + index * 2), 16) / 255;

        return value <= 0.03928 ? value / 12.92 : ((value + 0.055) / 1.055) ** 2.4;
    };

    return 0.2126 * channel(0) + 0.7152 * channel(1) + 0.0722 * channel(2);
}

function contrast(foreground, background) {
    const [light, dark] = [luminance(foreground), luminance(background)].sort((a, b) => b - a);

    return (light + 0.05) / (dark + 0.05);
}

// [teks, latar]
const pairs = [
    ['text', 'bg'],
    ['text', 'surface'],
    ['text', 'surface-2'],
    ['muted', 'bg'],
    ['muted', 'surface'],
    ['muted', 'surface-2'],
    ['primary-text', 'bg'],
    ['primary-text', 'surface'],
    ['primary-text', 'primary-soft'],
    ['on-primary', 'primary'],
    ['danger', 'bg'],
    ['danger', 'surface'],
    ['danger', 'danger-soft'],
    ['warn', 'surface'],
    ['warn', 'warn-soft'],
    ['todo-text', 'todo-bg'],
    ['done-text', 'done-bg'],
    ['on-accent', 'accent'],
    ['on-wa', 'wa'],
    ['blue', 'blue-soft'],
    ['violet', 'violet-soft'],
    ['teal', 'teal-soft'],
];

describe('kontras token warna (WCAG AA 4,5:1)', () => {
    const light = tokens("[data-theme='light']");
    const dark = { ...light, ...tokens("[data-theme='dark']") };

    it('token terang dan gelap terbaca dari app.css', () => {
        expect(light.text).toBe('#131a15');
        expect(dark.text).toBe('#edf1ec');
        expect(dark.bg).not.toBe(light.bg);
    });

    for (const [theme, values] of [
        ['terang', light],
        ['gelap', dark],
    ]) {
        for (const [foreground, background] of pairs) {
            it(`${theme}: ${foreground} di atas ${background}`, () => {
                expect(values[foreground], foreground).toBeDefined();
                expect(values[background], background).toBeDefined();
                expect(contrast(values[foreground], values[background])).toBeGreaterThanOrEqual(4.5);
            });
        }
    }
});
