<?php
session_start();
require_once 'config.php';

$mesaj = '';
$mesaj_tur = ''; // success | error

// Form alanlarını doldurup sayfa yenilendiğinde kaybolmaması için:
$adsoyad = '';
$eposta  = '';
$metin   = '';

function otomatikSifreUret($uzunluk = 8) {
    $karakterler = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789';
    return substr(str_shuffle($karakterler), 0, $uzunluk);
}


if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $adsoyad = trim($_POST['adsoyad']);
$eposta  = trim($_POST['eposta']);
$mesaj   = trim($_POST['mesaj']);

$otomatikSifre = otomatikSifreUret();  // 📌 otomatik şifre burada

$sql = "INSERT INTO galericibasvurular (AdSoyad, Eposta, Sifre, Mesaj)
        VALUES (?, ?, '', ?)";   // Sifre boş, sonra admin veriyor


$stmt = $mysqli->prepare($sql);
$stmt->bind_param("ssss", $adsoyad, $eposta, $otomatikSifre, $mesaj);

if ($stmt->execute()) {
    $mesaj_tur = "success";
    $mesaj = "Başvurunuz alındı. Şifreniz otomatik oluşturuldu: " . $otomatikSifre;
} else {
    $mesaj_tur = "error";
    $mesaj = "Bir hata oluştu: " . $stmt->error;
}

}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ART FLOW - Galerici Başvurusu</title>
    <link rel="stylesheet" href="style.css">

    <style>
        /* Arka plan resmi */
        body {
            background-image: url("sergi.jpeg");
            background-size: cover;
            background-position: center;
            background-repeat: no-repeat;
        }

        /* Ana içerik alanı ortalama */
        .main-content {
            flex-grow: 1;
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 60px 20px;
        }

        /* Mavi büyük kutu */
        .form-page-container {
            width: 100%;
            max-width: 950px;
            background: rgba(72, 99, 137, 0.96);
            border-radius: 40px;
            border: 4px solid #19a0ff;
            box-shadow: 0 15px 35px rgba(0,0,0,0.35);
            padding: 40px 50px 35px;
        }

        .application-form {
            color: #fff;
        }

        /* Üstteki beyaz başlık pili */
        .form-title-btn {
            display: block;
            margin: 0 auto 40px;
            padding: 10px 50px;
            border-radius: 999px;
            border: none;
            background: #ffffff;
            color: #333;
            font-size: 18px;
            font-weight: 600;
            letter-spacing: .5px;
            cursor: default;
        }

        /* Form satırları */
        .input-row {
            display: flex;
            align-items: center;
            margin-bottom: 25px;
            gap: 18px;
        }

        .input-row label {
            min-width: 110px;
            font-size: 15px;
        }

        .input-row input,
        .input-row textarea {
            flex: 1;
            border: none;
            border-radius: 999px;
            padding: 10px 18px;
            font-size: 14px;
            font-family: inherit;
            outline: none;
        }

        .wide-input textarea {
            border-radius: 999px;
            resize: none;
        }

        /* Butonlar */
        .button-group {
            display: flex;
            justify-content: center;
            gap: 40px;
            margin-top: 25px;
        }

        .cancel-btn,
        .submit-btn {
            min-width: 140px;
            padding: 10px 0;
            border-radius: 999px;
            border: none;
            background: #ffffff;
            color: #333;
            font-weight: 600;
            font-size: 14px;
            cursor: pointer;
            transition: background-color .2s ease, transform .1s ease;
        }

        .cancel-btn:hover,
        .submit-btn:hover {
            background-color: #f1f1f1;
            transform: translateY(-1px);
        }

        .cancel-btn {
            opacity: .9;
        }

        /* Mesaj kutuları */
        .alert {
            text-align: center;
            padding: 10px 15px;
            border-radius: 20px;
            margin-bottom: 20px;
            font-size: 14px;
        }

        .alert-success {
            background: rgba(144, 238, 144, 0.18);
            border: 1px solid #8bc34a;
            color: #e8ffe8;
        }

        .alert-error {
            background: rgba(255, 82, 82, 0.18);
            border: 1px solid #ff8a80;
            color: #ffecec;
        }

        /* Footer sade çizgi */
        .footer {
            background-color: rgba(72, 99, 137, 0.98);
            color: #fff;
            padding: 8px 20px;
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 10px;
        }

        .footer a {
            color: #fff;
            font-size: 13px;
        }

        .question-mark {
            display: inline-flex;
            width: 20px;
            height: 20px;
            border-radius: 50%;
            border: 1px solid #fff;
            align-items: center;
            justify-content: center;
            font-size: 12px;
        }

        @media (max-width: 768px) {
            .form-page-container {
                padding: 30px 20px;
                border-radius: 30px;
            }

            .input-row {
                flex-direction: column;
                align-items: stretch;
            }

            .input-row label {
                min-width: 0;
            }
        }
    </style>
</head>
<body>

<header class="navbar">
    <div class="logo">
        <span class="logo-main">ART FLOW</span>
        <span class="logo-sub">DİJİTAL SANAT GALERİSİ</span>
    </div>

    <nav class="dashboard-nav">
        <a href="index.php" class="nav-item">Ana Sayfa</a>
        <a href="index.php#services" class="nav-item">Hizmetlerimiz</a>
        <a href="index.php#contact" class="nav-item">Bize Ulaşın</a>
        <a href="giris.php" class="nav-item active-dash-nav">Giriş Yap</a>
    </nav>
</header>

<main class="main-content">
    <div class="form-page-container">
        <form class="application-form" method="post">

            <?php if ($mesaj): ?>
                <div class="alert <?= $mesaj_tur === 'success' ? 'alert-success' : 'alert-error' ?>">
                    <?= htmlspecialchars($mesaj) ?>
                </div>
            <?php endif; ?>

            <button type="button" class="form-title-btn">Galerici Başvurusu</button>

            <div class="input-row">
                <label for="ad-soyad">Ad-Soyad :</label>
                <input type="text" id="ad-soyad" name="adsoyad" required
                       value="<?= htmlspecialchars($adsoyad) ?>">
            </div>

            <div class="input-row">
                <label for="e-posta">E-posta :</label>
                <input type="email" id="e-posta" name="eposta" required
                       value="<?= htmlspecialchars($eposta) ?>">
            </div>

            <div class="input-row wide-input">
                <label for="mesaj">Mesaj :</label>
                <textarea id="mesaj" name="mesaj" rows="1" required><?= htmlspecialchars($metin) ?></textarea>
            </div>

            <div class="button-group">
                <button type="button" class="cancel-btn" onclick="window.location.href='giris.php'">
                    İptal
                </button>
                <button type="submit" class="submit-btn">Kayıt Et</button>
            </div>

        </form>
    </div>
</main>

<footer class="footer">
    <a href="#">Hakkımızda</a>
    <span class="question-mark">?</span>
</footer>

</body>
</html>
