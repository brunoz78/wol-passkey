<?php
/* Hilfsmittel für die Tests: Testkopie, Testserver, Browser-Ersatz, Prüfungen. */

define('TEST_REPO', dirname(__DIR__));
define('TEST_SETUP_KEY', 'test-setup-schluessel');
define('TEST_PASSWORD', 'test-passwort-123');
define('TEST_MAC', '02:00:00:00:00:01'); // lokal vergebene Adresse, gehört keinem echten Gerät

class TestFailure extends Exception {}
class TestSkipped extends Exception {}

/* ---------- Tests anmelden und ausführen ---------- */

$GLOBALS['TESTS'] = [];

function test($name, callable $fn) {
    $GLOBALS['TESTS'][] = ['group' => $GLOBALS['TEST_GROUP'], 'name' => $name, 'fn' => $fn, 'known' => false];
}

/*
  Bekannter, noch offener Fehler: Der Test beschreibt das richtige Verhalten
  und darf vorerst scheitern. Sobald er durchläuft, wird das als Fehler
  gemeldet - dann ist known_bug() durch test() zu ersetzen.
*/
function known_bug($name, callable $fn) {
    test($name, $fn);
    $GLOBALS['TESTS'][count($GLOBALS['TESTS']) - 1]['known'] = true;
}

function check($condition, $message) {
    if (!$condition) {
        throw new TestFailure($message);
    }
}

