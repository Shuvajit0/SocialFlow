/**
 * A default for "How many posts?" from an English goal ("3 posts",
 * "five posts"). Only a suggestion for the number field, which is what the
 * server uses; null when nothing is found.
 */
const WORDS: Record<string, number> = {
    one: 1,
    two: 2,
    three: 3,
    four: 4,
    five: 5,
    six: 6,
    seven: 7,
    eight: 8,
    nine: 9,
    ten: 10,
};

export function suggestPostCount(goal: string): number | null {
    const match = goal
        .toLowerCase()
        .match(
            /\b(\d{1,2}|one|two|three|four|five|six|seven|eight|nine|ten)\s+(?:\w+\s+)?posts?\b/,
        );

    if (!match) {
        return null;
    }

    const n = /^\d+$/.test(match[1]) ? Number(match[1]) : WORDS[match[1]];

    return Number.isFinite(n) && n > 0 ? n : null;
}
