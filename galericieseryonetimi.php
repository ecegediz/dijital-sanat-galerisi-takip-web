<?php
session_start();
require_once __DIR__ . '/config.php'; // $pdo

/* ---- SADECE GALERİCİ ---- */
if (!isset($_SESSION['kullanici_rol']) || $_SESSION['kullanici_rol'] !== 'galerici') {
    header("Location: giris.php");
    exit;
}

function e($str){ return htmlspecialchars($str ?? '', ENT_QUOTES, 'UTF-8'); }

if (!isset($pdo) || !($pdo instanceof PDO)) {
    die("config.php içinde \$pdo (PDO) bulunamadı.");
}

$galericiId = (int)($_SESSION['kullanici_id'] ?? 0);
if ($galericiId <= 0) die("Geçersiz oturum.");

/* ===== yardımcı: kolon var mı? ===== */
function columnExists(PDO $pdo, string $table, string $column): bool {
    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = ?
          AND COLUMN_NAME = ?
    ");
    $stmt->execute([$table, $column]);
    return (int)$stmt->fetchColumn() > 0;
}

/* ===== kolonlar (DB’ye göre) ===== */
$eserlerSergiIdVar = columnExists($pdo, 'eserler', 'SergiID');
$kolEklenmeTarihi  = columnExists($pdo, 'eserler', 'EklenmeTarihi');

$kolAciklama = columnExists($pdo, 'eserler', 'Aciklama');
$kolKategori = columnExists($pdo, 'eserler', 'Kategori');
$kolTeknik   = columnExists($pdo, 'eserler', 'Teknik');
$kolBoyutlar = columnExists($pdo, 'eserler', 'Boyutlar');   // ✅ DOĞRU: Boyutlar
$kolAgirlik  = columnExists($pdo, 'eserler', 'Agirlik');

$gorselKolon = null;
if (columnExists($pdo, 'eserler', 'Gorsel')) $gorselKolon = 'Gorsel';
elseif (columnExists($pdo, 'eserler', 'EserGorsel')) $gorselKolon = 'EserGorsel';

/* ===== sergi filtresi + arama ===== */
$sergiId = (int)($_GET['sergi_id'] ?? 0);
$q = trim($_GET['q'] ?? '');

$mesaj = '';
$mesaj_tur = '';

/* ===== uploads yolu (thumbnail için) ===== */
function eserImgUrl(?string $filename): string {
    $filename = trim((string)$filename);
    if ($filename === '') return 'uploads/default_eser.jpg';
    return 'uploads/eserler/' . $filename;
}

/* =====================
   SİLME İŞLEMİ (POST)
   - filtreyi koruyacak şekilde redirect
===================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'sil') {

    $eserId = (int)($_POST['EserID'] ?? 0);

    // filtreyi POST’tan da al (koruma için)
    $postSergiId = (int)($_POST['sergi_id'] ?? 0);
    $postQ = trim($_POST['q'] ?? '');

    if ($eserId > 0) {

        $kontrolSql = "SELECT EserID FROM eserler WHERE EserID = :id AND GalericiID = :galerici";
        $kontrolParams = [':id' => $eserId, ':galerici' => $galericiId];

        if ($eserlerSergiIdVar && $postSergiId > 0) {
            $kontrolSql .= " AND SergiID = :sergi";
            $kontrolParams[':sergi'] = $postSergiId;
        }

        $k = $pdo->prepare($kontrolSql);
        $k->execute($kontrolParams);

        if (!$k->fetchColumn()) {
            $mesaj = "Silme başarısız (yetki yok veya kayıt yok).";
            $mesaj_tur = "error";
        } else {
            $stmt = $pdo->prepare("DELETE FROM eserler WHERE EserID = :id AND GalericiID = :galerici");
            $ok = $stmt->execute([':id' => $eserId, ':galerici' => $galericiId]);

            // Silince listeye filtreli dön (redirect)
            $qs = [];
            if ($postSergiId > 0) $qs['sergi_id'] = $postSergiId;
            if ($postQ !== '')    $qs['q'] = $postQ;

            $go = "galericieseryonetimi.php";
            if (!empty($qs)) $go .= "?" . http_build_query($qs);

            header("Location: $go");
            exit;
        }
    }
}

/* =====================
   LİSTELEME (GET)
===================== */
$select = [
  "e.EserID",
  "e.Baslik",
  "e.SergiciID",
  "e.Fiyat",
  "sc.AdSoyad AS SergiciAd"
];

