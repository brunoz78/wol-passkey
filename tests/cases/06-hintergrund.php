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
