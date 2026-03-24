<?php
session_start();
require_once __DIR__ . '/config.php'; // $pdo

// --- SADECE GALERICI GIREBILSIN ---
if (!isset($_SESSION['kullanici_id']) || ($_SESSION['kullanici_rol'] ?? '') !== 'galerici') {
    header('Location: giris.php');
    exit;
}

$galericiId = (int)($_SESSION['kullanici_id'] ?? 0);
if ($galericiId <= 0) die("Geçersiz galerici oturumu.");

function e($str) { return htmlspecialchars($str ?? '', ENT_QUOTES, 'UTF-8'); }

// =====================================================
// 1) TOPLAM KAZANÇ (NET) - odemeler tablosundan
// =====================================================
$sql = "
SELECT 
  COALESCE(SUM(CASE WHEN Yon='GELEN' THEN Tutar ELSE 0 END),0) AS gelen,
  COALESCE(SUM(CASE WHEN Yon='GIDEN' THEN Tutar ELSE 0 END),0) AS giden
FROM odemeler
WHERE GalericiID = :gid
  AND OdemeDurumu = 'Ödendi'
";
$stmt = $pdo->prepare($sql);
$stmt->execute([':gid' => $galericiId]);
$r = $stmt->fetch(PDO::FETCH_ASSOC);

$toplamKazanc = (float)($r['gelen'] ?? 0) - (float)($r['giden'] ?? 0);

// =====================================================
// 2) SON 6 AY KAZANÇ GRAFİĞİ (AYLIK NET) - odemeler
// =====================================================
$kazancLabels = [];
$kazancValues = [];

// 6 ay map (boş ayları 0 göster)
$kazancMap = [];
for ($i = 5; $i >= 0; $i--) {
    $ym = date('Y-m', strtotime("-$i month"));
    $label = date('m.Y', strtotime("-$i month"));
    $kazancMap[$ym] = ['label' => $label, 'net' => 0.0];
}

$sql = "
SELECT 
  DATE_FORMAT(OdemeTarihi,'%Y-%m') AS ym,
  (COALESCE(SUM(CASE WHEN Yon='GELEN' THEN Tutar ELSE 0 END),0)
   -
   COALESCE(SUM(CASE WHEN Yon='GIDEN' THEN Tutar ELSE 0 END),0)
  ) AS net
FROM odemeler
WHERE GalericiID = :gid
  AND OdemeDurumu = 'Ödendi'
  AND OdemeTarihi >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
GROUP BY ym
ORDER BY ym ASC
";
$stmt = $pdo->prepare($sql);
$stmt->execute([':gid' => $galericiId]);

while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $ym = $row['ym'];
    if (isset($kazancMap[$ym])) $kazancMap[$ym]['net'] = (float)$row['net'];
}

foreach ($kazancMap as $d) {
    $kazancLabels[] = $d['label'];
    $kazancValues[] = $d['net'];
}

// =====================================================
// 3) SERGİLER: Aktif / Gelecek / Geçmiş (Pie)
// =====================================================
$sql = "
SELECT
  SUM(CASE WHEN CURDATE() BETWEEN DATE(BaslangicTarihi) AND DATE(BitisTarihi) THEN 1 ELSE 0 END) AS aktif,
  SUM(CASE WHEN DATE(BaslangicTarihi) > CURDATE() THEN 1 ELSE 0 END) AS gelecek,
  SUM(CASE WHEN DATE(BitisTarihi) < CURDATE() THEN 1 ELSE 0 END) AS gecmis
FROM sergiler
WHERE GalericiID = :gid
";
$stmt = $pdo->prepare($sql);
$stmt->execute([':gid' => $galericiId]);
$r = $stmt->fetch(PDO::FETCH_ASSOC);

$sergiAktif   = (int)($r['aktif'] ?? 0);
$sergiGelecek = (int)($r['gelecek'] ?? 0);
$sergiGecmis  = (int)($r['gecmis'] ?? 0);
$toplamSergi  = $sergiAktif + $sergiGelecek + $sergiGecmis;

