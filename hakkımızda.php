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
  <title>Hakkımızda - ART FLOW</title>

  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
  <link rel="stylesheet" href="style.css">

  <style>
    /* === SADECE HEADER/FOOTER + SAYFA ORTALAMA (senin sayfanın aynısı mantık) === */

    :root{
      --primary-color:#385A7E;
      --accent-color:#F8D8A0;
      --text-color:#333;
      --dark-blue-gray:#4b6789;
    }

    /* sayfada footer altta kalsın */
    body{
      min-height:100vh;
      display:flex;
      flex-direction:column;
    }

    /* içerik ortalama */
    .main-content{
      flex-grow:1;
      padding:40px 20px;
      display:flex;
      justify-content:center;   /* yatay ortala */
      align-items:flex-start;    /* üstten başlasın */
    }

    /* metin kutusu */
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

    .page-box p{
      font-size: 14px;
      line-height: 1.75;
      color: var(--text-color);
      margin: 10px 0;
    }

    .section-title{
      margin-top: 22px;
      font-size: 18px;
      font-weight: 800;
      color:#222;
    }

    .stats{
      display:flex;
      gap:14px;
      flex-wrap:wrap;
      margin-top:12px;
    }
    .stat{
      width:78px; height:78px;
      background:#556f8e;
      color:#fff;
      border-radius:18px;
      display:flex;
      align-items:center;
      justify-content:center;
      text-align:center;
      box-shadow: 0 6px 14px rgba(0,0,0,.15);
      padding:10px;
      font-size:12px;
      font-weight:800;
    }
    .stat span{ display:block; font-weight:600; font-size:10px; margin-top:2px; opacity:.95; }

    .grid2{
      display:grid;
      grid-template-columns: 1fr 1fr;
      gap:26px;
      margin-top:22px;
    }
    .hr{ height:1px; background: rgba(0,0,0,.14); margin: 18px 0; }

    @media (max-width: 900px){
      .page-box{ padding: 34px 22px; }
      .grid2{ grid-template-columns:1fr; }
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
    <a href="galericiprofilim.php" class="nav-item active-dash-nav">Profilim</a>
    <a href="cikis.php" class="nav-item logout-btn">Çıkış Yap</a>
  </nav>
</header>

<main class="main-content">
  <section class="page-box">
    <h1>HAKKIMIZDA</h1>

    <p><i>“Sanatı Dijital Çağa Taşıyoruz.”</i></p>

    <p>
      2025 yılında kurulan Sanat Galerisi Yönetim Sistemi, sanat ve teknolojiyi buluşturan öncü bir platform olarak
      Türkiye’nin kültür-sanat ekosistemine yenilik getiriyor. Amacımız; sanatçıların eserlerini daha geniş kitlelere
      ulaştırmak, galericilere modern yönetim çözümleri sunmak ve sanatseverlere unutulmaz deneyimler yaşatmaktır.
    </p>

    <div class="section-title">VİZYONUMUZ</div>
    <p>Türkiye’deki tüm sanatçıların ve galerilerin dijital dönüşümüne öncülük ederek, kültür-sanat sektörünü küresel ölçekte güçlendirmek.</p>

    <div class="section-title">MİSYONUMUZ</div>
    <p>Yerel sanatı küresele taşımak, sanatçı-galeri işbirliğini kolaylaştırmak ve sürdürülebilir bir sanat ekosistemi oluşturmak için teknolojiyi sanatla buluşturmak.</p>

    <div class="section-title">DEĞERLERİMİZ</div>
    <p><b>Sanata Duyarlılık</b><br>Her eserin bir hikayesi olduğuna inanıyor, sanatçıların emeğine saygı duyuyoruz.</p>
    <p><b>Yenilikçilik</b><br>Geleneksel galericilik anlayışını dijital çözümlerle modernize ediyoruz.</p>
    <p><b>Şeffaflık</b><br>Tüm işlemlerde açık, güvenilir ve hesap verebilir bir sistem sunuyoruz.</p>
    <p><b>Erişilebilirlik</b><br>Her bütçedeki sanatçı ve galeriye profesyonel çözümler getiriyoruz.</p>

    <div class="section-title">RAKAMLARLA BİZ</div>
    <div class="stats">
      <div class="stat"><div>150+<span>Sanatçı</span></div></div>
      <div class="stat"><div>45+<span>Sergi</span></div></div>
      <div class="stat"><div>2000+<span>Eser</span></div></div>
    </div>

    <div class="section-title">TEKNOLOJİK ALTYAPI</div>
    <p>
      • Akıllı sergi planlama sistemi<br>
      • Otomatik fiyat hesaplama algoritması<br>
      • Gerçek zamanlı stok takibi<br>
      • PDF raporlama ve analitik<br>
      • Mobil uyumlu responsive tasarım<br>
      • Güvenli veri saklama
    </p>

    <div class="hr"></div>

    <div class="grid2">
      <div>
        <div class="section-title" style="margin-top:0;">EKİBİMİZ</div>
        Kurucular<br>
        Ecenur Gediz<br>
        Sümeyye Çayır
      </div>

      <div style="text-align:right;">
        <div class="section-title" style="margin-top:0;">İLETİŞİM</div>
        İletişim: info@sanatgalerisi.com<br>
        0212 123 45 67<br>
        www.sanatgalerisi.com<br><br>
        <b>Çalışma Saatleri:</b><br>
        Hafta içi: 09:00 - 18:00<br>
        Cumartesi: 10:00 - 16:00<br>
        Pazar: Kapalı
      </div>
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
