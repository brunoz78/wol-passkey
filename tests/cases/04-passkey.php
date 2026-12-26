<?php

/* Nachgebauter Passkey: erzeugt dieselben Daten wie ein Handy oder Sicherheitsschlüssel (ES256). */
class FakePasskey {
    public $id;
    public $counter = 1;
    public $origin = 'http://localhost';
    private $key;

    public function __construct() {
        $conf = SANDBOX . '/openssl.cnf'; // unter Windows fehlt sonst oft die Vorgabedatei
        file_put_contents($conf, "[req]\ndistinguished_name = dn\n[dn]\n");
        $this->key = openssl_pkey_new(['config' => $conf, 'private_key_type' => OPENSSL_KEYTYPE_EC,
            'private_key_bits' => 2048, // für EC bedeutungslos, PHP < 8.4 verlangt die Angabe trotzdem
            'curve_name' => 'prime256v1']);
        check($this->key !== false, 'Schlüssel lässt sich nicht erzeugen: ' . openssl_error_string());
        $this->id = random_bytes(16);
    }

    private function clientData($type, $challenge) {
        return json_encode(['type' => $type, 'origin' => $this->origin,
            'challenge' => rtrim(strtr(base64_encode($challenge), '+/', '-_'), '=')], JSON_UNESCAPED_SLASHES);
    }

    private function authData($flags) {
        return hash('sha256', 'localhost', true) . chr($flags) . pack('N', $this->counter);
    }

    public function register($challenge) {
        $ec = openssl_pkey_get_details($this->key)['ec'];
        $cose = hex2bin('a5010203262001215820') . str_pad($ec['x'], 32, "\0", STR_PAD_LEFT)
            . hex2bin('225820') . str_pad($ec['y'], 32, "\0", STR_PAD_LEFT);
        $auth = $this->authData(0x45) . str_repeat("\0", 16) . pack('n', strlen($this->id)) . $this->id . $cose;
        $object = "\xa3\x63fmt\x64none\x67attStmt\xa0\x68authData\x58" . chr(strlen($auth)) . $auth;
        return ['clientDataJSON' => base64_encode($this->clientData('webauthn.create', $challenge)),
            'attestationObject' => base64_encode($object), 'deviceName' => 'Testhandy'];
    }

    public function login($challenge) {
        $this->counter++;
        $client = $this->clientData('webauthn.get', $challenge);
        $auth = $this->authData(0x05);
        openssl_sign($auth . hash('sha256', $client, true), $signature, $this->key, OPENSSL_ALGO_SHA256);
        return ['id' => base64_encode($this->id), 'clientDataJSON' => base64_encode($client),
            'authenticatorData' => base64_encode($auth), 'signature' => base64_encode($signature)];
    }
}

function passkey_challenge(Browser $b, $page) {
    $value = $b->postJson($page, [])->json()['options']['publicKey']['challenge'] ?? '';
    check(preg_match('/^=\?BINARY\?B\?(.+)\?=$/', $value, $m) === 1, "$page liefert keine Challenge");
    return base64_decode($m[1]);
}

function registered_passkey() {
    $b = logged_in_browser();
    $key = new FakePasskey();
    $r = $b->postJson('webauthn-register-verify.php', $key->register(passkey_challenge($b, 'webauthn-register-options.php')));
    same(['success' => true], $r->json(), 'Registrieren fehlgeschlagen');
    return $key;
}

test('Passkey registrieren und damit anmelden', function () {
    $key = registered_passkey();
    same('Testhandy', read_data('data')['credentials'][0]['name'], 'Name');

    $b = new Browser();
    $r = $b->postJson('webauthn-login-verify.php', $key->login(passkey_challenge($b, 'webauthn-login-options.php')));
    same(['success' => true, 'redirect' => 'index.php'], $r->json(), 'Anmelden fehlgeschlagen');
    check($b->isLoggedIn(), 'Nicht angemeldet');
    same($key->counter, read_data('data')['credentials'][0]['signCount'], 'Zähler');
});

test('Passkey funktioniert auch bei gesperrter Passwort-Anmeldung', function () {
    $key = registered_passkey();
    $b = new Browser();
    for ($i = 0; $i < 5; $i++) {
        $b->login('falsch');
    }
    $b->postJson('webauthn-login-verify.php', $key->login(passkey_challenge($b, 'webauthn-login-options.php')));
    check($b->isLoggedIn(), 'Nicht angemeldet');
});

test('gefälschte Passkey-Anmeldungen werden abgelehnt', function () {
    $key = registered_passkey();
    $attempts = [
        'fremde Challenge' => function ($challenge) use ($key) { return $key->login(random_bytes(32)); },
        'falsche Unterschrift' => function ($challenge) use ($key) {
            $other = new FakePasskey();
            $other->id = $key->id;
            $other->counter = 100;
            return $other->login($challenge);
        },
        'unbekannter Passkey' => function ($challenge) { return (new FakePasskey())->login($challenge); },
        'fremde Webseite' => function ($challenge) use ($key) {
            $key->origin = 'https://example.org';
            $data = $key->login($challenge);
            $key->origin = 'http://localhost';
            return $data;
        },
        'zurückgesetzter Zähler' => function ($challenge) use ($key) {
            $key->counter = -1; // wird zu 0, gespeichert ist 1
            $data = $key->login($challenge);
            $key->counter = 1;
            return $data;
        },
    ];
    foreach ($attempts as $name => $make) {
        $b = new Browser();
        $r = $b->postJson('webauthn-login-verify.php', $make(passkey_challenge($b, 'webauthn-login-options.php')))->json();
        check(($r['success'] ?? null) === false && !$b->isLoggedIn(), "Angenommen: $name");
    }
});

test('abgefangene Passkey-Antwort ist nicht wiederverwendbar', function () {
    $key = registered_passkey();
    $b = new Browser();
    $answer = $key->login(passkey_challenge($b, 'webauthn-login-options.php'));
    same(true, $b->postJson('webauthn-login-verify.php', $answer)->json()['success'], 'Erste Anmeldung');
    same(false, $b->postJson('webauthn-login-verify.php', $answer)->json()['success'], 'Zweite Verwendung');
    same(false, (new Browser())->postJson('webauthn-login-verify.php', $answer)->json()['success'], 'Verwendung in fremder Sitzung');
});

test('gelöschter Passkey gilt nicht mehr', function () {
    $key = registered_passkey();
    logged_in_browser()->post('register-passkey.php', ['action' => 'delete', 'credential_id' => base64_encode($key->id)]);
    same([], read_data('data')['credentials'], 'Passkey noch gespeichert');
    $b = new Browser();
    $b->postJson('webauthn-login-verify.php', $key->login(passkey_challenge($b, 'webauthn-login-options.php')));
    check(!$b->isLoggedIn(), 'Trotzdem angemeldet');
});
