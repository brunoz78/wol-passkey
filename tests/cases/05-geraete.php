<?php

function device($ip = '', array $schedules = []) {
    return ['mac' => TEST_MAC, 'ip' => $ip, 'schedules' => $schedules];
}

test('Gerät erfassen, umbenennen und löschen', function () {
    $b = logged_in_browser();
    shows($b->post('devices.php', ['action' => 'add', 'device_name' => 'PC', 'device_mac' => '02-00-00-00-00-01', 'device_ip' => '']), 'devices.added', 'PC');
    write_data('devices-data', ['A' => device(), 'PC' => device('', [['time' => '07:30', 'days' => [1]]]), 'Z' => device()]);

    shows($b->post('devices.php', ['action' => 'update', 'device_name' => 'PC', 'new_name' => 'Büro', 'device_mac' => '02:00:00:00:00:02', 'device_ip' => '192.0.2.5']), 'devices.renamed', 'PC', 'Büro');
    $devices = read_data('devices-data');
    same(['A', 'Büro', 'Z'], array_keys($devices), 'Reihenfolge');
    same(['mac' => '02:00:00:00:00:02', 'ip' => '192.0.2.5', 'schedules' => [['time' => '07:30', 'days' => [1]]]], $devices['Büro'], 'Zeitplan verloren?');

    $b->post('devices.php', ['action' => 'delete', 'device_name' => 'Büro']);
    same(['A', 'Z'], array_keys(read_data('devices-data')), 'Löschen');
    same(['login', 'device_added', 'device_renamed', 'device_removed'], log_types(), 'Verlauf');
});

test('ungültige Geräte und fehlender Token ändern nichts', function () {
    write_data('devices-data', ['PC' => device()]);
    $before = read_data('devices-data');
    $b = logged_in_browser();
    $new = ['action' => 'add', 'device_name' => 'Neu', 'device_mac' => TEST_MAC, 'device_ip' => ''];
    shows($b->post('devices.php', ['device_name' => ' '] + $new), 'devices.name_required');
    shows($b->post('devices.php', ['device_name' => str_repeat('x', 41)] + $new), 'devices.name_too_long');
    shows($b->post('devices.php', ['device_mac' => 'xyz'] + $new), 'devices.mac_invalid');
    shows($b->post('devices.php', ['device_ip' => '999.1.1.1'] + $new), 'devices.ip_invalid');
    shows($b->post('devices.php', ['device_name' => 'PC'] + $new), 'devices.exists');
    shows($b->post('devices.php', ['csrf_token' => 'falsch'] + $new), 'devices.csrf');
    same($before, read_data('devices-data'), 'Geräteliste wurde verändert');
});

test('Reihenfolge ändern, unvollständige Liste wird abgelehnt', function () {
    write_data('devices-data', ['A' => device(), 'B' => device()]);
    $b = logged_in_browser();
    $b->post('devices.php', ['action' => 'reorder', 'order' => ['B', 'A']]);
    same(['B', 'A'], array_keys(read_data('devices-data')), 'Reihenfolge');
    shows($b->post('devices.php', ['action' => 'reorder', 'order' => ['A']]), 'devices.reorder_failed');
    same(['B', 'A'], array_keys(read_data('devices-data')), 'Gerät verloren');
});

known_bug('Gerät mit reinem Zahlennamen lässt sich ändern', function () {
    write_data('devices-data', ['A' => device(), '123' => device()]);
    logged_in_browser()->post('devices.php', ['action' => 'update', 'device_name' => '123', 'new_name' => 'PC', 'device_mac' => TEST_MAC, 'device_ip' => '']);
    same(['A', 'PC'], array_keys(read_data('devices-data')), 'Umbenennen wirkt nicht');
});

known_bug('Gerät mit reinem Zahlennamen lässt sich verschieben', function () {
    write_data('devices-data', ['A' => device(), '123' => device()]);
    logged_in_browser()->post('devices.php', ['action' => 'reorder', 'order' => ['123', 'A']]);
    same([123, 'A'], array_keys(read_data('devices-data')), 'Verschieben wirkt nicht');
});