// =====================================================
// 4) TOPLAM SERGİ SAYISI BAR: Bugün / 7 gün / 30 gün
// =====================================================
$sql = "
SELECT
  SUM(CASE WHEN DATE(BaslangicTarihi) = CURDATE() THEN 1 ELSE 0 END) AS bugun,
  SUM(CASE WHEN DATE(BaslangicTarihi) >= DATE_SUB(CURDATE(), INTERVAL 7 DAY) THEN 1 ELSE 0 END) AS hafta,
  SUM(CASE WHEN DATE(BaslangicTarihi) >= DATE_SUB(CURDATE(), INTERVAL 30 DAY) THEN 1 ELSE 0 END) AS ay
FROM sergiler
WHERE GalericiID = :gid
";
$stmt = $pdo->prepare($sql);
$stmt->execute([':gid' => $galericiId]);
$r = $stmt->fetch(PDO::FETCH_ASSOC);

$bugunSergi = (int)($r['bugun'] ?? 0);
$haftaSergi = (int)($r['hafta'] ?? 0);
$aySergi    = (int)($r['ay'] ?? 0);

$barLabels = ['Bugün','7 Gün','30 Gün'];
$barValues = [$bugunSergi, $haftaSergi, $aySergi];

// =====================================================
// 5) SATIŞ ÖZETİ (Summary Cards): Satılan / Bekleyen
// =====================================================
$sql = "
SELECT
  SUM(CASE WHEN SatisDurumu = 1 THEN 1 ELSE 0 END) AS satilan,
  SUM(CASE WHEN SatisDurumu = 0 THEN 1 ELSE 0 END) AS bekleyen
FROM satislar
WHERE GalericiID = :gid
";
$stmt = $pdo->prepare($sql);
$stmt->execute([':gid' => $galericiId]);
$r = $stmt->fetch(PDO::FETCH_ASSOC);

$satilan  = (int)($r['satilan'] ?? 0);
$bekleyen = (int)($r['bekleyen'] ?? 0);
?>

