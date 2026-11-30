import { categoryLabel, imageProblem, listingTint, statusLabel, videoPreview } from '@/lib/listingFormat';

describe('categoryLabel', () => {
    it('names the known categories and falls back by type', () => {
        expect(categoryLabel('bot', 'telegram')).toBe('Telegram');
        expect(categoryLabel('game', 'shooter')).toBe('Shooters');
        expect(categoryLabel('bot', 'other')).toBe('Other bots');
        expect(categoryLabel('game', 'other')).toBe('Other games');
    });
});

describe('listingTint', () => {
    it('uses the platform colour for bots and the category colour for games', () => {
        expect(listingTint({ type: 'bot', category: 'telegram' }).from).toBe('#229ed9');
        expect(listingTint({ type: 'game', category: 'minecraft' }).from).toBe('#3fae49');
        expect(listingTint({ type: 'game', category: 'other' }).from).toBe('#8b5cf6');
    });
});

describe('statusLabel', () => {
    it('is plain words', () => {
        expect(statusLabel('approved')).toBe('Live');
        expect(statusLabel('pending')).toBe('Waiting for review');
        expect(statusLabel('rejected')).toBe('Rejected');
    });
});

describe('imageProblem', () => {
    it('accepts a normal picture and refuses the wrong type or size', () => {
        expect(imageProblem({ type: 'image/png', size: 1000, name: 'a.png' }, 2)).toBeNull();
        expect(imageProblem({ type: 'image/gif', size: 1000, name: 'a.gif' }, 2)).toMatch(/not a PNG/);
        expect(imageProblem({ type: 'image/svg+xml', size: 10, name: 'a.svg' }, 2)).toMatch(/not a PNG/);
        expect(imageProblem({ type: 'image/jpeg', size: 3 * 1024 * 1024, name: 'a.jpg' }, 2)).toMatch(
            /larger than 2 MB/
        );
    });
});

describe('videoPreview', () => {
    it.each([
        'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
        'https://youtu.be/dQw4w9WgXcQ?si=x',
        'youtube.com/shorts/dQw4w9WgXcQ',
        'https://m.youtube.com/watch?feature=share&v=dQw4w9WgXcQ',
    ])('finds the YouTube video in %s', (url) => {
        expect(videoPreview(url)).toEqual({
            provider: 'youtube',
            id: 'dQw4w9WgXcQ',
            thumbnail: 'https://i.ytimg.com/vi/dQw4w9WgXcQ/hqdefault.jpg',
        });
    });

    it('finds Vimeo and refuses everything else', () => {
        expect(videoPreview('https://vimeo.com/76979871')).toEqual({
            provider: 'vimeo',
            id: '76979871',
            thumbnail: null,
        });
        expect(videoPreview('https://example.com/watch?v=dQw4w9WgXcQ')).toBeNull();
        expect(videoPreview('https://youtube.com.evil.test/watch?v=dQw4w9WgXcQ')).toBeNull();
        expect(videoPreview('')).toBeNull();
    });
});