test('Gerätenamen werden als Text ausgegeben, nicht als HTML', function () {
    $name = '<script>alert(1)</script>"\'';
    write_data('devices-data', [$name => device('127.0.0.1', [['time' => '07:30', 'days' => [1]]])]);
    write_data('log-data', ['entries' => [['t' => time(), 'type' => 'wake', 'p' => ['device' => $name, 'ip' => '<b>']]]]);
    $b = logged_in_browser();
    foreach (['index.php', 'devices.php', 'schedule.php', 'log.php'] as $page) {
        $body = $b->get($page)->body;
        check(strpos($body, 'alert(1)') !== false, "$page zeigt das Gerät nicht");
        check(strpos($body, '<script>alert(1)') === false && strpos($body, '<b>') === false, "$page gibt den Namen ungeschützt aus");
    }
});

test('Aufwecken sendet das richtige Paket', function () {
    write_data('devices-data', ['PC' => device()]);
    $b = logged_in_browser();
    same('index.php', $b->post('index.php', ['wake_machine' => TEST_MAC])->header('Location'), 'Weiterleitung');
    same(bin2hex(magic_packet(TEST_MAC)), bin2hex((string)udp_receive(2)), 'Magic Packet');
    shows($b->get('index.php'), 'index.wake_sent', 'PC');
    same(['login', 'wake'], log_types(), 'Verlauf');
});

test('Aufwecken nur mit Token, per POST und für eingetragene Geräte', function () {
    write_data('devices-data', ['PC' => device()]);
    $b = logged_in_browser();
    $b->get('index.php?wake_machine=' . urlencode(TEST_MAC));
    $b->postRaw('index.php', ['wake_machine' => TEST_MAC]);
    $b->post('index.php', ['wake_machine' => '02:00:00:00:00:99']);
    $b->get('index.php');
    $b->post('index.php', ['wake_machine' => ['x']]);
    same(null, udp_receive(1), 'Es wurde trotzdem gesendet');
    check(!in_array('wake', log_types(), true), 'Verlauf meldet Aufwecken');
});

test('Zeitplan erfassen, ändern und löschen', function () {
    write_data('devices-data', ['PC' => device()]);
    $b = logged_in_browser();
    $plans = function () { return read_data('devices-data')['PC']['schedules']; };
    $plan = ['device_name' => 'PC', 'time' => '07:30', 'days' => [1, 2]];

    $b->post('schedule.php', ['action' => 'add'] + $plan);
    same([['time' => '07:30', 'days' => [1, 2]]], $plans(), 'Erfassen');
    shows($b->post('schedule.php', ['action' => 'add'] + $plan), 'sched.exists');
    shows($b->post('schedule.php', ['action' => 'add', 'days' => []] + $plan), 'sched.invalid');
    shows($b->post('schedule.php', ['action' => 'add', 'csrf_token' => 'falsch', 'time' => '09:00'] + $plan), 'sched.csrf');
    $b->post('schedule.php', ['action' => 'update', 'index' => 0, 'time' => '08:00'] + $plan);
    same([['time' => '08:00', 'days' => [1, 2]]], $plans(), 'Ändern');
    $b->post('schedule.php', ['action' => 'delete', 'device_name' => 'PC', 'index' => 0]);
    same([], $plans(), 'Löschen');
});

test('Status meldet ein laufendes Gerät als online', function () {
    // Der Testserver selbst ist belegt; ein offener oder aktiv abgelehnter Port zählt als erreichbar.
    write_data('devices-data', ['PC' => device('127.0.0.1'), 'Ohne IP' => device()]);
    $b = logged_in_browser();
    same('online', $b->get('device-status.php?name=PC')->json()['status'], 'Erreichbares Gerät');
    same('unknown', $b->get('device-status.php?name=Ohne%20IP')->json()['status'], 'Gerät ohne IP');
    same('unknown', $b->get('device-status.php?name[]=x')->json()['status'], 'Ungültige Anfrage');
});
