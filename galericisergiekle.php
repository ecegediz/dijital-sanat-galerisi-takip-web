<?php
session_start();
require 'config.php'; // $pdo (PDO)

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
if ($galericiId <= 0) die("Geçersiz galerici oturumu.");

/* ===== Güvenli sayısal parse helper ===== */
function parseIntStrict($val, $default = null) {
    $val = trim((string)$val);
    if ($val === '') return $default;
    if (!preg_match('/^\d+$/', $val)) return $default;
    return (int)$val;
}

/* ===== Sergi teması: sayı olmasın helper ===== */
function temaValid($s): bool {
    $s = trim((string)$s);
    if ($s === '') return false;
    // en az 2 karakter; rakam yok; harf/boşluk ve bazı işaretlere izin
    // Türkçe karakterler dahil, rakamı tamamen reddeder
    return (bool)preg_match('/^(?!.*\d)[\p{L}\s.,;:!?"\'\-()]{2,}$/u', $s);
}

/* ===== Kapasite için makul üst sınır ===== */
define('KAPASITE_MAX', 500); // istersen 300 / 1000 yaparız

/* ===== Sergi Türü & Hedef Kitle seçenekleri ===== */
$sergiTuruOpsiyon = [
    "Resim",
    "Heykel",
    "Fotoğraf",
    "Dijital Sanat",
    "İllüstrasyon",
    "Seramik",
    "Karma"
];

$hedefKitleOpsiyon = [
    "Genel",
    "Çocuk",
    "Genç",
    "Yetişkin",
    "Profesyoneller",
    "Koleksiyonerler"
];

/* ===== İPTAL ===== */
if (isset($_GET['iptal']) && $_GET['iptal'] == '1') {
    unset($_SESSION['yeni_sergi'], $_SESSION['yeni_sergi_tarih'], $_SESSION['yeni_sergi_maliyet']);
    header("Location: galericisergiler.php");
    exit;
}

/* ===== Sergici listesini çek (SADECE BU GALERİCİ) ===== */
$sergiciler = [];
try {
    $stmt = $pdo->prepare("SELECT SergiciID, AdSoyad, Eposta FROM sergiciler WHERE GalericiID = :gid ORDER BY AdSoyad ASC");
    $stmt->execute([':gid' => $galericiId]);
    $sergiciler = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $ex) {
    $sergiciler = [];
}

$mesaj = '';
$mesaj_tur = '';

/* ===== Varsayılan değerler (POST öncelikli, sonra session) ===== */
$sergiciSecim = (string)($_POST['sergici_id']   ?? ($_SESSION['yeni_sergi']['SergiciID'] ?? ''));
$sergiAdi     = (string)($_POST['sergi_adi']     ?? ($_SESSION['yeni_sergi']['SergiAdi'] ?? ''));
$sergiTuru    = (string)($_POST['sergi_turu']    ?? ($_SESSION['yeni_sergi']['SergiTuru'] ?? ''));
$sergiTemasi  = (string)($_POST['sergi_temasi']  ?? ($_SESSION['yeni_sergi']['SergiTemasi'] ?? ''));
$aciklama     = (string)($_POST['aciklama']      ?? ($_SESSION['yeni_sergi']['Aciklama'] ?? ''));
$hedefKitle   = (string)($_POST['hedef_kitle']   ?? ($_SESSION['yeni_sergi']['HedefKitle'] ?? ''));
$kapasite     = (string)($_POST['kapasite']      ?? ($_SESSION['yeni_sergi']['Kapasite'] ?? ''));

$kapakMevcut  = $_SESSION['yeni_sergi']['KapakGorsel'] ?? null;

