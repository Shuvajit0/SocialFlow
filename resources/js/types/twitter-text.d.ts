// Deep import of twitter-text's ESM parseTweet (the package's ESM index only
// has a default export, which @types/twitter-text does not describe).
declare module 'twitter-text/dist/esm/parseTweet' {
    import type { ParsedTweet } from 'twitter-text';

    export default function parseTweet(text: string): ParsedTweet;
}

declare module 'twitter-text/dist/esm/extractUrlsWithIndices' {
    import type { UrlWithIndices } from 'twitter-text';

    export default function extractUrlsWithIndices(
        text: string,
        options?: { extractUrlsWithoutProtocol?: boolean },
    ): UrlWithIndices[];
}
