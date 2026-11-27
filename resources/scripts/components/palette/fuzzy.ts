export interface FuzzyResult {
    score: number;
    /** Positions in the text that matched, used to highlight the result. */
    indices: number[];
}

const isBoundary = (text: string, i: number) => i === 0 || /[\s/_.\-:]/.test(text[i - 1]);

/**
 * Matches one search token against some text. A plain substring match always beats a scattered (subsequence)
 * match, and matches at the start of the text or of a word beat matches in the middle.
 */
export const fuzzyToken = (token: string, text: string, scatter = true): FuzzyResult | null => {
    const q = token.toLowerCase();
    const t = text.toLowerCase();
    if (!q) return { score: 0, indices: [] };

    const at = t.indexOf(q);
    if (at >= 0) {
        // prefer an occurrence that starts a word
        let best = at;
        for (let i = at; i >= 0 && i < t.length; i = t.indexOf(q, i + 1)) {
            if (isBoundary(t, i)) {
                best = i;
                break;
            }
        }
        const score = 1000 - best * 2 - (t.length - q.length) + (best === 0 ? 300 : isBoundary(t, best) ? 150 : 0);
        return { score, indices: Array.from({ length: q.length }, (_, k) => best + k) };
    }

    // subsequence match (letters in order but not next to each other)
    if (!scatter) return null;
    const indices: number[] = [];
    let score = 0;
    let from = 0;
    let previous = -2;
    for (const ch of q) {
        const found = t.indexOf(ch, from);
        if (found < 0) return null;
        indices.push(found);
        score += 10 + (found === previous + 1 ? 15 : 0) + (isBoundary(t, found) ? 12 : 0) - Math.min(found - from, 8);
        previous = found;
        from = found + 1;
    }

    return { score: Math.min(score, 500), indices };
};

/**
 * Matches a whole query (several words are allowed) against a title and some extra searchable text. Every word must
 * match something. Title matches count more than matches in the extra text.
 */
export const fuzzyMatch = (query: string, title: string, extra = ''): FuzzyResult | null => {
    const tokens = query.trim().split(/\s+/).filter(Boolean);
    if (tokens.length === 0) return { score: 0, indices: [] };

    let total = 0;
    const indices = new Set<number>();
    for (const token of tokens) {
        const inTitle = fuzzyToken(token, title);
        if (inTitle) {
            total += inTitle.score;
            inTitle.indices.forEach((i) => indices.add(i));
            continue;
        }
        // extra text is hidden from the user, so only an exact substring may match there (no scattered letters)
        const inExtra = extra ? fuzzyToken(token, extra, false) : null;
        if (!inExtra) return null;
        total += Math.floor(inExtra.score / 3);
    }

    return { score: total, indices: Array.from(indices).sort((a, b) => a - b) };
};
