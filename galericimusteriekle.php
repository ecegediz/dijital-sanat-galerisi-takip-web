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

/* === FORM VERILERI === */
$mesaj = ''; $tur = 'alert-error';

$adsoyad   = trim($_POST['adsoyad'] ?? '');
$eposta    = trim($_POST['eposta'] ?? '');
$eserid    = (int)($_POST['eserid'] ?? 0);
$sergiciid = (int)($_POST['sergiciid'] ?? 0); // hidden inputtan gelecek
$fiyatRaw  = trim($_POST['fiyat'] ?? '');
$notlar    = trim($_POST['notlar'] ?? '');

/* --- regexler --- */
// Ad Soyad: Harfler (TR dahil) + tek boşluklar, en az 3 harf
$reAdSoyad = '/^(?=.{3,80}$)[A-Za-zÇĞİÖŞÜçğıöşü]+(?: [A-Za-zÇĞİÖŞÜçğıöşü]+)*$/u';

// Fiyat: 1 - 1000000 arası, 0/1/2 ondalık (virgül ya da nokta)
$reFiyat = '/^(?:1000000(?:[.,]0{1,2})?|(?:[1-9]\d{0,5}|[1-9]\d{0,5}\d)(?:[.,]\d{1,2})?)$/'; 
// Not: aralık kontrolünü ayrıca yapıyoruz (daha güvenli)

/* === Güvenlik: eser seçildiyse sergici + fiyatı DB'den doğrula === */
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

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

  // 1) Ad Soyad doğrulama
  if ($adsoyad === '') {
    $mesaj = "Ad Soyad zorunlu.";
  } elseif (!preg_match($reAdSoyad, $adsoyad)) {
    $mesaj = "Ad Soyad sadece harf ve tek boşluk içermeli (rakam/özel karakter yok).";
  } elseif ($eserid <= 0) {
    $mesaj = "Eser seçmelisin.";
  } else {

    // 2) E-posta doğrulama (opsiyonel)
    if ($eposta !== '' && !filter_var($eposta, FILTER_VALIDATE_EMAIL)) {
      $mesaj = "E-posta formatı geçersiz. Örnek: ornek@domain.com";
    } else {

      // 3) Fiyat doğrulama
      $fiyatNorm = str_replace(',', '.', $fiyatRaw);
      if ($fiyatNorm === '') {
        $mesaj = "Fiyat zorunlu.";
      } elseif (!preg_match($reFiyat, $fiyatRaw)) {
        $mesaj = "Fiyat sadece sayı olmalı (ondalık için , veya .) ve max 1.000.000 olmalı.";
      } elseif (!is_numeric($fiyatNorm)) {
        $mesaj = "Fiyat geçersiz.";
      } else {
        $fiyat = (float)$fiyatNorm;

        if ($fiyat < 1 || $fiyat > 1000000) {
          $mesaj = "Fiyat 1 ile 1.000.000 arasında olmalı.";
        } else {

          $detay = eserDetay($pdo, $eserid, $galericiId);
          if (!$detay) {
            $mesaj = "Seçilen eser bulunamadı.";
          } else {
            // sergici mutlaka eserden gelsin
            $sergiciid = (int)$detay['SergiciID'];

            if ($sergiciid <= 0) {
              $mesaj = "Bu eserin sergici bilgisi yok.";
            } else {
              $stmt = $pdo->prepare("
                INSERT INTO musteriler
                (GalericiID, AdSoyad, Eposta, EserID, SergiciID, Fiyat, Notlar)
                VALUES
                (:gid, :ad, :ep, :eser, :sergici, :fiyat, :not)
              ");
              $ok = $stmt->execute([
                ':gid'     => $galericiId,
                ':ad'      => $adsoyad,
                ':ep'      => ($eposta !== '' ? $eposta : null),
                ':eser'    => $eserid,
                ':sergici' => $sergiciid,
                ':fiyat'   => $fiyat,
                ':not'     => ($notlar !== '' ? $notlar : null),
              ]);

              if ($ok) {
                header("Location: galericimusteribilgileri.php");
                exit;
              }
              $mesaj = "Kayıt sırasında hata oluştu.";
            }
          }
        }
      }
    }
  }
}
?>
<!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8">
<title>Müşteri Ekle</title>

