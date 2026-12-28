<?php
/** Checks the headline reader. Run it with: php tests/feeds_test.php */
if (isset($_SERVER['REQUEST_METHOD'])) { http_response_code(404); exit; }

require __DIR__ . '/../lib/feeds.php';
$failed = 0;
function check($what, $got, $want) {
    global $failed;
    $ok = $got === $want;
    if (!$ok) $failed++;
    echo ($ok ? 'ok    ' : 'FAIL  ') . $what . "\n" . ($ok ? '' : '      got  ' . json_encode($got) . "\n      want " . json_encode($want) . "\n");
}
$feed = ['name' => 'A', 'url' => 'https://www.a.org/feed/'];
$rss  = function ($items) { return '<?xml version="1.0"?><rss version="2.0"><channel><title>A</title>' . $items . '</channel></rss>'; };
$item = function ($title, $link = 'https://a.org/x', $date = 'Wed, 23 Dec 2026 16:45:32 +0000') {
    return "<item><title>$title</title><link>$link</link><pubDate>$date</pubDate></item>";
};
$titles = function ($xml) use ($feed) { return array_column(np_feed_parse($xml, $feed), 'title'); };

check('a headline', np_feed_parse($rss($item('Hello')), $feed), [['title' => 'Hello', 'link' => 'https://a.org/x', 'date' => 1798044332, 'source' => 'A']]);
check('curly quotes, ampersands and tags', $titles($rss($item('Tom&#8217;s &amp;amp; <![CDATA[<b>Ann</b>]]>'))), ['Tom’s & Ann']);
check('a script link is left out', $titles($rss($item('Bad', 'javascript:alert(1)'))), []);
check('a link to another site is left out', $titles($rss($item('Ad', 'https://shop.example/x') . $item('Fake', 'https://nota.org/x'))), []);
check('no date is left out', $titles($rss($item('Undated', 'https://a.org/x', ''))), []);
check('a web page instead of a feed', $titles('<html><body>Down for maintenance</body></html>'), []);
check('a cut-off feed', $titles('<rss><channel><item><title>Ha'), []);
check('a feed that defines its own entities is refused', $titles('<!DOCTYPE x [<!ENTITY a "b">]>' . $rss($item('&a;'))), []);
check('also after a comment', $titles('<?xml version="1.0"?><!-- <rss> --><!DOCTYPE x [<!ENTITY a "b">]>' . '<rss><channel>' . $item('&a;') . '</channel></rss>'), []);
check('an article that mentions a DOCTYPE is fine', $titles($rss('<item><title>Hi</title><link>https://a.org/x</link><pubDate>Wed, 23 Dec 2026 16:45:32 +0000</pubDate><description><![CDATA[<!DOCTYPE html>]]></description></item>')), ['Hi']);

$cfg = require __DIR__ . '/../lib/config.php';
$canada = $cfg['news_feeds'][0]['feeds'][0];
$apda   = $cfg['news_feeds'][1]['feeds'][0];
$review = $cfg['news_feeds'][1]['feeds'][2];
$want = function ($list, $feed) { return array_values(array_filter($list, function ($t) use ($feed) { return np_feed_wanted($t, $feed); })); };
check('donation appeals are left out', $want([
    'Rowing ahead: Tom’s life with Parkinson’s', 'This holiday season, your doubled impact can bring more stability',
    'A smarter way to give before year-end', 'Speak up, swallow safely: speech and swallowing changes in Parkinson’s'], $canada),
    ['Rowing ahead: Tom’s life with Parkinson’s', 'Speak up, swallow safely: speech and swallowing changes in Parkinson’s']);
check('only the monthly review', $want(['Monthly Research Review – November 2026', 'Another post'], $review), ['Monthly Research Review – November 2026']);
check('research, not American politics', $want([
    'Questions About Living with Parkinson’s', 'New Potential Treatments for Parkinson’s Disease',
    'Prevention Before Diagnosis in Parkinson’s Disease: Platform Trials Explore a New Path to Prevention',
    'Congress Keeps Government Open but Leaves Critical Parkinson’s Community Priorities Behind',
    'American Parkinson Disease Association Convenes Leading AI and Technology Experts to Advance Parkinson’s Diagnosis, Treatment, and Care',
    'Breaking News: Parkinson’s National Advisory Council December Meeting Focuses on Opportunities to Improve Care and Services',
    'Leading National Parkinson’s Organizations Call for Paraquat Ban, Clear Timeline for EPA Action Ahead of Roundtable'], $apda),
    ['New Potential Treatments for Parkinson’s Disease', 'Prevention Before Diagnosis in Parkinson’s Disease: Platform Trials Explore a New Path to Prevention']);
check('either kind of apostrophe', np_feed_wanted('What’s New', ['only' => ["What's New"]]), true);

$wait = function ($last) {
    $key = 'feed-test-' . getmypid();
    file_put_contents(np_cache_dir() . "/$key.tried", $last);
    $got = np_feed_wait($key);
    unlink(np_cache_dir() . "/$key.tried");
    return $got;
};
check('a source that refuses us is left alone for a day', [$wait('answered 403, 0 articles read'), $wait('answered 429, 0 articles read')], [86400, 86400]);
check('one that fails, for an hour', [$wait('no answer (curl error 28), 0 articles read'), $wait('answered 503, 0 articles read'), $wait('answered 200, 0 articles read')], [3600, 3600, 3600]);
check('a working one is not held up', [$wait('answered 200, 10 articles read'), $wait('')], [60, 60]);

// Each source gets a place before any gets a second one. Uses saved headlines, so nothing is downloaded.
$now = time();
$mix = ['feeds_per_group' => 3, 'news_feeds' => [['title' => 'G', 'feeds' => []]]];
foreach (['Busy' => [1, 2, 3, 4], 'Slow' => [30], 'Old' => [400]] as $name => $days) {
    $url = "https://test.invalid/$name-" . getmypid();
    $mix['news_feeds'][0]['feeds'][] = ['name' => $name, 'url' => $url];
    np_cache_save('feed-' . md5($url), array_map(function ($d) use ($name, $now) {
        return ['title' => "$name $d", 'link' => 'https://a.org/', 'date' => $now - $d * 86400, 'source' => $name];
    }, $days));
}
check('every source gets a place, newest first', array_column(np_feeds_get($mix, $now)[0]['items'], 'title'), ['Busy 1', 'Busy 2', 'Slow 30']);
foreach ($mix['news_feeds'][0]['feeds'] as $f) @unlink(np_cache_dir() . '/feed-' . md5($f['url']) . '.json');

echo $failed ? "\n$failed failed\n" : "\nAll passed\n";
exit($failed ? 1 : 0);
