import { compactNumber, formatBytes, isGameVersion, timeAgo } from '@/lib/storeFormat';

describe('storeFormat', () => {
    it('shortens large numbers', () => {
        expect(compactNumber(950)).toBe('950');
        expect(compactNumber(1234)).toBe('1.2K');
        expect(compactNumber(25_400)).toBe('25K');
        expect(compactNumber(3_400_000)).toBe('3.4M');
    });

    it('formats file sizes', () => {
        expect(formatBytes(0)).toBe('');
        expect(formatBytes(512)).toBe('512 B');
        expect(formatBytes(150 * 1024)).toBe('150 KB');
        expect(formatBytes(5.5 * 1024 * 1024)).toBe('5.5 MB');
        expect(formatBytes(80 * 1024 * 1024)).toBe('80 MB');
    });

    it('describes how long ago something happened', () => {
        const now = new Date('2026-11-27T12:00:00Z').getTime();
        expect(timeAgo('2026-11-27T11:59:50Z', now)).toBe('just now');
        expect(timeAgo('2026-11-27T11:55:00Z', now)).toBe('5 minutes ago');
        expect(timeAgo('2026-11-27T11:00:00Z', now)).toBe('1 hour ago');
        expect(timeAgo('2026-11-20T12:00:00Z', now)).toBe('7 days ago');
        expect(timeAgo('2025-11-20T12:00:00Z', now)).toBe('1 year ago');
        expect(timeAgo(null, now)).toBe('');
    });

    it('recognises game versions', () => {
        expect(isGameVersion('1.21.4')).toBe(true);
        expect(isGameVersion('26.1')).toBe(true);
        expect(isGameVersion('latest')).toBe(false);
        expect(isGameVersion('')).toBe(false);
    });
});
