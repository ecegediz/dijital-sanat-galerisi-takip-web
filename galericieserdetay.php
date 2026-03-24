<?php
session_start();
require_once __DIR__ . '/config.php';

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

/* ===== FİLTREYİ KORU ===== */
$sergiId = (int)($_GET['sergi_id'] ?? 0);
$q       = trim($_GET['q'] ?? '');

/* ===== GERİ URL (FİLTRELİ) ===== */
$geriUrl = "galericieseryonetimi.php";
$geriQs  = [];
if ($sergiId > 0) $geriQs['sergi_id'] = $sergiId;
if ($q !== '')    $geriQs['q'] = $q;
if ($geriQs) $geriUrl .= '?' . http_build_query($geriQs);

/* ===== ESER ID ===== */
$eserId = (int)($_GET['id'] ?? 0);
if ($eserId <= 0) die("Geçersiz eser id.");

/* ===== KOLON KONTROL ===== */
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

$kolAciklama = columnExists($pdo, 'eserler', 'Aciklama');
$kolKategori = columnExists($pdo, 'eserler', 'Kategori');
$kolTeknik   = columnExists($pdo, 'eserler', 'Teknik');
$kolBoyutlar = columnExists($pdo, 'eserler', 'Boyutlar');
$kolAgirlik  = columnExists($pdo, 'eserler', 'Agirlik');
$kolStok     = columnExists($pdo, 'eserler', 'StokDurumu');
$kolTarih    = columnExists($pdo, 'eserler', 'EklenmeTarihi');
$kolSergiID  = columnExists($pdo, 'eserler', 'SergiID');

/* ===== GÖRSEL KOLONU ===== */
$gorselKolon = null;
if (columnExists($pdo, 'eserler', 'Gorsel')) {
    $gorselKolon = 'Gorsel';
} elseif (columnExists($pdo, 'eserler', 'EserGorsel')) {
    $gorselKolon = 'EserGorsel';
}

/* ===== SERGİCİLER DB’DEN (kolon adı farklı olsa bile bul) ===== */
$sergiciFkCol = null;
foreach (['GalericiID','GalericiId','GaleriID','GaleriId','KullaniciID','KullaniciId'] as $c) {
    if (columnExists($pdo, 'sergiciler', $c)) { $sergiciFkCol = $c; break; }
}
if ($sergiciFkCol === null) {
    // en azından düşmesin
    $sergiciFkCol = 'GalericiID';
}

$stSergici = $pdo->prepare("SELECT SergiciID, AdSoyad FROM sergiciler WHERE {$sergiciFkCol}=:gid ORDER BY AdSoyad");
$stSergici->execute([':gid'=>$galericiId]);
$sergiciler = $stSergici->fetchAll(PDO::FETCH_ASSOC);

/* ===== DİNAMİK SELECT ===== */
$select = [
    "e.EserID",
    "e.GalericiID",
    "e.SergiciID",
    "e.Baslik",
    "e.Fiyat"
];
if ($kolAciklama) $select[] = "e.Aciklama";
if ($kolKategori) $select[] = "e.Kategori";
if ($kolTeknik)   $select[] = "e.Teknik";
if ($kolBoyutlar) $select[] = "e.Boyutlar";
if ($kolAgirlik)  $select[] = "e.Agirlik";
if ($kolStok)     $select[] = "e.StokDurumu";
if ($kolTarih)    $select[] = "e.EklenmeTarihi";
if ($kolSergiID)  $select[] = "e.SergiID";
if ($gorselKolon) $select[] = "e.$gorselKolon AS GorselAd";

$sql = "
SELECT ".implode(",", $select).",
       s.AdSoyad AS SergiciAd
FROM eserler e
LEFT JOIN sergiciler s ON s.SergiciID = e.SergiciID
WHERE e.EserID = :id
  AND e.GalericiID = :gid
LIMIT 1
";
$stmt = $pdo->prepare($sql);
$stmt->execute([':id'=>$eserId, ':gid'=>$galericiId]);
$eser = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$eser) die("Eser bulunamadı veya yetkin yok.");

/* ===== GÖRSEL YOLU ===== */
$img = 'uploads/default_eser.jpg';
if (!empty($eser['GorselAd'])) $img = 'uploads/eserler/' . $eser['GorselAd'];

