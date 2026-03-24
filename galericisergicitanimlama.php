<?php
session_start();
require 'config.php'; // $mysqli (MySQLi) olmalı

if (!isset($_SESSION['kullanici_rol']) || $_SESSION['kullanici_rol'] !== 'galerici') {
    header("Location: giris.php");
    exit;
}

function e($str) {
    return htmlspecialchars($str ?? '', ENT_QUOTES, 'UTF-8');
}

$galericiId = (int)($_SESSION['kullanici_id'] ?? 0);
if ($galericiId <= 0) {
    die("Geçersiz galerici oturumu.");
}

$mesaj = '';
$mesaj_tur = ''; // success / error

$adSoyad = '';
$eposta  = '';
$fiyatForm = '';

/* --- CSRF token --- */
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['csrf_token'];

/* --- Şifre validasyon helper --- */
function validatePassword(string $pass): array {
    $errors = [];

    $len = mb_strlen($pass, 'UTF-8');
    if ($len < 8 || $len > 64) $errors[] = "Şifre 8-64 karakter olmalı.";
    if (preg_match('/\s/', $pass)) $errors[] = "Şifre boşluk içeremez.";
    if (!preg_match('/[a-z]/', $pass)) $errors[] = "Şifre en az 1 küçük harf içermeli.";
    if (!preg_match('/[A-Z]/', $pass)) $errors[] = "Şifre en az 1 büyük harf içermeli.";
    if (!preg_match('/\d/', $pass))     $errors[] = "Şifre en az 1 rakam içermeli.";
    if (!preg_match('/[^a-zA-Z0-9]/', $pass)) $errors[] = "Şifre en az 1 özel karakter içermeli.";

    return $errors;
}

/* ✅ AD SOYAD: sadece harf + boşluk, min 3 harf, ardışık boşluk yok */
function validateAdSoyadLettersSpaces(string $name): array {
    $errors = [];
    $name = trim($name);

    // sadece harf ve boşluk
    if (!preg_match('/^[\p{L} ]+$/u', $name)) {
        $errors[] = "Ad Soyad sadece harf ve boşluk içermeli (sayı/özel karakter olamaz).";
    }

    // art arda iki boşluk olmasın
    if (preg_match('/\s{2,}/u', $name)) {
        $errors[] = "Ad Soyad içinde ardışık boşluk olamaz.";
    }

    // en az 3 harf (boşluklar sayılmasın)
    $lettersOnly = preg_replace('/[^\p{L}]/u', '', $name);
    if (mb_strlen($lettersOnly, 'UTF-8') < 3) {
        $errors[] = "Ad Soyad en az 3 harf içermeli.";
    }

    return $errors;
}

