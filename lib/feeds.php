<?php
/**
 * Headlines from other organizations (RSS), in the groups set in config.php.
 *
 * Public function: np_feeds_get($config) -> [
 *     ['title' => 'In Canada', 'items' => [ ['title','link','date','source'], ... ]], ...
 * ]
 *
 * Only the headline, date and source are shown, and each links to the original. Fail-safe: a feed
 * that can't be read keeps its last good headlines, and the others carry on. Never throws.
 */

require_once __DIR__ . '/helpers.php';

/** Read a feed into headlines. Links that don't lead to the source's own site are left out. */
function np_feed_parse($xml, $feed) {
    if (!function_exists('simplexml_load_string')) return [];
    // A feed that defines its own entities is refused. That can only happen before the feed starts;
    // an article that merely mentions a DOCTYPE is harmless.
    if (preg_match('/^(?:\xEF\xBB\xBF)?\s*+(?:<\?.*?\?>\s*+|<!--.*?-->\s*+)*+<!DOCTYPE/si', $xml)) return [];
    $was = libxml_use_internal_errors(true);
    $doc = simplexml_load_string(ltrim($xml), 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOCDATA);
    libxml_clear_errors();
    libxml_use_internal_errors($was);
    if (!$doc || !isset($doc->channel->item)) return [];

    $home  = preg_replace('/^www\./', '', strtolower((string)parse_url($feed['url'], PHP_URL_HOST)));
    $items = [];
    foreach ($doc->channel->item as $item) {
        $title = html_entity_decode(strip_tags((string)$item->title), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $title = trim(preg_replace('/\s+/u', ' ', $title) ?? '');
        $link  = trim((string)$item->link);
        $date  = strtotime((string)$item->pubDate);
        $host  = preg_replace('/^www\./', '', strtolower((string)parse_url($link, PHP_URL_HOST)));
        if ($title === '' || !$date || $host !== $home || !preg_match('#^https?://#i', $link)) continue;
        $items[] = ['title' => $title, 'link' => $link, 'date' => $date, 'source' => $feed['name']];
    }
    return $items;
}

/** Does a headline pass the feed's "only" and "skip" words? Applied on every read, so edits work at once. */
function np_feed_wanted($title, $feed) {
    $has = function ($words) use ($title) {
        foreach ($words as $w) {
            if (mb_stripos(str_replace('’', "'", $title), $w) !== false) return true;
        }
        return false;
    };
    if (!empty($feed['only']) && !$has($feed['only'])) return false;
    return empty($feed['skip']) || !$has($feed['skip']);
}

/** Seconds to leave a source alone after its last try: a day if it refused us, an hour if it failed. */
function np_feed_wait($key) {
    $file = np_cache_dir() . '/' . $key . '.tried';
    $last = is_file($file) ? (string)@file_get_contents($file) : '';
    if (preg_match('/^answered 4\d\d/', $last)) return 86400;
    return $last === '' || preg_match('/, [1-9]\d* articles read$/', $last) ? 60 : 3600;
}

function np_feeds_get($config, $now = null) {
    $now     = $now ?? time();
    $minutes = (int)($config['cache_minutes'] ?? 60) === 0 ? 0 : (int)($config['feeds_cache_minutes'] ?? 360);
    $oldest  = $now - 86400 * (int)($config['feeds_max_age_days'] ?? 120);
    $groups  = [];
    $newest  = function ($a, $b) { return $b['date'] <=> $a['date']; };
    foreach (($config['news_feeds'] ?? []) as $group) {
        $items = [];
        $first = [];
        foreach (($group['feeds'] ?? []) as $feed) {
            $key   = 'feed-' . md5($feed['url']);
            $cache = np_cache_load($key);
            if (np_cache_is_cold($cache, $minutes) && np_may_try($key, np_feed_wait($key))) {
                $xml    = np_http_get($feed['url'], 5, $why);
                $parsed = $xml === null ? [] : np_feed_parse($xml, $feed);
                @file_put_contents(np_cache_dir() . '/' . $key . '.tried', $why . ', ' . count($parsed) . ' articles read');
                if ($parsed) {
                    np_cache_save($key, $parsed);
                    $cache = ['items' => $parsed];
                }
            }
            $mine = [];
            foreach ($cache['items'] as $it) {
                if ($it['date'] >= $oldest && $it['date'] <= $now + 86400 && np_feed_wanted($it['title'], $feed)) $mine[] = $it;
            }
            usort($mine, $newest);
            // Each source's newest headline goes in first, so a busy source can't crowd out the others.
            if ($mine) $first[] = array_shift($mine);
            $items = array_merge($items, $mine);
        }
        usort($first, $newest);
        usort($items, $newest);
        $items = array_slice(array_merge($first, $items), 0, (int)($config['feeds_per_group'] ?? 3));
        usort($items, $newest);
        if ($items) $groups[] = ['title' => $group['title'], 'items' => $items];
    }
    return $groups;
}

/** One line per feed on how the last try went, for refresh.php. */
function np_feeds_status($config) {
    $lines = [];
    foreach (($config['news_feeds'] ?? []) as $group) {
        foreach (($group['feeds'] ?? []) as $feed) {
            $file = np_cache_dir() . '/feed-' . md5($feed['url']) . '.tried';
            $last = is_file($file) ? trim((string)@file_get_contents($file)) : '';
            $lines[] = $feed['name'] . ': ' . ($last === '' ? 'not tried yet' : $last);
        }
    }
    return $lines;
}
