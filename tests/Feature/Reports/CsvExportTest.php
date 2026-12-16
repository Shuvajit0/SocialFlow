<?php

use App\Enums\PostStatus;
use App\Enums\SocialProvider;
use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Services\Reports\CsvSafe;
use App\Services\Reports\PostCsvExporter;
use Carbon\CarbonImmutable;

beforeEach(function () {
    // 12:00 in Dhaka (UTC+6).
    $this->travelTo(CarbonImmutable::parse('2027-03-10 06:00:00', 'UTC'));

    $this->owner = User::factory()->withWorkspace()->create(['timezone' => 'Asia/Dhaka']);
    $this->workspace = $this->owner->currentWorkspace;
    $this->facebook = channelIn($this->workspace, SocialProvider::Facebook, ['name' => 'Dhaka Bakes']);
    $this->linkedin = channelIn($this->workspace, SocialProvider::LinkedIn, ['name' => '=HYPERLINK("http://evil")']);
});

function csvPost($channel, string $publishedAt, string $content, array $counters, PostStatus $status = PostStatus::Published)
{
    $target = publishedTarget($channel, $publishedAt, $status, ['content' => $content]);
    snapshotOf($target, $counters, CarbonImmutable::parse($publishedAt)->addHour());

    return $target;
}

/**
 * @return array{raw: string, rows: array<int, array<int, string>>}
 */
function downloadCsv(User $user, array $query = []): array
{
    $response = test()->actingAs($user)->get(route('reports.export.csv', $query));
    $response->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
    expect($response->headers->get('Content-Disposition'))->toContain('attachment')->toContain('.csv');

    $raw = $response->streamedContent();
    $stream = fopen('php://memory', 'r+');
    fwrite($stream, substr($raw, 3));
    rewind($stream);
    $rows = [];

    while (($row = fgetcsv($stream, escape: '')) !== false) {
        $rows[] = $row;
    }

    return ['raw' => $raw, 'rows' => $rows];
}

it('starts with a UTF-8 BOM and a header row, and keeps Bangla intact', function () {
    csvPost($this->facebook, '2027-03-09 04:00', 'আমাদের নতুন কেক ক্ষীর', ['reach' => 1000, 'impressions' => 1500, 'likes' => 40, 'comments' => 5, 'shares' => 5]);

    ['raw' => $raw, 'rows' => $rows] = downloadCsv($this->owner, ['range' => 7]);

    expect(substr($raw, 0, 3))->toBe("\xEF\xBB\xBF")
        ->and($rows[0])->toBe(PostCsvExporter::HEADER)
        ->and($rows)->toHaveCount(2)
        ->and($rows[1])->toBe(['2027-03-09 10:00', 'Dhaka Bakes', 'Facebook', 'আমাদের নতুন কেক ক্ষীর', '1000', '1500', '50', '5.00%', $rows[1][8]])
        ->and($rows[1][8])->toStartWith('https://');
});

it('neutralises cells that a spreadsheet would run as a formula', function () {
    csvPost($this->linkedin, '2027-03-09 04:00', '=SUM(A1:A9)', ['reach' => 10]);
    csvPost($this->facebook, '2027-03-09 05:00', '+880 call us', ['reach' => 10]);
    csvPost($this->facebook, '2027-03-09 06:00', '-2 days left', ['reach' => 10]);
    csvPost($this->facebook, '2027-03-09 07:00', '@everyone hello', ['reach' => 10]);
    csvPost($this->facebook, '2027-03-09 08:00', 'Plain text = fine', ['reach' => 0]);

    $rows = downloadCsv($this->owner, ['range' => 7])['rows'];
    $content = array_column(array_slice($rows, 1), 3);

    expect($content)->toBe(["'=SUM(A1:A9)", "'+880 call us", "'-2 days left", "'@everyone hello", 'Plain text = fine'])
        ->and($rows[1][1])->toBe("'=HYPERLINK(\"http://evil\")")
        // Numbers stay numbers; no reach = empty rate, not 0%.
        ->and($rows[5][4])->toBe('0')
        ->and($rows[5][7])->toBe('');

    expect(CsvSafe::cell("\tcmd"))->toBe("'\tcmd")
        ->and(CsvSafe::cell(null))->toBe('')
        ->and(CsvSafe::cell('a=b'))->toBe('a=b');
});

it('writes dates in the user\'s timezone', function () {
    // 20:30 UTC on the 8th = 02:30 on the 9th in Dhaka.
    csvPost($this->facebook, '2027-03-08 20:30', 'Late night', ['reach' => 10]);

    expect(downloadCsv($this->owner, ['range' => 7])['rows'][1][0])->toBe('2027-03-09 02:30');

    $this->owner->update(['timezone' => 'America/New_York']);
    expect(downloadCsv($this->owner->fresh(), ['range' => 7])['rows'][1][0])->toBe('2027-03-08 15:30');
});

it('follows the dashboard filters and never lists drafts', function () {
    csvPost($this->facebook, '2027-03-09 04:00', 'On Facebook', ['reach' => 10]);
    csvPost($this->linkedin, '2027-03-09 05:00', 'On LinkedIn', ['reach' => 10]);
    csvPost($this->facebook, '2027-02-01 05:00', 'Too old for 7 days', ['reach' => 10]);
    csvPost($this->facebook, '2027-03-09 06:00', 'A draft', ['reach' => 10], PostStatus::Draft);

    $all = array_column(array_slice(downloadCsv($this->owner, ['range' => 7])['rows'], 1), 3);
    $facebook = array_column(array_slice(downloadCsv($this->owner, ['range' => 7, 'channel' => $this->facebook->id])['rows'], 1), 3);

    expect($all)->toBe(['On Facebook', 'On LinkedIn'])
        ->and($facebook)->toBe(['On Facebook']);
});

it('gives a client the same rows (no drafts) and keeps other workspaces out', function () {
    // Before any request sets a current workspace (it would own new rows).
    $other = User::factory()->withWorkspace()->create();
    $foreign = channelIn($other->currentWorkspace);

    csvPost($this->facebook, '2027-03-09 04:00', 'Published', ['reach' => 10]);
    csvPost($this->facebook, '2027-03-09 05:00', 'Secret draft', ['reach' => 10], PostStatus::Draft);
    $client = memberOf($this->workspace, WorkspaceRole::Client);

    expect(array_column(array_slice(downloadCsv($client, ['range' => 7])['rows'], 1), 3))->toBe(['Published']);

    $this->actingAs($this->owner)->get(route('reports.export.csv', ['channel' => $foreign->id]))->assertNotFound();
    $this->actingAs($this->owner)->get(route('reports.export.csv', ['range' => 12]))->assertSessionHasErrors('range');
    // The other workspace's own export doesn't contain our posts.
    expect(downloadCsv($other, ['range' => 7])['rows'])->toHaveCount(1);
});

it('streams in chunks without loading every post at once', function () {
    foreach (range(1, PostCsvExporter::CHUNK + 3) as $i) {
        publishedTarget($this->facebook, CarbonImmutable::parse('2027-03-09 04:00')->addSeconds($i));
    }

    $rows = downloadCsv($this->owner, ['range' => 7])['rows'];

    expect($rows)->toHaveCount(PostCsvExporter::CHUNK + 4)
        ->and($rows[1][0] <= $rows[count($rows) - 1][0])->toBeTrue();
});
