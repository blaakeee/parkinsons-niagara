<?php
/**
 * Events: read a public Google Calendar .ics feed into upcoming events.
 *
 * Public function: np_events_get($config) -> [
 *     'items'      => [ ['title','start','end','location','all_day'], ... ], // soonest first
 *     'fetched_at' => int|null,
 *     'stale_days' => int,
 *     'configured' => bool,
 * ]
 *
 * Only future (and currently-running) events are returned, limited to
 * events_home_count. Repeating events become one item per date. Fail-safe: errors return last good cache. Never throws.
 */

require_once __DIR__ . '/helpers.php';

/** Unfold ICS lines (RFC 5545: continuation lines start with a space/tab). */
function np_ics_unfold($raw) {
    $raw = str_replace(["\r\n", "\r"], "\n", $raw);
    return preg_replace("/\n[ \t]/", '', $raw);
}

/** Parse an ICS DTSTART/DTEND value into [unix_ts, is_all_day]. */
function np_ics_parse_dt($line, $tzid_default) {
    // Examples:
    //   DTSTART;TZID=America/Toronto:20261118T130000
    //   DTSTART:20261118T180000Z
    //   DTSTART;VALUE=DATE:20261118   (all-day)
    $all_day = stripos($line, 'VALUE=DATE') !== false
               && stripos($line, 'VALUE=DATE-TIME') === false;

    $tzid = $tzid_default;
    if (preg_match('/TZID=([^:;]+)/i', $line, $m)) {
        $tzid = trim($m[1], " \"");
    }
    // Some calendar apps use their own zone names. Read those as the site's zone, not as an error.
    if (!in_array($tzid, DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true)) {
        $tzid = $tzid_default;
    }

    $colon = strrpos($line, ':');
    if ($colon === false) return [null, $all_day];
    $val = trim(substr($line, $colon + 1));

    try {
        if (preg_match('/^\d{8}$/', $val)) {
            // all-day date
            $dt = DateTime::createFromFormat('Ymd', $val, new DateTimeZone($tzid ?: 'UTC'));
            if ($dt) $dt->setTime(0, 0, 0);
        } elseif (substr($val, -1) === 'Z') {
            $dt = new DateTime($val, new DateTimeZone('UTC'));
        } else {
            $dt = DateTime::createFromFormat('Ymd\THis', $val, new DateTimeZone($tzid ?: 'UTC'));
        }
        if (!$dt) return [null, $all_day];
        return [$dt->getTimestamp(), $all_day];
    } catch (Exception $e) {
        return [null, $all_day];
    }
}

/** Unescape ICS text values (\, \; \n). */
function np_ics_text($line) {
    $colon = strpos($line, ':');
    $val = $colon === false ? '' : substr($line, $colon + 1);
    $val = strtr($val, ['\\\\' => '\\', '\\n' => ' ', '\\N' => ' ', '\\,' => ',', '\\;' => ';']);
    return trim($val);
}

/** How far ahead repeating events are worked out, and the most dates kept for one event. */
const NP_REPEAT_DAYS = 400;
const NP_REPEAT_MAX  = 80;

/**
 * Does a date fit a repeat rule? $day and $first are midnights in the event's own time zone.
 * Covers everything Google Calendar's own repeat menu can make.
 */
function np_repeat_matches($rule, $day, $first) {
    static $names = ['SU', 'MO', 'TU', 'WE', 'TH', 'FR', 'SA'];
    $every  = max(1, (int)($rule['INTERVAL'] ?? 1));
    $name   = $names[(int)$day->format('w')];
    $dom    = (int)$day->format('j');
    $last   = (int)$day->format('t');
    $months = ((int)$day->format('Y') - (int)$first->format('Y')) * 12
            + (int)$day->format('n') - (int)$first->format('n');
    $byday  = isset($rule['BYDAY']) ? explode(',', $rule['BYDAY']) : [];

    // "MO" is any Monday, "2MO" the second one in the month, "-1MO" the last one.
    $fits_weekday = function () use ($byday, $name, $dom, $last) {
        foreach ($byday as $d) {
            if (!preg_match('/^([+-]?\d+)?([A-Z]{2})$/', trim($d), $m) || $m[2] !== $name) continue;
            $nth = (int)($m[1] ?? 0);
            if ($nth === 0
                || ($nth > 0 && intdiv($dom - 1, 7) + 1 === $nth)
                || ($nth < 0 && intdiv($last - $dom, 7) + 1 === -$nth)) return true;
        }
        return false;
    };
    $fits_day_of_month = function () use ($rule, $byday, $fits_weekday, $dom, $last, $first) {
        if ($byday) return $fits_weekday();
        if (!isset($rule['BYMONTHDAY'])) return $dom === (int)$first->format('j');
        foreach (explode(',', $rule['BYMONTHDAY']) as $d) {
            if ((int)$d === $dom || (int)$d === $dom - $last - 1) return true;
        }
        return false;
    };

    switch ($rule['FREQ'] ?? '') {
        case 'DAILY':
            return $first->diff($day)->days % $every === 0 && (!$byday || $fits_weekday());
        case 'WEEKLY':
            // Count whole weeks from the start of the first one, so "every 2 weeks" stays in step.
            $starts = array_search($rule['WKST'] ?? 'MO', $names, true);
            $into   = ((int)$first->format('w') - (int)$starts + 7) % 7;
            if (intdiv($first->diff($day)->days + $into, 7) % $every !== 0) return false;
            return $byday ? $fits_weekday() : $day->format('w') === $first->format('w');
        case 'MONTHLY':
            return $months % $every === 0 && $fits_day_of_month();
        case 'YEARLY':
            $in = isset($rule['BYMONTH']) ? array_map('intval', explode(',', $rule['BYMONTH'])) : [(int)$first->format('n')];
            return ((int)$day->format('Y') - (int)$first->format('Y')) % $every === 0
                && in_array((int)$day->format('n'), $in, true) && $fits_day_of_month();
    }
    return false;
}

