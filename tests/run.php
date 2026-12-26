<?php
/*
  Startet alle Tests:

    php tests/run.php              alle
    php tests/run.php login        nur Tests, deren Datei- oder Testname "login" enthält

  Gearbeitet wird ausschliesslich in einer temporären Kopie des Projekts. Die
  echte config.php und die Laufzeitdaten in auth/ werden weder kopiert noch
  gelesen oder verändert (siehe sandbox_create in tests/lib.php).

  Braucht nur PHP selbst - kein Composer, kein PHPUnit.
*/

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

/*
  Ohne php.ini (typisch unter Windows) sind die nötigen Erweiterungen nicht
  geladen. Dann startet sich das Script einmal selbst mit ihnen neu.
*/
$iniArgs = json_decode((string)getenv('WOL_TEST_INI'), true);
if (!is_array($iniArgs)) {
    $iniArgs = [];
    $missing = array_values(array_filter(['openssl', 'sockets', 'zip'], function ($ext) {
        return !extension_loaded($ext);
    }));
    if ($missing !== []) {
        $extDir = dirname(PHP_BINARY) . DIRECTORY_SEPARATOR . 'ext';
        if (is_dir($extDir)) {
            array_push($iniArgs, '-d', 'extension_dir=' . $extDir);
        }
        foreach ($missing as $ext) {
            array_push($iniArgs, '-d', 'extension=' . $ext);
        }
    }
    putenv('WOL_TEST_INI=' . json_encode($iniArgs));
    if ($missing !== []) {
        $proc = proc_open(
            array_merge([PHP_BINARY], $iniArgs, [__FILE__], array_slice($argv, 1)),
            [STDIN, STDOUT, STDERR],
            $pipes
        );
        exit($proc === false ? 1 : proc_close($proc));
    }
}
define('TEST_INI_ARGS', $iniArgs);

error_reporting(E_ALL);
set_error_handler(function ($no, $msg, $file, $line) {
    if (!(error_reporting() & $no)) {
        return false; // mit @ unterdrückt
    }
    throw new ErrorException($msg, 0, $no, $file, $line);
});

require __DIR__ . '/lib.php';

foreach (['openssl', 'sockets', 'zip'] as $ext) {
    if (!extension_loaded($ext)) {
        fwrite(STDERR, "Die PHP-Erweiterung '$ext' fehlt - Tests nicht möglich.\n");
        exit(1);
    }
}

sandbox_create();
server_start();

foreach (glob(__DIR__ . '/cases/*.php') as $file) {
    $GLOBALS['TEST_GROUP'] = basename($file, '.php');
    require $file;
}
exit(tests_run($argv[1] ?? ''));