/* ===== MESAJ ===== */
$mesaj = '';
$mesajTur = ''; // success | error

/* ===== yardımcı: boyut/ağırlık parçala ===== */
function parseNumberUnit(?string $val): array {
    $val = trim((string)$val);
    if ($val === '') return ['num'=>'', 'unit'=>'cm'];
    $v = str_replace(',', '.', $val);
    if (preg_match('/^\s*([0-9]+(?:\.[0-9]+)?)\s*(cm|m)?\s*$/i', $v, $m)) {
        return ['num'=>$m[1], 'unit'=> strtolower($m[2] ?? 'cm') ?: 'cm'];
    }
    return ['num'=>$val, 'unit'=>'cm'];
}

$boy = $kolBoyutlar ? parseNumberUnit($eser['Boyutlar'] ?? '') : ['num'=>'','unit'=>'cm'];
$ag  = $kolAgirlik  ? parseNumberUnit($eser['Agirlik']  ?? '') : ['num'=>'','unit'=>'cm'];

/* ===== dropdown seçenekleri ===== */
$kategoriOptions = ["Resim","Heykel","Fotoğraf","Dijital Sanat","İllüstrasyon","Seramik","Karma"];
$teknikOptions   = ["Yağlı Boya","Akrilik","Suluboya","Karışık Teknik","Dijital","Baskı","Eskiz"];
$stokOptions     = ["Stokta","Tükendi"];

function ensureOption(array $opts, ?string $current): array {
    $current = trim((string)$current);
    if ($current !== '' && !in_array($current, $opts, true)) array_unshift($opts, $current);
    return $opts;
}
if ($kolKategori) $kategoriOptions = ensureOption($kategoriOptions, $eser['Kategori'] ?? '');
if ($kolTeknik)   $teknikOptions   = ensureOption($teknikOptions,   $eser['Teknik'] ?? '');
if ($kolStok)     $stokOptions     = ensureOption($stokOptions,     $eser['StokDurumu'] ?? '');

$fiyatDisplay = number_format((float)($eser['Fiyat'] ?? 0), 2, ',', ''); // inputta gösterilecek

