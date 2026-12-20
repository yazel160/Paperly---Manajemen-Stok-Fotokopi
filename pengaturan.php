<?php
// Pengaturan: Pengaturan Akun (termasuk Ganti Akun), Ganti Password, dan Backup Database.
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/layout.php';
require_login();

$pdo = db();
$tab = $_GET['tab'] ?? 'akun';
if (!in_array($tab, ['akun', 'password', 'backup'], true)) {
    $tab = 'akun';
}

$safeReturn = static function (string $fallback): string {
    $raw = trim($_POST['return_to'] ?? '');
    if ($raw !== '' && !str_contains($raw, '://') && !str_starts_with($raw, '//') && preg_match('/^[a-zA-Z0-9_.-]+\.php(\?[a-zA-Z0-9_=&%+-]*)?$/', $raw)) {
        return $raw;
    }
    return $fallback;
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? 'password';

    if ($action === 'akun') {
        $nama = trim($_POST['nama'] ?? '');
        if ($nama === '') {
            flash('error', 'Nama lengkap tidak boleh kosong.');
        } else {
            $pdo->prepare('UPDATE users SET nama = ? WHERE id = ?')
                ->execute([$nama, user()['id']]);
            $_SESSION['user']['nama'] = $nama;
            flash('success', 'Profil akun berhasil diperbarui.');
        }
        redirect($safeReturn('pengaturan.php?tab=akun'));
    }

    if ($action === 'password') {
        $lama    = $_POST['lama'] ?? '';
        $baru    = $_POST['baru'] ?? '';
        $konfirm = $_POST['konfirmasi'] ?? '';

        $st = $pdo->prepare('SELECT password FROM users WHERE id = ?');
        $st->execute([user()['id']]);
        $hash = $st->fetchColumn();

        if (!$hash || !password_verify($lama, $hash)) {
            flash('error', 'Password lama salah.');
        } elseif (strlen($baru) < 6) {
            flash('error', 'Password baru minimal 6 karakter.');
        } elseif ($baru !== $konfirm) {
            flash('error', 'Konfirmasi password tidak sama dengan password baru.');
        } else {
            $pdo->prepare('UPDATE users SET password = ? WHERE id = ?')
                ->execute([password_hash($baru, PASSWORD_DEFAULT), user()['id']]);
            flash('success', 'Password berhasil diubah.');
        }
        redirect($safeReturn('pengaturan.php?tab=password'));
    }

    if ($action === 'backup') {
        $filename = 'backup-' . DB_NAME . '-' . date('Y-m-d-His') . '.sql';
        header('Content-Type: application/sql; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Cache-Control: no-store');

        echo "-- Backup Database " . DB_NAME . " (" . APP_NAME . ")\n";
        echo "-- Tanggal: " . date('Y-m-d H:i:s') . "\n\n";
        echo "SET FOREIGN_KEY_CHECKS=0;\n\n";

        $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
        foreach ($tables as $table) {
            $safeTable = '`' . str_replace('`', '``', $table) . '`';
            $createRow = $pdo->query("SHOW CREATE TABLE {$safeTable}")->fetch(PDO::FETCH_NUM);
            echo "DROP TABLE IF EXISTS {$safeTable};\n";
            echo ($createRow[1] ?? '') . ";\n\n";

            $rows = $pdo->query("SELECT * FROM {$safeTable}")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rows as $row) {
                $cols = array_map(fn($c) => '`' . str_replace('`', '``', $c) . '`', array_keys($row));
                $vals = array_map(fn($v) => $v === null ? 'NULL' : $pdo->quote((string) $v), array_values($row));
                echo "INSERT INTO {$safeTable} (" . implode(', ', $cols) . ") VALUES (" . implode(', ', $vals) . ");\n";
            }
            if ($rows) {
                echo "\n";
            }
        }
        echo "SET FOREIGN_KEY_CHECKS=1;\n";
        exit;
    }
}

