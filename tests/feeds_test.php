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
$davis  = $cfg['news_feeds'][1]['feeds'][0];
$want = function ($list, $feed) { return array_values(array_filter($list, function ($t) use ($feed) { return np_feed_wanted($t, $feed); })); };
check('donation appeals are left out', $want([
    'Rowing ahead: Tom’s life with Parkinson’s', 'This holiday season, your doubled impact can bring more stability',
    'A smarter way to give before year-end', 'Speak up, swallow safely: speech and swallowing changes in Parkinson’s'], $canada),
    ['Rowing ahead: Tom’s life with Parkinson’s', 'Speak up, swallow safely: speech and swallowing changes in Parkinson’s']);
check('only the monthly roundup, with either kind of apostrophe', $want([
    'What’s New in Parkinson’s: November 2026', "What's New in Parkinson's: October 2026", 'October 2026 Care Partner Meetup'], $davis),
    ['What’s New in Parkinson’s: November 2026', "What's New in Parkinson's: October 2026"]);

echo $failed ? "\n$failed failed\n" : "\nAll passed\n";
exit($failed ? 1 : 0);
