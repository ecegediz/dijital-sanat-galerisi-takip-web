<?php
require "config.php";

$mesaj = "";
$mesaj_tur = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $adsoyad  = trim($_POST["adsoyad"] ?? "");
    $eposta   = trim($_POST["eposta"] ?? "");
    $mesajTxt = trim($_POST["mesaj"] ?? "");

    if ($adsoyad === "" || $eposta === "" || $mesajTxt === "") {
        $mesaj = "Lütfen tüm alanları doldurun.";
        $mesaj_tur = "error";
    } else {
        // Şifre boş, OnayDurumu Bekliyor
        $sql = "INSERT INTO galericibasvurular (AdSoyad, Eposta, Sifre, Mesaj, OnayDurumu)
                VALUES (?, ?, '', ?, 'Bekliyor')";

        $stmt = $mysqli->prepare($sql);
        $stmt->bind_param("sss", $adsoyad, $eposta, $mesajTxt);

        if ($stmt->execute()) {
            $mesaj = "Başvurunuz başarıyla alınmıştır!";
            $mesaj_tur = "success";
        } else {
            $mesaj = "Bir hata oluştu: " . $mysqli->error;
            $mesaj_tur = "error";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Galerici Başvurusu - ART FLOW</title>

    <style>
        /* ============= style.css İÇERİĞİN (AYNISI) ============= */
        :root {
            --primary-blue: #385A7E;
            --primary-blue-dark: #2f4b68;
            --accent-yellow: #F8D8A0;
            --bg-light: #f5f5f5;
            --text-main: #333;
            --text-muted: #666;
            --border-soft: #ddd;
            --footer-bg: #4b6789;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        html {
            overflow-y: scroll;
        }

        body {
            font-family: Arial, Helvetica, sans-serif;
            background-color: var(--bg-light);
            color: var(--text-main);
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }

        a {
            text-decoration: none;
            color: inherit;
        }

        .container {
            width: 100%;
            max-width: 1100px;
            margin: 0 auto;
        }

        /* NAVBAR */
        .navbar {
            width: 100%;
            background-color: #1d2733;
            border-bottom: 3px solid var(--accent-yellow);
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 10px 40px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.06);
            position: sticky;
            top: 0;
            z-index: 100;
            color: #fff;
        }

        .logo {
            display: flex;
            flex-direction: column;
        }

        .logo-main {
            font-weight: 700;
            font-size: 20px;
            letter-spacing: 2px;
        }

        .logo-sub {
            font-size: 11px;
            letter-spacing: 1px;
            color: #e5e5e5;
        }

        .dashboard-nav {
            display: flex;
            gap: 18px;
            align-items: center;
        }

        .nav-item {
            position: relative;
            padding: 8px 18px;
            font-size: 14px;
            border-radius: 999px;
            transition: all 0.2s ease;
            color: #fff;
        }

        .nav-item:hover {
            background-color: rgba(255,255,255,0.08);
        }

        .active-dash-nav {
            background-color: var(--accent-yellow);
            color: #000;
            font-weight: 600;
        }

        .logout-btn {
            background-color: #000;
            color: #fff;
            border-radius: 999px;
            padding: 8px 18px;
        }

        .main-content {
            flex: 1;
            padding: 30px 40px 40px;
            display: flex;
            justify-content: center;
        }

        .dashboard-page .container {
            width: 100%;
        }

        .info-cards-section {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));
            gap: 20px;
            margin-bottom: 35px;
        }

        .info-card {
            background-color: #ffffff;
            border-radius: 22px;
            padding: 18px 20px 20px;
            box-shadow: 0 4px 10px rgba(0,0,0,0.08);
            display: flex;
            flex-direction: column;
        }

        .card-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 10px;
        }

        .card-header h2 {
            font-size: 15px;
            font-weight: 600;
            color: var(--text-main);
        }

        .card-header i {
            color: var(--text-muted);
            font-size: 15px;
        }

        .card-body {
            display: flex;
            flex-direction: column;
            gap: 14px;
        }

        .main-value {
            font-size: 26px;
            font-weight: 700;
            color: #000;
        }

        .chart-placeholder {
            border-radius: 16px;
            min-height: 110px;
            background-color: #f0f0f0;
        }

        .chart-stats {
            display: flex;
            justify-content: space-between;
            font-size: 12px;
            color: var(--text-muted);
        }

        .chart-stats span i {
            margin-left: 3px;
        }

        .green {
            color: #27ae60;
        }

        .galerici-list-section {
            margin-top: 10px;
        }

        .galerici-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 14px;
            margin-top: 4px;
        }

        .galerici-table thead tr {
            background-color: #2d3948;
            color: #fff;
        }

        .galerici-table th,
        .galerici-table td {
            padding: 8px 6px;
            text-align: left;
            border-bottom: 1px solid #bcae90;
        }

        .galerici-table th:first-child,
        .galerici-table td:first-child {
            width: 45px;
        }

        .no-data {
            text-align: center;
            font-style: italic;
            color: var(--text-muted);
        }

        .status-active,
        .status-passive {
            font-size: 13px;
            font-weight: 600;
        }

        .status-active {
            color: #1f7a3a;
        }

        .status-passive {
            color: #b33939;
        }

        .detail-btn {
            margin-top: 18px;
            display: block;
            margin-left: auto;
            margin-right: auto;
            padding: 10px 30px;
            border-radius: 999px;
            border: none;
            background-color: var(--primary-blue);
            color: #fff;
            font-size: 14px;
            cursor: pointer;
            box-shadow: 0 3px 6px rgba(0,0,0,0.16);
            transition: transform 0.1s ease, background 0.2s ease;
        }

        .detail-btn:hover {
            background-color: var(--primary-blue-dark);
            transform: translateY(-1px);
        }

        .footer {
            margin-top: auto;
            background-color: var(--footer-bg);
            padding: 10px 35px;
            color: #fff;
            font-size: 13px;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .footer-right {
            display: flex;
            gap: 16px;
            align-items: center;
        }

        .footer-right a {
            font-size: 13px;
            text-decoration: underline;
        }

        .question-mark {
            width: 20px;
            height: 20px;
            border-radius: 50%;
            border: 1px solid rgba(255,255,255,0.7);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 12px;
        }

        .social-icon {
            font-size: 16px;
            cursor: pointer;
        }

        @media (max-width: 900px) {
            .navbar {
                padding: 8px 18px;
                flex-direction: column;
                align-items: flex-start;
                gap: 6px;
            }

            .dashboard-nav {
                flex-wrap: wrap;
                gap: 10px;
            }

            .main-content {
                padding: 20px;
            }
        }

        @media (max-width: 600px) {
            .footer {
                flex-direction: column;
                align-items: flex-start;
                gap: 6px;
            }
        }

        .detail-btn-small {
            display: inline-block;
            padding: 6px 14px;
            background-color: #385A7E;
            color: white;
            border-radius: 20px;
            font-size: 13px;
            text-decoration: none;
            transition: 0.2s ease;
        }

        .detail-btn-small:hover {
            background-color: #2d4964;
        }

        /* ======= BU SAYFAYA ÖZEL EK CSS ======= */

        /* login sayfasındaki gibi arka plan */
        body {
            background-image: url("sergi.jpeg");
            background-size: cover;
            background-position: center;
            background-repeat: no-repeat;
        }

        /* formu ortalamak için */
        .gb-main {
            justify-content: center;
            align-items: center;
        }

        .gb-box {
            width: 70%;
            max-width: 900px;
            background: rgba(74, 93, 128, 0.96);
            padding: 50px 60px 40px;
            border-radius: 45px;
            color: white;
            text-align: center;
            box-shadow: 0 10px 30px rgba(0,0,0,0.35);
        }

        .gb-title {
            background: #fff;
            display: inline-block;
            min-width: 260px;
            padding: 12px 40px;
            border-radius: 30px;
            color: #4A5D80;
            font-size: 18px;
            font-weight: bold;
            margin-bottom: 35px;
        }

        .gb-input-group {
            margin-bottom: 25px;
            text-align: left;
            display: flex;
            flex-direction: column;
            align-items: center;
        }

        .gb-input-group label {
            width: 80%;
            max-width: 650px;
            font-size: 14px;
            margin-bottom: 6px;
        }

        .gb-input-group input,
        .gb-input-group textarea {
            width: 80%;
            max-width: 650px;
            height: 42px;
            padding: 10px 18px;
            border-radius: 25px;
            border: none;
            outline: none;
            font-size: 15px;
        }

        .gb-input-group textarea {
            height: 60px;
            resize: none;
        }

        .gb-buttons {
            text-align: center;
            margin-top: 25px;
        }

        .gb-btn {
            width: 150px;
            padding: 12px 0;
            margin: 0 12px;
            border-radius: 25px;
            border: none;
            cursor: pointer;
            font-size: 15px;
        }

        .gb-btn-cancel {
            background: #e3e3e3;
            color: #333;
        }

        .gb-btn-submit {
            background: #ffffff;
            color: #4A5D80;
            font-weight: bold;
        }

        .gb-btn:hover {
            filter: brightness(0.95);
        }

        .alert {
            padding: 12px;
            border-radius: 12px;
            text-align: center;
            font-size: 14px;
            margin-bottom: 20px;
        }
        .alert-success {
            background: #d7ffd9;
            color: #146b20;
        }
        .alert-error {
            background: #ffd4d4;
            color: #8b1a1a;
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

<main class="main-content gb-main">
    <div class="gb-box">

        <div class="gb-title">Galerici Başvurusu</div>

        <?php if ($mesaj): ?>
            <div class="alert <?= $mesaj_tur === 'success' ? 'alert-success' : 'alert-error' ?>">
                <?= htmlspecialchars($mesaj, ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>

        <form method="POST">
            <div class="gb-input-group">
                <label for="adsoyad">Ad-Soyad:</label>
                <input type="text" id="adsoyad" name="adsoyad" required>
            </div>

            <div class="gb-input-group">
                <label for="eposta">E-posta:</label>
                <input type="email" id="eposta" name="eposta" required>
            </div>

            <div class="gb-input-group">
                <label for="mesaj">Mesaj:</label>
                <textarea id="mesaj" name="mesaj" required></textarea>
            </div>

            <div class="gb-buttons">
                <button type="button" class="gb-btn gb-btn-cancel"
                        onclick="window.location.href='giris.php'">
                    İptal
                </button>
                <button type="submit" class="gb-btn gb-btn-submit">
                    Kayıt Et
                </button>
            </div>
        </form>

    </div>
</main>

</body>
</html>
