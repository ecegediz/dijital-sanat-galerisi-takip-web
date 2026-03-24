<?php
session_start();
require_once __DIR__ . '/config.php'; // $pdo

if (!isset($_SESSION['kullanici_rol']) || $_SESSION['kullanici_rol'] !== 'galerici') {
    header("Location: giris.php");
    exit;
}
function e($str){ return htmlspecialchars($str ?? '', ENT_QUOTES, 'UTF-8'); }

if (!isset($pdo) || !($pdo instanceof PDO)) die("config.php içinde \$pdo (PDO) bulunamadı.");

$galericiId = (int)($_SESSION['kullanici_id'] ?? 0);
if ($galericiId <= 0) die("Geçersiz oturum.");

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

/* sergi_id opsiyonel */
$sergiId = (int)($_GET['sergi_id'] ?? 0);
$kolSergiID = columnExists($pdo, 'eserler', 'SergiID');

/* kolonlar */
$kolAciklama = columnExists($pdo, 'eserler', 'Aciklama');
$kolKategori = columnExists($pdo, 'eserler', 'Kategori');
$kolTeknik   = columnExists($pdo, 'eserler', 'Teknik');
$kolBoyutlar = columnExists($pdo, 'eserler', 'Boyutlar');
$kolAgirlik  = columnExists($pdo, 'eserler', 'Agirlik');
$kolTarih    = columnExists($pdo, 'eserler', 'EklenmeTarihi');

/* stok durumu KALDIRILDI */
$kolStok = false;

/* görsel kolonu */
$gorselKolon = null;
if (columnExists($pdo, 'eserler', 'Gorsel')) $gorselKolon = 'Gorsel';
elseif (columnExists($pdo, 'eserler', 'EserGorsel')) $gorselKolon = 'EserGorsel';

/* sergiciler listesi */
$sergiciler = [];
try {
    $stmt = $pdo->query("SELECT SergiciID, AdSoyad, Eposta FROM sergiciler ORDER BY AdSoyad ASC");
    $sergiciler = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $ex) {}

/* dropdown seçenekleri */
$kategoriOptions = [
    '' => 'Seçiniz',
    'Resim' => 'Resim',
    'Heykel' => 'Heykel',
    'Dijital Sanat' => 'Dijital Sanat',
    'Fotoğraf' => 'Fotoğraf',
    'İllüstrasyon' => 'İllüstrasyon',
    'Seramik' => 'Seramik',
    'Diğer' => 'Diğer',
];

$teknikOptions = [
    '' => 'Seçiniz',
    'Yağlı Boya' => 'Yağlı Boya',
    'Akrilik' => 'Akrilik',
    'Suluboya' => 'Suluboya',
    'Karakalem' => 'Karakalem',
    'Dijital' => 'Dijital',
    'Baskı' => 'Baskı',
    'Karışık Teknik' => 'Karışık Teknik',
    'Diğer' => 'Diğer',
];

/* helpers */
function parsePriceToFloat($val): ?float {
    if ($val === '' || $val === null) return null;
    if (!is_numeric($val)) return null;
    return (float)$val;
}