/* ✅ FİYAT: sadece sayı, 0/negatif olmaz, çok yüksek olmaz */
function validateFiyatDigits(string $raw, int $max = 1000000): array {
    $errors = [];
    $raw = trim($raw);

    if ($raw === '') {
        $errors[] = "Fiyat boş olamaz.";
        return $errors;
    }

    // Sadece rakam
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

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // CSRF kontrol
    $postedToken = $_POST['csrf_token'] ?? '';
    if (!hash_equals($csrfToken, $postedToken)) {
        $mesaj = "Güvenlik doğrulaması başarısız. Sayfayı yenileyip tekrar deneyin.";
        $mesaj_tur = 'error';
    } else {

        $adSoyad  = trim($_POST['adSoyad'] ?? '');
        $eposta   = trim($_POST['eposta'] ?? '');
        $sifre    = (string)($_POST['sifre'] ?? '');
        $fiyatRaw = trim($_POST['fiyat'] ?? '');

        $fiyatForm = $fiyatRaw;

        // Boş kontrol
        if ($adSoyad === '' || $eposta === '' || $sifre === '' || $fiyatRaw === '') {
            $mesaj = "Lütfen tüm alanları doldurun.";
            $mesaj_tur = 'error';
        }

        // ✅ Ad Soyad kontrolü (BOŞLUKLU)
        if ($mesaj === '') {
            $nameErrors = validateAdSoyadLettersSpaces($adSoyad);
            if (!empty($nameErrors)) {
                $mesaj = implode(' ', $nameErrors);
                $mesaj_tur = 'error';
            }
        }

        // E-posta format
        if ($mesaj === '' && !filter_var($eposta, FILTER_VALIDATE_EMAIL)) {
            $mesaj = "Geçerli bir e-posta adresi girin.";
            $mesaj_tur = 'error';
        }

        // Şifre kuralları
        if ($mesaj === '') {
            $passErrors = validatePassword($sifre);
            if (!empty($passErrors)) {
                $mesaj = implode(' ', $passErrors);
                $mesaj_tur = 'error';
            }
        }

        // ✅ Fiyat kontrolü
        $fiyatVal = 0;
        if ($mesaj === '') {
            $priceErrors = validateFiyatDigits($fiyatRaw, 1000000);
            if (!empty($priceErrors)) {
                $mesaj = implode(' ', $priceErrors);
                $mesaj_tur = 'error';
            } else {
                $fiyatVal = (int)$fiyatRaw;
            }
        }

        // E-posta DB’de var mı?
        if ($mesaj === '') {
            $kontrol = $mysqli->prepare("SELECT SergiciID FROM sergiciler WHERE Eposta = ? LIMIT 1");
            if (!$kontrol) {
                $mesaj = "Kontrol sorgusu hazırlanamadı: " . $mysqli->error;
                $mesaj_tur = 'error';
            } else {
                $kontrol->bind_param("s", $eposta);
                $kontrol->execute();
                $kontrolRes = $kontrol->get_result();

                if ($kontrolRes && $kontrolRes->num_rows > 0) {
                    $mesaj = "Bu e-posta ile kayıtlı bir sergici zaten var.";
                    $mesaj_tur = 'error';
                }
                $kontrol->close();
            }
        }

        // Kayıt
        if ($mesaj === '') {
            $hash = password_hash($sifre, PASSWORD_DEFAULT);

            $stmt = $mysqli->prepare("
                INSERT INTO sergiciler
                    (AdSoyad, Eposta, Sifre, KayitTarihi, Durum, GalericiID, Fiyat)
                VALUES (?, ?, ?, NOW(), 1, ?, ?)
            ");

            if (!$stmt) {
                $mesaj = "Sorgu hazırlanamadı: " . $mysqli->error;
                $mesaj_tur = 'error';
            } else {
                // ss s i i  => AdSoyad(s), Eposta(s), Sifre(s), GalericiID(i), Fiyat(i)
                $stmt->bind_param("sssii", $adSoyad, $eposta, $hash, $galericiId, $fiyatVal);

                if ($stmt->execute()) {
                    $mesaj = "Sergici başarıyla kaydedildi.";
                    $mesaj_tur = 'success';
                    $adSoyad = $eposta = '';
                    $fiyatForm = '';
                } else {
                    $mesaj = "Kayıt sırasında hata oluştu: " . $stmt->error;
                    $mesaj_tur = 'error';
                }
                $stmt->close();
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
    <title>Sergici Tanımlama - ART FLOW</title>

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <link rel="stylesheet" href="style.css">

    <style>
        :root {
            --primary-color: #385A7E;
            --accent-color: #F8D8A0;
            --text-color: #333;
            --dark-blue-gray: #4b6789;
        }

        .main-content {
            flex-grow: 1;
            padding: 40px;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: flex-start;
        }

        .form-container {
            background-color: var(--dark-blue-gray);
            border-radius: 30px;
            padding: 40px 50px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.3);
            width: 90%;
            max-width: 400px;
            text-align: center;
        }

        .form-title {
            background-color: var(--accent-color);
            color: var(--primary-color);
            padding: 10px 20px;
            border-radius: 15px;
            font-size: 20px;
            font-weight: bold;
            margin-bottom: 30px;
            display: inline-block;
        }

        .form-field { margin-bottom: 20px; }

        .form-field input {
            width: 100%;
            padding: 15px 20px;
            border: none;
            border-radius: 10px;
            font-size: 16px;
            text-align: center;
        }

        .hint{
            margin-top:-12px;
            margin-bottom:14px;
            font-size:12px;
            color:#f0f0f0;
            opacity:.9;
            text-align:left;
        }

        .submit-btn {
            background-color: var(--accent-color);
            color: var(--primary-color);
            border: none;
            padding: 15px 30px;
            border-radius: 10px;
            font-size: 16px;
            font-weight: bold;
            cursor: pointer;
            transition: background-color 0.2s;
            margin-top: 10px;
        }

        .submit-btn:hover { background-color: #E0C799; }

        .alert {
            width: 90%;
            max-width: 400px;
            margin-bottom: 20px;
            padding: 10px 14px;
            border-radius: 10px;
            font-size: 14px;
        }

        .alert-success {
            background-color: #d8f5dc;
            border-left: 5px solid #49a35d;
            color: #1f7a3a;
        }

        .alert-error {
            background-color: #ffd4d4;
            border-left: 5px solid #d9534f;
            color: #8b0000;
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
        <a href="galericisergicitanimlama.php" class="nav-item active-dash-nav">Sergici Tanımlama</a>
        <a href="galericimusteribilgileri.php" class="nav-item">Müşteri Bilgileri</a>
        <a href="galericisergiler.php" class="nav-item">Sergiler</a>
        <a href="galericiraporlar.php" class="nav-item">Raporlar</a>
        <a href="galericiprofilim.php" class="nav-item">Profilim</a>
        <a href="cikis.php" class="nav-item logout-btn">Çıkış Yap</a>
    </nav>
</header>

<main class="main-content">

    <?php if ($mesaj !== ''): ?>
        <div class="alert <?= $mesaj_tur === 'success' ? 'alert-success' : 'alert-error' ?>">
            <?= e($mesaj) ?>
        </div>
    <?php endif; ?>

    <div class="form-container">
        <h2 class="form-title">SERGİCİ TANIMLAMA</h2>

        <form action="" method="post" autocomplete="off">
            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">

           <div class="form-field">
    <!-- ✅ HARF + BOŞLUK + EN AZ 3 HARF (ardışık boşluk yok, sayı girilemez) -->
   <input
    type="text"
    id="adSoyad"
    name="adSoyad"
    placeholder="Ad Soyad"
    value="<?= e($adSoyad) ?>"
    required
    pattern="^(?=(?:.*[A-Za-zÇĞİÖŞÜçğıöşü]){3,})[A-Za-zÇĞİÖŞÜçğıöşü]+(?: [A-Za-zÇĞİÖŞÜçğıöşü]+)+$"
    title="Ad Soyad en az 2 kelime olmalı, kelimeler arasında yalnızca 1 boşluk bulunmalı ve sadece harf içermelidir."
    oninput="
        this.value = this.value
          .replace(/[^A-Za-zÇĞİÖŞÜçğıöşü ]/g, '')   // harf + boşluk
          .replace(/\s{2,}/g, ' ')                // birden fazla boşluğu teke indir
          .replace(/^\s+|\s+$/g, '');             // baştaki/sondaki boşluğu sil
    "
>

</div>


            <div class="form-field">
                <input type="email" id="eposta" name="eposta"
                       placeholder="E-posta:" value="<?= e($eposta) ?>" required>
            </div>

            <div class="form-field">
                <input
                    type="password"
                    id="sifre"
                    name="sifre"
                    placeholder="Şifre:"
                    required
                    minlength="8"
                    maxlength="64"
                    pattern="^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[^a-zA-Z0-9])\S{8,64}$"
                    title="8-64 karakter; en az 1 büyük, 1 küçük, 1 rakam, 1 özel karakter; boşluk olamaz."
                >
            </div>
            <div class="hint">Şifre: 8-64 karakter, 1 büyük + 1 küçük + 1 rakam + 1 özel karakter, boşluk yok.</div>

            <div class="form-field">
    <!-- ✅ SADECE SAYI + 0/NEGATİF YOK + ÇOK YÜKSEK YOK -->
  <input
    type="text"
    id="fiyat"
    name="fiyat"
    placeholder="Fiyat (₺) örn: 500.50"
    value="<?= e($fiyatForm) ?>"
    required
    inputmode="decimal"
    pattern="^(?:[1-9]\d{0,6})(?:\.\d{1,2})?$"
    title="Fiyat sadece sayı olmalı. Ondalık için nokta (.) kullanın. Max: 1.000.000"
    oninput="
        // sadece rakam ve nokta
        this.value = this.value.replace(/[^0-9.]/g, '');

        // birden fazla nokta olmasın
        const parts = this.value.split('.');
        if (parts.length > 2) {
            this.value = parts[0] + '.' + parts.slice(1).join('');
        }

        // baştaki gereksiz sıfırlar
        if (this.value.startsWith('0') && !this.value.startsWith('0.')) {
            this.value = this.value.replace(/^0+/, '');
        }

        // en fazla 2 ondalık
        if (this.value.includes('.')) {
            const [intPart, decPart] = this.value.split('.');
            this.value = intPart + '.' + decPart.slice(0, 2);
        }

        // maksimum değer
        if (parseFloat(this.value || 0) > 1000000) {
            this.value = '1000000';
        }
    "
>

</div>


            <button type="submit" class="submit-btn">Kayıt Et</button>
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

</body>
</html>