/** The start times of a repeating event, from about yesterday to NP_REPEAT_DAYS ahead. */
function np_repeat_starts($rule_text, $start, $length, $tzid, $now) {
    $rule = [];
    foreach (explode(';', strtoupper($rule_text)) as $part) {
        $kv = explode('=', $part, 2);
        if (count($kv) === 2) $rule[trim($kv[0])] = trim($kv[1]);
    }

    $tz    = new DateTimeZone($tzid);
    $at    = (new DateTimeImmutable('@' . $start))->setTimezone($tz);
    $first = $at->setTime(0, 0, 0);
    $until = PHP_INT_MAX;
    if (isset($rule['UNTIL'])) {
        list($u, $whole_day) = np_ics_parse_dt((strlen($rule['UNTIL']) === 8 ? 'X;VALUE=DATE:' : 'X:') . $rule['UNTIL'], $tzid);
        if ($u !== null) $until = $whole_day ? $u + 86399 : $u;
    }
    $left = isset($rule['COUNT']) ? (int)$rule['COUNT'] : PHP_INT_MAX;
    $from = $now - 86400 - $length;
    $to   = min($until, $now + NP_REPEAT_DAYS * 86400);

    $day = $first;
    $starts = [];
    // The first date always counts, even when the rule wouldn't pick it.
    for ($n = 0; $left > 0 && count($starts) < NP_REPEAT_MAX && $n < 20000; $n++, $day = $day->modify('+1 day')) {
        // Set the clock time on each date, so 1:00 stays 1:00 when the clocks change.
        $ts = $day->setTime((int)$at->format('G'), (int)$at->format('i'), (int)$at->format('s'))->getTimestamp();
        if ($ts > $to) break;
        if ($n > 0 && $left === PHP_INT_MAX && $ts < $from) continue;
        if ($n > 0 && !np_repeat_matches($rule, $day, $first)) continue;
        if ($left !== PHP_INT_MAX) $left--;
        if ($ts >= $from) $starts[] = $ts;
    }
    return $starts;
}

/**
 * Every event in the feed, with repeating ones turned into one entry per date.
 * $now is only passed by the tests.
 */
