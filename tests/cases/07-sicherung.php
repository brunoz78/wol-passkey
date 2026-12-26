<?php

function zip_with(array $files) {
    $path = SANDBOX . '/tmp/upload.zip';
    $zip = new ZipArchive();
    $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    foreach ($files as $name => $content) {
        $zip->addFromString($name, $content);
    }
    $zip->close();
    $content = file_get_contents($path);
    unlink($path);
    return $content;
}

test('Sicherung erstellen und unverändert wiederherstellen', function () {
    write_data('devices-data', ['PC' => ['mac' => TEST_MAC, 'ip' => '', 'schedules' => []]]);
    $files = ['config.php', 'auth/data.php', 'auth/devices-data.php'];
    $read = function () use ($files) {
        return array_map(function ($f) { return base64_encode(file_get_contents(APP . '/' . $f)); }, $files);
    };
    $b = logged_in_browser();
    $r = $b->post('backup.php', ['action' => 'backup']);
    same('application/zip', $r->header('Content-Type'), 'Kein ZIP erhalten');
    $before = $read();

    write_config('anderer-schluessel');
    write_data('devices-data', []);
    shows($b->upload('backup.php', ['action' => 'restore'], 'backup_file', $r->body), 'backup.restore_ok');
    same($before, $read(), 'Wiederhergestellte Dateien weichen ab');
});

test('manipulierte Sicherung wird abgelehnt', function () {
    $b = logged_in_browser();
    $before = file_get_contents(APP . '/config.php');
    $guard = "<?php http_response_code(403); exit; ?>\n";
    foreach ([
        ['config.php' => '<?php $setup_key = "x"; system("id");'],
        ['auth/data.php' => $guard . '<?php system("id");'],
        ['auth/data.php' => '<?php system("id"); ?>' . base64_encode('{}')],
        ['config.php' => '<?php $setup_key = "x";', 'auth/data.php' => 'unsinn'],
        ['../evil.php' => '<?php'],
        ['index.php' => '<?php'],
    ] as $files) {
        shows($b->upload('backup.php', ['action' => 'restore'], 'backup_file', zip_with($files)), 'backup.invalid_zip');
    }
    shows($b->upload('backup.php', ['action' => 'restore'], 'backup_file', 'kein zip'), 'backup.invalid_zip');
    shows($b->upload('backup.php', ['action' => 'restore', 'csrf_token' => 'falsch'], 'backup_file', zip_with(['config.php' => $before])), 'backup.csrf');
    same($before, file_get_contents(APP . '/config.php'), 'config.php wurde verändert');
});

test('Prüfung der config.php: Vorlage ja, Programmcode nein', function () {
    $check = 'require "auth/backup.php"; return array_map("backup_config_is_plain", $in);';
    $good = [
        file_get_contents(APP . '/config.sample.php'),
        '<?php $setup_key = \'x\'; $maclist = array("PC" => "02:00:00:00:00:01"); $port = 9;',
    ];
    same([true, true], app_eval($check, $good), 'Gültige Konfiguration abgelehnt');

    $bad = [
        'Funktion' => '<?php $setup_key = "x"; phpinfo();',
        'Funktion als Wert' => '<?php $setup_key = getenv("X");',
        'Funktion über Variable' => '<?php $setup_key = "system"; $setup_key("id");',
        'Funktion über Text' => '<?php $setup_key = "x"; "system"("id");',
        'Funktion über Liste' => '<?php $setup_key = ["system"][0]("id");',
        'Shell' => '<?php $setup_key = `id`;',
        'eingebettete Variable' => '<?php $setup_key = "{$_GET[0]}";',
        'include' => '<?php $setup_key = "x"; include "/etc/passwd";',
        'eval' => '<?php $setup_key = "x"; eval("1;");',
        'Klasse' => '<?php $setup_key = new SplFileObject("x");',
        'fremde Variable' => '<?php $setup_key = "x"; $_SESSION = [];',
        'variable Variable' => '<?php $setup_key = "x"; $$setup_key = 1;',
        'Konstante' => '<?php $setup_key = PHP_VERSION;',
        'HTML danach' => '<?php $setup_key = "x"; ?><script>1</script>',
        'zweiter PHP-Block' => '<?php $setup_key = "x"; ?> <?php phpinfo();',
        'Kurzausgabe' => '<?php $setup_key = "x"; ?><?= 1 ?>',
        'ohne Schlüssel' => '<?php $port = 9;',
        'kaputt' => '<?php $setup_key = ',
        'leer' => '',
    ];
    $accepted = array_keys(array_filter(app_eval($check, $bad)));
    same([], $accepted, 'Programmcode angenommen');
});

test('Datendateien geben im Browser nichts preis', function () {
    foreach (['data', 'devices-data', 'update-check-data'] as $name) {
        $r = (new Browser())->get("auth/$name.php");
        same([403, ''], [$r->status, $r->body], "auth/$name.php ist lesbar");
    }
});