function same($expected, $actual, $message) {
    if ($expected !== $actual) {
        throw new TestFailure($message . "\n      erwartet: " . json_encode($expected, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)
            . "\n      erhalten: " . json_encode($actual, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
    }
}

function tests_run($filter) {
    $ok = $failed = $known = $skipped = 0;
    $group = null;
    foreach ($GLOBALS['TESTS'] as $test) {
        if ($filter !== '' && stripos($test['group'] . ' ' . $test['name'], $filter) === false) {
            continue;
        }
        if ($group !== $test['group']) {
            $group = $test['group'];
            echo "\n$group\n";
        }
        $error = null;
        try {
            sandbox_reset();
            ($test['fn'])();
            // Auch Warnungen und Hinweise auf Veraltetes zählen als Fehler -
            // so fällt eine neue PHP-Version auf, bevor Benutzer sie einsetzen.
            $log = sandbox_php_errors();
            check($log === '', "PHP meldet:\n      " . str_replace("\n", "\n      ", $log));
        } catch (TestSkipped $e) {
            $skipped++;
            echo "  -       {$test['name']} ({$e->getMessage()})\n";
            continue;
        } catch (Throwable $e) {
            $error = $e instanceof TestFailure ? $e->getMessage()
                : get_class($e) . ': ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')';
        }

        if ($test['known'] && $error !== null) {
            $known++;
            echo "  OFFEN   {$test['name']}\n";
        } elseif ($test['known']) {
            $failed++;
            echo "  FEHLER  {$test['name']}\n      Läuft inzwischen durch - known_bug() durch test() ersetzen.\n";
        } elseif ($error !== null) {
            $failed++;
            echo "  FEHLER  {$test['name']}\n      $error\n";
        } else {
            $ok++;
            echo "  ok      {$test['name']}\n";
        }
    }
    printf("\nPHP %s: %d ok, %d fehlgeschlagen, %d bekannte offene Fehler, %d übersprungen\n", PHP_VERSION, $ok, $failed, $known, $skipped);
    if ($ok + $failed + $known + $skipped === 0) {
        echo "Kein Test passt auf \"$filter\".\n";
        return 1;
    }
    return $failed === 0 ? 0 : 1;
}

/* ---------- Testkopie ---------- */

/* Persönliche Dateien, die nie in die Testkopie gelangen dürfen. */
function sandbox_is_private($rel) {
    return $rel === 'config.php'
        || preg_match('~^(\.git|\.claude|dist)(/|$)~', $rel) === 1
        || preg_match('~^auth/(data|[a-z-]+-data)\.php~', $rel) === 1
        || preg_match('~\.(lock|tmp)$~', $rel) === 1;
}

function sandbox_create() {
    $base = str_replace('\\', '/', sys_get_temp_dir()) . '/wol-test-' . bin2hex(random_bytes(6));
    foreach (['', '/app', '/sessions', '/tmp'] as $dir) {
        mkdir($base . $dir, 0700);
    }
    define('SANDBOX', $base);
    define('APP', $base . '/app');
    register_shutdown_function(function () {
        server_stop();
        remove_tree(SANDBOX);
    });

    $copy = function ($rel) use (&$copy) {
        foreach (scandir(TEST_REPO . '/' . $rel) as $name) {
            $path = ltrim($rel . '/' . $name, '/');
            if ($name === '.' || $name === '..' || sandbox_is_private($path)) {
                continue;
            }
            if (is_dir(TEST_REPO . '/' . $path)) {
                mkdir(APP . '/' . $path);
                $copy($path);
            } else {
                copy(TEST_REPO . '/' . $path, APP . '/' . $path);
            }
        }
    };
    $copy('');

    // Eigener UDP-Empfänger: Das Magic Packet geht an 127.0.0.1 statt ins Netz.
    $udp = stream_socket_server('udp://127.0.0.1:0', $no, $msg, STREAM_SERVER_BIND);
    stream_set_blocking($udp, false);
    $GLOBALS['UDP'] = $udp;
    define('UDP_PORT', (int)substr(strrchr(stream_socket_get_name($udp, false), ':'), 1));
}

function remove_tree($dir) {
    foreach (scandir($dir) as $name) {
        if ($name === '.' || $name === '..') {
            continue;
        }
        $path = $dir . '/' . $name;
        is_dir($path) && !is_link($path) ? remove_tree($path) : @unlink($path);
    }
    @rmdir($dir);
}

/* Ausgangslage vor jedem Test: frische Installation mit gesetztem Passwort. */
function sandbox_reset() {
    foreach (array_merge(glob(APP . '/auth/*-data.php'), glob(APP . '/auth/*.lock'), glob(APP . '/auth/*.tmp'),
        [APP . '/auth/data.php'], glob(SANDBOX . '/sessions/*')) as $file) {
        if (is_file($file)) {
            unlink($file);
        }
    }
    file_put_contents(SANDBOX . '/php-errors.log', '');
    write_config();
    write_data('data', [
        'password_hash' => password_hash(TEST_PASSWORD, PASSWORD_BCRYPT, ['cost' => 4]),
        'user_id' => str_repeat('ab', 16),
        'credentials' => [],
    ]);
    write_data('devices-data', []);
    // Frischer Cache mit alter Version: keine Anfrage an GitHub, kein Hinweis.
    write_data('update-check-data', ['checked_at' => time(), 'version' => '0.0.1', 'url' => 'https://github.com/']);
    write_data('php-check-data', ['checked_at' => time(), 'branch' => PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION]);
    udp_receive(0);
}

function write_config($setupKey = TEST_SETUP_KEY, $extra = '') {
    file_put_contents(APP . '/config.php', "<?php\n\$sitename = 'WOL Test';\n\$setup_key = '$setupKey';\n"
        . '$port = ' . UDP_PORT . ";\n\$timezone = 'Europe/Zurich';\n\$networkbroadcast = '127.0.0.1';\n\$maclist = [];\n$extra");
}

/* Liest/schreibt eine Datendatei unabhängig vom Code der Anwendung. */
function write_data($name, array $data) {
    file_put_contents(APP . "/auth/$name.php", "<?php http_response_code(403); exit; ?>\n" . base64_encode(json_encode($data)) . "\n");
}

function read_data($name) {
    $file = APP . "/auth/$name.php";
    return is_file($file) ? json_decode(base64_decode(explode("\n", file_get_contents($file))[1]), true) : null;
}

function log_types() {
    return array_column(read_data('log-data')['entries'] ?? [], 'type');
}

/* Meldungen von PHP selbst; bewusst protokollierte ("wol-passkey: ...") zählen nicht. */
function sandbox_php_errors() {
    $lines = array_filter(explode("\n", (string)file_get_contents(SANDBOX . '/php-errors.log')), function ($line) {
        return preg_match('/PHP (Warning|Notice|Deprecated|Fatal|Parse|Recoverable|Startup)/', $line) === 1;
    });
    return implode("\n", array_unique($lines));
}

/* ---------- PHP-Unterprozesse und Testserver ---------- */

function php_command(array $args) {
    return array_merge([PHP_BINARY], TEST_INI_ARGS, [
        '-d', 'error_reporting=-1',
        '-d', 'display_errors=0',
        '-d', 'log_errors=1',
        '-d', 'error_log=' . SANDBOX . '/php-errors.log',
        '-d', 'session.save_path=' . SANDBOX . '/sessions',
        '-d', 'sys_temp_dir=' . SANDBOX . '/tmp',
        '-d', 'upload_tmp_dir=' . SANDBOX . '/tmp',
        '-d', 'opcache.enable=0',
    ], $args);
}

function php_start(array $args) {
    $out = tempnam(SANDBOX . '/tmp', 'out');
    $proc = proc_open(php_command($args), [['pipe', 'r'], ['file', $out, 'w'], ['file', $out, 'a']], $pipes, APP);
    check($proc !== false, 'PHP-Unterprozess startet nicht');
    fclose($pipes[0]);
    return [$proc, $out];
}

/* Führt PHP aus und liefert [Rückgabewert, Ausgabe]. */
function php_run(array $args) {
    [$proc, $out] = php_start($args);
    $code = proc_close($proc);
    $text = (string)file_get_contents($out);
    unlink($out);
    return [$code, $text];
}

/*
  Führt Code innerhalb der Anwendung aus und liefert dessen return-Wert. Läuft
  als eigener Prozess, damit sich Konstanten und Funktionen nicht mit denen
  der Tests vermischen. $in steht im Code als Variable zur Verfügung.
*/
function app_eval($code, $in = null) {
    $file = SANDBOX . '/probe.php';
    file_put_contents($file, '<?php $in = json_decode(base64_decode("' . base64_encode(json_encode($in)) . '"), true);'
        . "chdir(" . var_export(APP, true) . ");\n"
        . '$out = (function () use ($in) { ' . $code . "\n})(); echo '@@', json_encode(\$out);");
    [$exit, $text] = php_run([$file]);
    $pos = strpos($text, '@@');
    check($exit === 0 && $pos !== false, "Code in der Anwendung abgebrochen: $text " . sandbox_php_errors());
    return json_decode(substr($text, $pos + 2), true);
}

function server_start() {
    $probe = stream_socket_server('tcp://127.0.0.1:0');
    $address = stream_socket_get_name($probe, false);
    fclose($probe);
    define('SERVER', $address);
    $GLOBALS['SERVER_PROC'] = proc_open(
        php_command(['-S', $address, '-t', APP]),
        [['pipe', 'r'], ['file', SANDBOX . '/server.log', 'w'], ['file', SANDBOX . '/server.log', 'a']],
        $pipes,
        APP
    );
    for ($i = 0; $i < 100; $i++) {
        $conn = @stream_socket_client('tcp://' . $address, $no, $msg, 0.2);
        if ($conn) {
            fclose($conn);
            return;
        }
        usleep(50000);
    }
    fwrite(STDERR, "Testserver startet nicht:\n" . file_get_contents(SANDBOX . '/server.log'));
    exit(1);
}

function server_stop() {
    if (!empty($GLOBALS['SERVER_PROC'])) {
        proc_terminate($GLOBALS['SERVER_PROC']);
        proc_close($GLOBALS['SERVER_PROC']);
        $GLOBALS['SERVER_PROC'] = null;
    }
}

/* Wartet bis zu $seconds auf ein UDP-Paket; leert den Empfänger bei 0. */
function udp_receive($seconds) {
    if ($seconds === 0) {
        while ((string)@stream_socket_recvfrom($GLOBALS['UDP'], 2048) !== '');
        return null;
    }
    $read = [$GLOBALS['UDP']];
    $write = $except = null;
    return stream_select($read, $write, $except, $seconds) > 0 ? stream_socket_recvfrom($GLOBALS['UDP'], 2048) : null;
}

function magic_packet($mac) {
    return str_repeat("\xff", 6) . str_repeat(hex2bin(str_replace(':', '', $mac)), 16);
}

/* ---------- Browser-Ersatz mit eigenen Cookies ---------- */

class Response {
    public $status = 0;
    public $headers = [];
    public $body = '';

    public function header($name) {
        return $this->headers[strtolower($name)] ?? null;
    }
    public function json() {
        return json_decode($this->body, true);
    }
}

class Browser {
    public $cookies = [];

    public function request($method, $path, $body = '', array $headers = []) {
        $headers += ['Host' => 'localhost', 'Accept-Language' => 'de', 'Connection' => 'close'];
        if ($this->cookies !== []) {
            $headers['Cookie'] = urldecode(http_build_query($this->cookies, '', '; '));
        }
        $lines = [];
        foreach ($headers as $name => $value) {
            $lines[] = "$name: $value";
        }
        $stream = fopen('http://' . SERVER . '/' . $path, 'r', false, stream_context_create(['http' => [
            'method' => $method, 'header' => $lines, 'content' => $body,
            'ignore_errors' => true, 'follow_location' => 0, 'timeout' => 20,
        ]]));
        $response = new Response();
        foreach (stream_get_meta_data($stream)['wrapper_data'] as $line) {
            if (preg_match('~^HTTP/\S+ (\d+)~', $line, $m)) {
                $response->status = (int)$m[1];
                continue;
            }
            [$name, $value] = array_map('trim', explode(':', $line, 2)) + ['', ''];
            $response->headers[strtolower($name)] = $value;
            if (strtolower($name) === 'set-cookie') {
                [$key, $val] = explode('=', explode(';', $value)[0], 2);
                $this->cookies[$key] = $val;
            }
        }
        $response->body = stream_get_contents($stream);
        fclose($stream);
        return $response;
    }

    public function get($path, array $headers = []) {
        return $this->request('GET', $path, '', $headers);
    }

    /* Formular absenden, ohne etwas zu ergänzen. */
    public function postRaw($path, array $fields, array $headers = []) {
        return $this->request('POST', $path, http_build_query($fields),
            $headers + ['Content-Type' => 'application/x-www-form-urlencoded']);
    }

    /* Formular absenden wie ein Mensch: Seite öffnen, Token übernehmen, senden. */
    public function post($path, array $fields, array $headers = []) {
        return $this->postRaw($path, $fields + ['csrf_token' => $this->token($path)], $headers);
    }

    public function postJson($path, array $data) {
        return $this->request('POST', $path, json_encode($data), ['Content-Type' => 'application/json']);
    }

    public function upload($path, array $fields, $fileField, $content) {
        $boundary = 'wol' . bin2hex(random_bytes(8));
        $body = '';
        foreach ($fields + ['csrf_token' => $this->token($path)] as $name => $value) {
            $body .= "--$boundary\r\nContent-Disposition: form-data; name=\"$name\"\r\n\r\n$value\r\n";
        }
        $body .= "--$boundary\r\nContent-Disposition: form-data; name=\"$fileField\"; filename=\"backup.zip\"\r\n"
            . "Content-Type: application/zip\r\n\r\n$content\r\n--$boundary--\r\n";
        return $this->request('POST', $path, $body, ['Content-Type' => "multipart/form-data; boundary=$boundary"]);
    }

    public function token($path) {
        check(preg_match('/name="csrf_token" value="([0-9a-f]{64})"/', $this->get($path)->body, $m) === 1,
            "$path enthält keinen CSRF-Token");
        return $m[1];
    }

    public function login($password = TEST_PASSWORD) {
        return $this->post('login.php', ['password' => $password]);
    }

    public function isLoggedIn() {
        return $this->get('index.php')->status === 200;
    }
}

function logged_in_browser() {
    $browser = new Browser();
    same('index.php', $browser->login()->header('Location'), 'Anmeldung im Test fehlgeschlagen');
    return $browser;
}

/* Text einer Sprachdatei, damit die Tests nicht am genauen Wortlaut hängen. */
function text($key, ...$args) {
    static $texts = null;
    $texts = $texts ?? require TEST_REPO . '/lang/de.php';
    check(isset($texts[$key]), "Text $key fehlt in lang/de.php");
    return htmlspecialchars($args ? vsprintf($texts[$key], $args) : $texts[$key], ENT_QUOTES);
}

function shows(Response $response, $key, ...$args) {
    check(strpos(html_entity_decode($response->body, ENT_QUOTES), html_entity_decode(text($key, ...$args), ENT_QUOTES)) !== false,
        "Seite zeigt den Text \"$key\" nicht (Status {$response->status})");
}
