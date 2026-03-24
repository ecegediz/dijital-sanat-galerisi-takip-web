<?php
session_start();
require_once 'config.php';

function e($s){ return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8'); }

$hata = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $email    = trim($_POST['email'] ?? '');
    $password = trim($_POST['password'] ?? '');

    if ($email === '' || $password === '') {
        $hata = "E-posta ve şifre zorunludur.";
    } else {

        // Eğer şifreler DB'de MD5 ise aç:
        // $password = md5($password);

        // --- ADMIN ---
        $stmt = $pdo->prepare("SELECT AdminID, AdSoyad FROM adminler
                               WHERE Eposta = :eposta AND Sifre = :sifre AND Durum = 1
                               LIMIT 1");
        $stmt->execute([':eposta'=>$email, ':sifre'=>$password]);
        if ($admin = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $_SESSION['kullanici_rol'] = 'admin';
            $_SESSION['kullanici_id']  = (int)$admin['AdminID'];
            $_SESSION['kullanici_ad']  = $admin['AdSoyad'];
            header("Location: admindashboard.php");
            exit;
        }

        // --- GALERICI ---
        $stmt = $pdo->prepare("SELECT GalericiID, AdSoyad FROM galericiler
                               WHERE Eposta = :eposta AND Sifre = :sifre AND Durum = 1
                               LIMIT 1");
        $stmt->execute([':eposta'=>$email, ':sifre'=>$password]);
        if ($g = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $_SESSION['kullanici_rol'] = 'galerici';
            $_SESSION['kullanici_id']  = (int)$g['GalericiID'];
            $_SESSION['kullanici_ad']  = $g['AdSoyad'];
            header("Location: galericidashboard.php");
            exit;
        }

        // --- SERGICI ---
        $stmt = $pdo->prepare("SELECT SergiciID, AdSoyad FROM sergiciler
                               WHERE Eposta = :eposta AND Sifre = :sifre AND Durum = 1
                               LIMIT 1");
        $stmt->execute([':eposta'=>$email, ':sifre'=>$password]);
        if ($s = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $_SESSION['kullanici_rol'] = 'sergici';
            $_SESSION['kullanici_id']  = (int)$s['SergiciID'];
            $_SESSION['kullanici_ad']  = $s['AdSoyad'];
            header("Location: sergicidashboard.php");
            exit;
        }

        $hata = "E-posta veya şifre hatalı!";
    }
}
?>

<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ART FLOW - Giriş Yap</title>

    <link rel="stylesheet" href="style.css">

    <style>
        /* 🔥 Arka plan */
        body {
            background-image: url("sergi.jpeg");
            background-size: cover;
            background-position: center;
            background-repeat: no-repeat;
        }

        /* 🔥 Giriş kutusu */
        .login-box {
            width: 400px;
            background: rgba(56, 90, 126, 0.88);
            padding: 40px;
            border-radius: 22px;
            margin: 120px auto;
            box-shadow: 0 8px 25px rgba(0,0,0,0.25);
            text-align: center;
            color: white;
        }

        .login-box h2 {
            margin-bottom: 40px;
            font-size: 18px;
            letter-spacing: 1px;
        }

        .login-box input {
            width: 100%;
            height: 42px;
            border-radius: 30px;
            border: none;
            margin-bottom: 14px;
            padding-left: 18px;
            font-size: 14px;
        }

        .login-box button {
            width: 100%;
            height: 42px;
            border-radius: 30px;
            border: none;
            margin-top: 5px;
            background: white;
            color: #385a7e;
            font-weight: bold;
            cursor: pointer;
        }

        .login-box button:hover {
            background: #ececec;
        }

        .login-error {
            color: #ffcccc;
            margin-bottom: 10px;
            font-size: 14px;
        }

        .info-text {
            color: #ddd;
            margin-top: 10px;
            font-size: 13px;
        }

        /* Ortalamak için */
        .flex-center {
            display: flex;
            justify-content: center;
            margin-top: 60px;
        }

        .hero-title {
            text-align: center;
            font-size: 28px;
            font-weight: bold;
            margin-top: 50px;
            color: white;
            text-shadow: 0 2px 4px rgba(0,0,0,0.8);
        }

        .hero-desc {
            text-align: center;
            font-size: 15px;
            color: white;
            margin-bottom: 20px;
            text-shadow: 0 2px 4px rgba(0,0,0,0.8);
        }
        .info-text {
    color: #ddd;
    margin-top: 10px;
    font-size: 13px;
    cursor: pointer;
    display: inline-block;
}

.info-text:hover {
    text-decoration: underline;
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

<h1 class="hero-title">Sanatın Büyülü Dünyasına Hoş Geldiniz!</h1>
<p class="hero-desc">Profesyonel sanat galerisi yönetim sistemi ile sergilerinizi kolayca planlayın</p>

<div class="flex-center">
    <div class="login-box">

        <h2>LOGO</h2>

        <?php if ($hata): ?>
            <div class="login-error"><?= $hata ?></div>
        <?php endif; ?>

        <form method="POST">
            <input type="email" name="email" placeholder="E-posta" required>
            <input type="password" name="password" placeholder="Şifre" required>
            <button type="submit">Giriş Yap</button>
        </form>

        <a href="galericibasvuru.php" class="info-text">İletişime Geç</a>

    </div>
</div>

<footer class="footer">
    <div class="footer-left">©2025 Tüm Hakları Saklıdır</div>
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
