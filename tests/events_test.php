<?php
/** Checks the calendar reader. Run it with: php tests/events_test.php */
if (isset($_SERVER['REQUEST_METHOD'])) { http_response_code(404); exit; }

require __DIR__ . '/../lib/events.php';
date_default_timezone_set('America/Toronto');

$NOW = strtotime('2026-12-28 09:00');
$failed = 0;

/** The dates the site would list for these events, from $NOW on. */
function dates($events, $count = 6) {
    global $NOW;
    $ics = "BEGIN:VCALENDAR\r\n" . implode('', array_map(function ($e) {
        return "BEGIN:VEVENT\r\n" . implode("\r\n", $e) . "\r\nEND:VEVENT\r\n";
    }, $events)) . "END:VCALENDAR\r\n";
    $up = array_filter(np_events_parse_ics($ics, 'America/Toronto', $NOW), function ($e) use ($NOW) { return $e['end'] >= $NOW; });
    usort($up, function ($a, $b) { return $a['start'] <=> $b['start']; });
    return array_map(function ($e) { return date('D M j G:i', $e['start']) . ' ' . $e['title']; }, array_slice($up, 0, $count));
}
function check($what, $got, $want) {
    global $failed;
    $ok = $got === $want;
    if (!$ok) $failed++;
    echo ($ok ? 'ok    ' : 'FAIL  ') . $what . "\n";
    if (!$ok) echo '      got  ' . json_encode($got) . "\n      want " . json_encode($want) . "\n";
}
$at = function ($when, $len = 'T140000') { return ["DTSTART;TZID=America/Toronto:$when", 'DTEND;TZID=America/Toronto:' . substr($when, 0, 8) . $len]; };

check('one event', dates([array_merge($at('20270106T130000'), ['SUMMARY:Support meeting'])]), ['Wed Jan 6 13:00 Support meeting']);
check('a Monday, Wednesday, Friday class that started months ago',
    dates([array_merge($at('20260907T130000'), ['RRULE:FREQ=WEEKLY;BYDAY=MO,WE,FR', 'SUMMARY:Boxing'])], 4),
    ['Mon Dec 28 13:00 Boxing', 'Wed Dec 30 13:00 Boxing', 'Fri Jan 1 13:00 Boxing', 'Mon Jan 4 13:00 Boxing']);
check('one date cancelled, one moved',
    dates([
        array_merge($at('20260907T130000'), ['UID:x', 'RRULE:FREQ=WEEKLY;BYDAY=MO', 'EXDATE;TZID=America/Toronto:20261228T130000', 'SUMMARY:Class']),
        array_merge($at('20270105T100000', 'T110000'), ['UID:x', 'RECURRENCE-ID;TZID=America/Toronto:20270104T130000', 'SUMMARY:Class (moved)']),
    ], 2),
    ['Tue Jan 5 10:00 Class (moved)', 'Mon Jan 11 13:00 Class']);
check('one date marked cancelled instead of removed',
    dates([
        array_merge($at('20260907T130000'), ['UID:x', 'RRULE:FREQ=WEEKLY;BYDAY=MO', 'SUMMARY:Class']),
        array_merge($at('20261228T130000'), ['UID:x', 'RECURRENCE-ID;TZID=America/Toronto:20261228T130000', 'STATUS:CANCELLED', 'SUMMARY:Class']),
    ], 1), ['Mon Jan 4 13:00 Class']);
check('second Tuesday of the month', dates([array_merge($at('20260908T190000', 'T200000'), ['RRULE:FREQ=MONTHLY;BYDAY=2TU', 'SUMMARY:Meeting'])], 2),
    ['Tue Jan 12 19:00 Meeting', 'Tue Feb 9 19:00 Meeting']);
check('last Friday of the month', dates([array_merge($at('20260925T190000', 'T200000'), ['RRULE:FREQ=MONTHLY;BYDAY=-1FR', 'SUMMARY:Social'])], 2),
    ['Fri Jan 29 19:00 Social', 'Fri Feb 26 19:00 Social']);
check('stops at its end date', dates([array_merge($at('20261207T130000'), ['RRULE:FREQ=WEEKLY;UNTIL=20270105T045959Z', 'SUMMARY:Class'])]),
    ['Mon Dec 28 13:00 Class', 'Mon Jan 4 13:00 Class']);
check('stops after a number of times', dates([array_merge($at('20261214T130000'), ['RRULE:FREQ=WEEKLY;COUNT=4', 'SUMMARY:Class'])]),
    ['Mon Dec 28 13:00 Class', 'Mon Jan 4 13:00 Class']);
$spring = np_events_parse_ics("BEGIN:VEVENT\nDTSTART;TZID=America/Toronto:20270308T130000\nRRULE:FREQ=WEEKLY;COUNT=2\nSUMMARY:x\nEND:VEVENT", 'America/Toronto', $NOW);
check('1:00 stays 1:00 when the clocks change', array_map(function ($e) { return date('M j G:i', $e['start']); }, $spring), ['Mar 8 13:00', 'Mar 15 13:00']);
check('an all-day event shows for the whole day', count(np_events_parse_ics("BEGIN:VEVENT\nDTSTART;VALUE=DATE:20261228\nSUMMARY:Awareness day\nEND:VEVENT", 'America/Toronto', $NOW)), 1);
check('all-day end', date('M j G:i', np_events_parse_ics("BEGIN:VEVENT\nDTSTART;VALUE=DATE:20261228\nSUMMARY:Awareness day\nEND:VEVENT", 'America/Toronto', $NOW)[0]['end']), 'Dec 29 0:00');
check("a reminder's title doesn't replace the event's",
    dates([array_merge($at('20270106T130000'), ['SUMMARY:Meeting', 'BEGIN:VALARM', 'SUMMARY:Alarm notification', 'END:VALARM'])]), ['Wed Jan 6 13:00 Meeting']);
check('punctuation and long lines', dates([array_merge($at('20270106T130000'), ['SUMMARY:Coffee\, tea', '  \; talk'])]), ['Wed Jan 6 13:00 Coffee, tea ; talk']);
check('an unknown time zone name is read as Eastern', dates([['DTSTART;TZID="Eastern Standard Time":20270106T130000', 'SUMMARY:Meeting']]), ['Wed Jan 6 13:00 Meeting']);
check('nonsense is skipped', dates([['DTSTART:soon', 'SUMMARY:Bad'], array_merge($at('20270106T130000'), ['RRULE:FREQ=OFTEN', 'SUMMARY:Odd repeat'])]), ['Wed Jan 6 13:00 Odd repeat']);

$list = [['title' => 'Class', 'start' => 1], ['title' => 'Class', 'start' => 2], ['title' => 'Class', 'start' => 3], ['title' => 'Meeting', 'start' => 9]];
check('a frequent class leaves room for the monthly meeting', array_column(np_events_pick($list, 3), 'start'), [1, 2, 9]);

echo $failed ? "\n$failed failed\n" : "\nAll passed\n";
exit($failed ? 1 : 0);
