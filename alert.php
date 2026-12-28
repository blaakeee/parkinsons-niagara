<?php
/**
 * Emails you when something the site reads from elsewhere stops loading: the calendar or a news source.
 *
 * Run it once a day from cPanel -> "Cron Jobs", with your address in "Cron Email" on that page:
 *     /usr/local/bin/php -q /home/USERNAME/parkinsonsniagara.ca/alert.php
 * cPanel emails whatever this prints, and it prints nothing when all is well. The first run always
 * sends a short message, so you know the emails arrive.
 */

@ini_set('display_errors', '0');
if (isset($_SERVER['REQUEST_METHOD'])) {   // not for web visitors
    http_response_code(404);
    exit;
}

$cfg = require __DIR__ . '/lib/config.php';
require_once __DIR__ . '/lib/news.php';
require_once __DIR__ . '/lib/events.php';
require_once __DIR__ . '/lib/feeds.php';
require_once __DIR__ . '/lib/alerts.php';
@date_default_timezone_set($cfg['timezone'] ?? 'America/Toronto');

try {
    np_news_get($cfg);
    np_events_get($cfg);
    np_feeds_get($cfg);

    $file  = np_cache_dir() . '/alerts.json';
    $state = is_file($file) ? json_decode((string)@file_get_contents($file), true) : null;
    list($lines, $next) = np_alerts(np_alert_sources($cfg), is_array($state) ? $state : null, time());
    if (@file_put_contents($file, json_encode($next), LOCK_EX) === false) {
        $lines[] = "The site can't save files in its cache folder, so news and events can't update either.";
    }
    if ($lines) {
        echo "parkinsonsniagara.ca\n\n" . implode("\n\n", $lines) . "\n\n"
           . "When something doesn't load, visitors see the last good copy, or nothing from that source.\n";
    }
} catch (Throwable $ex) {
    echo "parkinsonsniagara.ca: the daily check itself failed: " . $ex->getMessage() . "\n";
}