if ($eserlerSergiIdVar) $select[] = "e.SergiID";
if ($kolEklenmeTarihi)  $select[] = "e.EklenmeTarihi";
if ($kolAciklama) $select[] = "e.Aciklama";
if ($kolKategori) $select[] = "e.Kategori";
if ($kolTeknik)   $select[] = "e.Teknik";
if ($kolBoyutlar) $select[] = "e.Boyutlar";
if ($kolAgirlik)  $select[] = "e.Agirlik";
if ($gorselKolon) $select[] = "e.$gorselKolon AS GorselDosya";

$sql = "
  SELECT ".implode(", ", $select)."
  FROM eserler e
  LEFT JOIN sergiciler sc ON sc.SergiciID = e.SergiciID
  WHERE e.GalericiID = :galerici
";

$params = [':galerici' => $galericiId];

if ($eserlerSergiIdVar && $sergiId > 0) {
    $sql .= " AND e.SergiID = :sergi ";
    $params[':sergi'] = $sergiId;
}

if ($q !== '') {
    $sql .= " AND (e.Baslik LIKE :q OR sc.AdSoyad LIKE :q) ";
    $params[':q'] = "%{$q}%";
}

$sql .= " ORDER BY e.EserID DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$eserler = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* sergi adlarını tek seferde çek (SergiID varsa) */
$sergiAdMap = [];
if ($eserlerSergiIdVar) {
    $ids = [];
    foreach ($eserler as $r) {
        if (!empty($r['SergiID'])) $ids[(int)$r['SergiID']] = true;
    }
    $ids = array_keys($ids);

    if (!empty($ids)) {
        $in = implode(',', array_fill(0, count($ids), '?'));
        $st = $pdo->prepare("SELECT SergiID, SergiAdi FROM sergiler WHERE SergiID IN ($in) AND GalericiID = ?");
        $st->execute([...$ids, $galericiId]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $sr) {
            $sergiAdMap[(int)$sr['SergiID']] = $sr['SergiAdi'];
        }
    }
}

/* yeni eser ekle url (filtreyi koru) */
$ekleUrl = "galericieserekle.php";
$ekleQs = [];
if ($sergiId > 0) $ekleQs['sergi_id'] = $sergiId;
if ($q !== '')    $ekleQs['q'] = $q;
if (!empty($ekleQs)) $ekleUrl .= "?" . http_build_query($ekleQs);

/* colspan: dinamik hesap */
$colCount = 0;
if ($gorselKolon) $colCount++;
$colCount += 1; // Eser
$colCount += 1; // Eser ID
$colCount += 1; // Sanatçı
if ($eserlerSergiIdVar) $colCount++;
if ($kolEklenmeTarihi)  $colCount++;
if ($kolKategori) $colCount++;
if ($kolTeknik)   $colCount++;
if ($kolBoyutlar) $colCount++;
if ($kolAgirlik)  $colCount++;
if ($kolAciklama) $colCount++;
$colCount += 1; // Detay/Sil
?>
<!DOCTYPE html>
<html lang="tr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Eser Yönetimi - ART FLOW</title>

<link rel="stylesheet" href="style.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

