<?php
session_start();
require_once __DIR__ . '/config.php';

if (!isset($_SESSION['kullanici_rol']) || $_SESSION['kullanici_rol'] !== 'galerici') {
  header("Location: giris.php"); exit;
}
if (!isset($pdo) || !($pdo instanceof PDO)) die("config.php içinde \$pdo bulunamadı.");
function e($s){ return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8'); }

$galericiId = (int)($_SESSION['kullanici_id'] ?? 0);
if ($galericiId <= 0) die("Geçersiz oturum.");

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) die("Geçersiz id.");

/* === ESERLER (sergici + fiyat dahil) === */
$eserStmt = $pdo->prepare("
  SELECT
    e.EserID,
    e.Baslik,
    e.Fiyat,
    e.SergiciID,
    s.AdSoyad AS SergiciAdSoyad
  FROM eserler e
  INNER JOIN sergiciler s ON s.SergiciID = e.SergiciID
  WHERE e.GalericiID = :gid
  ORDER BY e.Baslik
");
$eserStmt->execute([':gid' => $galericiId]);
$eserler = $eserStmt->fetchAll(PDO::FETCH_ASSOC);

/* === MÜŞTERİYİ ÇEK === */
$stmt = $pdo->prepare("
  SELECT *
  FROM musteriler
  WHERE MusteriID=:id AND GalericiID=:gid
");
$stmt->execute([':id'=>$id, ':gid'=>$galericiId]);
$m = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$m) die("Kayıt bulunamadı.");

/* === FORM DEFAULT === */
$mesaj=''; $tur='alert-error';

$adsoyad   = $m['AdSoyad'] ?? '';
$eposta    = $m['Eposta'] ?? '';
$notlar    = $m['Notlar'] ?? '';

$eserid    = (int)($m['EserID'] ?? 0);
$sergiciid = (int)($m['SergiciID'] ?? 0);
$fiyat     = (string)($m['Fiyat'] ?? '');

/* ✅ AD SOYAD: sadece harf + boşluk, en az 3 harf, çift boşluk yok */
function validateAdSoyadLettersSpaces(string $name): array {
  $errors = [];
  $name = trim($name);

  // En az 3 harf olsun (boşluklar sayılmasın)
  $onlyLetters = preg_replace('/[^\p{L}]/u', '', $name);
  if (mb_strlen($onlyLetters, 'UTF-8') < 3) {
    $errors[] = "Ad Soyad en az 3 harf içermeli.";
  }

  // Sadece harf ve boşluk
  if (!preg_match('/^[\p{L} ]+$/u', $name)) {
    $errors[] = "Ad Soyad sadece harf ve boşluk içermeli (sayı/özel karakter olamaz).";
  }

  // Art arda iki boşluk olmasın
  if (preg_match('/\s{2,}/u', $name)) {
    $errors[] = "Ad Soyad içinde ardışık boşluk olamaz.";
  }

  return $errors;
}

/* ✅ Fiyat kuralı: sadece sayı, 0/negatif yok, çok yüksek yok */
function validateFiyatDigits(string $raw, int $max = 1000000): array {
  $errors = [];
  $raw = trim($raw);

  if ($raw === '') {
    $errors[] = "Fiyat zorunlu.";
    return $errors;
  }
  if (!ctype_digit($raw)) {
    $errors[] = "Fiyat sadece sayı olmalı (virgül/nokta/harf kabul edilmez).";
    return $errors;
  }

  $val = (int)$raw;

  if ($val <= 0) {
    $errors[] = "Fiyat 0 veya negatif olamaz.";
  }
  if ($val > $max) {
    $errors[] = "Fiyat çok yüksek. En fazla " . number_format($max, 0, ',', '.') . " olmalı.";
  }
  return $errors;
}

/* === helper: DB'den eser doğrula === */
function eserDetay(PDO $pdo, int $eserId, int $galericiId): ?array {
  $st = $pdo->prepare("
    SELECT EserID, SergiciID, Fiyat
    FROM eserler
    WHERE EserID = :eid AND GalericiID = :gid
    LIMIT 1
  ");
  $st->execute([':eid'=>$eserId, ':gid'=>$galericiId]);
  $row = $st->fetch(PDO::FETCH_ASSOC);
  return $row ?: null;
}

if ($_SERVER['REQUEST_METHOD']==='POST') {

  /* ====== SİLME İŞLEMİ ====== */
  if (isset($_POST['sil'])) {
    $del = $pdo->prepare("
      DELETE FROM musteriler
      WHERE MusteriID = :id AND GalericiID = :gid
      LIMIT 1
    ");
    $ok = $del->execute([':id'=>$id, ':gid'=>$galericiId]);

    if ($ok) {
      header("Location: galericimusteribilgileri.php?msg=silindi");
      exit;
    } else {
      $mesaj = "Silme sırasında hata oluştu.";
      $tur = 'alert-error';
    }
  }

  /* ====== GÜNCELLEME İŞLEMİ ====== */
  $adsoyad = trim($_POST['adsoyad'] ?? '');
  $eposta  = trim($_POST['eposta'] ?? '');
  $notlar  = trim($_POST['notlar'] ?? '');

  $eserid  = (int)($_POST['eserid'] ?? 0);

  // ✅ fiyat sadece sayı (int)
  $fiyatRaw = trim($_POST['fiyat'] ?? '');
  $fiyat = 0;

  if ($adsoyad === '') {
    $mesaj="Ad Soyad zorunlu.";
  } else {
    $nameErrors = validateAdSoyadLettersSpaces($adsoyad);
    if (!empty($nameErrors)) {
      $mesaj = implode(' ', $nameErrors);
    }
  }

  if ($mesaj === '' && $eserid <= 0) {
    $mesaj="Eser seçmelisin.";
  }

  if ($mesaj === '') {
    $priceErrors = validateFiyatDigits($fiyatRaw, 1000000);
    if (!empty($priceErrors)) {
      $mesaj = implode(' ', $priceErrors);
    } else {
      $fiyat = (int)$fiyatRaw;
    }
  }

  if ($mesaj === '') {
    $detay = eserDetay($pdo, $eserid, $galericiId);
    if (!$detay) {
      $mesaj = "Seçilen eser bulunamadı.";
    } else {
      // sergici mutlaka eserden gelsin (kullanıcı oynasa bile)
      $sergiciid = (int)$detay['SergiciID'];

      $up = $pdo->prepare("
        UPDATE musteriler
        SET
          AdSoyad = :ad,
          Eposta  = :ep,
          Notlar  = :not,
          EserID  = :eser,
          SergiciID = :sergici,
          Fiyat   = :fiyat
        WHERE MusteriID=:id AND GalericiID=:gid
      ");
      $ok = $up->execute([
        ':ad'=>$adsoyad,
        ':ep'=>($eposta !== '' ? $eposta : null),
        ':not'=>($notlar !== '' ? $notlar : null),
        ':eser'=>$eserid,
        ':sergici'=>$sergiciid,
        ':fiyat'=>$fiyat,
        ':id'=>$id,
        ':gid'=>$galericiId
      ]);

      if ($ok) {
        header("Location: galericimusteribilgileri.php");
        exit;
      }
      $mesaj="Güncelleme sırasında hata oluştu.";
    }
  }
}
?>
<!doctype html>
<html lang="tr">
<head>
  <meta charset="utf-8">
  <title>Müşteri Düzenle</title>

<style>
:root{--primary:#1d2733;--accent:#F8D8A0;--panel:#4b6789;--text:#333;--bg:#f2f2f2}
*{box-sizing:border-box}
body{margin:0;font-family:Arial,sans-serif;background:var(--bg);color:var(--text);padding-top:78px}
a{text-decoration:none;color:inherit}

header.navbar{width:100%;background:var(--primary);border-bottom:3px solid var(--accent);padding:12px 36px;display:flex;justify-content:space-between;align-items:center;position:fixed;top:0;left:0;z-index:999;color:#fff}
header.navbar .logo .art-flow-logo{display:flex;gap:10px}
header.navbar .logo span{font-weight:800;font-size:22px;letter-spacing:2px}
header.navbar .slogan{font-size:12px;opacity:.8}
header.navbar .nav-links{display:flex;gap:16px;flex-wrap:wrap}
header.navbar .nav-links a{padding:10px 14px;border-radius:999px;font-weight:600;color:#fff}
header.navbar .nav-links a:hover{background:rgba(255,255,255,.08)}
header.navbar .nav-links a.active{background:var(--accent);color:#000}
header.navbar .nav-links a[href="cikis.php"]{background:#000;color:#fff}

.main-content{padding:40px 20px;display:flex;justify-content:center}
.form-wrapper{max-width:720px;width:100%;background:var(--panel);border-radius:44px;padding:42px 54px;box-shadow:0 10px 26px rgba(0,0,0,.18)}
.form-wrapper h2{margin:0 auto 24px;width:80%;text-align:center;background:#fff;color:#111;padding:14px;border-radius:999px}
.form-wrapper form{display:flex;flex-direction:column;gap:14px}
.form-wrapper label{color:#fff;font-weight:700;font-size:13px;margin-left:10px}
.form-wrapper input,.form-wrapper textarea,.form-wrapper select{
  width:100%;padding:14px 18px;border:0;border-radius:16px;outline:none;background:#fff;font-size:15px
}
.form-wrapper textarea{min-height:110px;resize:vertical}

.actions{display:flex;gap:10px;justify-content:center;margin-top:10px;flex-wrap:wrap}
.btn{background:#fff;color:#111;border:0;padding:12px 18px;border-radius:999px;font-weight:800;cursor:pointer}
.btn:hover{opacity:.95}
.btn-dark{background:#000;color:#fff}

/* SİL BUTONU (kırmızı) */
.btn-danger{background:#b42318;color:#fff}
.btn-danger:hover{opacity:.95}

.alert{max-width:720px;margin:0 auto 14px;padding:12px 14px;border-radius:12px;font-weight:700}
.alert-error{background:#fde8e8;color:#b42318}

@media (max-width:900px){
  header.navbar{padding:10px 18px;flex-direction:column;align-items:flex-start;gap:10px}
  .form-wrapper{padding:32px 20px;border-radius:28px}
  .form-wrapper h2{width:100%}
}
</style>
</head>

<body>

<header class="navbar">
  <div class="logo">
    <div class="art-flow-logo">
      <span class="art-text">ART</span>
      <span class="flow-text">FLOW</span>
    </div>
    <p class="slogan">DİJİTAL SANAT GALERİSİ</p>
  </div>

  <nav class="nav-links">
    <a href="galericidashboard.php" class="active">Dashboard</a>
    <a href="galericisergicitanimlama.php">Sergici Tanımlama</a>
    <a href="galericimusteribilgileri.php">Müşteri Bilgileri</a>
    <a href="galericisergiler.php">Sergiler</a>
    <a href="galericiraporlar.php">Raporlar</a>
    <a href="galericiprofilim.php">Profilim</a>
    <a href="cikis.php" class="logout-btn">Çıkış Yap</a>
  </nav>
</header>

<main class="main-content">
  <div class="form-wrapper">

    <h2>MÜŞTERİ DÜZENLE</h2>

    <?php if($mesaj): ?>
      <div class="alert <?= e($tur) ?>"><?= e($mesaj) ?></div>
    <?php endif; ?>

    <form method="post" id="musteriForm">

      <label>Ad Soyad *</label>
      <input name="adsoyad" value="<?= e($adsoyad) ?>" required
             pattern="^(?=.{3,}$)[A-Za-zÇĞİÖŞÜçğıöşü]+( [A-Za-zÇĞİÖŞÜçğıöşü]+)*$"
             title="Ad Soyad sadece harf ve tek boşluk içerebilir. En az 3 harf olmalı.">

      <label>E-posta</label>
      <input type="email" name="eposta" value="<?= e($eposta) ?>">

      <label>Eser *</label>
      <select name="eserid" id="eserSelect" required>
        <option value="">Eser seçiniz</option>
        <?php foreach($eserler as $eRow): ?>
          <option
            value="<?= (int)$eRow['EserID'] ?>"
            data-fiyat="<?= e((string)$eRow['Fiyat']) ?>"
            data-sergici="<?= (int)$eRow['SergiciID'] ?>"
            data-sergici-adi="<?= e($eRow['SergiciAdSoyad']) ?>"
            <?= ($eserid == (int)$eRow['EserID']) ? 'selected' : '' ?>
          >
            <?= e($eRow['Baslik']) ?> — <?= e($eRow['SergiciAdSoyad']) ?>
          </option>
        <?php endforeach; ?>
      </select>

      <label>Sergici</label>
      <input type="text" id="sergiciText" readonly placeholder="Eser seçince otomatik gelir">

      <input type="hidden" name="sergiciid" id="sergiciIdInput" value="<?= (int)$sergiciid ?>">

      <label>Fiyat (₺) *</label>
      <input type="number" name="fiyat" id="fiyatInput"
             step="1" min="1" max="1000000"
             value="<?= e((string)$fiyat) ?>" required>

      <label>Notlar</label>
      <textarea name="notlar"><?= e($notlar) ?></textarea>

      <div class="actions">
        <button class="btn" type="submit" name="guncelle" value="1">Güncelle</button>

        <a class="btn btn-dark" href="galericimusteribilgileri.php">Geri</a>

        <button class="btn btn-danger" type="submit" name="sil" value="1" id="silBtn">
          Müşteri Sil
        </button>
      </div>
    </form>
  </div>
</main>
<footer class="footer">
    <p class="copyright">@2025 Tüm Hakları Saklıdır</p>
    <div class="footer-right">
        <a href="#">Hakkımızda</a>
        <span class="question-mark">?</span>
        <i class="fab fa-instagram social-icon"></i>
        <i class="fab fa-twitter social-icon"></i>
        <i class="fab fa-youtube social-icon"></i>
        <i class="fab fa-facebook-f social-icon"></i>
    </div>
</footer>
<script>
const eserSelect   = document.getElementById('eserSelect');
const fiyatInput   = document.getElementById('fiyatInput');
const sergiciText  = document.getElementById('sergiciText');
const sergiciIdInp = document.getElementById('sergiciIdInput');

function syncFromSelected(){
  const opt = eserSelect.options[eserSelect.selectedIndex];
  if (!opt || !opt.value) {
    sergiciText.value = '';
    sergiciIdInp.value = '';
    return;
  }
  sergiciText.value  = opt.dataset.sergiciAdi || '';
  sergiciIdInp.value = opt.dataset.sergici || '';
  if (opt.dataset.fiyat !== undefined && opt.dataset.fiyat !== '') {
    fiyatInput.value = opt.dataset.fiyat;
  }
}

eserSelect.addEventListener('change', syncFromSelected);
document.addEventListener('DOMContentLoaded', syncFromSelected);

// SİLME ONAYI
document.getElementById('silBtn').addEventListener('click', function(e){
  const ok = confirm("Bu müşteriyi silmek istediğinden emin misin? Bu işlem geri alınamaz.");
  if (!ok) {
    e.preventDefault();
  }
});
</script>

</body>
</html>
