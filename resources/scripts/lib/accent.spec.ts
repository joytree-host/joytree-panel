import { accentVariables, contrast, hexToRgb, readableOn, rgbToHex, shade } from '@/lib/accent';

describe('@/lib/accent.ts', function () {
    it('converts between hex and rgb', function () {
        expect(hexToRgb('#10b981')).toEqual([16, 185, 129]);
        expect(rgbToHex([16, 185, 129])).toBe('#10b981');
    });

    it('shades towards white and black', function () {
        expect(shade([100, 100, 100], 1)).toEqual([255, 255, 255]);
        expect(shade([100, 100, 100], -1)).toEqual([0, 0, 0]);
        expect(shade([100, 100, 100], 0)).toEqual([100, 100, 100]);
    });

    it('picks readable text for light and dark backgrounds', function () {
        expect(readableOn([255, 235, 59])).toBe('#04130c');
        expect(readableOn([30, 60, 140])).toBe('#ffffff');
    });

    it('returns nothing for an invalid colour', function () {
        expect(accentVariables('red', 'dark')).toEqual({});
        expect(accentVariables('#12345', 'dark')).toEqual({});
    });

    it('builds a full dark scale that gets lighter towards 50 and darker towards 900', function () {
        const v = accentVariables('#3b82f6', 'dark');
        const sum = (k: string) => v[k].split(' ').reduce((a, b) => a + Number(b), 0);
        expect(sum('--jt-accent-50')).toBeGreaterThan(sum('--jt-accent-400'));
        expect(sum('--jt-accent-400')).toBeGreaterThan(sum('--jt-accent-600'));
        expect(sum('--jt-accent-600')).toBeGreaterThan(sum('--jt-accent-900'));
        expect(v['--jt-btn-primary-bg']).toBe('#3b82f6');
    });

    it('keeps the accent readable on white in the light theme', function () {
        const v = accentVariables('#facc15', 'light'); // a yellow that is far too pale for white
        const base = v['--jt-accent-600'].split(' ').map(Number) as [number, number, number];
        expect(contrast(base, [255, 255, 255])).toBeGreaterThanOrEqual(3);
        expect(v['--jt-accent-50']).toBe('255 255 255');
    });

    it('always gives the button text a readable colour', function () {
        ['#10b981', '#facc15', '#1e3a8a', '#ffffff'].forEach((hex) => {
            ['dark', 'light'].forEach((theme) => {
                const v = accentVariables(hex, theme as 'dark' | 'light');
                const bg = hexToRgb(v['--jt-btn-primary-bg']);
                const fg = hexToRgb(v['--jt-btn-primary-fg']);
                expect(contrast(bg, fg)).toBeGreaterThanOrEqual(3.4);
            });
        });
    });
});