function uploadImage(string $field, string $folderRel, array $allowedExt, int $maxBytes, &$errorMsg): ?string {
    if (!isset($_FILES[$field]) || ($_FILES[$field]['name'] ?? '') === '') return null;

    $err = (int)($_FILES[$field]['error'] ?? UPLOAD_ERR_OK);
    if ($err !== UPLOAD_ERR_OK) {
        $map = [
            UPLOAD_ERR_INI_SIZE   => "Görsel çok büyük (upload_max_filesize aşıldı).",
            UPLOAD_ERR_FORM_SIZE  => "Görsel çok büyük (form limiti aşıldı).",
            UPLOAD_ERR_PARTIAL    => "Görsel tam yüklenemedi.",
            UPLOAD_ERR_NO_TMP_DIR => "Sunucuda geçici klasör yok.",
            UPLOAD_ERR_CANT_WRITE => "Dosya diske yazılamadı.",
            UPLOAD_ERR_EXTENSION  => "PHP uzantısı yüklemeyi engelledi."
        ];
        $errorMsg = $map[$err] ?? "Görsel yükleme hatası. (Kod: $err)";
        return null;
    }

    $size = (int)($_FILES[$field]['size'] ?? 0);
    if ($size > $maxBytes) {
        $errorMsg = "Görsel çok büyük. Maksimum: " . round($maxBytes/1024/1024) . "MB";
        return null;
    }

    $ext = strtolower(pathinfo($_FILES[$field]['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, $allowedExt, true)) {
        $errorMsg = "Görsel sadece: " . implode(", ", $allowedExt) . " olabilir.";
        return null;
    }

    $folderAbs = __DIR__ . '/' . trim($folderRel, '/') . '/';
    if (!is_dir($folderAbs)) @mkdir($folderAbs, 0777, true);
    if (!is_dir($folderAbs) || !is_writable($folderAbs)) {
        $errorMsg = "Yükleme klasörü yazılabilir değil: {$folderRel}";
        return null;
    }

    $newName = 'eser_' . time() . '_' . random_int(1000,9999) . '.' . $ext;
    $target = $folderAbs . $newName;

    if (!move_uploaded_file($_FILES[$field]['tmp_name'], $target)) {
        $errorMsg = "Görsel yüklenemedi.";
        return null;
    }
    return $newName;
}

/* form değerleri */
$baslik   = trim($_POST['Baslik'] ?? '');
$sergici  = (int)($_POST['SergiciID'] ?? 0);

$fiyat    = trim($_POST['Fiyat'] ?? '');
$aciklama = trim($_POST['Aciklama'] ?? '');

$kategori = trim($_POST['Kategori'] ?? '');
$teknik   = trim($_POST['Teknik'] ?? '');

/* Boyutlar: sayısal + birim */
$boyut_w  = trim($_POST['BoyutW'] ?? '');
$boyut_h  = trim($_POST['BoyutH'] ?? '');
$boyut_u  = trim($_POST['BoyutUnit'] ?? 'cm'); // cm|m

/* Ağırlık: sayısal + birim */
$agirlik_v = trim($_POST['AgirlikVal'] ?? '');
$agirlik_u = trim($_POST['AgirlikUnit'] ?? 'kg'); // kg|g

$mesaj = '';
$mesaj_tur = '';

/* POST kaydet */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $fiyatFloat = parsePriceToFloat($fiyat);

    $eksik = [];
    if ($baslik === '') $eksik[] = "Eser Adı";
    if ($sergici <= 0) $eksik[] = "Sanatçı";
    if ($fiyatFloat === null) $eksik[] = "Fiyat";

    // fiyat min-max kontrol
    if ($fiyatFloat !== null) {
        if ($fiyatFloat < 1) $eksik[] = "Fiyat (min 1 ₺)";
        if ($fiyatFloat > 1000000) $eksik[] = "Fiyat (max 1.000.000 ₺)";
    }

    // Boyutlar kontrolü (opsiyonel ama girildiyse sayısal olmalı)
    $boyutlarStr = '';
    $boyutAny = ($boyut_w !== '' || $boyut_h !== '');
    if ($boyutAny) {
        if ($boyut_w === '' || $boyut_h === '') {
            $eksik[] = "Boyutlar (en x boy)";
        } else {
            // sadece sayı (ondalıklı serbest)
            if (!preg_match('/^\d+([.,]\d+)?$/', $boyut_w) || !preg_match('/^\d+([.,]\d+)?$/', $boyut_h)) {
                $eksik[] = "Boyutlar (sadece sayı)";
            } else {
                $bw = str_replace(',', '.', $boyut_w);
                $bh = str_replace(',', '.', $boyut_h);
                $unit = in_array($boyut_u, ['cm','m'], true) ? $boyut_u : 'cm';
                $boyutlarStr = $bw . "x" . $bh . " " . $unit;
            }
        }
    }

    // Ağırlık kontrolü (opsiyonel ama girildiyse sayısal olmalı)
    $agirlikStr = '';
    if ($agirlik_v !== '') {
        if (!preg_match('/^\d+([.,]\d+)?$/', $agirlik_v)) {
            $eksik[] = "Ağırlık (sadece sayı)";
        } else {
            $av = str_replace(',', '.', $agirlik_v);
            $unit = in_array($agirlik_u, ['kg','g'], true) ? $agirlik_u : 'kg';
            $agirlikStr = $av . " " . $unit;
        }
    }

    if (!empty($eksik)) {
        $mesaj = "Lütfen şu alanları kontrol edin/doldurun: " . implode(", ", array_unique($eksik));
        $mesaj_tur = "error";
    } else {
        $uploadErr = '';
        $dosyaAdi = uploadImage('Gorsel', 'uploads/eserler', ['jpg','jpeg','png','webp'], 50*1024*1024, $uploadErr);

        if ($uploadErr !== '') {
            $mesaj = $uploadErr;
            $mesaj_tur = "error";
        } else {

            $cols = ['GalericiID','SergiciID','Baslik','Fiyat'];
            $vals = [':galerici',':sergici',':baslik',':fiyat'];
            $bind = [
                ':galerici' => $galericiId,
                ':sergici'  => $sergici,
                ':baslik'   => $baslik,
                ':fiyat'    => $fiyatFloat
            ];

            if ($kolSergiID && $sergiId > 0) {
                $cols[] = 'SergiID';
                $vals[] = ':sergi';
                $bind[':sergi'] = $sergiId;
            }

            if ($kolTarih) {
                $cols[] = 'EklenmeTarihi';
                $vals[] = 'NOW()';
            }

            if ($kolAciklama) { $cols[]='Aciklama'; $vals[]=':aciklama'; $bind[':aciklama']=$aciklama; }
            if ($kolKategori) { $cols[]='Kategori'; $vals[]=':kategori'; $bind[':kategori']=$kategori; }
            if ($kolTeknik)   { $cols[]='Teknik';   $vals[]=':teknik';   $bind[':teknik']=$teknik; }

            if ($kolBoyutlar && $boyutlarStr !== '') { $cols[]='Boyutlar'; $vals[]=':boyutlar'; $bind[':boyutlar']=$boyutlarStr; }
            if ($kolAgirlik && $agirlikStr !== '')   { $cols[]='Agirlik';  $vals[]=':agirlik';  $bind[':agirlik']=$agirlikStr; }

            // stok kaldırıldı: hiçbir şey eklenmiyor

            if ($gorselKolon && $dosyaAdi) {
                $cols[] = $gorselKolon;
                $vals[] = ':gorsel';
                $bind[':gorsel'] = $dosyaAdi;
            }

            $sql = "INSERT INTO eserler (" . implode(',', $cols) . ") VALUES (" . implode(',', $vals) . ")";
            $stmt = $pdo->prepare($sql);
            $ok = $stmt->execute($bind);

            if ($ok) {
                $go = "galericieseryonetimi.php";
                if ($sergiId > 0) $go .= "?sergi_id=".(int)$sergiId;
                header("Location: $go");
                exit;
            } else {
                $mesaj = "Kayıt sırasında hata oluştu.";
                $mesaj_tur = "error";
            }
        }
    }
}

$iptalUrl = "galericieseryonetimi.php";
if ($sergiId > 0) $iptalUrl .= "?sergi_id=".(int)$sergiId;

$previewSrc = "uploads/default_eser.jpg";
?>
<!DOCTYPE html>
<html lang="tr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Eser Ekleme - ART FLOW</title>

<link rel="stylesheet" href="style.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

<style>
/* (CSS aynı bırakıldı) */
.page-wrap{max-width:1100px;margin:0 auto;padding:26px 18px 60px;}
.page-title{text-align:center;font-size:26px;letter-spacing:1px;margin:26px 0 18px;color:#222;font-weight:800;}
.panel{background:#ebe4d5;border-radius:18px;padding:26px;box-shadow:0 8px 22px rgba(0,0,0,.10);max-width:900px;margin:0 auto;}
.alert{margin:0 0 16px;padding:10px 14px;border-radius:12px;font-size:13px;font-weight:700;}
.alert-success{background:#d4edda;color:#155724;border-left:4px solid #2e7d32;}
.alert-error{background:#f8d7da;color:#721c24;border-left:4px solid #c62828;}
.form-grid{display:grid;grid-template-columns:180px 1fr;gap:12px 16px;align-items:center;margin-top:10px;}
.form-grid label{font-weight:700;color:#222;font-size:14px;}
.form-grid input,.form-grid select,.form-grid textarea{width:100%;border:1px solid rgba(0,0,0,.25);border-radius:10px;padding:10px 12px;background:#fff;outline:none;font-size:14px;}
.form-grid textarea{min-height:90px;resize:vertical;}
.tools-row{display:flex;justify-content:flex-end;gap:12px;margin-top:18px;flex-wrap:wrap;}
.btn{border:none;border-radius:999px;padding:10px 18px;font-weight:800;cursor:pointer;text-decoration:none;display:inline-flex;align-items:center;gap:10px;white-space:nowrap;}
.btn-primary{background:#5b75a6;color:#fff;}
.btn-primary:hover{background:#4a6391;}
.btn-ghost{background:#fff;border:1px solid rgba(0,0,0,.25);color:#222;}
.btn-ghost:hover{background:rgba(255,255,255,.7);}
.preview-row{display:flex;gap:18px;align-items:flex-start;margin-top:18px;padding-top:18px;border-top:1px solid rgba(0,0,0,.25);flex-wrap:wrap;}
.preview{width:160px;height:160px;border-radius:14px;overflow:hidden;background:#fff;border:1px solid rgba(0,0,0,.25);display:flex;align-items:center;justify-content:center;}
.preview img{width:100%;height:100%;object-fit:cover;display:block;}
.small-note{font-size:12px;color:#444;margin-top:6px;}
.inline-split{display:flex;gap:10px;align-items:center;flex-wrap:wrap;}
.inline-split > *{flex:1;min-width:120px;}
@media (max-width:720px){.form-grid{grid-template-columns:1fr;}.btn{justify-content:center;flex:1;}}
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
    <div class="page-title">ESER EKLEME</div>

    <div class="panel">

        <?php if ($mesaj): ?>
            <div class="alert <?= $mesaj_tur === 'success' ? 'alert-success' : 'alert-error' ?>">
                <?= e($mesaj) ?>
            </div>
        <?php endif; ?>

        <form method="post" enctype="multipart/form-data" id="eserForm">
            <div class="form-grid">
                <label>Eser Adı:</label>
                <input type="text" name="Baslik" value="<?= e($baslik) ?>" required>

                <label>Sanatçı (Sergici):</label>
                <select name="SergiciID" required>
                    <option value="">Seçiniz</option>
                    <?php foreach ($sergiciler as $s): ?>
                        <?php
                            $sid = (int)$s['SergiciID'];
                            $lbl = $s['AdSoyad'] . (!empty($s['Eposta']) ? " ({$s['Eposta']})" : "");
                        ?>
                        <option value="<?= $sid ?>" <?= ($sid === (int)$sergici ? 'selected' : '') ?>>
                            <?= e($lbl) ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <label>Açıklama:</label>
                <textarea name="Aciklama" placeholder="(opsiyonel)"><?= e($aciklama) ?></textarea>

                <label>Kategori:</label>
                <select name="Kategori">
                    <?php foreach ($kategoriOptions as $val => $text): ?>
                        <option value="<?= e($val) ?>" <?= ($val !== '' && $val === $kategori) ? 'selected' : (($val === '' && $kategori === '') ? 'selected' : '') ?>>
                            <?= e($text) ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <label>Teknik:</label>
                <select name="Teknik">
                    <?php foreach ($teknikOptions as $val => $text): ?>
                        <option value="<?= e($val) ?>" <?= ($val !== '' && $val === $teknik) ? 'selected' : (($val === '' && $teknik === '') ? 'selected' : '') ?>>
                            <?= e($text) ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <label>Boyutlar (En x Boy):</label>
                <div class="inline-split">
                    <input
                        type="text"
                        name="BoyutW"
                        value="<?= e($boyut_w) ?>"
                        inputmode="decimal"
                        pattern="^\d+([.,]\d+)?$"
                        placeholder="En (örn 50)">
                    <input
                        type="text"
                        name="BoyutH"
                        value="<?= e($boyut_h) ?>"
                        inputmode="decimal"
                        pattern="^\d+([.,]\d+)?$"
                        placeholder="Boy (örn 70)">
                    <select name="BoyutUnit">
                        <option value="cm" <?= ($boyut_u === 'cm' ? 'selected' : '') ?>>cm</option>
                        <option value="m"  <?= ($boyut_u === 'm'  ? 'selected' : '') ?>>m</option>
                    </select>
                </div>

                <label>Ağırlık:</label>
                <div class="inline-split">
                    <input
                        type="text"
                        name="AgirlikVal"
                        value="<?= e($agirlik_v) ?>"
                        inputmode="decimal"
                        pattern="^\d+([.,]\d+)?$"
                        placeholder="örn 2,5">
                    <select name="AgirlikUnit">
                        <option value="kg" <?= ($agirlik_u === 'kg' ? 'selected' : '') ?>>kg</option>
                        <option value="g"  <?= ($agirlik_u === 'g'  ? 'selected' : '') ?>>g</option>
                    </select>
                </div>

                <label>Fiyat (₺ / TL):</label>
<input
    type="number"
    name="Fiyat"
    value="<?= e($fiyat) ?>"
    required
    min="1"
    max="1000000"
    step="0.01"
    inputmode="decimal"
    placeholder="örn: 12000.50"
    title="Fiyat sadece sayı olmalı (min 1 ₺, max 1.000.000 ₺)">


                <label>Görsel:</label>
                <input type="file" name="Gorsel" accept="image/*">
            </div>

            <div class="preview-row">
                <div>
                    <div class="preview">
                        <img id="previewImg" src="<?= e($previewSrc) ?>" alt="Önizleme">
                    </div>
                    <div class="small-note">Görsel seçersen önizleme burada görünür.</div>
                </div>

                <div class="tools-row" style="margin-top:0; flex:1; justify-content:flex-end;">
                    <a class="btn btn-ghost" href="<?= e($iptalUrl) ?>">İPTAL</a>
                    <button class="btn btn-primary" type="submit">EKLE</button>
                </div>
            </div>
        </form>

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
/* Görsel önizleme */
const fileInput = document.querySelector('input[name="Gorsel"]');
const img = document.getElementById('previewImg');
if (fileInput) {
    fileInput.addEventListener('change', function(){
        const f = this.files && this.files[0];
        if (!f) return;
        img.src = URL.createObjectURL(f);
    });
}

/* Fiyatı submit öncesi min/max kontrol (UI) */
const form = document.getElementById('eserForm');
const fiyatInput = document.querySelector('input[name="Fiyat"]');

function parseTRPrice(val){
    let v = (val || '').toString().trim();
    if (!v) return null;
    v = v.replace(/₺|TL|\s/g,'');
    v = v.replace(/\./g,'');
    v = v.replace(',', '.');
    const n = Number(v);
    if (!isFinite(n)) return null;
    return n;
}

if (form && fiyatInput) {
    form.addEventListener('submit', function(e){
        const n = parseTRPrice(fiyatInput.value);
        if (n === null) {
            fiyatInput.setCustomValidity('Fiyat geçerli değil. Örn: 12.000,50');
            fiyatInput.reportValidity();
            e.preventDefault();
            return;
        }
        if (n < 1 || n > 1000000) {
            fiyatInput.setCustomValidity('Fiyat min 1 ₺, max 1.000.000 ₺ olmalı.');
            fiyatInput.reportValidity();
            e.preventDefault();
            return;
        }
        fiyatInput.setCustomValidity('');
    });

    fiyatInput.addEventListener('input', () => fiyatInput.setCustomValidity(''));
}
</script>

</body>
</html>