<style>
:root{--primary:#1d2733;--accent:#F8D8A0;--panel:#4b6789;--bg:#f2f2f2}
*{box-sizing:border-box}
body{margin:0;font-family:Arial,sans-serif;background:var(--bg);padding-top:78px}
a{text-decoration:none;color:inherit}

header.navbar{width:100%;background:var(--primary);border-bottom:3px solid var(--accent);padding:12px 36px;display:flex;justify-content:space-between;align-items:center;position:fixed;top:0;left:0;z-index:999;color:#fff}
header.navbar .logo .art-flow-logo{display:flex;gap:10px}
header.navbar .logo span{font-weight:800;font-size:22px;letter-spacing:2px}
header.navbar .slogan{font-size:12px;opacity:.8}
header.navbar .nav-links{display:flex;gap:16px;flex-wrap:wrap}
header.navbar .nav-links a{padding:10px 14px;border-radius:999px;font-weight:600}
header.navbar .nav-links a.active{background:var(--accent);color:#000}
header.navbar .nav-links a[href="cikis.php"]{background:#000;color:#fff}

.main-content{padding:40px 20px;display:flex;justify-content:center}
.form-wrapper{max-width:720px;width:100%;background:var(--panel);border-radius:44px;padding:42px 54px;box-shadow:0 10px 26px rgba(0,0,0,.18)}
.form-wrapper h2{margin:0 auto 24px;width:80%;text-align:center;background:#fff;padding:14px;border-radius:999px}
.form-wrapper form{display:flex;flex-direction:column;gap:14px}
.form-wrapper label{color:#fff;font-weight:700;font-size:13px;margin-left:10px}
.form-wrapper input,.form-wrapper textarea,.form-wrapper select{
  width:100%;padding:14px 18px;border:0;border-radius:16px;background:#fff;font-size:15px
}
.form-wrapper textarea{min-height:110px}
.actions{display:flex;gap:10px;justify-content:center;margin-top:10px;flex-wrap:wrap}
.btn{background:#fff;border:0;padding:12px 18px;border-radius:999px;font-weight:800;cursor:pointer}
.btn-dark{background:#000;color:#fff}

.alert{max-width:720px;margin:0 auto 14px;padding:12px 14px;border-radius:12px;font-weight:700}
.alert-error{background:#fde8e8;color:#b42318}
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

    <h2>MÜŞTERİ EKLE</h2>

    <?php if($mesaj): ?>
      <div class="alert alert-error"><?= e($mesaj) ?></div>
    <?php endif; ?>

    <form method="post" novalidate>

      <label>Ad Soyad *</label>
      <input
        name="adsoyad"
        value="<?= e($adsoyad) ?>"
        required
        minlength="3"
        maxlength="80"
        inputmode="text"
        autocomplete="name"
        pattern="^(?=.{3,80}$)[A-Za-zÇĞİÖŞÜçğıöşü]+(?: [A-Za-zÇĞİÖŞÜçğıöşü]+)*$"
        title="Sadece harf ve tek boşluk kullan. Rakam/özel karakter yok. (Örn: Sümeyye Çayır)"
      >

      <label>E-posta</label>
      <input
        type="email"
        name="eposta"
        value="<?= e($eposta) ?>"
        autocomplete="email"
        placeholder="ornek@domain.com"
      >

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
      <input
        type="text"
        name="fiyat"
        id="fiyatInput"
        value="<?= e($fiyatRaw) ?>"
        required
        inputmode="decimal"
        placeholder="Örn: 1250,50"
        pattern="^(?:1000000(?:[.,]0{1,2})?|(?:[1-9]\d{0,5})(?:[.,]\d{1,2})?)$"
        title="1 ile 1.000.000 arasında olmalı. Ondalık için , veya . kullan (max 2 basamak)."
      >
      <small style="color:#fff;opacity:.85;margin-left:10px">₺ (TRY) — Min: 1, Max: 1.000.000</small>

      <label>Notlar</label>
      <textarea name="notlar"><?= e($notlar) ?></textarea>

      <div class="actions">
        <button class="btn" type="submit">Kaydet</button>
        <a class="btn btn-dark" href="galericimusteribilgileri.php">Vazgeç</a>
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

/* Eser seçince sergici + fiyat doldur */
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
    fiyatInput.value = opt.dataset.fiyat; // DB'den gelen format
  }
}
eserSelect.addEventListener('change', syncFromSelected);
document.addEventListener('DOMContentLoaded', syncFromSelected);

/* Ad Soyad: anlık olarak rakam ve özel karakterleri engelle */
const adInput = document.querySelector('input[name="adsoyad"]');
adInput.addEventListener('input', () => {
  // harf + boşluk dışındaki her şeyi sil
  adInput.value = adInput.value.replace(/[^A-Za-zÇĞİÖŞÜçğıöşü\s]/g, '');
  // ardışık boşlukları teke indir
  adInput.value = adInput.value.replace(/\s{2,}/g, ' ');
  // baştaki boşluğu temizle
  adInput.value = adInput.value.replace(/^\s+/g, '');
});

/* Fiyat: sadece sayı + virgül/nokta ve max 2 ondalık */
fiyatInput.addEventListener('input', () => {
  let v = fiyatInput.value;

  // izinli: rakam, virgül, nokta
  v = v.replace(/[^0-9.,]/g, '');

  // ilk ayıracı bırak, diğerlerini sil
  const firstSepIndex = v.search(/[.,]/);
  if (firstSepIndex !== -1) {
    const before = v.slice(0, firstSepIndex);
    let after = v.slice(firstSepIndex + 1).replace(/[.,]/g, '');
    after = after.slice(0, 2); // max 2 ondalık
    v = before + v[firstSepIndex] + after;
  }

  fiyatInput.value = v;
});
</script>

</body>
</html>
