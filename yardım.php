<?php
session_start();
require 'config.php';

if (!isset($_SESSION['kullanici_rol']) || $_SESSION['kullanici_rol'] !== 'galerici') {
  header("Location: giris.php");
  exit;
}
function e($str){ return htmlspecialchars($str ?? '', ENT_QUOTES, 'UTF-8'); }
?>
<!doctype html>
<html lang="tr">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Yardım - ART FLOW</title>

  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
  <link rel="stylesheet" href="style.css">

  <style>
    :root{
      --primary-color:#385A7E;
      --accent-color:#F8D8A0;
      --text-color:#333;
    }

    body{
      min-height:100vh;
      display:flex;
      flex-direction:column;
    }

    .main-content{
      flex-grow:1;
      padding:40px 20px;
      display:flex;
      justify-content:center;
      align-items:flex-start;
    }

    .page-box{
      width: min(980px, 95%);
      background: #efe6d5;
      border-radius: 10px;
      padding: 50px 55px;
      box-shadow: 0 4px 15px rgba(0,0,0,0.15);
    }

    .page-box h1{
      text-align:center;
      font-size: 22px;
      margin-bottom: 14px;
      color:#111;
      font-weight:800;
      letter-spacing:.5px;
    }

    .page-box p, .page-box li{
      font-size:14px;
      line-height:1.75;
      color:var(--text-color);
    }

    .section-title{
      margin-top: 18px;
      font-size: 18px;
      font-weight: 800;
      color:#222;
    }

    ul{ margin: 8px 0 0 18px; }

    .help-card{
      margin-top:12px;
      background: rgba(255,255,255,.35);
      border-radius: 10px;
      padding: 14px 16px;
      border-left: 5px solid var(--primary-color);
    }

    @media (max-width: 900px){
      .page-box{ padding: 34px 22px; }
    }
  </style>
</head>

<body>

<!-- ===== HEADER AYNISI ===== -->
<header class="navbar">
  <div class="logo">
    <span class="logo-main">ART FLOW</span>
    <span class="logo-sub">DİJİTAL SANAT GALERİSİ</span>
  </div>

  <nav class="admindashboard-nav">
    <a href="galericidashboard.php" class="nav-item">Dashboard</a>
    <a href="galericisergicitanimlama.php" class="nav-item">Sergici Tanımlama</a>
    <a href="galericimusteribilgileri.php" class="nav-item">Müşteri Bilgileri</a>
    <a href="galericisergiler.php" class="nav-item">Sergiler</a>
    <a href="galericiraporlar.php" class="nav-item">Raporlar</a>
    <a href="galericiprofilim.php" class="nav-item">Profilim</a>
    <a href="cikis.php" class="nav-item logout-btn">Çıkış Yap</a>
  </nav>
</header>

<main class="main-content">
  <section class="page-box">
    <h1>YARDIM</h1>

    <div class="help-card">
      <div class="section-title" style="margin-top:0;">Sık Sorulan Sorular</div>
      <ul>
        <li><b>Kayıt ekleyemiyorum:</b> Zorunlu alanları doldurduğundan ve e-posta formatının doğru olduğundan emin ol.</li>
        <li><b>Görsel yüklenmiyor:</b> Dosya uzantısını (jpg/png) ve boyutu kontrol et.</li>
        <li><b>Yetki hatası:</b> Oturum rolün “galerici” değilse sayfa açılmaz.</li>
      </ul>
    </div>

    <div class="help-card">
      <div class="section-title" style="margin-top:0;">Canlı Destek</div>
      <p>Çalışma saatleri içinde destek ekibine ulaşabilirsin.</p>
      <p><b>E-posta:</b> info@sanatgalerisi.com<br><b>Telefon:</b> 0212 123 45 67</p>
    </div>

    <div class="help-card">
      <div class="section-title" style="margin-top:0;">Hata Bildirimi</div>
      <p>Hata alıyorsan ekran görüntüsü + hata mesajı + hangi sayfada olduğunu yazıp bize ilet.</p>
    </div>

  </section>
</main>

<!-- ===== FOOTER AYNISI ===== -->
<footer class="footer">
  <p class="copyright">@2025 Tüm Hakları Saklıdır</p>
  <div class="footer-right">
    <a href="hakkimizda.php">Hakkımızda</a>
    <span class="question-mark">?</span>
    <i class="fab fa-instagram social-icon"></i>
    <i class="fab fa-twitter social-icon"></i>
    <i class="fab fa-youtube social-icon"></i>
    <i class="fab fa-facebook-f social-icon"></i>
  </div>
</footer>

</body>
</html>
