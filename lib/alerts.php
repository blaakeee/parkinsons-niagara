<?php
/**
 * Decides what alert.php says. It stays silent unless something has changed or still needs fixing,
 * because cPanel emails whatever it prints.
 */

require_once __DIR__ . '/helpers.php';

/** Everything the site reads from elsewhere: its name, when it last loaded, how the last try went. */
function np_alert_sources($config) {
    $list = [];
    if (trim($config['calendar_ics_url'] ?? '') !== '') $list['The events calendar'] = 'events';
    if (trim($config['news_csv_url'] ?? '') !== '')     $list['The news spreadsheet'] = 'news';
    foreach (($config['news_feeds'] ?? []) as $group) {
        foreach (($group['feeds'] ?? []) as $feed) $list[$feed['name']] = 'feed-' . md5($feed['url']);
    }
    $sources = [];
    foreach ($list as $name => $key) {
        $sources[$name] = ['good' => np_cache_load($key)['fetched_at'] ?? null, 'why' => np_last_try($key)];
    }
    return $sources;
}

/**
 * What to say today, and what to remember for tomorrow. A source is reported once it hasn't loaded
 * for three days, again each week until it's fixed, and once more when it works again.
 * $state is null on the very first run.
 */
function np_alerts($sources, $state, $now) {
    $hour  = 3600;   // cron never runs at exactly the same second, so allow an hour
    $lines = [];
    $next  = [];
    if ($state === null) {
        $lines[] = 'Alerts are on for ' . implode(', ', array_keys($sources)) . ".\n"
                 . "You'll only hear from this again if one of them hasn't loaded for three days.";
    }
    foreach ($sources as $name => $s) {
        $seen  = $state[$name]['seen'] ?? $now;
        $told  = $state[$name]['told'] ?? null;
        $since = $s['good'] ?? $seen;
        if ($now - $since >= 3 * 86400 - $hour) {
            if ($told === null || $now - $told >= 7 * 86400 - $hour) {
                $days    = (int)round(($now - $since) / 86400);
                $lines[] = "$name " . ($s['good'] ? "hasn't loaded for $days days." : "has never loaded, after $days days of trying.")
                         . ($s['why'] === '' ? '' : "\n  Last try: " . $s['why']);
                $told = $now;
            }
        } elseif ($told !== null) {
            $lines[] = "$name is working again.";
            $told = null;
        }
        $next[$name] = ['seen' => $seen, 'told' => $told];
    }
    return [$lines, $next];
}
