// Checks tests/Fixtures/x-text-length.json against the twitter-text package
// the composer uses. The same fixture is checked against the PHP port
// (App\Services\Social\Text\XTextLength) in PostValidationTest.
// Run: npm run test:x-text
const { parseTweet } = require('twitter-text');
const cases = require('../tests/Fixtures/x-text-length.json');

let failed = 0;

for (const { name, text, weighted } of cases) {
    const actual = parseTweet(text).weightedLength;

    if (actual !== weighted) {
        failed++;
        console.error(
            `✗ ${name}: expected ${weighted}, twitter-text says ${actual}`,
        );
    }
}

console.log(
    `${cases.length - failed}/${cases.length} X text length cases match twitter-text.`,
);
process.exit(failed === 0 ? 0 : 1);