function np_events_parse_ics($ics, $tz_default, $now = null) {
    $now   = $now ?? time();
    $lines = explode("\n", np_ics_unfold($ics));

    $raw = [];
    $cur = null;
    $inside = 0; // depth of parts nested in an event, such as reminders, which have titles of their own
    foreach ($lines as $line) {
        $line = rtrim($line);
        if ($line === 'BEGIN:VEVENT') {
            $cur = ['title' => '', 'start' => null, 'end' => null, 'location' => '', 'all_day' => false,
                    'uid' => '', 'rule' => '', 'skip' => [], 'replaces' => null, 'cancelled' => false, 'tz' => $tz_default];
            $inside = 0;
            continue;
        }
        if ($cur === null) continue;
        if ($line === 'END:VEVENT') {
            if ($cur['start'] !== null) $raw[] = $cur;
            $cur = null;
            continue;
        }
        if (strpos($line, 'BEGIN:') === 0) { $inside++; continue; }
        if (strpos($line, 'END:') === 0)   { $inside--; continue; }
        if ($inside > 0) continue;

        switch (strtoupper(strtok($line, ':;'))) {
            case 'SUMMARY':  $cur['title'] = np_ics_text($line); break;
            case 'LOCATION': $cur['location'] = np_ics_text($line); break;
            case 'UID':      $cur['uid'] = np_ics_text($line); break;
            case 'RRULE':    $cur['rule'] = np_ics_text($line); break;
            case 'STATUS':   $cur['cancelled'] = strtoupper(np_ics_text($line)) === 'CANCELLED'; break;
            case 'DTEND':    list($cur['end'], ) = np_ics_parse_dt($line, $tz_default); break;
            case 'DTSTART':
                list($cur['start'], $cur['all_day']) = np_ics_parse_dt($line, $tz_default);
                if (preg_match('/TZID=([^:;]+)/i', $line, $m)
                    && in_array(trim($m[1], " \""), DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true)) {
                    $cur['tz'] = trim($m[1], " \"");
                }
                break;
            case 'RECURRENCE-ID': // one date of a repeating event, moved or cancelled
                list($cur['replaces'], ) = np_ics_parse_dt($line, $tz_default);
                break;
            case 'EXDATE': // dates taken out of a repeating event
                $colon = strrpos($line, ':');
                foreach (explode(',', substr($line, $colon + 1)) as $d) {
                    list($ts, ) = np_ics_parse_dt(substr($line, 0, $colon + 1) . $d, $tz_default);
                    if ($ts !== null) $cur['skip'][] = $ts;
                }
                break;
        }
    }

    $replaced = [];
    foreach ($raw as $e) {
        if ($e['replaces'] !== null) $replaced[$e['uid']][$e['replaces']] = true;
    }

    $events = [];
    foreach ($raw as $e) {
        if ($e['cancelled'] || $e['title'] === '') continue;
        $length = $e['end'] !== null ? max(0, $e['end'] - $e['start']) : ($e['all_day'] ? 86400 : 0);
        $starts = $e['rule'] !== '' ? np_repeat_starts($e['rule'], $e['start'], $length, $e['tz'], $now) : [$e['start']];
        foreach ($starts as $ts) {
            if (in_array($ts, $e['skip'], true)) continue;
            if ($e['replaces'] === null && isset($replaced[$e['uid']][$ts])) continue;
            $events[] = ['title' => $e['title'], 'start' => $ts, 'end' => $ts + $length,
                         'location' => $e['location'], 'all_day' => $e['all_day']];
        }
    }
    return $events;
}

/**
 * The few events for the home page, soonest first. Each different event gets a place before any
 * event gets a second one, so a class three times a week doesn't push out the monthly meeting.
 */
function np_events_pick($upcoming, $count) {
    $first = $again = $seen = [];
    foreach ($upcoming as $e) {
        if (isset($seen[$e['title']])) { $again[] = $e; continue; }
        $seen[$e['title']] = true;
        $first[] = $e;
    }
    $picked = array_slice(array_merge($first, $again), 0, $count);
    usort($picked, function ($a, $b) { return ($a['start'] ?? 0) <=> ($b['start'] ?? 0); });
    return $picked;
}

function np_events_get($config) {
    $url   = trim($config['calendar_ics_url'] ?? '');
    $stale = (int)($config['stale_after_days'] ?? 7);
    $count = max(1, (int)($config['events_home_count'] ?? 3));
    $tz    = $config['timezone'] ?? 'America/Toronto';
    $key   = 'events';

    $cache = np_cache_load($key);

    $finish = function ($items, $fetched_at, $configured) use ($stale, $count) {
        // Filter to upcoming (end in future, or start in future), soonest first.
        $now = time();
        $up = array_filter($items, function ($e) use ($now) {
            $endish = $e['end'] ?? $e['start'];
            return ($endish ?? 0) >= $now - 3600; // small grace so in-progress events show
        });
        usort($up, function ($a, $b) { return ($a['start'] ?? 0) <=> ($b['start'] ?? 0); });
        return [
            'items'      => np_events_pick($up, $count),
            'fetched_at' => $fetched_at,
            'stale_days' => $stale,
            'configured' => $configured,
        ];
    };

    if ($url === '') {
        return $finish($cache['items'] ?? [], $cache['fetched_at'] ?? null, false);
    }

    if (np_cache_is_cold($cache, (int)($config['cache_minutes'] ?? 60)) && np_may_try($key)) {
        $ics = np_http_get($url, 8, $why);
        np_note_try($key, $why);
        if ($ics !== null && stripos($ics, 'BEGIN:VCALENDAR') !== false) {
            $parsed = np_events_parse_ics($ics, $tz);
            // Store ALL parsed events (not just upcoming) so the cache stays
            // useful as time passes; filtering to upcoming happens on read.
            np_cache_save($key, $parsed);
            $cache = ['items' => $parsed, 'fetched_at' => time()];
        }
    }

    return $finish($cache['items'] ?? [], $cache['fetched_at'] ?? null, true);
}
