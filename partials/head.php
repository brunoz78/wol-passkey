<?php
/*
  Gemeinsamer Seitenkopf für alle Seiten.
  Erwartet (optional) vor dem include gesetzt:
    $page_title  - Zusatz für den Browser-Tab-Titel (z.B. "Login")
    $brand_title - grosse Überschrift (Standard: $sitename)
    $brand_sub   - Untertitel unter der Überschrift
  Danach folgt der Seiteninhalt, abgeschlossen durch partials/foot.php.
*/
$sitename    = $sitename    ?? 'Wake on LAN';
$brand_title = $brand_title ?? $sitename;
$titleSuffix = isset($page_title) && $page_title !== '' ? ' – ' . $page_title : '';
?><!DOCTYPE html>
<html lang="<?php echo htmlspecialchars(i18n_current()); ?>" data-theme="daylight">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover" />
  <link rel="stylesheet" href="<?php echo asset('smartphone.css'); ?>" />
  <title><?php echo htmlspecialchars($sitename . $titleSuffix); ?></title>
  <?php /* Installierbar als App. use-credentials, damit ein Passwortschutz im Proxy die Datei nicht aussperrt. */ ?>
  <link rel="manifest" href="manifest.php" crossorigin="use-credentials" />
  <link rel="icon" type="image/png" sizes="192x192" href="<?php echo asset('assets/icons/icon-192.png'); ?>" />
  <link rel="apple-touch-icon" href="<?php echo asset('assets/icons/apple-touch-icon.png'); ?>" />
  <meta name="apple-mobile-web-app-title" content="<?php echo htmlspecialchars($sitename, ENT_QUOTES); ?>" />
  <meta name="theme-color" content="#f8fafc" />
  <script>
    /* Theme vor dem Rendern setzen, damit es nicht kurz aufblitzt. */
    (function () {
      try {
        var t = localStorage.getItem('wol_theme');
        if (t) document.documentElement.setAttribute('data-theme', t);
      } catch (e) {}
    })();
    /* Übersetzte Texte für assets/webauthn-client.js */
    window.WOL_I18N = <?php echo json_encode(i18n_js_strings(),
        JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
  </script>
</head>
<body>
  <!-- Icon-Sammlung (einmal pro Seite, per <use> referenziert) -->
  <svg width="0" height="0" style="position:absolute" aria-hidden="true" focusable="false">
    <symbol id="i-fp" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">
      <path d="M2 12C2 6.5 6.5 2 12 2a10 10 0 0 1 8 4"/><path d="M5 19.5C5.5 18 6 15 6 12c0-.7.12-1.37.34-2"/>
      <path d="M17.29 21.02c.12-.6.43-2.3.5-3.02"/><path d="M12 10a2 2 0 0 0-2 2c0 1.02-.1 2.51-.26 4"/>
      <path d="M8.65 22c.21-.66.45-1.32.57-2"/><path d="M14 13.12c0 2.38 0 6.38-1 8.88"/>
      <path d="M2 16h.01"/><path d="M21.8 16c.2-2 .13-5.35 0-6"/><path d="M9 6.8a6 6 0 0 1 9 5.2c0 .47 0 1.17-.02 2"/>
    </symbol>
    <symbol id="i-pw" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
      <path d="M12 2v10"/><path d="M18.4 6.6a9 9 0 1 1-12.77.04"/></symbol>
    <symbol id="i-mon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
      <rect x="2" y="3" width="20" height="14" rx="2"/><path d="M8 21h8M12 17v4"/></symbol>
    <symbol id="i-sun" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
      <circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/></symbol>
    <symbol id="i-moon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
      <path d="M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9Z"/></symbol>
    <symbol id="i-spark" viewBox="0 0 24 24" fill="currentColor">
      <path d="M12 2l2.1 6L20 10l-5.9 2L12 18l-2.1-6L4 10l5.9-2L12 2Z"/></symbol>
    <symbol id="i-trash" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
      <path d="M3 6h18M8 6V4a1 1 0 0 1 1-1h6a1 1 0 0 1 1 1v2M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/></symbol>
    <symbol id="i-back" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
      <path d="M19 12H5M12 19l-7-7 7-7"/></symbol>
    <symbol id="i-plus" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
      <path d="M12 5v14M5 12h14"/></symbol>
    <symbol id="i-menu" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
      <path d="M3 6h18M3 12h18M3 18h18"/></symbol>
    <symbol id="i-close" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
      <path d="M18 6 6 18M6 6l12 12"/></symbol>
    <symbol id="i-logout" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
      <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="M16 17l5-5-5-5"/><path d="M21 12H9"/></symbol>
    <symbol id="i-globe" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
      <circle cx="12" cy="12" r="9"/><path d="M3 12h18"/><path d="M12 3a14 14 0 0 1 0 18a14 14 0 0 1 0-18Z"/></symbol>
    <symbol id="i-info" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
      <circle cx="12" cy="12" r="9"/><path d="M12 11v5.5"/><path d="M12 7.5h.01"/></symbol>
    <symbol id="i-check" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
      <path d="M20 6 9 17l-5-5"/></symbol>
    <symbol id="i-archive" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
      <rect x="3" y="4" width="18" height="4" rx="1"/><path d="M5 8v10a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8"/><path d="M10 13h4"/></symbol>
    <symbol id="i-download" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
      <path d="M12 3v11"/><path d="M8 9l4 4 4-4"/><path d="M4 19h16"/></symbol>
    <symbol id="i-upload" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
      <path d="M12 21V10"/><path d="M8 14l4-4 4 4"/><path d="M4 19h16"/></symbol>
    <symbol id="i-chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
      <path d="M6 9l6 6 6-6"/></symbol>
    <symbol id="i-clock" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
      <circle cx="12" cy="12" r="9"/><path d="M12 7v5l3.5 2"/></symbol>
    <symbol id="i-history" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
      <path d="M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"/><path d="M3 3v5h5"/><path d="M12 7v5l4 2"/></symbol>
    <symbol id="i-lock" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
      <rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></symbol>
    <symbol id="i-grip" viewBox="0 0 24 24" fill="currentColor">
      <circle cx="9" cy="6" r="1.5"/><circle cx="15" cy="6" r="1.5"/>
      <circle cx="9" cy="12" r="1.5"/><circle cx="15" cy="12" r="1.5"/>
      <circle cx="9" cy="18" r="1.5"/><circle cx="15" cy="18" r="1.5"/></symbol>
  </svg>

  <div class="app">
    <div class="topbar">
      <?php $langs = i18n_languages(); $curLang = i18n_current(); ?>
      <?php if (!empty($show_menu)):
        $cur = basename($_SERVER['SCRIPT_NAME'] ?? 'index.php');
        $navItems = [
          'index.php'           => ['i-pw',     'nav.wake'],
          'devices.php'         => ['i-mon',    'nav.devices'],
          'register-passkey.php'=> ['i-fp',     'nav.passkey'],
          'schedule.php'        => ['i-clock',  'nav.schedule'],
          'log.php'             => ['i-history','nav.log'],
          'backup.php'          => ['i-archive','nav.backup'],
          'logout.php'          => ['i-logout', 'nav.logout'],
        ];
      ?>
        <input type="checkbox" id="navToggle" class="nav-toggle" hidden />
        <label for="navToggle" class="hamburger" aria-label="<?php te('nav.open'); ?>"><svg><use href="#i-menu"/></svg></label>
        <label for="navToggle" class="nav-overlay" aria-hidden="true"></label>
        <nav class="nav-menu" aria-label="<?php te('nav.aria'); ?>">
          <div class="nav-head">
            <span><?php echo htmlspecialchars($sitename); ?></span>
            <label for="navToggle" class="nav-close" aria-label="<?php te('nav.close'); ?>"><svg><use href="#i-close"/></svg></label>
          </div>
          <?php foreach ($navItems as $href => $it): ?>
            <?php if ($href === 'logout.php'): ?>
              <?php /* Abmelden per POST mit CSRF-Token, damit fremde Seiten niemanden per Link abmelden können. */ ?>
              <form method="post" action="logout.php" class="nav-form">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(csrf_token(), ENT_QUOTES); ?>" />
                <button type="submit" class="nav-menu-btn">
                  <svg><use href="#<?php echo $it[0]; ?>"/></svg><span><?php te($it[1]); ?></span>
                </button>
              </form>
            <?php continue; endif; ?>
            <a href="<?php echo $href; ?>"<?php echo $href === $cur ? ' class="active" aria-current="page"' : ''; ?>>
              <svg><use href="#<?php echo $it[0]; ?>"/></svg><?php te($it[1]); ?>
            </a>
          <?php endforeach; ?>

          <div class="nav-sep"></div>
          <details class="nav-lang">
            <summary class="nav-label">
              <svg><use href="#i-globe"/></svg><?php te('nav.language'); ?>
              <span class="nav-lang-cur"><?php echo htmlspecialchars($langs[$curLang] ?? $curLang); ?></span>
              <svg class="nav-lang-chev"><use href="#i-chevron"/></svg>
            </summary>
            <?php foreach ($langs as $code => $label): ?>
              <a class="lang<?php echo $code === $curLang ? ' active' : ''; ?>" href="?lang=<?php echo urlencode($code); ?>"
                 <?php echo $code === $curLang ? 'aria-current="true"' : ''; ?>><?php echo htmlspecialchars($label); ?></a>
            <?php endforeach; ?>
          </details>

          <div class="nav-sep"></div>
          <a href="https://github.com/brunoz78/wol-passkey" target="_blank" rel="noopener">
            <svg><use href="#i-info"/></svg><?php te('nav.about', WOL_VERSION); ?>
          </a>
          <button type="button" class="nav-menu-btn" id="waUpdateCheckBtn"
                  data-csrf="<?php echo htmlspecialchars(csrf_token(), ENT_QUOTES); ?>">
            <svg><use href="#i-spark"/></svg><span id="waUpdateCheckLabel"><?php te('nav.check_update'); ?></span>
          </button>
          <p class="nav-php">PHP <?php echo htmlspecialchars(wol_php_version()); ?></p>
        </nav>
      <?php else: ?>
        <?php /* Login/Setup haben kein Menü - hier ein kompakter Sprachumschalter als Ausklapp-Button. */ ?>
        <details class="lang-switch">
          <summary aria-label="<?php te('lang.aria'); ?>" title="<?php echo htmlspecialchars($langs[$curLang] ?? $curLang); ?>">
            <?php echo htmlspecialchars(strtoupper($curLang)); ?>
          </summary>
          <div class="lang-switch-menu" role="group" aria-label="<?php te('lang.aria'); ?>">
            <?php foreach ($langs as $code => $label): ?>
              <a href="?lang=<?php echo urlencode($code); ?>"
                 class="<?php echo $code === $curLang ? 'active' : ''; ?>"
                 <?php echo $code === $curLang ? 'aria-current="true"' : ''; ?>><?php echo htmlspecialchars($label); ?></a>
            <?php endforeach; ?>
          </div>
        </details>
      <?php endif; ?>

      <div class="theme-switch" role="group" aria-label="<?php te('theme.aria'); ?>">
        <button type="button" data-theme-btn="daylight" aria-label="<?php te('theme.light'); ?>" title="<?php te('theme.light'); ?>"><svg><use href="#i-sun"/></svg></button>
        <button type="button" data-theme-btn="midnight" aria-label="<?php te('theme.dark'); ?>" title="<?php te('theme.dark'); ?>"><svg><use href="#i-moon"/></svg></button>
        <button type="button" data-theme-btn="vivid" aria-label="<?php te('theme.vivid'); ?>" title="<?php te('theme.vivid'); ?>"><svg><use href="#i-spark"/></svg></button>
      </div>
    </div>

    <header class="brand">
      <h1><?php echo htmlspecialchars($brand_title); ?></h1>
      <?php if (!empty($brand_sub)): ?><p class="sub"><?php echo htmlspecialchars($brand_sub); ?></p><?php endif; ?>
    </header>

    <?php if (!empty($show_menu)): $wolUpdate = wol_update_check(); ?>
      <?php if (!empty($wolUpdate['available'])): ?>
        <p class="update-hint">
          <a href="<?php echo htmlspecialchars($wolUpdate['url']); ?>" target="_blank" rel="noopener">
            <svg><use href="#i-spark"/></svg><?php te('update.available', $wolUpdate['latest']); ?>
          </a>
        </p>
      <?php endif; ?>
      <?php $wolPhp = wol_php_hint(); if ($wolPhp !== null): ?>
        <details class="php-hint">
          <summary><?php $wolPhp['type'] === 'end'
              ? te('php.end', wol_php_branch())
              : te('php.outdated', wol_php_version(), $wolPhp['latest']); ?></summary>
          <p><?php te('php.howto'); ?></p>
          <p><?php te('php.backport'); ?></p>
          <form method="post" action="php-hint.php">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(csrf_token(), ENT_QUOTES); ?>" />
            <input type="hidden" name="hint" value="<?php echo htmlspecialchars($wolPhp['id'], ENT_QUOTES); ?>" />
            <button type="submit"><?php te('php.hide'); ?></button>
          </form>
        </details>
      <?php endif; ?>
    <?php endif; ?>
