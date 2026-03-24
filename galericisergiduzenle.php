<?php
session_start();
require_once __DIR__ . '/config.php';

if (!isset($_SESSION['kullanici_rol']) || $_SESSION['kullanici_rol'] !== 'galerici') {
    header("Location: giris.php");
    exit;
}

function e($str){ return htmlspecialchars($str ?? '', ENT_QUOTES, 'UTF-8'); }

if (!isset($pdo) || !($pdo instanceof PDO)) die("config.php içinde \$pdo (PDO) bulunamadı.");

$galericiId = (int)($_SESSION['kullanici_id'] ?? 0);
if ($galericiId <= 0) die("Geçersiz galerici oturumu.");

/* sergi id */
$sergiId = (int)($_GET['sergi_id'] ?? 0);
if ($sergiId <= 0) die("Geçersiz sergi_id.");

/* mesaj */
$mesaj = '';
$mesajTur = '';

/* ===== Tarih çakışma kontrolü (SUNUCU TARAFI KESİN ENGEL) ===== */
function sergiTarihCakisiyorMu(PDO $pdo, int $galericiId, string $bas, string $bit, ?int $haricSergiId = null): bool {
    $sql = "
        SELECT COUNT(*)
        FROM sergiler
        WHERE GalericiID = :gid
          AND BaslangicTarihi IS NOT NULL
          AND BitisTarihi IS NOT NULL
          AND NOT (BitisTarihi < :bas OR BaslangicTarihi > :bit)
    ";
    $params = [':gid'=>$galericiId, ':bas'=>$bas, ':bit'=>$bit];

    if ($haricSergiId !== null && $haricSergiId > 0) {
        $sql .= " AND SergiID <> :sid";
        $params[':sid'] = $haricSergiId;
    }

    $st = $pdo->prepare($sql);
    $st->execute($params);
    return ((int)$st->fetchColumn()) > 0;
}

/* sergiyi çek (güvenlik: sadece kendi galerisine ait) */
$stmt = $pdo->prepare("
    SELECT SergiID, SergiAdi, BaslangicTarihi, BitisTarihi, SergiciID, KapakGorsel
    FROM sergiler
    WHERE SergiID = :sid AND GalericiID = :gid
    LIMIT 1
");
$stmt->execute([':sid'=>$sergiId, ':gid'=>$galericiId]);
$sergi = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$sergi) die("Bu sergi bulunamadı veya yetkin yok.");

/* galericinin sergicileri (select için) */
$stmtSergici = $pdo->prepare("SELECT SergiciID, AdSoyad FROM sergiciler WHERE GalericiID=:gid ORDER BY AdSoyad");
$stmtSergici->execute([':gid'=>$galericiId]);
$sergiciler = $stmtSergici->fetchAll(PDO::FETCH_ASSOC);

