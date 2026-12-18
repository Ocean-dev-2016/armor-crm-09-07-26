<?php
/**
 * TEMPORARY diagnostic — catches slow MySQL queries (read-only, changes no data).
 * Open: /query_catcher.php?key=ArmorCRM_QueryCatch_2026
 * Samples SHOW FULL PROCESSLIST every second for ~100s, then lists queries seen.
 * DELETE THIS FILE after diagnosis.
 */
if ((isset($_GET['key']) ? $_GET['key'] : '') !== 'ArmorCRM_QueryCatch_2026') {
    http_response_code(403);
    exit('Forbidden');
}
require_once __DIR__ . '/include/app.config.loader.php';
$c = armor_get_app_config();

$db = null;
foreach ((isset($c['db_ports']) ? $c['db_ports'] : array(3306)) as $port) {
    $db = @mysqli_connect(isset($c['db_host']) ? $c['db_host'] : 'localhost', $c['db_user'], $c['db_pass'], $c['db_name'], $port);
    if ($db) {
        break;
    }
}
if (!$db) {
    exit('DB connect failed');
}

$seconds = max(10, min(110, (int) (isset($_GET['sec']) ? $_GET['sec'] : 100)));
@set_time_limit($seconds + 20);
$myId = (int) mysqli_thread_id($db);
$seen = array();
$end = time() + $seconds;

while (time() < $end) {
    $res = @mysqli_query($db, 'SHOW FULL PROCESSLIST');
    if ($res) {
        while ($r = mysqli_fetch_assoc($res)) {
            if ((int) $r['Id'] === $myId || $r['Command'] === 'Sleep' || empty($r['Info'])) {
                continue;
            }
            $sql = preg_replace('/\s+/', ' ', trim($r['Info']));
            $norm = preg_replace(array("/'[^']*'/", '/\b\d+\b/'), array("'?'", '?'), $sql);
            $k = md5($norm);
            $host = preg_replace('/:\d+$/', '', (string) $r['Host']);
            if (!isset($seen[$k])) {
                $seen[$k] = array('sql' => $sql, 'max_time' => 0, 'hits' => 0, 'hosts' => array(), 'states' => array(), 'db' => $r['db']);
            }
            $seen[$k]['hits']++;
            $seen[$k]['max_time'] = max($seen[$k]['max_time'], (int) $r['Time']);
            $seen[$k]['hosts'][$host] = true;
            $seen[$k]['states'][(string) $r['State']] = true;
        }
        mysqli_free_result($res);
    }
    sleep(1);
}

uasort($seen, function ($a, $b) {
    if ($a['max_time'] != $b['max_time']) { return $b['max_time'] - $a['max_time']; } return $b['hits'] - $a['hits'];
});
header('Content-Type: text/html; charset=utf-8');
echo '<h3>Queries seen in ' . $seconds . 's (' . date('H:i:s') . ')</h3>';
if (!$seen) {
    echo '<p>No running queries caught. Open again while a spike is happening.</p>';
}
echo '<table border="1" cellpadding="5" style="border-collapse:collapse;font:12px monospace">';
echo '<tr><th>Max sec</th><th>Times seen</th><th>Host</th><th>DB</th><th>State</th><th>Query</th></tr>';
foreach ($seen as $s) {
    echo '<tr><td>' . $s['max_time'] . '</td><td>' . $s['hits'] . '</td><td>'
        . htmlspecialchars(implode(', ', array_keys($s['hosts']))) . '</td><td>'
        . htmlspecialchars((string) $s['db']) . '</td><td>'
        . htmlspecialchars(implode(', ', array_keys($s['states']))) . '</td><td>'
        . htmlspecialchars(substr($s['sql'], 0, 1500)) . '</td></tr>';
}
echo '</table>';