<style>
header.navbar{
  width: 100%;
  background: #1d2733;
  border-bottom: 3px solid #F8D8A0;
  padding: 12px 36px;
  display: flex;
  align-items: center;
  justify-content: space-between;
  box-sizing: border-box;
  position: sticky;
  top: 0;
  z-index: 999;
}
header.navbar .logo{display:flex;flex-direction:column;line-height:1.1;}
header.navbar .logo .logo-main{color:#fff;font-weight:800;letter-spacing:2px;font-size:22px;}
header.navbar .logo .logo-sub{margin-top:2px;color:rgba(255,255,255,.75);font-size:12px;letter-spacing:1px;}
nav.admindashboard-nav{display:flex;align-items:center;gap:26px;flex-wrap:wrap;}
nav.admindashboard-nav a.nav-item{
  color:#fff;text-decoration:none;font-weight:600;font-size:14px;
  padding:10px 10px;border-radius:10px;
  transition:background .15s ease, opacity .15s ease;
}
nav.admindashboard-nav a.nav-item:hover{background:rgba(255,255,255,.08);opacity:.95;}
nav.admindashboard-nav a.nav-item.active-dash-nav{position:relative;}
nav.admindashboard-nav a.nav-item.active-dash-nav::after{
  content:"";position:absolute;left:10px;right:10px;bottom:-8px;height:3px;border-radius:6px;background:#F8D8A0;
}
nav.admindashboard-nav a.logout-btn{background:#000;padding:10px 18px;border-radius:999px;}
nav.admindashboard-nav a.logout-btn:hover{background:rgba(0,0,0,.85);opacity:1;}
@media (max-width:900px){
  header.navbar{padding:10px 18px;flex-direction:column;align-items:flex-start;gap:10px;}
  nav.admindashboard-nav{gap:14px;}
  nav.admindashboard-nav a.nav-item.active-dash-nav::after{bottom:-6px;}
}

.page-wrap{max-width:1200px;margin:0 auto;padding:26px 18px 60px;}
.page-title{text-align:center;font-size:26px;letter-spacing:1px;margin:26px 0 18px;color:#222;font-weight:800;}
.panel{background:#ebe4d5;border-radius:18px;padding:26px;box-shadow:0 8px 22px rgba(0,0,0,.10);}

.tools-row{
  display:flex;align-items:center;justify-content:space-between;gap:16px;
  padding:14px 10px 20px;border-bottom:1px solid rgba(0,0,0,.25);flex-wrap:wrap;
}
.search-group{display:flex;align-items:center;gap:10px;flex-wrap:wrap;}
.search-label{font-size:14px;color:#222;min-width:70px;}
.search-pill{
  display:flex;align-items:center;background:#fff;border:1px solid rgba(0,0,0,.25);
  border-radius:999px;padding:8px 12px;gap:10px;min-width:280px;
}
.search-pill i{color:#666;}
.search-pill input{border:none;outline:none;background:transparent;width:100%;font-size:14px;}
.btn-primary{
  background:#5b75a6;color:#fff;border:none;padding:10px 18px;border-radius:999px;
  font-weight:700;cursor:pointer;text-decoration:none;display:inline-flex;align-items:center;gap:10px;white-space:nowrap;
}
.btn-primary:hover{background:#4a6391;}

.table-wrap{margin-top:18px;}
table{width:100%;border-collapse:collapse;background:#ebe4d5;color:#222;}
thead th{
  font-weight:800;font-size:13px;padding:12px 8px;border-bottom:2px solid rgba(0,0,0,.35);
  border-top:1px solid rgba(0,0,0,.25);vertical-align:top;
}
tbody td{
  padding:12px 8px;border-bottom:1px solid rgba(0,0,0,.25);font-size:13px;vertical-align:top;
}
th,td{border-right:1px solid rgba(0,0,0,.25);}
th:last-child,td:last-child{border-right:none;}

.col-actions{width:120px;text-align:center;}
.actions{display:flex;gap:10px;justify-content:center;align-items:center;}
.icon-btn{
  width:34px;height:34px;border-radius:8px;border:1px solid rgba(0,0,0,.35);
  background:transparent;cursor:pointer;display:inline-flex;align-items:center;justify-content:center;
  font-size:18px;line-height:1;text-decoration:none;color:#222;font-weight:900;
}
.icon-btn:hover{background:rgba(255,255,255,.55);}
.no-row{text-align:center;padding:22px;font-style:italic;color:#444;}

.thumb{
  width:60px;height:60px;border-radius:10px;overflow:hidden;border:1px solid rgba(0,0,0,.25);background:#fff;
  display:flex;align-items:center;justify-content:center;
}
.thumb img{width:100%;height:100%;object-fit:cover;display:block;}
.muted{color:#555;font-size:12px;}
.btn-secondary{
  background:#777;
  color:#fff;
  border:none;
  padding:10px 18px;
  border-radius:999px;
  font-weight:700;
  cursor:pointer;
  text-decoration:none;
  display:inline-flex;
  align-items:center;
  gap:10px;
  white-space:nowrap;
}
.btn-secondary:hover{ background:#666; }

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

<div class="page-wrap">
  <div class="page-title">ESER YÖNETİMİ</div>

  <div class="panel">

    <div class="tools-row">
      <form method="get" class="search-group">
        <?php if ($sergiId > 0): ?>
          <input type="hidden" name="sergi_id" value="<?= (int)$sergiId ?>">
        <?php endif; ?>

        <div class="search-label">Ara:</div>

        <div class="search-pill">
          <i class="fa-solid fa-magnifying-glass"></i>
          <input type="text" name="q" value="<?= e($q) ?>" placeholder="Eser / Sergici ara">
        </div>

        <button class="btn-primary" type="submit">Ara</button>
      </form>
<a class="btn-secondary" href="galericisergiler.php">
  <i class="fa-solid fa-arrow-left"></i> Geri
</a>

<a class="btn-primary" href="<?= e($ekleUrl) ?>"><span>+</span> Yeni Eser Ekle</a>

    </div>

    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <?php if ($gorselKolon): ?><th style="width:80px;">Görsel</th><?php endif; ?>
            <th>Eser</th>
            <th style="width:90px;">Eser ID</th>
            <th style="width:160px;">Sanatçı</th>
            <?php if ($eserlerSergiIdVar): ?><th style="width:170px;">Sergi</th><?php endif; ?>
            <?php if ($kolEklenmeTarihi): ?><th style="width:150px;">Eklenme</th><?php endif; ?>
            <?php if ($kolKategori): ?><th style="width:140px;">Kategori</th><?php endif; ?>
            <?php if ($kolTeknik): ?><th style="width:140px;">Teknik</th><?php endif; ?>
            <?php if ($kolBoyutlar): ?><th style="width:120px;">Boyutlar</th><?php endif; ?>
            <?php if ($kolAgirlik): ?><th style="width:120px;">Ağırlık</th><?php endif; ?>
            <?php if ($kolAciklama): ?><th>Açıklama</th><?php endif; ?>
            <th class="col-actions">Detay/Sil</th>
          </tr>
        </thead>

        <tbody>
        <?php if (!$eserler): ?>
          <tr>
            <td class="no-row" colspan="<?= (int)$colCount ?>">Kayıt yok</td>
          </tr>
        <?php else: foreach ($eserler as $eRow): ?>
          <tr>
            <?php if ($gorselKolon): ?>
              <?php $img = eserImgUrl($eRow['GorselDosya'] ?? ''); ?>
              <td>
                <div class="thumb">
                  <img src="<?= e($img) ?>" alt="Eser">
                </div>
              </td>
            <?php endif; ?>

            <td><b><?= e($eRow['Baslik'] ?? '') ?></b></td>
            <td><?= (int)($eRow['EserID'] ?? 0) ?></td>

            <td>
              <?= e($eRow['SergiciAd'] ?? '') ?>
              <div class="muted">#<?= (int)($eRow['SergiciID'] ?? 0) ?></div>
            </td>

            <?php if ($eserlerSergiIdVar): ?>
              <?php
                $sid = (int)($eRow['SergiID'] ?? 0);
                $sAdi = $sid > 0 ? ($sergiAdMap[$sid] ?? '') : '';
              ?>
              <td>
                <?= $sid > 0 ? e($sAdi) : '<span class="muted">—</span>' ?>
                <?php if ($sid > 0): ?><div class="muted">#<?= $sid ?></div><?php endif; ?>
              </td>
            <?php endif; ?>

            <?php if ($kolEklenmeTarihi): ?>
              <td><?= e($eRow['EklenmeTarihi'] ?? '') ?></td>
            <?php endif; ?>

            <?php if ($kolKategori): ?><td><?= e($eRow['Kategori'] ?? '') ?></td><?php endif; ?>
            <?php if ($kolTeknik): ?><td><?= e($eRow['Teknik'] ?? '') ?></td><?php endif; ?>
            <?php if ($kolBoyutlar): ?><td><?= e($eRow['Boyutlar'] ?? '') ?></td><?php endif; ?>
            <?php if ($kolAgirlik): ?><td><?= e($eRow['Agirlik'] ?? '') ?></td><?php endif; ?>
            <?php if ($kolAciklama): ?><td><?= e($eRow['Aciklama'] ?? '') ?></td><?php endif; ?>

            <td class="col-actions">
              <div class="actions">
                <?php
                  $qsDetay = ['id' => (int)$eRow['EserID']];
                  if ($sergiId > 0) $qsDetay['sergi_id'] = $sergiId;
                  if ($q !== '')    $qsDetay['q'] = $q;
                  $detayHref = 'galericieserdetay.php?' . http_build_query($qsDetay);
                ?>
                <a class="icon-btn" href="<?= e($detayHref) ?>">+</a>

                <form method="post" style="display:inline" onsubmit="return confirm('Silmek istiyor musun?');">
                  <input type="hidden" name="action" value="sil">
                  <input type="hidden" name="EserID" value="<?= (int)$eRow['EserID'] ?>">
                  <?php if ($sergiId > 0): ?><input type="hidden" name="sergi_id" value="<?= (int)$sergiId ?>"><?php endif; ?>
                  <?php if ($q !== ''): ?><input type="hidden" name="q" value="<?= e($q) ?>"><?php endif; ?>
                  <button class="icon-btn" type="submit">-</button>
                </form>
              </div>
            </td>

          </tr>
        <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>

  </div>
</div>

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

</body>
</html>
