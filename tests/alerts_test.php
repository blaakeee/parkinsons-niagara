<?php
/** Checks when an alert is sent. Run it with: php tests/alerts_test.php */
if (isset($_SERVER['REQUEST_METHOD'])) { http_response_code(404); exit; }

require __DIR__ . '/../lib/alerts.php';
$failed = 0;
function check($what, $got, $want) {
    global $failed;
    $ok = $got === $want;
    if (!$ok) $failed++;
    echo ($ok ? 'ok    ' : 'FAIL  ') . $what . "\n" . ($ok ? '' : '      got  ' . json_encode($got) . "\n      want " . json_encode($want) . "\n");
}

/** Runs the check once a day, a little early or late each time, and lists the days it spoke. */
function days($good) {
    $state = null;
    $said  = [];
    for ($d = 0; $d <= 24; $d++) {
        $now = 1800000000 + $d * 86400 + ($d % 2 ? -40 : 40);
        $g   = $good($d);
        list($lines, $state) = np_alerts(['X' => ['good' => $g === null ? null : 1800000000 + $g * 86400, 'why' => 'answered 403']], $state, $now);
        foreach ($lines as $l) $said[$d] = strtok($l, "\n");
    }
    return $said;
}
$on = [0 => 'Alerts are on for X.'];
check('silent while all is well', days(function ($d) { return $d; }), $on);
check('silent for a two-day outage', days(function ($d) { return $d >= 5 && $d < 7 ? 4 : $d; }), $on);
check('after three days, weekly, then once when fixed', days(function ($d) { return $d >= 5 && $d < 20 ? 4 : $d; }),
    $on + [7 => "X hasn't loaded for 3 days.", 14 => "X hasn't loaded for 10 days.", 20 => 'X is working again.']);
check('a source that never loads', days(function ($d) { return null; }),
    $on + [3 => 'X has never loaded, after 3 days of trying.', 10 => 'X has never loaded, after 10 days of trying.',
           17 => 'X has never loaded, after 17 days of trying.', 24 => 'X has never loaded, after 24 days of trying.']);
list($l, $s) = np_alerts(['New' => ['good' => null, 'why' => '']], ['Gone' => ['seen' => 1, 'told' => 1]], 1800000000);
check('a source taken off the site is forgotten', [$l, array_keys($s)], [[], ['New']]);

echo $failed ? "\n$failed failed\n" : "\nAll passed\n";
exit($failed ? 1 : 0);