/* ===== Takvim için: diğer sergilerin tarihleri (BU SERGİ HARİÇ) ===== */
$stmtTakvim = $pdo->prepare("
  SELECT SergiID, SergiAdi, BaslangicTarihi, BitisTarihi
  FROM sergiler
  WHERE GalericiID = :gid
    AND SergiID <> :sid
    AND BaslangicTarihi IS NOT NULL
    AND BitisTarihi IS NOT NULL
");
$stmtTakvim->execute([':gid'=>$galericiId, ':sid'=>$sergiId]);
$takvimSergiler = $stmtTakvim->fetchAll(PDO::FETCH_ASSOC);

/* POST -> güncelle */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $sergiAdi   = trim($_POST['sergi_adi'] ?? '');
    $basTarih   = trim($_POST['baslangic'] ?? '');
    $bitTarih   = trim($_POST['bitis'] ?? '');

    // ✅ SERGİCİ DEĞİŞEMEZ: her zaman DB'deki SergiciID kullan
    $sergiciSec = (int)($sergi['SergiciID'] ?? 0);

    // hangi butonla gönderildi?
    $saveAndBack = isset($_POST['save_and_back']);

    if ($sergiAdi === '' || $basTarih === '' || $bitTarih === '' || $sergiciSec <= 0) {
        $mesaj = "Lütfen zorunlu alanları doldurun.";
        $mesajTur = "error";
    } else {

        // ✅ BUGÜNDEN ESKİ TARİH KESİN ENGEL (sunucu tarafı)
        $today = date('Y-m-d');
        if ($basTarih < $today || $bitTarih < $today) {
            $mesaj = "Başlangıç/Bitiş tarihi bugünden (" . $today . ") eski olamaz.";
            $mesajTur = "error";
        }

        if ($mesajTur !== "error" && $bitTarih < $basTarih) {
            $mesaj = "Bitiş tarihi başlangıç tarihinden küçük olamaz.";
            $mesajTur = "error";
        }

        /* ✅ ÇAKIŞMA ENGELİ (ASLA KAYIT OLMASIN) */
        if ($mesajTur !== "error") {
            if (sergiTarihCakisiyorMu($pdo, $galericiId, $basTarih, $bitTarih, $sergiId)) {
                $mesaj = "Bu tarih aralığında başka bir sergi var. Lütfen farklı tarih seç.";
                $mesajTur = "error";
            }
        }

        // Kapak görsel (opsiyonel)
        $yeniKapak = $sergi['KapakGorsel']; // default eski kalsın

        if ($mesajTur !== "error") {
            if (isset($_FILES['kapak']) && ($_FILES['kapak']['name'] ?? '') !== '') {

                $err = (int)($_FILES['kapak']['error'] ?? UPLOAD_ERR_OK);

                if ($err !== UPLOAD_ERR_OK) {
                    $hatalar = [
                        UPLOAD_ERR_INI_SIZE   => "Kapak görseli çok büyük (upload_max_filesize limitini aştı).",
                        UPLOAD_ERR_FORM_SIZE  => "Kapak görseli çok büyük (MAX_FILE_SIZE limitini aştı).",
                        UPLOAD_ERR_PARTIAL    => "Kapak görseli tam yüklenemedi (yarım geldi).",
                        UPLOAD_ERR_NO_FILE    => "Dosya seçilmedi.",
                        UPLOAD_ERR_NO_TMP_DIR => "Sunucuda geçici klasör yok.",
                        UPLOAD_ERR_CANT_WRITE => "Dosya diske yazılamadı.",
                        UPLOAD_ERR_EXTENSION  => "PHP uzantısı yüklemeyi engelledi."
                    ];
                    $mesaj = $hatalar[$err] ?? "Kapak görseli yüklenirken hata oluştu. (Hata kodu: $err)";
                    $mesajTur = "error";
                } else {
                    $name = $_FILES['kapak']['name'] ?? '';
                    $tmp  = $_FILES['kapak']['tmp_name'] ?? '';
                    $ext  = strtolower(pathinfo($name, PATHINFO_EXTENSION));

                    $izinli = ['jpg','jpeg','png','webp'];
                    if (!in_array($ext, $izinli, true)) {
                        $mesaj = "Kapak görseli sadece JPG, JPEG, PNG veya WEBP olabilir.";
                        $mesajTur = "error";
                    } else {
                        $klasor = __DIR__ . "/uploads/sergiler/";
                        if (!is_dir($klasor)) @mkdir($klasor, 0777, true);

                        if (!is_dir($klasor) || !is_writable($klasor)) {
                            $mesaj = "uploads/sergiler klasörü yok veya yazılabilir değil.";
                            $mesajTur = "error";
                        } else {
                            $yeniAd = "sergi_" . $sergiId . "_" . time() . "_" . random_int(1000,9999) . "." . $ext;
                            $hedef  = $klasor . $yeniAd;

                            if (move_uploaded_file($tmp, $hedef)) {
                                $yeniKapak = $yeniAd;
                            } else {
                                $mesaj = "Kapak görseli yüklenemedi.";
                                $mesajTur = "error";
                            }
                        }
                    }
                }
            }
        }

        if ($mesajTur !== "error") {
            $upd = $pdo->prepare("
                UPDATE sergiler SET
                    SergiAdi        = :ad,
                    BaslangicTarihi = :bas,
                    BitisTarihi     = :bit,
                    SergiciID       = :sergiciid,
                    KapakGorsel     = :kapak
                WHERE SergiID = :sid AND GalericiID = :gid
            ");

            $ok = $upd->execute([
                ':ad'       => $sergiAdi,
                ':bas'      => $basTarih,
                ':bit'      => $bitTarih,
                ':sergiciid'=> $sergiciSec,
                ':kapak'    => ($yeniKapak === '' ? null : $yeniKapak),
                ':sid'      => $sergiId,
                ':gid'      => $galericiId
            ]);

            if ($ok) {
                // ✅ kayıt yenilensin
                $stmt->execute([':sid'=>$sergiId, ':gid'=>$galericiId]);
                $sergi = $stmt->fetch(PDO::FETCH_ASSOC);

                // ✅ Geri dön butonu: kaydet ve listeye dön
                if ($saveAndBack) {
                    header("Location: galericisergiler.php?guncellendi=1");
                    exit;
                }

                $mesaj = "Sergi başarıyla güncellendi.";
                $mesajTur = "success";
            } else {
                $mesaj = "Güncelleme sırasında hata oluştu.";
                $mesajTur = "error";
            }
        }
    }
}

$kapakPath = !empty($sergi['KapakGorsel'])
  ? 'uploads/sergiler/' . $sergi['KapakGorsel']
  : 'uploads/default_sergi.jpg';

// ✅ bugün (flatpickr için)
$todayJs = date('Y-m-d');
?>
<!DOCTYPE html>
<html lang="tr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Sergi Düzenle - ART FLOW</title>

<link rel="stylesheet" href="style.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">

<!-- ✅ TAKVİM: flatpickr -->
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
<script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>

<style>
header.navbar{
  width:100%;
  background:#1d2733;
  border-bottom:3px solid #F8D8A0;
  padding:12px 36px;
  display:flex;
  align-items:center;
  justify-content:space-between;
  box-sizing:border-box;
  position:sticky;
  top:0;
  z-index:999;
}
header.navbar .logo{display:flex;flex-direction:column;line-height:1.1;}
header.navbar .logo .logo-main{color:#fff;font-weight:800;letter-spacing:2px;font-size:22px;}
header.navbar .logo .logo-sub{margin-top:2px;color:rgba(255,255,255,.75);font-size:12px;letter-spacing:1px;}
nav.admindashboard-nav{display:flex;align-items:center;gap:26px;flex-wrap:wrap;}
nav.admindashboard-nav a.nav-item{color:#fff;text-decoration:none;font-weight:600;font-size:14px;padding:10px 10px;border-radius:10px;transition:background .15s ease,opacity .15s ease;}
nav.admindashboard-nav a.nav-item:hover{background:rgba(255,255,255,.08);opacity:.95;}
nav.admindashboard-nav a.nav-item.active-dash-nav{position:relative;}
nav.admindashboard-nav a.nav-item.active-dash-nav::after{
  content:"";position:absolute;left:10px;right:10px;bottom:-8px;height:3px;border-radius:6px;background:#F8D8A0;
}
nav.admindashboard-nav a.logout-btn{background:#000;padding:10px 18px;border-radius:999px;}
nav.admindashboard-nav a.logout-btn:hover{background:rgba(0,0,0,.85);opacity:1;}
@media (max-width: 900px){
  header.navbar{padding:10px 18px;flex-direction:column;align-items:flex-start;gap:10px;}
  nav.admindashboard-nav{gap:14px;}
  nav.admindashboard-nav a.nav-item.active-dash-nav::after{bottom:-6px;}
}

/* sayfa kutusu */
.wrapper{width:100%;display:flex;justify-content:center;padding:30px 0 60px;}
.box{background:#ebe4d5;padding:28px;border-radius:18px;width:100%;max-width:1100px;}
.box h1{text-align:center;font-size:26px;margin-bottom:18px;color:#333;}

.alert{padding:12px 14px;border-radius:12px;margin-bottom:16px;font-weight:600;}
.alert.success{ background:#e7f6ea; color:#1f7a35; border:1px solid #bfe7c9; }
.alert.error{ background:#ffecec; color:#b42318; border:1px solid #f5b5b5; }

/* ✅ UYARI kutusu */
.warn{
  background:#fff7e6;
  color:#7a4b00;
  border:1px solid #ffd39c;
  padding:12px 14px;
  border-radius:12px;
  margin-bottom:16px;
  font-weight:700;
}

/* ✅ iki kolon düzen */
.edit-layout{
  display:grid;
  grid-template-columns: 1.4fr .9fr;
  gap:26px;
  align-items:start;
}

/* sol: form */
.form-grid{display:grid;grid-template-columns: 1fr 1fr;gap:16px;}
.form-row{display:flex;flex-direction:column;gap:6px;}
label{font-size:13px;color:#333;font-weight:700;}
input, select{
  border:1px solid #aaa;
  border-radius:999px;
  padding:10px 14px;
  font-size:14px;
  outline:none;
  background:#fff;
}
.full{grid-column:1 / -1;}

/* ✅ kilitli alan görünümü */
select.locked{
  background:#f2f2f2;
  color:#555;
  cursor:not-allowed;
}
.help-text{
  margin-top:6px;
  font-size:12px;
  color:#444;
  opacity:.9;
}

/* sağ panel */
.preview-panel{
  background: rgba(255,255,255,.35);
  border: 1px solid rgba(0,0,0,.12);
  border-radius: 16px;
  padding: 16px;
}
.preview-title{
  font-weight:800;
  font-size:13px;
  letter-spacing:.8px;
  margin-bottom:10px;
  color:#333;
}
.preview-img{
  width:100%;
  height:340px;
  object-fit:cover;
  border-radius:14px;
  border:1px solid rgba(0,0,0,.20);
  background:#fff;
  display:block;
}
.preview-note{
  margin-top:10px;
  font-size:13px;
  color:#333;
}

/* butonlar sağ altta */
.btns-right{
  display:flex;
  gap:12px;
  justify-content:flex-end;
  margin-top:16px;
  flex-wrap:wrap;
}
.btn{
  border:none;
  cursor:pointer;
  padding:10px 18px;
  border-radius:999px;
  font-weight:700;
  font-size:14px;
  text-decoration:none;
  display:inline-block;
}
.btn.save{background:#5b75a6;color:#fff;}
.btn.save:hover{background:#4a6391;}
.btn.back{background:#777;color:#fff;}
.btn.back:hover{background:#666;}

.file-input{width:100%;}

/* flatpickr: renkli günler daha iyi dursun */
.flatpickr-day{ border-radius:8px; }
.flatpickr-day.disabled{ opacity:.55; }

@media(max-width:900px){
  .edit-layout{grid-template-columns:1fr;}
  .preview-img{height:260px;}
}
@media(max-width:768px){
  .form-grid{grid-template-columns:1fr;}
}
</style>
</head>
<body>

<header class="navbar">
  <div class="logo">
    <span class="logo-main">ART FLOW</span>
    <span class="logo-sub">DİJİTAL SANAT GALERİSİ</span>
  </div>

  <nav class="admindashboard-nav">
    <a href="galericidashboard.php" class="nav-item">Dashboard</a>
    <a href="galericisergicitanimlama.php" class="nav-item">Sergici Tanımlama</a>
    <a href="galericimusteribilgileri.php" class="nav-item">Müşteri Bilgileri</a>
    <a href="galericisergiler.php" class="nav-item active-dash-nav">Sergiler</a>
    <a href="galericiraporlar.php" class="nav-item">Raporlar</a>
    <a href="galericiprofilim.php" class="nav-item">Profilim</a>
    <a href="cikis.php" class="nav-item logout-btn">Çıkış Yap</a>
  </nav>
</header>

<main class="main-content">
  <div class="wrapper">
    <div class="box">
      <h1>SERGİ DÜZENLE</h1>

      <!-- ✅ UYARI -->
      <div class="warn">
        ⚠️ Uyarı: Sergici değiştirilemez. Başlangıç/Bitiş tarihi bugünden (<?= e($todayJs) ?>) eski seçilemez ve başka sergilerle tarih çakışmasına izin verilmez.
      </div>

      <?php if ($mesaj !== ''): ?>
        <div class="alert <?= $mesajTur === 'success' ? 'success' : 'error' ?>">
          <?= e($mesaj) ?>
        </div>
      <?php endif; ?>

      <form method="post" enctype="multipart/form-data" id="editForm">
        <div class="edit-layout">

          <!-- SOL: bilgiler -->
          <div>
            <div class="form-grid">

              <div class="form-row full">
                <label>Sergici *</label>

                <!-- ✅ kilitli: kullanıcı değiştiremesin -->
                <select class="locked" disabled>
                  <?php
                    $secId = (int)($sergi['SergiciID'] ?? 0);
                    $secAd = '';
                    foreach($sergiciler as $sc){
                      if ((int)$sc['SergiciID'] === $secId) { $secAd = $sc['AdSoyad']; break; }
                    }
                  ?>
                  <option selected><?= e($secAd ?: 'Sergici') ?></option>
                </select>

                <!-- ✅ disabled select submit olmaz: hidden ile gönderiyoruz (ama sunucuda yine DB’den alıyoruz) -->
                <input type="hidden" name="sergici_id" value="<?= (int)($sergi['SergiciID'] ?? 0) ?>">

                <div class="help-text">Sergici bu ekranda değiştirilemez.</div>
              </div>

              <div class="form-row full">
                <label>Sergi Kapak Fotoğrafı (opsiyonel)</label>
                <input class="file-input" type="file" name="kapak" accept=".jpg,.jpeg,.png,.webp" onchange="previewKapak(this)">
              </div>

              <div class="form-row full">
                <label>Sergi Adı *</label>
                <input type="text" name="sergi_adi" value="<?= e($sergi['SergiAdi'] ?? '') ?>" required>
              </div>

              <div class="form-row">
                <label>Başlangıç Tarihi *</label>
                <input type="text" name="baslangic" id="baslangic" value="<?= e(substr((string)$sergi['BaslangicTarihi'],0,10)) ?>" required>
                <div class="help-text">Bugünden önce seçilemez.</div>
              </div>

              <div class="form-row">
                <label>Bitiş Tarihi *</label>
                <input type="text" name="bitis" id="bitis" value="<?= e(substr((string)$sergi['BitisTarihi'],0,10)) ?>" required>
                <div class="help-text">Bugünden önce seçilemez.</div>
              </div>

            </div>
          </div>

          <!-- SAĞ: önizleme + butonlar -->
          <aside class="preview-panel">
            <div class="preview-title">KAPAK ÖNİZLEME</div>

            <img id="kapakPreview" class="preview-img" src="<?= e($kapakPath) ?>" alt="Kapak Önizleme">

            <div class="preview-note">Yeni görsel seçmezsen aynı kalır.</div>

            <div class="btns-right">
              <!-- ✅ geri dön = kaydet + geri dön -->
              <button class="btn back" type="submit" name="save_and_back" value="1">Kaydet ve Geri Dön</button>
              <button class="btn save" type="submit" name="save_only" value="1">Kaydet</button>
            </div>
          </aside>

        </div>
      </form>

    </div>
  </div>
</main>

<footer class="footer">
  <div class="footer-left">© 2025 Tüm Hakları Saklıdır</div>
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
function previewKapak(input){
  const img = document.getElementById('kapakPreview');
  if (input.files && input.files[0]) {
    const file = input.files[0];
    if (!file.type.startsWith('image/')) {
      alert("Lütfen geçerli bir resim dosyası seçin.");
      input.value = "";
      return;
    }
    const reader = new FileReader();
    reader.onload = function(e){
      img.src = e.target.result;
    };
    reader.readAsDataURL(file);
  }
}

/* ✅ TAKVİM + RENKLENDİRME + DISABLE */
const sergiler = <?= json_encode($takvimSergiler, JSON_UNESCAPED_UNICODE); ?>;
const TODAY = "<?= e($todayJs) ?>";

const palette = ["#5b75a6","#d17b88","#6fa86f","#c29b50","#8a6bd1","#3aa6b9","#c05c2b","#7b8b6f","#b35aa5"];
function colorById(id){
  return palette[Math.abs(parseInt(id,10)) % palette.length];
}

const disabledRanges = sergiler.map(s => ({ from: s.BaslangicTarihi, to: s.BitisTarihi }));

function dateInRange(dateObj, fromStr, toStr){
  const d = new Date(dateObj.getFullYear(), dateObj.getMonth(), dateObj.getDate());
  const f = new Date(fromStr + "T00:00:00");
  const t = new Date(toStr   + "T00:00:00");
  return d >= f && d <= t;
}

function paintDay(dayElem){
  const dt = dayElem.dateObj;
  for (const s of sergiler){
    if (dateInRange(dt, s.BaslangicTarihi, s.BitisTarihi)){
      const c = colorById(s.SergiID);
      dayElem.style.background = c;
      dayElem.style.color = "#fff";
      dayElem.style.borderRadius = "8px";
      dayElem.title = (s.SergiAdi || "") + " (" + s.BaslangicTarihi + " - " + s.BitisTarihi + ")";
      break;
    }
  }
}

// ✅ bugün ve sonrası seçilebilir + çakışan aralıklar disable
const fpBas = flatpickr("#baslangic", {
  dateFormat: "Y-m-d",
  minDate: TODAY,
  disable: disabledRanges,
  onDayCreate: function(dObj, dStr, fp, dayElem){ paintDay(dayElem); },
  onChange: function(selectedDates, dateStr){
    if (fpBit) fpBit.set("minDate", dateStr || TODAY);
  }
});

const fpBit = flatpickr("#bitis", {
  dateFormat: "Y-m-d",
  minDate: TODAY,
  disable: disabledRanges,
  onDayCreate: function(dObj, dStr, fp, dayElem){ paintDay(dayElem); },
  onChange: function(selectedDates, dateStr){
    const bas = document.getElementById('baslangic').value;
    if (bas && dateStr && dateStr < bas) {
      alert("Bitiş tarihi başlangıç tarihinden küçük olamaz.");
      this.clear();
    }
  }
});

// ✅ form submit öncesi hızlı uyarı (sunucu zaten kesin engelliyor)
document.getElementById('editForm').addEventListener('submit', function(ev){
  const bas = document.getElementById('baslangic').value.trim();
  const bit = document.getElementById('bitis').value.trim();

  if ((bas && bas < TODAY) || (bit && bit < TODAY)) {
    ev.preventDefault();
    alert("Başlangıç/Bitiş tarihi bugünden eski olamaz.");
    return;
  }
  if (bas && bit && bit < bas) {
    ev.preventDefault();
    alert("Bitiş tarihi başlangıç tarihinden küçük olamaz.");
    return;
  }
});
</script>

</body>
</html>
