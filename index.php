<?php
// Flowchart: Mulai > Login pengguna > Data valid? (Tidak: kembali ke login, Ya: menu utama)
require __DIR__ . '/includes/bootstrap.php';

if (user()) {
    redirect('dashboard.php');
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    $st = db()->prepare('SELECT id, nama, username, password, role FROM users WHERE username = ?');
    $st->execute([$username]);
    $u = $st->fetch();

    if ($u && password_verify($password, $u['password'])) {
        session_regenerate_id(true);
        $_SESSION['user'] = [
            'id'       => (int) $u['id'],
            'nama'     => $u['nama'],
            'username' => $u['username'],
            'role'     => $u['role'],
        ];
        redirect('dashboard.php');
    }
    $error = 'Username atau password salah.';
}
?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="description" content="Masuk ke Paperly untuk mencatat stok awal, barang masuk, pemakaian, dan membaca laporan persediaan.">
<meta name="theme-color" content="#146C34">
<title>Masuk - <?= e(APP_NAME) ?></title>
<script>try{var __t=localStorage.getItem('theme');if(!__t&&window.matchMedia&&matchMedia('(prefers-color-scheme: dark)').matches)__t='dark';if(__t==='dark'||__t==='pekat'||__t==='hitam'){document.documentElement.setAttribute('data-theme','dark');if(__t!=='dark')document.documentElement.setAttribute('data-tone',__t);}}catch(e){}</script>
<link rel="icon" href="assets/logo.png?v=<?= @filemtime(__DIR__ . '/assets/logo.png') ?: 1 ?>" type="image/png">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<?php /* Halaman masuk hanya butuh CSS dasar, kerangka, komponen, dan tema. */ ?>
<?= stylesheet('base.css') ?>
<?= stylesheet('layout.css') ?>
<?= stylesheet('components.css') ?>
<?= stylesheet('login.css') ?>
<?= stylesheet('responsive.css') ?>
<?= stylesheet('motion.css') ?>
<?= stylesheet('theme.css') ?>
<script defer src="assets/app.js?v=<?= @filemtime(__DIR__ . '/assets/app.js') ?: 1 ?>"></script>
<script defer src="assets/motion.js?v=<?= @filemtime(__DIR__ . '/assets/motion.js') ?: 1 ?>"></script>
</head>
<body>
<div class="lg-page">
  <div class="lg-blob lg-blob-a" aria-hidden="true"></div>
  <div class="lg-blob lg-blob-b" aria-hidden="true"></div>

  <a class="lg-brand" href="index.php" aria-label="<?= e(APP_NAME) ?> - Sistem Manajemen Fotokopi">
    <span class="lg-logo" aria-hidden="true"></span>
    <span class="brand-text">
      <span class="brand-name"><?= e(APP_NAME) ?></span>
      <span class="brand-sub">Sistem Manajemen Fotokopi</span>
    </span>
  </a>

  <main class="lg-card stagger-item" style="--stagger: 1">
    <header class="lg-top">
      <button type="button" class="round-btn theme-btn" id="themeToggle" title="Ganti tema" aria-label="Ganti mode terang atau gelap">
        <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
          <defs><mask id="moonMask"><rect x="-4" y="-4" width="32" height="32" fill="#fff"/><circle class="moon-cut" cx="25" cy="7" r="6" fill="#000"/></mask></defs>
          <circle class="sun-core" cx="12" cy="12" r="4.5" mask="url(#moonMask)" fill="currentColor"/>
          <g class="sun-rays"><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/></g>
        </svg>
      </button>
    </header>

    <section class="lg-form-side">
      <form class="lg-form" method="post" autocomplete="on">
        <h1>Masuk<span class="lg-underline" aria-hidden="true"></span></h1>
        <p class="lg-sub">Kelola stok kertas dan perlengkapan fotokopimu di sini.</p>

        <?php if ($error): ?>
          <div class="alert alert-error" role="alert"><?= icon('alert', 18) ?><span><?= e($error) ?></span></div>
        <?php endif; ?>

        <?= csrf_field() ?>
        <div class="lg-field">
          <label class="sr-only" for="username">Username</label>
          <span class="lg-ico" aria-hidden="true"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="4"/><path d="M4 21c0-4.4 3.6-7 8-7s8 2.6 8 7"/></svg></span>
          <input type="text" id="username" name="username" value="<?= e($_POST['username'] ?? '') ?>" placeholder="Username" autocomplete="username" required autofocus>
        </div>

        <div class="lg-field login-pass-wrap">
          <label class="sr-only" for="password">Password</label>
          <span class="lg-ico" aria-hidden="true"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="11" width="16" height="10" rx="3"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg></span>
          <input type="password" id="password" name="password" placeholder="Password" autocomplete="current-password" required>
          <button type="button" id="togglePassword" class="login-eye-btn" aria-label="Tampilkan atau sembunyikan password" title="Tampilkan password">
            <svg class="eye-on" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/>
              <circle cx="12" cy="12" r="3"/>
            </svg>
            <svg class="eye-off" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/>
              <circle cx="12" cy="12" r="3"/>
              <line x1="3" y1="3" x2="21" y2="21"/>
            </svg>
          </button>
        </div>

        <button class="btn btn-primary lg-submit" type="submit">Masuk</button>
        <a class="btn btn-light lg-guide" href="panduan.php">
          <?= icon('down', 17) ?> Unduh Panduan Penggunaan (.doc)
        </a>
      </form>
    </section>

    <aside class="lg-panel" aria-hidden="true">
      <span class="lg-ring lg-ring-1"></span>
      <span class="lg-ring lg-ring-2"></span>
      <span class="lg-ring lg-ring-3"></span>
      <div class="lg-stage" id="lapStage" aria-label="Printer 3D, seret untuk memutar">
        <svg class="lg-decor" viewBox="0 0 560 440" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