$tablesInfo = [];
if ($tab === 'backup') {
    foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t) {
        $safeT = '`' . str_replace('`', '``', $t) . '`';
        $tablesInfo[] = [
            'name' => $t,
            'rows' => (int) $pdo->query("SELECT COUNT(*) FROM {$safeT}")->fetchColumn(),
        ];
    }
}

layout_start('Pengaturan', 'pengaturan');
?>
<div class="settings-shell">
  <nav class="settings-nav" aria-label="Menu Pengaturan">
    <a class="settings-nav-item <?= $tab === 'akun' ? 'active' : '' ?>" href="pengaturan.php?tab=akun">
      <?= icon('user', 17) ?><span>Pengaturan Akun</span>
    </a>
    <a class="settings-nav-item <?= $tab === 'password' ? 'active' : '' ?>" href="pengaturan.php?tab=password">
      <?= icon('lock', 17) ?><span>Ganti Password</span>
    </a>
    <a class="settings-nav-item is-switch" href="logout.php" data-confirm="Yakin ingin ganti akun?">
      <?= icon('swap', 17) ?><span>Ganti Akun</span>
    </a>
    <a class="settings-nav-item <?= $tab === 'backup' ? 'active' : '' ?>" href="pengaturan.php?tab=backup">
      <?= icon('down', 17) ?><span>Backup Database</span>
    </a>
  </nav>

  <div class="settings-panel">
<?php if ($tab === 'akun'): ?>
    <div class="card">
      <div style="display:flex; align-items:center; gap:14px; padding-bottom:16px; margin-bottom:16px; border-bottom:1px solid var(--line)">
        <div class="avatar" style="width:52px; height:52px"><?= icon('user', 26) ?></div>
        <div>
          <h2 style="margin:0 0 4px"><?= e(user()['nama']) ?></h2>
          <div class="profile-meta">@<?= e(user()['username']) ?> &middot; <span class="badge badge-awal"><?= e(label_role((string) user()['role'])) ?></span></div>
        </div>
      </div>
      <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="akun">
        <div class="field"><label for="username">Username</label><input type="text" id="username" value="<?= e(user()['username']) ?>" disabled></div>
        <div class="field"><label for="nama">Nama lengkap</label><input type="text" id="nama" name="nama" value="<?= e(user()['nama']) ?>" required></div>
        <button class="btn btn-primary" type="submit">Simpan Profil</button>
      </form>
    </div>
<?php elseif ($tab === 'password'): ?>
    <div class="card">
      <h2>Ganti Password</h2>
      <form method="post" autocomplete="on">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="password">
        <div class="field"><label for="lama">Password lama</label><input type="password" id="lama" name="lama" autocomplete="current-password" required></div>
        <div class="field"><label for="baru">Password baru</label><input type="password" id="baru" name="baru" minlength="6" placeholder="Minimal 6 karakter" autocomplete="new-password" required></div>
        <div class="field"><label for="konfirmasi">Konfirmasi password baru</label><input type="password" id="konfirmasi" name="konfirmasi" minlength="6" autocomplete="new-password" required></div>
        <button class="btn btn-primary" type="submit">Simpan Perubahan</button>
      </form>
    </div>
<?php else: ?>
    <div class="card">
      <h2 style="margin-bottom:6px">Backup Database</h2>
      <p style="margin:0 0 16px; color:var(--muted)">Unduh salinan lengkap database <strong><?= e(DB_NAME) ?></strong> dalam format <code>.sql</code> untuk cadangan data.</p>
      <div class="table-scroll" style="margin-bottom:18px">
        <table class="table">
          <thead><tr><th>Tabel</th><th class="num">Jumlah Data</th></tr></thead>
          <tbody>
            <?php foreach ($tablesInfo as $ti): ?>
              <tr><td><?= e($ti['name']) ?></td><td class="num"><?= number_format($ti['rows'], 0, ',', '.') ?></td></tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="backup">
        <button class="btn btn-primary" type="submit"><?= icon('down', 16) ?> Download Backup (.sql)</button>
      </form>
    </div>
<?php endif; ?>
  </div>
</div>
<?php layout_end();