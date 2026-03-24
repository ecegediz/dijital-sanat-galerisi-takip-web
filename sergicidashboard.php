<?php
session_start();
require_once __DIR__ . '/config.php';

/* =============================
   SADECE SERGİCİ
============================= */
if (!isset($_SESSION['kullanici_id']) || ($_SESSION['kullanici_rol'] ?? '') !== 'sergici') {
    header("Location: giris.php");
    exit;
}

$sergiciId = (int)$_SESSION['kullanici_id'];
if ($sergiciId <= 0) {
    die("Geçersiz sergici oturumu.");
}

/* =============================
   SERGİLER
============================= */
$toplamSergi = $pdo->prepare("SELECT COUNT(*) FROM sergiler WHERE SergiciID=?");
$toplamSergi->execute([$sergiciId]);
$toplamSergi = (int)$toplamSergi->fetchColumn();

$aktif = $pdo->prepare("
    SELECT COUNT(*) FROM sergiler 
    WHERE SergiciID=? AND CURDATE() BETWEEN BaslangicTarihi AND BitisTarihi
");
$aktif->execute([$sergiciId]);
$aktif = (int)$aktif->fetchColumn();

$gelecek = $pdo->prepare("
    SELECT COUNT(*) FROM sergiler 
    WHERE SergiciID=? AND BaslangicTarihi > CURDATE()
");
$gelecek->execute([$sergiciId]);
$gelecek = (int)$gelecek->fetchColumn();

$gecmis = $pdo->prepare("
    SELECT COUNT(*) FROM sergiler 
    WHERE SergiciID=? AND BitisTarihi < CURDATE()
");
$gecmis->execute([$sergiciId]);
$gecmis = (int)$gecmis->fetchColumn();

/* =============================
   SATIŞLAR
============================= */
$satilan = $pdo->prepare("
    SELECT COUNT(*) FROM satislar 
    WHERE GalericiID=? AND SatisDurumu='Tamamlandi'
");
$satilan->execute([$sergiciId]);
$satilan = (int)$satilan->fetchColumn();

$bekleyen = $pdo->prepare("
    SELECT COUNT(*) FROM satislar 
    WHERE GalericiID=? AND SatisDurumu!='Tamamlandi'
");
$bekleyen->execute([$sergiciId]);
$bekleyen = (int)$bekleyen->fetchColumn();

/* =============================
   KAZANÇ (ÖDEMELER)
============================= */
$kazanc = $pdo->prepare("
    SELECT IFNULL(SUM(Tutar),0) 
    FROM odemeler 
    WHERE SergiciID=? AND Yon='GELEN'
");
$kazanc->execute([$sergiciId]);
$toplamKazanc = number_format($kazanc->fetchColumn(), 2);

/* =============================
   PIE YÜZDELERİ
============================= */
$toplam = max($toplamSergi, 1);
$aktifY   = round(($aktif / $toplam) * 100);
$gelecekY = round(($gelecek / $toplam) * 100);
$gecmisY  = 100 - ($aktifY + $gelecekY);
?>
<!DOCTYPE html>
<html lang="tr">
<head>
<meta charset="UTF-8">
<title>Sergici Dashboard - Art Flow</title>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;600;700;800&display=swap" rel="stylesheet">
<style>
    /* --- GENEL STİLLER --- */
    body {
      font-family: 'Poppins', sans-serif;
      margin: 0;
      padding: 0;
      background-color: #f0f0f0;
      color: #333;
      line-height: 1.6;
      display: flex;
      flex-direction: column;
      min-height: 100vh;
    }

    /* --- SAYFA BAŞLIĞI (Üst sol taraftaki metin) --- */
    .page-title-left {
      position: absolute;
      top: 20px;
      left: 20px;
      font-size: 18px;
      font-weight: 600;
      color: #444;
      z-index: 1;
    }

    /* =========================================================
       ✅ 2. Görsel Gibi NAVBAR (header + nav)  — SERGİCİ
       ========================================================= */
    header.header {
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

    /* Logo sol */
    header.header .logo {
      display: flex;
      flex-direction: column;
      line-height: 1.1;
    }

    header.header .logo .logo-text {
      color: #fff;
      font-weight: 800;
      letter-spacing: 2px;
      font-size: 22px;
    }

    header.header .logo .logo-subtext {
      margin-top: 2px;
      color: rgba(255, 255, 255, .75);
      font-size: 12px;
      letter-spacing: 1px;
    }

    /* Menü sağ */
    header.header .sergicidashboard-nav {
      display: flex;
      align-items: center;
      gap: 18px;
      flex-wrap: wrap;
    }

    header.header .sergicidashboard-nav .nav-item {
      color: #fff;
      text-decoration: none;
      font-weight: 600;
      font-size: 14px;
      padding: 10px 14px;
      border-radius: 999px; /* pill */
      transition: background .15s ease, opacity .15s ease, color .15s ease;
    }

    header.header .sergicidashboard-nav .nav-item:hover {
      background: rgba(255, 255, 255, .08);
      opacity: .95;
    }

    /* Aktif sekme (sarı pill) */
    header.header .sergicidashboard-nav .nav-item.active-dash-nav {
      background: #F8D8A0;
      color: #000;
      font-weight: 700;
    }

    /* Çıkış Yap butonu */
    header.header .sergicidashboard-nav .logout-btn {
      background: #000;
      color: #fff;
      padding: 10px 18px;
      border-radius: 999px;
    }

    header.header .sergicidashboard-nav .logout-btn:hover {
      background: rgba(0, 0, 0, .85);
      opacity: 1;
    }

    /* Mobil */
    @media (max-width: 900px) {
      header.header {
        padding: 10px 18px;
        flex-direction: column;
        align-items: flex-start;
        gap: 10px;
      }
      header.header .sergicidashboard-nav { gap: 12px; }
      .page-title-left { position: static; padding: 14px 18px 0; }
    }

    /* --- ANA İÇERİK --- */
    main {
      flex-grow: 1;
      padding: 40px 20px;
      display: flex;
      flex-direction: column;
      align-items: center;
    }

    .dashboard-row {
      display: flex;
      gap: 20px;
      width: 90%;
      max-width: 1000px;
      margin-bottom: 30px;
    }

    .card {
      background-color: #fff;
      padding: 20px;
      border-radius: 8px;
      box-shadow: 0 2px 4px rgba(0, 0, 0, 0.05);
      position: relative;
      flex: 1;
    }

    .card h3 {
      font-size: 14px;
      color: #555;
      font-weight: 400;
      margin: 0 0 10px 0;
    }

    .card-options {
      position: absolute;
      top: 15px;
      right: 15px;
      color: #999;
      font-size: 20px;
    }

    /* --- KAZANÇ KARTI (Sol Kart) --- */
    .total-earnings {
      border: 2px solid #3f51b5;
      flex: 1.5;
    }

    .earnings-amount {
      font-size: 28px;
      font-weight: 700;
      color: #0d1a26;
      margin-bottom: 10px;
    }

    .chart-placeholder {
      height: 100px;
      background: linear-gradient(to right, #e0e0e0 0%, #eee 100%);
      border-radius: 4px;
      position: relative;
    }

    .earnings-chart::before {
      content: '';
      position: absolute;
      bottom: 0;
      left: 0;
      width: 100%;
      height: 100px;
      background: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 25' preserveAspectRatio='none'%3E%3Cpath fill='none' stroke='%237a52a3' stroke-width='0.8' d='M0 20 Q10 10, 20 18 T40 12 T60 18 T80 8 T100 15' /%3E%3C/svg%3E") no-repeat center bottom;
      background-size: 100% 100px;
      opacity: 0.9;
    }

    /* --- SERGİLER KARTI (Sağ Kart - Pie Chart) --- */
    .exhibitions { flex: 1; }

    .exhibitions h3 {
      display: flex;
      justify-content: space-between;
      align-items: center;
    }

    .exhibitions h3 span {
      font-size: 12px;
      font-weight: 400;
      color: #999;
    }

    .pie-chart-area {
      display: flex;
      justify-content: center;
      align-items: center;
      height: 150px;
      position: relative;
    }

    .pie-chart {
      width: 120px;
      height: 120px;
      border-radius: 50%;
      background: conic-gradient(
        #7a52a3 0% 45%,
        #f7a2b9 45% 90%,
        #7ac3e9 90% 100%
      );
      box-shadow: 0 0 0 8px #eee inset;
      position: relative;
    }

    .pie-chart::before {
      
      position: absolute;
      top: 50%;
      left: 50%;
      transform: translate(-50%, -50%);
      color: #333;
      font-weight: 700;
      font-size: 16px;
    }

    .legend {
      display: flex;
      justify-content: center;
      gap: 15px;
      margin-top: 20px;
      font-size: 12px;
    }

    .legend-item {
      display: flex;
      align-items: center;
      color: #555;
    }

    .legend-color {
      width: 10px;
      height: 10px;
      border-radius: 50%;
      margin-right: 5px;
    }

    .legend-color.active { background-color: #7ac3e9; }
    .legend-color.future { background-color: #f7a2b9; }
    .legend-color.past   { background-color: #7a52a3; }

    /* --- Özet Kartları --- */
    .summary-cards {
      display: flex;
      justify-content: center;
      gap: 20px;
      width: 90%;
      max-width: 1000px;
    }

    .summary-card-item {
      flex: 1;
      background-color: #edebe1;
      padding: 20px 10px;
      border-radius: 8px;
      text-align: center;
      font-size: 14px;
      color: #5d4037;
      font-weight: 600;
    }

    .summary-card-item span {
      display: block;
      font-size: 28px;
      font-weight: 700;
      color: #0d1a26;
      margin-bottom: 5px;
    }

    /* --- FOOTER / Alt Kısım --- */
    footer {
      background-color: #0d1a26;
      color: white;
      padding: 10px 20px;
      font-size: 12px;
      display: flex;
      align-items: center;
      justify-content: space-between;
      margin-top: auto;
    }

    footer p { margin: 0; }

    footer a {
      color: white;
      text-decoration: none;
      margin-left: 20px;
    }

    .help-icon {
      background-color: white;
      color: #0d1a26;
      border-radius: 50%;
      width: 18px;
      height: 18px;
      display: inline-flex;
      justify-content: center;
      align-items: center;
      font-weight: 700;
      font-size: 10px;
      margin-left: 10px;
    }

    .social-icons span {
      margin-left: 10px;
      border: 1px solid white;
      padding: 2px 5px;
      border-radius: 2px;
      font-size: 10px;
      font-weight: 600;
    }
  </style>
</head>

<body>

<header class="header">
  <div class="logo">
    <span class="logo-text">ART FLOW</span>
    <span class="logo-subtext">DİJİTAL SANAT GALERİSİ</span>
  </div>

  <nav class="sergicidashboard-nav">
    <a href="sergicidashboard.php" class="nav-item active-dash-nav">Dashboard</a>
    <a href="sergicieserlerim.php" class="nav-item">Eserlerim</a>
    <a href="sergiciraporlar.php" class="nav-item">Raporlar</a>
    <a href="sergiciprofilim.php" class="nav-item">Profilim</a>
    <a href="cikis.php" class="nav-item logout-btn">Çıkış Yap</a>
  </nav>
</header>

<main>

<div class="dashboard-row">

  <!-- TOPLAM KAZANÇ -->
  <div class="card total-earnings">
    <h3>Toplam Kazanç</h3>
    <div class="earnings-amount">$<?= $toplamKazanc ?></div>
    <div class="chart-placeholder earnings-chart"></div>
  </div>

  <!-- SERGİLER PIE -->
  <div class="card exhibitions">
    <h3>Sergiler <span>Bugün</span></h3>

    <div class="pie-chart-area">
      <div class="pie-chart"
        style="background: conic-gradient(
          #7ac3e9 0% <?= $aktifY ?>%,
          #f7a2b9 <?= $aktifY ?>% <?= $aktifY+$gelecekY ?>%,
          #7a52a3 <?= $aktifY+$gelecekY ?>% 100%
        )">
      </div>
    </div>

    <div class="legend">
      <div class="legend-item"><span class="legend-color active"></span> Aktif (<?= $aktif ?>)</div>
      <div class="legend-item"><span class="legend-color future"></span> Gelecek (<?= $gelecek ?>)</div>
      <div class="legend-item"><span class="legend-color past"></span> Geçmiş (<?= $gecmis ?>)</div>
    </div>
  </div>

</div>

<!-- ÖZET KARTLAR -->
<div class="summary-cards">
  <div class="summary-card-item">Toplam Sergi <span><?= $toplamSergi ?></span></div>
  <div class="summary-card-item">Sergilenen <span><?= $aktif ?></span></div>
  <div class="summary-card-item">Satılan <span><?= $satilan ?></span></div>
  <div class="summary-card-item">Bekleyen <span><?= $bekleyen ?></span></div>
</div>

</main>

<footer>
  <p>@2025 Tüm Hakları Saklıdır</p>
</footer>

</body>
</html>