<defs><linearGradient id="lgCoin" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#14532D"/><stop offset="1" stop-color="#22C55E"/></linearGradient><linearGradient id="lgBall" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#E11D48"/><stop offset="1" stop-color="#FB7185"/></linearGradient></defs>
<g class="lg-float-a"><ellipse cx="86" cy="86" rx="24" ry="16" transform="rotate(24 86 86)" fill="#22C55E"/><ellipse cx="88" cy="80" rx="24" ry="16" transform="rotate(24 88 80)" fill="#C6F36B"/><path d="M88 80 L109 88 A24 16 24 0 1 73 93 Z" fill="url(#lgCoin)"/></g>
<circle class="lg-float-b" cx="494" cy="70" r="11" fill="url(#lgBall)" opacity=".9"/>
<g transform="translate(430 330)"><g class="lg-float-b"><rect width="92" height="40" rx="12" fill="#fff" stroke="#D6EBDD"/><circle cx="20" cy="20" r="9" fill="#DCF3E4"/><path d="M15.5 20.5 L19 24 L25 16.5" stroke="#146C34" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/><rect x="36" y="13" width="42" height="5" rx="2.5" fill="#146C34"/><rect x="36" y="23" width="28" height="4.5" rx="2.2" fill="#BFE8CB"/></g></g>
</svg>
        <div class="lap3d-wrap"><div class="lap3d" id="lap3d">
          <div class="lap-shadow"></div>
          <div class="lap-base">
            <div class="f p-top"><svg viewBox="0 0 320 200" width="320" height="200" xmlns="http://www.w3.org/2000/svg"><rect x="22" y="24" width="276" height="130" rx="10" fill="#EAF1EC" stroke="#C9D8CE"/><rect x="34" y="36" width="252" height="106" rx="6" fill="#D6E3DB" opacity=".7"/><circle cx="288" cy="176" r="5" fill="#22C55E"/><rect x="22" y="170" width="60" height="12" rx="6" fill="#C9D8CE"/></svg></div>
            <div class="f p-bot"></div>
            <div class="f p-front"><div class="p-brand">workplus</div><svg viewBox="0 0 320 100" width="320" height="100" xmlns="http://www.w3.org/2000/svg" style="position:absolute;left:0;top:0"><rect x="196" y="12" width="104" height="34" rx="8" fill="#14301F"/><rect x="204" y="19" width="48" height="6" rx="3" fill="#4ADE80"/><rect x="204" y="30" width="30" height="5" rx="2.5" fill="#86EFAC" opacity=".6"/><circle cx="270" cy="29" r="6" fill="#22C55E"/><circle cx="288" cy="29" r="4" fill="#FB7185"/><rect x="40" y="60" width="240" height="18" rx="6" fill="#1B2A22"/><rect x="40" y="86" width="240" height="3" rx="1.5" fill="#B3C4B9"/></svg></div>
            <div class="f p-back"></div><div class="f p-left"></div><div class="f p-right"></div>
            <div class="f p-tray"></div>
            <div class="f p-paper"></div>
          </div>
        </div></div>
        <div class="lg-hint" id="lapHint"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12a9 9 0 1 1-3-6.7"/><path d="M21 3v6h-6"/></svg> Seret untuk memutar</div>
      </div>
    </aside>
  </main>
  <footer class="app-footer lg-footer">Paperly v1.0 &bull; Sistem Informasi Manajemen Fotokopi kelompok 1</footer>
</div>
<script>
(function () {
  var lap = document.getElementById('lap3d'), stage = document.getElementById('lapStage'), hint = document.getElementById('lapHint');
  if (!lap || !stage) return;
  var reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  var curExtra = 0, rx = -24, ry = -30, vx = 0, vy = 0, drag = false, lastX = 0, lastY = 0, touched = false, t0 = performance.now();
  function paint(extra) {
    lap.style.setProperty('--rx', rx.toFixed(2) + 'deg');
    lap.style.setProperty('--ry', (ry + (extra || 0)).toFixed(2) + 'deg');
  }
  function loop(t) {
    if (!drag) {
      if (Math.abs(vx) > .01 || Math.abs(vy) > .01) {
        ry += vx; rx = Math.max(-85, Math.min(15, rx + vy)); vx *= .94; vy *= .94;
      }
    }
    curExtra = touched || reduce ? 0 : Math.sin((t - t0) / 1400) * 9;
    paint(curExtra);
    requestAnimationFrame(loop);
  }
  stage.addEventListener('pointerdown', function (e) {
    if (!touched) ry += curExtra; drag = true; touched = true; lastX = e.clientX; lastY = e.clientY; vx = vy = 0;
    stage.setPointerCapture(e.pointerId); stage.classList.add('is-drag');
    if (hint) hint.classList.add('gone');
  });
  stage.addEventListener('pointermove', function (e) {
    if (!drag) return;
    var dx = e.clientX - lastX, dy = e.clientY - lastY; lastX = e.clientX; lastY = e.clientY;
    ry += dx * .6; rx = Math.max(-85, Math.min(15, rx - dy * .4)); vx = dx * .6; vy = -dy * .4;
  });
  function up() { drag = false; stage.classList.remove('is-drag'); }
  stage.addEventListener('pointerup', up); stage.addEventListener('pointercancel', up);
  requestAnimationFrame(loop);
})();
</script>
</body>
</html>