/* ===== POST: İLERİ ===== */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // ✅ Eğer dosya çok büyükse çoğu zaman $_POST ve $_FILES komple boş gelir
    if (empty($_POST) && empty($_FILES)) {
        $mesaj = "Form verisi sunucuya ulaşmadı. Büyük ihtimalle seçtiğin kapak görseli çok büyük (post_max_size/upload_max_filesize aşıldı). Daha küçük bir görsel dene veya php.ini limitlerini artır.";
        $mesaj_tur = "error";
    }

    if ($mesaj_tur !== 'error') {

        // Sayısalları strict parse et
        $sergiciIdInt = parseIntStrict($sergiciSecim, 0);
        $kapasiteInt  = parseIntStrict($kapasite, null);

        // Kapak upload (opsiyonel)
        $kapakDosyaAdi = $kapakMevcut;

        if (isset($_FILES['kapak_gorsel']) && ($_FILES['kapak_gorsel']['name'] ?? '') !== '') {
            $err = (int)($_FILES['kapak_gorsel']['error'] ?? UPLOAD_ERR_OK);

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
                $mesaj_tur = "error";
            } else {
                $izinli = ['jpg','jpeg','png','webp'];
                $ext = strtolower(pathinfo($_FILES['kapak_gorsel']['name'], PATHINFO_EXTENSION));

                if (!in_array($ext, $izinli, true)) {
                    $mesaj = "Kapak görseli sadece JPG, JPEG, PNG veya WEBP olabilir.";
                    $mesaj_tur = "error";
                } else {
                    $klasor = __DIR__ . '/uploads/sergiler/';
                    if (!is_dir($klasor)) {
                        @mkdir($klasor, 0777, true);
                    }

                    if (!is_dir($klasor) || !is_writable($klasor)) {
                        $mesaj = "uploads/sergiler klasörü yok veya yazılabilir değil. Klasörü oluştur ve yazma izni ver.";
                        $mesaj_tur = "error";
                    } else {
                        $yeniAd = 'sergi_' . time() . '_' . random_int(1000,9999) . '.' . $ext;
                        $hedef = $klasor . $yeniAd;

                        if (move_uploaded_file($_FILES['kapak_gorsel']['tmp_name'], $hedef)) {
                            $kapakDosyaAdi = $yeniAd;
                        } else {
                            $mesaj = "Kapak görseli yüklenemedi.";
                            $mesaj_tur = "error";
                        }
                    }
                }
            }
        }

        // Validasyon
        if ($mesaj_tur !== 'error') {
            $eksik = [];

            if ($sergiciIdInt <= 0) $eksik[] = "Sergici";
            if (trim($sergiAdi) === '') $eksik[] = "Sergi Adı";
            if (trim($sergiTuru) === '') $eksik[] = "Sergi Türü";
            if (trim($sergiTemasi) === '') $eksik[] = "Sergi Teması";
            if (trim($aciklama) === '') $eksik[] = "Açıklama";
            if (trim($hedefKitle) === '') $eksik[] = "Hedef Kitle";
            if ($kapasiteInt === null) $eksik[] = "Kapasite";

            if (!empty($eksik)) {
                $mesaj = "Lütfen şu alanları doldurun: " . implode(", ", $eksik);
                $mesaj_tur = "error";
            } elseif (!in_array($sergiTuru, $sergiTuruOpsiyon, true)) {
                $mesaj = "Geçersiz Sergi Türü seçimi.";
                $mesaj_tur = "error";
            } elseif (!in_array($hedefKitle, $hedefKitleOpsiyon, true)) {
                $mesaj = "Geçersiz Hedef Kitle seçimi.";
                $mesaj_tur = "error";
            } elseif (!temaValid($sergiTemasi)) {
                $mesaj = "Sergi Teması sayı içeremez. Sadece harf/boşluk ve temel noktalama kullan.";
                $mesaj_tur = "error";
            } elseif ($kapasiteInt < 1) {
                $mesaj = "Kapasite 1'den küçük olamaz.";
                $mesaj_tur = "error";
            } elseif ($kapasiteInt > KAPASITE_MAX) {
                $mesaj = "Kapasite en fazla ".KAPASITE_MAX." olabilir.";
                $mesaj_tur = "error";
            } else {

                // Session'a yaz (sergiler tablosu kolonları ile uyumlu)
                $_SESSION['yeni_sergi'] = [
                    'GalericiID'  => $galericiId,
                    'SergiciID'   => $sergiciIdInt,

                    'SergiAdi'    => trim($sergiAdi),
                    'SergiTuru'   => trim($sergiTuru),
                    'SergiTemasi' => trim($sergiTemasi),
                    'Aciklama'    => trim($aciklama),
                    'HedefKitle'  => trim($hedefKitle),
                    'Kapasite'    => $kapasiteInt,

                    'KapakGorsel' => $kapakDosyaAdi
                ];

                session_write_close();

                header("Location: galericisergitarihplanlama.php");
                exit;
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Yeni Sergi Oluşturma - ART FLOW</title>

    <link rel="stylesheet" href="style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

    <style>
        .page-top-title{max-width:980px;margin:18px auto 0;color:rgba(255,255,255,.75);font-weight:700;letter-spacing:.5px;font-size:14px;padding:0 18px;}
        .page-wrap{max-width:980px;margin:0 auto;padding:0 18px 40px;}
        .main-card{background:#fff;border-radius:14px;margin-top:12px;padding:24px 24px 30px;box-shadow:0 12px 30px rgba(0,0,0,.25);}
        .beige-panel{background:#e9e3d3;border-radius:26px;padding:26px 34px 30px;max-width:760px;margin:18px auto 0;}
        .panel-title{text-align:center;font-weight:800;letter-spacing:1px;font-size:20px;margin:6px 0 18px;}
        .section-title{font-weight:700;font-size:13px;letter-spacing:.8px;margin-bottom:14px;}
        .form-grid{display:grid;grid-template-columns:160px 1fr;gap:12px 18px;align-items:center;max-width:560px;margin:0 auto;}
        .form-grid label{font-size:13px;color:#222;}
        .form-grid input,.form-grid select{
            width:100%;height:30px;border-radius:3px;border:1px solid #ddd;background:#fff;font-size:12px;padding:2px 8px;outline:none;
        }
        .btn-row{display:flex;justify-content:space-between;max-width:560px;margin:22px auto 0;gap:18px;}
        .btn-pill{width:160px;height:44px;border:none;border-radius:999px;background:#e9e3d3;font-weight:700;letter-spacing:.5px;cursor:pointer;}
        .btn-pill:hover{opacity:.92;}
        .alert{max-width:760px;margin:10px auto 0;border-radius:12px;padding:10px 14px;font-size:13px;}
        .alert-error{background:#ffd4d4;border-left:4px solid #c62828;color:#7a1e1e;}
        @media (max-width:700px){
            .form-grid{grid-template-columns:1fr;}
            .btn-row{flex-direction:column;align-items:center;}
            .btn-pill{width:220px;}
        }

        /* Kapak satırını bozma: preview aynı sağ hücrenin içinde */
        .kapak-field{
            display:flex;
            align-items:flex-start;
            gap:12px;
        }
        .kapak-field input[type="file"]{
            width: 220px;
            height: 30px;
        }
        .kapak-preview-inline{
            display:flex;
            align-items:center;
            gap:10px;
        }
        .kapak-preview-inline img{
            width: 90px;
            height: 70px;
            object-fit: cover;
            border-radius: 10px;
            border: 1px solid #ccc;
            background:#fff;
        }
        .kapak-text{
            font-size:12px;
            color:#333;
            max-width: 160px;
        }
        @media (max-width:700px){
            .kapak-field{ flex-direction:column; }
            .kapak-field input[type="file"]{ width:100%; }
            .kapak-preview-inline img{ width:120px; height:80px; }
            .kapak-text{ max-width:100%; }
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

<div class="page-top-title">YENİ SERGİ OLUŞTURMA</div>

<div class="page-wrap">
    <div class="main-card">

        <?php if ($mesaj_tur === 'error'): ?>
            <div class="alert alert-error"><?= e($mesaj) ?></div>
        <?php endif; ?>

        <?php if (empty($sergiciler)): ?>
            <div class="alert alert-error">
                Bu galericiye ait sergici bulunamadı. Önce <b>Sergici Tanımlama</b> sayfasından sergici ekle.
            </div>
        <?php endif; ?>

        <div class="beige-panel">
            <div class="panel-title">YENİ SERGİ OLUŞTUR</div>
            <div class="section-title">SERGİ BİLGİLERİ</div>

            <form method="post" action="" enctype="multipart/form-data">
                <input type="hidden" name="MAX_FILE_SIZE" value="52428800">

                <div class="form-grid">

                    <label>Sergici:</label>
                    <select name="sergici_id" required>
                        <option value="">Sergici seçiniz</option>
                        <?php foreach ($sergiciler as $s): ?>
                            <?php
                                $id = (int)$s['SergiciID'];
                                $label = $s['AdSoyad'] . (!empty($s['Eposta']) ? " ({$s['Eposta']})" : "");
                            ?>
                            <option value="<?= $id ?>" <?= ((string)$id === (string)$sergiciSecim ? 'selected' : '') ?>>
                                <?= e($label) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>

                    <label>Sergi Kapak Fotoğrafı:</label>
                    <div class="kapak-field">
                        <input type="file"
                               name="kapak_gorsel"
                               accept="image/*"
                               onchange="previewKapak(this)">
                        <div class="kapak-preview-inline">
                            <img id="kapakPreview"
                                 src="<?= !empty($kapakMevcut) ? 'uploads/sergiler/'.e($kapakMevcut) : 'uploads/default_sergi.jpg' ?>"
                                 alt="Kapak Önizleme">
                            <div class="kapak-text">
                                Seçtiğin kapak burada önizlenecek
                            </div>
                        </div>
                    </div>

                    <label>Sergi Adı:</label>
                    <input type="text" name="sergi_adi" required value="<?= e($sergiAdi) ?>">

                    <label>Sergi Türü:</label>
                    <select name="sergi_turu" required>
                        <option value="">Sergi türü seçiniz</option>
                        <?php foreach ($sergiTuruOpsiyon as $opt): ?>
                            <option value="<?= e($opt) ?>" <?= ($sergiTuru === $opt ? 'selected' : '') ?>>
                                <?= e($opt) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>

                    <label>Sergi Teması:</label>
                    <input type="text"
                           name="sergi_temasi"
                           required
                           value="<?= e($sergiTemasi) ?>"
                           pattern="^(?!.*\d)[A-Za-zÇĞİÖŞÜçğıöşü\s\.\,\;\:\!\?\"'\-\(\)]{2,}$"
                           title="Sergi teması sayı içeremez. Sadece harf/boşluk ve temel noktalama kullan.">

                    <label>Açıklama:</label>
                    <input type="text" name="aciklama" required value="<?= e($aciklama) ?>">

                    <label>Hedef Kitle:</label>
                    <select name="hedef_kitle" required>
                        <option value="">Hedef kitle seçiniz</option>
                        <?php foreach ($hedefKitleOpsiyon as $opt): ?>
                            <option value="<?= e($opt) ?>" <?= ($hedefKitle === $opt ? 'selected' : '') ?>>
                                <?= e($opt) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>

                    <label>Kapasite:</label>
                    <input type="number"
                           name="kapasite"
                           min="1"
                           max="<?= (int)KAPASITE_MAX ?>"
                           required
                           value="<?= e($kapasite) ?>"
                           title="Kapasite 1 ile <?= (int)KAPASITE_MAX ?> arasında olmalıdır.">

                </div>

                <div class="btn-row">
                    <a class="btn-pill" href="?iptal=1" style="display:flex;align-items:center;justify-content:center;text-decoration:none;color:#000;">
                        İPTAL
                    </a>
                    <button type="submit" class="btn-pill">İLERİ</button>
                </div>
            </form>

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

// Sergi teması: sayıyı anında engelle + kullanıcıya uyarı
document.addEventListener('DOMContentLoaded', () => {
    const tema = document.querySelector('input[name="sergi_temasi"]');
    if (!tema) return;

    tema.addEventListener('input', () => {
        // rakamları otomatik temizle
        const cleaned = tema.value.replace(/\d+/g, '');
        if (tema.value !== cleaned) tema.value = cleaned;
    });
});
</script>

</body>
</html>
