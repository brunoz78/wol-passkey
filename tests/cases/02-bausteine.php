<?php

test('MAC-Adressen werden in allen Schreibweisen erkannt', function () {
    $in = ['02-00-00-00-00-0a', '02:00:00:00:00:0A', '0200.0000.000a', '02000000000a',
        '02:00:00:00:00', '02:00:00:00:00:0G', '', null, ['x']];
    $out = app_eval('require "auth/devices.php"; return array_map("devices_normalize_mac", $in);', $in);
    $mac = '02:00:00:00:00:0A';
    same([$mac, $mac, $mac, $mac, null, null, null, null, null], $out, 'Normalisierung stimmt nicht');
});

test('IP-Adressen: gültig, leer, ungültig', function () {
    $out = app_eval('require "auth/devices.php"; return array_map("devices_normalize_ip", $in);',
        [' 192.0.2.5 ', '2001:db8::1', '', '192.0.2.256', 'example.org']);
    same(['192.0.2.5', '2001:db8::1', '', null, null], $out, 'Prüfung stimmt nicht');
});

test('Zeitpläne: Ungültiges wird verworfen', function () {
    $out = app_eval('require "auth/devices.php"; return devices_normalize_schedules($in);', [
        ['time' => '07:30', 'days' => ['5', 1, 1, 9]],
        ['time' => '24:00', 'days' => [1]],
        ['time' => '07:30', 'days' => []],
        'unsinn',
    ]);
    same([['time' => '07:30', 'days' => [1, 5]]], $out, 'Bereinigung stimmt nicht');
});

test('Zeitplan ist nur in der passenden Minute fällig', function () {
    $out = app_eval('require "auth/schedule.php"; return array_map(function ($at) {
        return schedule_is_due(["time" => "07:30", "days" => [1]], new DateTime($at));
    }, $in);', ['2026-01-05 07:30:59', '2026-01-05 07:31:00', '2026-01-06 07:30:00']); // 5.1.2026 = Montag
    same([true, false, false], $out, 'Fälligkeit stimmt nicht');
});

test('alte Geräteliste ohne IP wird übernommen', function () {
    write_data('devices-data', ['Alt' => TEST_MAC]);
    same(['Alt' => ['mac' => TEST_MAC, 'ip' => '', 'schedules' => []]],
        app_eval('require "auth/devices.php"; return devices_load();'), 'Übernahme stimmt nicht');
});

test('Startliste aus config.php befüllt die Geräteliste einmalig', function () {
    unlink(APP . '/auth/devices-data.php');
    write_config(TEST_SETUP_KEY, "\$maclist = ['Start' => '02-00-00-00-00-01', 'Kaputt' => 'xyz'];\n");
    same(['Start'], array_keys(app_eval('require "auth/devices.php"; return devices_load();')), 'Befüllung stimmt nicht');
    same(['Start'], array_keys(read_data('devices-data')), 'Liste wurde nicht gespeichert');
});

test('beschädigte Datendatei führt nicht zum Absturz', function () {
    file_put_contents(APP . '/auth/devices-data.php', "<?php http_response_code(403); exit; ?>\n%%%\n");
    same([], app_eval('require "auth/devices.php"; return devices_load();'), 'Liste sollte leer sein');
});

test('gleichzeitige Änderungen gehen nicht verloren', function () {
    $file = SANDBOX . '/parallel.php';
    file_put_contents($file, '<?php chdir(' . var_export(APP, true) . '); require "auth/store.php";
        for ($i = 0; $i < 10; $i++) {
            if (!auth_update(function ($d) { $d["failed_attempts"]++; usleep(2000); return $d; })) { exit(1); }
        }');
    $running = [];
    for ($i = 0; $i < 6; $i++) {
        $running[] = php_start([$file]);
    }
    foreach ($running as [$proc, $out]) {
        same(0, proc_close($proc), 'Schreiben fehlgeschlagen');
    }
    same(60, read_data('data')['failed_attempts'], 'Zähler stimmt nicht - Änderungen überschrieben');
});

test('Datendateien sind nicht für alle lesbar', function () {
    if (DIRECTORY_SEPARATOR === '\\') {
        throw new TestSkipped('Windows kennt diese Rechte nicht');
    }
    app_eval('require "auth/store.php"; return auth_save(auth_load());');
    clearstatcache();
    same('0640', sprintf('%04o', fileperms(APP . '/auth/data.php') & 0777), 'Dateirechte stimmen nicht');
});

test('Adresse im Verlauf: Proxy-Header zählt nur aus dem eigenen Netz', function () {
    $out = app_eval('require "auth/config.php"; require "auth/datafile.php"; require "auth/log.php";
        return array_map(function ($c) {
            $_SERVER["REMOTE_ADDR"] = $c[0]; $_SERVER["HTTP_X_FORWARDED_FOR"] = $c[1];
            return wol_client_ip();
        }, $in);', [['10.0.0.2', '198.51.100.9, 203.0.113.7'], ['8.8.8.8', '203.0.113.7'], ['10.0.0.2', 'unsinn']]);
    same(['203.0.113.7', '8.8.8.8', '10.0.0.2'], $out, 'Falsche Adresse');
});