/* ===== POST -> GÜNCELLE ===== */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $baslik    = trim($_POST['baslik'] ?? '');
    $sergiciIdPost = (int)($_POST['sergici_id'] ?? 0);

    $aciklama  = $kolAciklama ? trim($_POST['aciklama'] ?? '') : null;
    $kategori  = $kolKategori ? trim($_POST['kategori'] ?? '') : null;
    $teknik    = $kolTeknik   ? trim($_POST['teknik'] ?? '')   : null;

    $boyNum    = $kolBoyutlar ? trim($_POST['boyut_num'] ?? '') : null;
    $boyUnit   = $kolBoyutlar ? trim($_POST['boyut_unit'] ?? 'cm') : null;

    $agNum     = $kolAgirlik ? trim($_POST['agirlik_num'] ?? '') : null;
    $agUnit    = $kolAgirlik ? trim($_POST['agirlik_unit'] ?? 'cm') : null;

    $stok      = $kolStok ? trim($_POST['stok'] ?? '') : null;

    $fiyatRaw = trim($_POST['fiyat'] ?? '');
    $fiyatRaw = str_replace(',', '.', $fiyatRaw);

    // --- VALIDASYONLAR ---
    if ($baslik === '') {
        $mesaj = "Eser adı zorunlu.";
        $mesajTur = "error";
    } elseif ($sergiciIdPost <= 0) {
        $mesaj = "Sanatçı (Sergici) seçmelisin.";
        $mesajTur = "error";
    } elseif ($fiyatRaw === '' || !preg_match('/^\d+(\.\d{1,2})?$/', $fiyatRaw)) {
        $mesaj = "Fiyat sadece sayı olmalı (ör: 2500 veya 2500,50).";
        $mesajTur = "error";
    } else {
        $fiyatNum = (float)$fiyatRaw;
        if ($fiyatNum < 1 || $fiyatNum > 1000000) {
            $mesaj = "Fiyat 1 TL ile 1.000.000 TL arasında olmalı.";
            $mesajTur = "error";
        }
    }

    // Sergici bu galericiye ait mi?
    if ($mesajTur !== "error") {
        $chk = $pdo->prepare("SELECT COUNT(*) FROM sergiciler WHERE SergiciID=:sid AND {$sergiciFkCol}=:gid");
        $chk->execute([':sid'=>$sergiciIdPost, ':gid'=>$galericiId]);
        if ((int)$chk->fetchColumn() <= 0) {
            $mesaj = "Seçilen sanatçı bu galeriye ait değil.";
            $mesajTur = "error";
        }
    }

    // boyut/ağırlık: sayı + birim
    $unitsAllowed = ['cm','m'];

    if ($mesajTur !== "error" && $kolBoyutlar) {
        if ($boyNum !== '' && !preg_match('/^\d+(\.\d{1,2})?$/', str_replace(',', '.', $boyNum))) {
            $mesaj = "Boyut sadece sayı olmalı (ör: 50 veya 50,5).";
            $mesajTur = "error";
        } elseif (!in_array($boyUnit, $unitsAllowed, true)) {
            $mesaj = "Boyut birimi geçersiz.";
            $mesajTur = "error";
        }
    }

    if ($mesajTur !== "error" && $kolAgirlik) {
        if ($agNum !== '' && !preg_match('/^\d+(\.\d{1,2})?$/', str_replace(',', '.', $agNum))) {
            $mesaj = "Ağırlık sadece sayı olmalı (ör: 2 veya 2,5).";
            $mesajTur = "error";
        } elseif (!in_array($agUnit, $unitsAllowed, true)) {
            $mesaj = "Ağırlık birimi geçersiz.";
            $mesajTur = "error";
        }
    }

    if ($mesajTur !== "error" && $kolStok) {
        if ($stok === '' || !in_array($stok, ["Stokta","Tükendi"], true)) {
            $mesaj = "Stok durumu geçersiz.";
            $mesajTur = "error";
        }
    }

    if ($mesajTur !== "error" && $kolKategori) {
        if ($kategori !== '' && !in_array($kategori, $kategoriOptions, true)) {
            $mesaj = "Kategori geçersiz.";
            $mesajTur = "error";
        }
    }

    if ($mesajTur !== "error" && $kolTeknik) {
        if ($teknik !== '' && !in_array($teknik, $teknikOptions, true)) {
            $mesaj = "Teknik geçersiz.";
            $mesajTur = "error";
        }
    }

    // --- UPDATE ---
    if ($mesajTur !== "error") {

        $set = [];
        $params = [
            ':id'  => $eserId,
            ':gid' => $galericiId,
        ];

        $set[] = "Baslik = :baslik";
        $params[':baslik'] = $baslik;

        $set[] = "SergiciID = :sergici";
        $params[':sergici'] = $sergiciIdPost;

        $set[] = "Fiyat = :fiyat";
        $params[':fiyat'] = (float)$fiyatRaw;

        if ($kolAciklama) {
            $set[] = "Aciklama = :aciklama";
            $params[':aciklama'] = ($aciklama !== '' ? $aciklama : null);
        }
        if ($kolKategori) {
            $set[] = "Kategori = :kategori";
            $params[':kategori'] = ($kategori !== '' ? $kategori : null);
        }
        if ($kolTeknik) {
            $set[] = "Teknik = :teknik";
            $params[':teknik'] = ($teknik !== '' ? $teknik : null);
        }
        if ($kolBoyutlar) {
            $bn = trim(str_replace(',', '.', (string)$boyNum));
            $bv = ($bn === '' ? null : ($bn . " " . $boyUnit));
            $set[] = "Boyutlar = :boyut";
            $params[':boyut'] = $bv;
        }
        if ($kolAgirlik) {
            $an = trim(str_replace(',', '.', (string)$agNum));
            $av = ($an === '' ? null : ($an . " " . $agUnit));
            $set[] = "Agirlik = :agirlik";
            $params[':agirlik'] = $av;
        }
        if ($kolStok) {
            $set[] = "StokDurumu = :stok";
            $params[':stok'] = ($stok !== '' ? $stok : null);
        }

        // EklenmeTarihi ve SergiID değişmez -> SET'e EKLEMİYORUZ.

        $updSql = "
            UPDATE eserler
            SET ".implode(", ", $set)."
            WHERE EserID = :id AND GalericiID = :gid
            LIMIT 1
        ";
        $upd = $pdo->prepare($updSql);
        $ok = $upd->execute($params);

        if ($ok) {
            $mesaj = "Eser başarıyla güncellendi.";
            $mesajTur = "success";

            $stmt->execute([':id'=>$eserId, ':gid'=>$galericiId]);
            $eser = $stmt->fetch(PDO::FETCH_ASSOC);

            $boy = $kolBoyutlar ? parseNumberUnit($eser['Boyutlar'] ?? '') : ['num'=>'','unit'=>'cm'];
            $ag  = $kolAgirlik  ? parseNumberUnit($eser['Agirlik']  ?? '') : ['num'=>'','unit'=>'cm'];

            $fiyatDisplay = number_format((float)($eser['Fiyat'] ?? 0), 2, ',', '');
        } else {
            $mesaj = "Güncelleme sırasında hata oluştu.";
            $mesajTur = "error";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Eser Düzenle - ART FLOW</title>

<link rel="stylesheet" href="style.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

<style>
.page-wrap{max-width:1100px;margin:0 auto;padding:26px 18px 60px;}
.page-title{text-align:center;font-size:26px;letter-spacing:1px;margin:26px 0 18px;color:#222;font-weight:800;}
.panel{background:#ebe4d5;border-radius:18px;padding:26px;box-shadow:0 8px 22px rgba(0,0,0,.10);max-width:1050px;margin:0 auto;}
.grid{display:grid;grid-template-columns:1.55fr .95fr;gap:22px;align-items:start;}

.section{background:rgba(255,255,255,.55);border:1px solid rgba(0,0,0,.18);border-radius:16px;padding:18px;}
.section h3{margin:0 0 12px;font-size:14px;letter-spacing:1px;font-weight:900;color:#222;}

.form-grid{display:grid;grid-template-columns:1fr 1fr;gap:14px;}
.form-row{display:flex;flex-direction:column;gap:6px;}
.form-row.full{grid-column:1 / -1;}

label{font-size:13px;color:#222;font-weight:900;}
input, select, textarea{
  border:1px solid rgba(0,0,0,.28);
  border-radius:999px;
  padding:10px 14px;
  font-size:14px;
  outline:none;
  background:#fff;
}
textarea{border-radius:16px;min-height:92px;resize:vertical;}
.readonly{background:rgba(255,255,255,.85);cursor:not-allowed;}
.inline-2{display:grid;grid-template-columns:1fr 120px;gap:10px;align-items:center;}

.preview{width:100%;border-radius:16px;overflow:hidden;border:1px solid rgba(0,0,0,.20);background:#fff;}
.preview img{width:100%;height:340px;object-fit:cover;display:block;}
.preview-note{margin-top:10px;font-size:13px;color:#333;}

.alert{padding:12px 14px;border-radius:12px;margin-bottom:16px;font-weight:800;}
.alert.success{ background:#e7f6ea; color:#1f7a35; border:1px solid #bfe7c9; }
.alert.error{ background:#ffecec; color:#b42318; border:1px solid #f5b5b5; }

.btn-row{display:flex;gap:10px;justify-content:flex-end;margin-top:14px;flex-wrap:wrap;}
.btn{border:none;border-radius:999px;padding:10px 18px;font-weight:900;cursor:pointer;text-decoration:none;display:inline-flex;gap:10px;align-items:center;}
.btn-primary{background:#5b75a6;color:#fff;}
.btn-primary:hover{background:#4a6391;}
.btn-ghost{background:#fff;color:#222;border:1px solid rgba(0,0,0,.25);}
.btn-ghost:hover{background:rgba(255,255,255,.75);}

.hint{margin-top:12px;padding:12px 14px;border-radius:12px;background:rgba(0,0,0,.06);border:1px dashed rgba(0,0,0,.22);color:#222;font-size:13px;font-weight:700;}
.hint ul{margin:8px 0 0 18px;}
.hint li{margin:4px 0;}

@media (max-width:900px){.grid{grid-template-columns:1fr;}.preview img{height:260px;}}
@media (max-width:720px){.form-grid{grid-template-columns:1fr;}.inline-2{grid-template-columns:1fr;}}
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
  <div class="page-title">ESER DÜZENLE</div>

  <div class="panel">

    <?php if ($mesaj !== ''): ?>
      <div class="alert <?= $mesajTur === 'success' ? 'success' : 'error' ?>">
        <?= e($mesaj) ?>
      </div>
    <?php endif; ?>

    <?php if (empty($sergiciler)): ?>
      <div class="alert error">
        Sanatçı listesi gelmedi. <b>sergiciler</b> tablosunda galeri ilişki kolonu farklı olabilir.
        (Şu an kullanılan kolon: <b><?= e($sergiciFkCol) ?></b>) — Bu galericiId: <b><?= (int)$galericiId ?></b>
      </div>
    <?php endif; ?>

    <div class="grid">

      <div class="section">
        <h3>ESER BİLGİLERİ</h3>

        <form method="post" id="eserForm">
          <div class="form-grid">

            <div class="form-row full">
              <label>Eser Adı *</label>
              <input type="text" name="baslik" required value="<?= e($eser['Baslik'] ?? '') ?>" maxlength="200">
            </div>

            <div class="form-row full">
              <label>Sanatçı (Sergici) *</label>
              <select name="sergici_id" required>
                <option value="">Sanatçı seçiniz</option>
                <?php foreach($sergiciler as $sc): ?>
                  <option value="<?= (int)$sc['SergiciID'] ?>"
                    <?= ((int)($eser['SergiciID'] ?? 0) === (int)$sc['SergiciID']) ? 'selected' : '' ?>>
                    <?= e($sc['AdSoyad']) ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>

            <?php if ($kolKategori): ?>
            <div class="form-row">
              <label>Kategori</label>
              <select name="kategori">
                <option value="">Seçiniz</option>
                <?php foreach($kategoriOptions as $opt): ?>
                  <option value="<?= e($opt) ?>" <?= (($eser['Kategori'] ?? '') === $opt) ? 'selected' : '' ?>>
                    <?= e($opt) ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>
            <?php endif; ?>

            <?php if ($kolTeknik): ?>
            <div class="form-row">
              <label>Teknik</label>
              <select name="teknik">
                <option value="">Seçiniz</option>
                <?php foreach($teknikOptions as $opt): ?>
                  <option value="<?= e($opt) ?>" <?= (($eser['Teknik'] ?? '') === $opt) ? 'selected' : '' ?>>
                    <?= e($opt) ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>
            <?php endif; ?>

            <?php if ($kolBoyutlar): ?>
            <div class="form-row">
              <label>Boyut</label>
              <div class="inline-2">
                <input type="text" name="boyut_num" inputmode="decimal" placeholder="Sadece sayı"
                       value="<?= e($boy['num']) ?>">
                <select name="boyut_unit">
                  <option value="cm" <?= ($boy['unit']==='cm'?'selected':'') ?>>cm</option>
                  <option value="m"  <?= ($boy['unit']==='m'?'selected':'') ?>>m</option>
                </select>
              </div>
            </div>
            <?php endif; ?>

            <?php if ($kolAgirlik): ?>
            <div class="form-row">
              <label>Ağırlık</label>
              <div class="inline-2">
                <input type="text" name="agirlik_num" inputmode="decimal" placeholder="Sadece sayı"
                       value="<?= e($ag['num']) ?>">
                <select name="agirlik_unit">
                  <option value="cm" <?= ($ag['unit']==='cm'?'selected':'') ?>>cm</option>
                  <option value="m"  <?= ($ag['unit']==='m'?'selected':'') ?>>m</option>
                </select>
              </div>
            </div>
            <?php endif; ?>

            <div class="form-row">
              <label>Fiyat (TL) *</label>
              <input
                type="text"
                name="fiyat"
                id="fiyat"
                required
                inputmode="decimal"
                placeholder="Örn: 7000,00"
                value="<?= e($fiyatDisplay) ?>"
              >
              <small>₺ Türk Lirası — Min: 1, Max: 1.000.000</small>
            </div>

            <?php if ($kolStok): ?>
            <div class="form-row">
              <label>Stok Durumu</label>
              <select name="stok">
                <option value="">Seçiniz</option>
                <option value="Stokta" <?= (($eser['StokDurumu'] ?? '') === 'Stokta') ? 'selected' : '' ?>>Stokta</option>
                <option value="Tükendi" <?= (($eser['StokDurumu'] ?? '') === 'Tükendi') ? 'selected' : '' ?>>Tükendi</option>
              </select>
            </div>
            <?php endif; ?>

            <?php if ($kolAciklama): ?>
            <div class="form-row full">
              <label>Açıklama</label>
              <textarea name="aciklama" maxlength="2000"><?= e($eser['Aciklama'] ?? '') ?></textarea>
            </div>
            <?php endif; ?>

            <?php if ($kolTarih): ?>
            <div class="form-row">
              <label>Eklenme Tarihi (değişemez)</label>
              <input class="readonly" type="text" value="<?= e($eser['EklenmeTarihi'] ?? '') ?>" readonly>
            </div>
            <?php endif; ?>

            <?php if ($kolSergiID): ?>
            <div class="form-row">
              <label>Sergi ID (değişemez)</label>
              <input class="readonly" type="text" value="<?= e($eser['SergiID'] ?? '') ?>" readonly>
            </div>
            <?php endif; ?>

          </div>

          <div class="btn-row">
            <a class="btn btn-ghost" href="<?= e($geriUrl) ?>"><i class="fa-solid fa-arrow-left"></i> GERİ DÖN</a>
            <button class="btn btn-primary" type="submit"><i class="fa-solid fa-floppy-disk"></i> KAYDET</button>
          </div>

          <div class="hint">
            <div><i class="fa-solid fa-triangle-exclamation"></i> <b>Uyarı / Kurallar</b></div>
            <ul>
              <li>Sanatçı, Kategori, Teknik, Stok Durumu seçimleri açılır listeden yapılır.</li>
              <li>Boyut ve Ağırlık alanlarına yalnızca sayı girilir; birim (cm/m) seçilir.</li>
              <li>Fiyat sadece sayı ve ondalıklı olabilir (örn: 2500 veya 2500,50). Min 1 - Max 1.000.000 (TL).</li>
              <li>Eklenme Tarihi ve Sergi ID değiştirilemez.</li>
            </ul>
          </div>

        </form>
      </div>

      <div>
        <div class="preview">
          <img src="<?= e($img) ?>" alt="Eser Görseli">
        </div>
        <div class="preview-note">Görsel bu sayfadan değiştirilmiyor.</div>
      </div>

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

<script>
function onlyDecimal(el){
  el.addEventListener('input', () => {
    el.value = el.value.replace(/[^0-9.,]/g, '');
    const m = el.value.match(/[.,]/g);
    if (m && m.length > 1){
      const first = el.value.indexOf(m[0]);
      el.value = el.value.substring(0, first+1) + el.value.substring(first+1).replace(/[.,]/g,'');
    }
  });
}

const fiyat = document.getElementById('fiyat');
if (fiyat) onlyDecimal(fiyat);

const boy = document.querySelector('input[name="boyut_num"]');
if (boy) onlyDecimal(boy);

const ag  = document.querySelector('input[name="agirlik_num"]');
if (ag) onlyDecimal(ag);

document.getElementById('eserForm').addEventListener('submit', function(e){
  const baslik = document.querySelector('input[name="baslik"]');
  const sergici = document.querySelector('select[name="sergici_id"]');
  const fiyatEl = document.querySelector('input[name="fiyat"]');

  if (!baslik.value.trim() || !sergici.value || !fiyatEl.value.trim()){
    alert("Lütfen zorunlu alanları doldurun (Eser Adı, Sanatçı, Fiyat).");
    e.preventDefault();
    return;
  }

  // fiyatı server ile uyumlu yap (virgül -> nokta)
  const v = fiyatEl.value.trim().replace(',', '.');
  const num = parseFloat(v);
  if (isNaN(num) || num < 1 || num > 1000000){
    alert("Fiyat 1 TL ile 1.000.000 TL arasında olmalı.");
    e.preventDefault();
    return;
  }

  // form submit olmadan önce inputu normalize et
  fiyatEl.value = v;
});
</script>

</body>
</html>
