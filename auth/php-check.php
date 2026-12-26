<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/datafile.php';

/*
  Hinweis auf veraltetes PHP: Fragt höchstens 1x täglich bei php.net nach, ob
  es für den laufenden Zweig (z.B. 8.4) ein neueres Sicherheitsupdate gibt und
  wie lange der Zweig noch gepflegt wird. So erfährt man von einer Lücke in
  PHP, ohne dass dafür eine neue Version dieser App erscheinen muss.

  Verglichen wird die Version, die diese Seite gerade ausführt - der Hinweis
  bleibt also auch dann stehen, wenn PHP zwar aktualisiert, aber der Dienst
  nicht neu gestartet wurde. Übermittelt wird nur der Zweig, sonst nichts.
  Netzwerkfehler werden verschluckt.
*/

define('WOL_PHP_CACHE_FILE', __DIR__ . '/php-check-data.php');
define('WOL_PHP_RETRY', 3600); // nach einem Fehlschlag so lange nicht erneut versuchen

function wol_php_branch() {
    return PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION;
}

/* Ohne Anhängsel der Distribution wie "-1ubuntu2". */
function wol_php_version() {
    return wol_php_branch() . '.' . PHP_RELEASE_VERSION;
}

function wol_php_fetch($path) {
    $ctx = stream_context_create(['http' => [
        'method'  => 'GET',
        'header'  => "User-Agent: wol-passkey-update-check\r\nAccept: application/json\r\n",
        'timeout' => 3,
    ]]);
    $json = @file_get_contents('https://www.php.net/releases/' . $path, false, $ctx);
    $data = $json !== false ? json_decode($json, true) : null;
    return is_array($data) ? $data : null;
}

/* Höchste als Sicherheitsupdate markierte Version des Zweigs, sonst null. */
function wol_php_latest_security(array $releases, $branch) {
    $latest = null;
    foreach ($releases as $version => $info) {
        if (preg_match('/^' . preg_quote($branch, '/') . '\.\d+$/', (string)$version) === 1
            && is_array($info) && in_array('security', (array)($info['tags'] ?? []), true)
            && ($latest === null || version_compare($version, $latest, '>'))) {
            $latest = (string)$version;
        }
    }
    return $latest;
}

/* Letzter Tag mit Sicherheitsupdates als "JJJJ-MM-TT", sonst null. */
function wol_php_support_end(array $branches, $branch) {
    foreach ($branches as $info) {
        if (is_array($info) && ($info['branch'] ?? null) === $branch
            && preg_match('/^\d{4}-\d\d-\d\d/', (string)($info['security_support_end'] ?? ''), $m) === 1) {
            return $m[0];
        }
    }
    return null;
}

/* Fragt php.net sofort ab. Bei einem Fehler bleibt der bisherige Stand erhalten. */
function wol_php_check_now() {
    $branch = wol_php_branch();
    $releases = wol_php_fetch('?json&version=' . $branch . '&max=100');
    $branches = $releases !== null ? wol_php_fetch('branches.php') : null;
    $now = time();

    wol_datafile_update(WOL_PHP_CACHE_FILE, function ($data) use ($branch, $releases, $branches, $now) {
        if ($releases === null || $branches === null) {
            $data['retry_at'] = $now + WOL_PHP_RETRY;
            return $data;
        }
        return [
            'checked_at' => $now,
            'branch'     => $branch,
            'security'   => wol_php_latest_security($releases, $branch),
            'end'        => wol_php_support_end($branches, $branch),
            'hidden'     => $data['hidden'] ?? null,
        ];
    });
}

/*
  Aktueller Hinweis oder null. 'id' benennt den Anlass: Ausgeblendet wird nur
  dieser, das nächste Sicherheitsupdate meldet sich wieder.
*/
function wol_php_hint() {
    $data = wol_datafile_read(WOL_PHP_CACHE_FILE);
    $now = time();
    $stale = ($data['branch'] ?? '') !== wol_php_branch()
        || $now - (int)($data['checked_at'] ?? 0) > WOL_UPDATE_CHECK_INTERVAL;
    // Ohne Schreibrecht liesse sich das Ergebnis nicht merken, und jeder
    // Seitenaufruf würde erneut nachfragen.
    if ($stale && $now >= (int)($data['retry_at'] ?? 0) && is_writable(__DIR__)) {
        wol_php_check_now();
        $data = wol_datafile_read(WOL_PHP_CACHE_FILE);
    }
    if (($data['branch'] ?? '') !== wol_php_branch()) {
        return null; // noch nie erfolgreich geprüft
    }

    $hint = null;
    if (is_string($data['end'] ?? null) && date('Y-m-d') > $data['end']) {
        $hint = ['id' => 'end-' . $data['branch'], 'type' => 'end', 'latest' => null];
    } elseif (is_string($data['security'] ?? null) && version_compare($data['security'], wol_php_version(), '>')) {
        $hint = ['id' => $data['security'], 'type' => 'outdated', 'latest' => $data['security']];
    }
    return $hint !== null && ($data['hidden'] ?? null) !== $hint['id'] ? $hint : null;
}

function wol_php_hint_hide($id) {
    return wol_datafile_update(WOL_PHP_CACHE_FILE, function ($data) use ($id) {
        $data['hidden'] = $id;
        return $data;
    });
}
