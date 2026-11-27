import { fuzzyMatch, fuzzyToken } from '@/components/palette/fuzzy';

describe('@/components/palette/fuzzy.ts', function () {
    it('matches everything for an empty query', function () {
        expect(fuzzyMatch('', 'Console')).toEqual({ score: 0, indices: [] });
    });

    it('is case insensitive and reports the matched positions', function () {
        expect(fuzzyToken('CON', 'Console')).toMatchObject({ indices: [0, 1, 2] });
    });

    it('returns null when the letters are not all present in order', function () {
        expect(fuzzyToken('xyz', 'Console')).toBeNull();
        expect(fuzzyToken('nc', 'Console')).toBeNull();
    });

    it('ranks substring matches above scattered ones', function () {
        const substring = fuzzyToken('set', 'Settings')!;
        const scattered = fuzzyToken('sgs', 'Settings')!;
        expect(substring.score).toBeGreaterThan(scattered.score);
    });

    it('ranks a match at the start of the text above one in the middle', function () {
        expect(fuzzyToken('ser', 'Server Console')!.score).toBeGreaterThan(fuzzyToken('ole', 'Server Console')!.score);
    });

    it('prefers a word start to an earlier match inside a word', function () {
        expect(fuzzyToken('log', 'Backlog logs')).toMatchObject({ indices: [8, 9, 10] });
    });

    it('needs every word of a multi word query to match', function () {
        expect(fuzzyMatch('server set', 'Server Settings')).not.toBeNull();
        expect(fuzzyMatch('server zzz', 'Server Settings')).toBeNull();
    });

    it('does not scatter match inside the extra text', function () {
        expect(fuzzyMatch('sur', 'Creative Build', 'node 1 play.joytree.site:25562')).toBeNull();
        expect(fuzzyMatch('joytree', 'Creative Build', 'node 1 play.joytree.site:25562')).not.toBeNull();
    });

    it('falls back to the extra searchable text at a lower weight', function () {
        const viaTitle = fuzzyMatch('restart', 'Restart server', 'reboot')!;
        const viaExtra = fuzzyMatch('reboot', 'Restart server', 'reboot')!;
        expect(viaExtra).not.toBeNull();
        expect(viaTitle.score).toBeGreaterThan(viaExtra.score);
    });
});
