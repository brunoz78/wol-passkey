<?php

/* Fälliger Zeitplan für die laufende Minute; kurz vor dem Minutenwechsel wird gewartet. */
function due_schedule() {
    $left = 60 - (int)date('s');
    if ($left < 15) {
        sleep($left);
    }
    $now = new DateTime('now', new DateTimeZone('Europe/Zurich')); // wie in write_config()
    return [['time' => $now->format('H:i'), 'days' => [(int)$now->format('N')]]];
}

function run_cron() {
    [$code, $out] = php_run(['cron.php']);
    same([0, ''], [$code, $out], 'cron.php meldet einen Fehler');
}

test('fälliger Zeitplan weckt genau einmal', function () {
    write_data('devices-data', ['PC' => ['mac' => TEST_MAC, 'ip' => '', 'schedules' => due_schedule()]]);
    run_cron();
    same(bin2hex(magic_packet(TEST_MAC)), bin2hex((string)udp_receive(2)), 'Magic Packet');
    run_cron();
    same(['wake'], log_types(), 'Verlauf');
});

test('ein bereits laufendes Gerät wird nicht geweckt', function () {
    write_data('devices-data', ['PC' => ['mac' => TEST_MAC, 'ip' => '127.0.0.1', 'schedules' => due_schedule()]]);
    run_cron();
    same([], log_types(), 'Verlauf');
    same(true, read_data('status-data')['devices']['PC']['online'], 'Status');
});

test('Wechsel auf online landet im Verlauf, gelöschte Geräte verschwinden', function () {
    $old = ['online' => false, 'since' => time() - 900, 'exact' => true, 'checked' => time() - 60];
    write_data('devices-data', ['PC' => ['mac' => TEST_MAC, 'ip' => '127.0.0.1', 'schedules' => []]]);
    write_data('status-data', ['devices' => ['PC' => $old, 'Weg' => $old]]);
    run_cron();
    same(['online'], log_types(), 'Verlauf');
    same(['PC'], array_keys(read_data('status-data')['devices']), 'Statusliste');
});

test('cron.php ist über den Browser gesperrt', function () {
    same(403, (new Browser())->get('cron.php')->status, 'Status');
});

/* Stellt nach, dass ein Gerät vor $ago Sekunden geweckt wurde, und meldet dann $online. */
function wake_outcome($ago, $online, $before = false) {
    write_data('log-data', ['entries' => []]);
    write_data('status-data', [
        'devices' => $before === null ? [] : ['PC' => ['online' => $before, 'since' => time() - 9000, 'exact' => true, 'checked' => time() - 5]],
        'wakes'   => ['PC' => ['t' => time() - $ago, 'schedule' => '07:30']],
    ]);
    app_eval('require "auth/config.php"; require "auth/status.php"; status_record("PC", $in);', $online);
    return [log_types(), isset(read_data('status-data')['wakes']['PC'])];
}

test('Verlauf hält fest, ob das Aufwecken gewirkt hat', function () {
    same([['wake_ok'], false], wake_outcome(120, true), 'Erfolg');
    same(['device' => 'PC', 'schedule' => '07:30', 'minutes' => 2], read_data('log-data')['entries'][0]['p'], 'Angaben zum Erfolg');
    shows(logged_in_browser()->get('log.php?f=wake'), 'log.wake_ok', 'PC');
    same([[], true], wake_outcome(300, false), 'Innerhalb der Frist wird weiter gewartet');
    same([['wake_timeout'], false], wake_outcome(660, false), 'Ausgeblieben');
    shows(logged_in_browser()->get('log.php?f=wake'), 'log.wake_timeout', 'PC');
});

test('unklarer Ausgang wird nicht als Erfolg oder Misserfolg gemeldet', function () {
    same([[], false], wake_outcome(60, true, true), 'Gerät lief schon vorher');
    same([[], false], wake_outcome(60, true, null), 'Zustand vorher unbekannt');
    same([['online'], false], wake_outcome(5000, true), 'Lange nach dem Aufwecken');
    same([[], false], wake_outcome(5000, false), 'Lange nicht geprüft');
});

test('Weckversuch wird nur mit hinterlegter IP verfolgt', function () {
    write_data('devices-data', [
        'Mit' => ['mac' => TEST_MAC, 'ip' => '127.0.0.1', 'schedules' => []],
        'Ohne' => ['mac' => '02:00:00:00:00:02', 'ip' => '', 'schedules' => []],
    ]);
    $b = logged_in_browser();
    foreach ([TEST_MAC, '02:00:00:00:00:02'] as $mac) {
        $b->postRaw('index.php', ['wake_machine' => $mac, 'csrf_token' => $b->token('index.php')]);
    }
    same(['Mit'], array_keys(read_data('status-data')['wakes']), 'Falsche Geräte vorgemerkt');
    $b->post('devices.php', ['action' => 'update', 'device_name' => 'Mit', 'new_name' => 'Neu', 'device_mac' => TEST_MAC, 'device_ip' => '127.0.0.1']);
    same(['Neu'], array_keys(read_data('status-data')['wakes']), 'Umbenennen verliert den Weckversuch');
    $b->post('devices.php', ['action' => 'delete', 'device_name' => 'Neu']);
    same([], read_data('status-data')['wakes'], 'Löschen lässt den Weckversuch stehen');
});