<!DOCTYPE html>
<html lang="tr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Raporlar - ART FLOW</title>

  <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;600;700;800&display=swap" rel="stylesheet">
  <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

  <style>
    body{
      font-family:'Poppins',sans-serif;
      margin:0;
      padding:0;
      background:#f0f0f0;
      color:#333;
      min-height:100vh;
      display:flex;
      flex-direction:column;
    }

    header.navbar{
      width:100%;
      background:#1d2733;
      border-bottom:3px solid #F8D8A0;
      padding:12px 36px;
      display:flex;
      align-items:center;
      justify-content:space-between;
      box-sizing:border-box;
      position:sticky;
      top:0;
      z-index:999;
    }

    header.navbar .logo{
      display:flex;
      flex-direction:column;
      line-height:1.1;
    }
    header.navbar .logo .art-flow-logo{ display:flex; gap:10px; align-items:baseline; }
    header.navbar .logo .art-text,
    header.navbar .logo .flow-text{
      color:#fff; font-weight:800; letter-spacing:2px; font-size:22px;
    }
    header.navbar .logo .slogan{
      margin-top:2px; color:rgba(255,255,255,.75); font-size:12px; letter-spacing:1px;
    }

    header.navbar .admindashboard-nav{
      display:flex; align-items:center; gap:18px; flex-wrap:wrap;
    }
    header.navbar .admindashboard-nav a{
      color:#fff; text-decoration:none; font-weight:600; font-size:14px;
      padding:10px 12px; border-radius:12px;
      transition:background .15s ease, opacity .15s ease;
    }
    header.navbar .admindashboard-nav a:hover{ background:rgba(255,255,255,.08); opacity:.95; }
    header.navbar .admindashboard-nav .active-dash-nav{
      background:#F8D8A0; color:#111; border-radius:999px;
    }
    header.navbar .admindashboard-nav a.logout-btn{
      background:#000; padding:10px 18px; border-radius:999px;
    }

    .page-header{
      background:#fff;
      padding:10px 20px;
      font-size:18px;
      font-weight:600;
      border-bottom:1px solid #ddd;
      color:#0d1a26;
    }

    main{ flex-grow:1; padding:20px; }

    /* === 3 kart yan yana (desktop) === */
    .dashboard-grid{
      display:grid;
      grid-template-columns: repeat(3, minmax(0, 1fr));
      gap:20px;
      align-items:stretch;
    }
    @media(max-width: 1100px){
      .dashboard-grid{ grid-template-columns: 1fr; }
    }

    .card{
      background:#fff;
      padding:20px;
      border-radius:10px;
      box-shadow:0 2px 6px rgba(0,0,0,.08);
      position:relative;
      min-width:0;
    }
    .card h3{
      font-size:14px;
      color:#0d1a26;
      font-weight:500;
      margin:0 0 12px 0;
    }
    .card-options{
      position:absolute; top:12px; right:14px;
      color:#999; font-size:18px;
    }

    .earnings-amount{
      font-size:28px;
      font-weight:800;
      color:#3f51b5;
      margin-bottom:8px;
    }

    .chart-box{
      height:160px;
      background:linear-gradient(180deg,#f5f1ff 0%, #fdf8ff 50%, #e6d7ff 100%);
      border-radius:10px;
      padding:10px;
      overflow:hidden;
    }
    .chart-box.beige{
      background:linear-gradient(90deg,#f6e7c8 0%, #f0dfc0 40%, #e1d2b8 100%);
    }
    .chart-box canvas{ width:100% !important; height:100% !important; }

    .pie-wrap{
      display:flex;
      align-items:center;
      justify-content:center;
      height:160px;
    }
    .legend{
      display:flex;
      justify-content:center;
      gap:14px;
      margin-top:10px;
      font-size:12px;
      color:#555;
    }
    .legend-item{ display:flex; align-items:center; gap:6px; }
    .dot{ width:10px; height:10px; border-radius:50%; display:inline-block; }
    .dot.active{ background:#ffb6c1; }
    .dot.future{ background:#40e0d0; }
    .dot.past{ background:#7b68ee; }

    .bar-labels{
      display:flex;
      justify-content:space-between;
      margin-top:10px;
      font-size:12px;
      color:#666;
    }

    .summary-cards{
      display:flex;
      gap:20px;
      margin-top:25px;
      flex-wrap:wrap;
    }
    .summary-card-item{
      flex:1 1 200px;
      background:#edebe1;
      padding:18px 10px;
      border-radius:10px;
      text-align:center;
      font-size:14px;
      color:#5d4037;
      font-weight:700;
    }
    .summary-card-item span{
      display:block;
      font-size:28px;
      font-weight:800;
      color:#0d1a26;
      margin-top:6px;
    }

    footer{
      background:#0d1a26;
      color:#fff;
      padding:10px 20px;
      font-size:12px;
      display:flex;
      justify-content:space-between;
      align-items:center;
      margin-top:30px;
    }
    footer a{ color:#fff; text-decoration:none; margin-left:14px; }
  </style>
</head>

<body>

<header class="navbar">
  <div class="logo">
    <div class="art-flow-logo">
      <span class="art-text">ART</span>
      <span class="flow-text">FLOW</span>
    </div>
    <p class="slogan">DİJİTAL SANAT GALERİSİ</p>
  </div>

  <nav class="admindashboard-nav">
    <a href="galericidashboard.php" class="nav-item">Dashboard</a>
    <a href="galericisergicitanimlama.php" class="nav-item">Sergici Tanımlama</a>
    <a href="galericimusteribilgileri.php" class="nav-item">Müşteri Bilgileri</a>
    <a href="galericisergiler.php" class="nav-item">Sergiler</a>
    <a href="galericiraporlar.php" class="nav-item active-dash-nav">Raporlar</a>
    <a href="galericiprofilim.php" class="nav-item">Profilim</a>
    <a href="cikis.php" class="nav-item logout-btn">Çıkış Yap</a>
  </nav>
</header>

<main>
  <div class="dashboard-grid">

    <!-- 1) Toplam Kazanç -->
    <div class="card total-earnings">
      <span class="card-options">⋮</span>
      <h3>Toplam Kazanç</h3>
      <div class="earnings-amount"><?= number_format($toplamKazanc, 2, ',', '.') ?> ₺</div>

      <div class="chart-box">
        <canvas id="kazancLine"></canvas>
      </div>
    </div>

    <!-- 2) Sergiler Pie -->
    <div class="card exhibitions">
      <span class="card-options">⋮</span>
      <h3>Sergiler</h3>

      <div class="pie-wrap">
        <canvas id="sergiPie"></canvas>
      </div>

      <div class="legend">
        <div class="legend-item"><span class="dot active"></span> Aktif (<?= (int)$sergiAktif ?>)</div>
        <div class="legend-item"><span class="dot future"></span> Gelecek (<?= (int)$sergiGelecek ?>)</div>
        <div class="legend-item"><span class="dot past"></span> Geçmiş (<?= (int)$sergiGecmis ?>)</div>
      </div>
    </div>

    <!-- 3) Toplam Sergi Sayısı Bar -->
    <div class="card total-exhibitions">
      <span class="card-options">⋮</span>
      <h3>Toplam Sergi Sayısı</h3>

      <div class="chart-box beige">
        <canvas id="sergiBar"></canvas>
      </div>

      <div class="bar-labels">
        <div>Bugün: <b><?= (int)$bugunSergi ?></b></div>
        <div>7 Gün: <b><?= (int)$haftaSergi ?></b></div>
        <div>30 Gün: <b><?= (int)$aySergi ?></b></div>
      </div>
    </div>

  </div>

  <!-- Summary Cards -->
  <div class="summary-cards">
    <div class="summary-card-item">Toplam Sergi<span><?= (int)$toplamSergi ?></span></div>
    <div class="summary-card-item">Sergilenen (Aktif)<span><?= (int)$sergiAktif ?></span></div>
    <div class="summary-card-item">Satılan<span><?= (int)$satilan ?></span></div>
    <div class="summary-card-item">Bekleyen<span><?= (int)$bekleyen ?></span></div>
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

<script>
  // ===== Kazanç Line (son 6 ay) =====
  const kazancLabels = <?= json_encode($kazancLabels, JSON_UNESCAPED_UNICODE) ?>;
  const kazancValues = <?= json_encode($kazancValues, JSON_UNESCAPED_UNICODE) ?>;

  new Chart(document.getElementById('kazancLine'), {
    type: 'line',
    data: {
      labels: kazancLabels,
      datasets: [{
        label: 'Net Kazanç',
        data: kazancValues,
        tension: 0.35,
        borderWidth: 3,
        pointRadius: 3,
        fill: false
      }]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      plugins: { legend: { display: false } },
      scales: {
        x: { grid: { display: false } },
        y: { beginAtZero: true }
      }
    }
  });

  // ===== Sergiler Pie (Aktif/Gelecek/Geçmiş) =====
  const sergiAktif = <?= (int)$sergiAktif ?>;
  const sergiGelecek = <?= (int)$sergiGelecek ?>;
  const sergiGecmis = <?= (int)$sergiGecmis ?>;

  new Chart(document.getElementById('sergiPie'), {
    type: 'doughnut',
    data: {
      labels: ['Aktif','Gelecek','Geçmiş'],
      datasets: [{
        data: [sergiAktif, sergiGelecek, sergiGecmis],
        borderWidth: 0
      }]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      cutout: '70%',
      plugins: { legend: { display: false } }
    }
  });

  // ===== Sergi Bar (Bugün / 7 Gün / 30 Gün) =====
  const barLabels = <?= json_encode($barLabels, JSON_UNESCAPED_UNICODE) ?>;
  const barValues = <?= json_encode($barValues, JSON_UNESCAPED_UNICODE) ?>;

  new Chart(document.getElementById('sergiBar'), {
    type: 'bar',
    data: {
      labels: barLabels,
      datasets: [{
        data: barValues,
        borderWidth: 0,
        borderRadius: 10
      }]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      plugins: { legend: { display: false } },
      scales: {
        x: { grid: { display: false } },
        y: { beginAtZero: true }
      }
    }
  });
</script>

</body>
</html>
