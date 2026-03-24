<?php
session_start();
require_once __DIR__ . '/config.php';

if (!isset($_SESSION['kullanici_rol']) || $_SESSION['kullanici_rol'] !== 'galerici') {
    header("Location: giris.php");
    exit;
}

function e($str){ return htmlspecialchars($str ?? '', ENT_QUOTES, 'UTF-8'); }

$galericiId = (int)($_SESSION['kullanici_id'] ?? 0);
if ($galericiId <= 0) die("Geçersiz galerici oturumu.");

/* =========================================================
   1) TOPLAM KAZANÇ
   ========================================================= */
$stmt = $pdo->prepare("
    SELECT COALESCE(SUM(Fiyat),0) AS toplam
    FROM sergiciler
    WHERE GalericiID = :gid
");
$stmt->execute([':gid'=>$galericiId]);
$toplamKazanc = (float)$stmt->fetchColumn();

/* =========================================================
   2) SERGİ DURUMLARI (PIE)
   ========================================================= */
$stmt = $pdo->prepare("
    SELECT
      SUM(CASE WHEN BaslangicTarihi <= CURDATE() AND BitisTarihi >= CURDATE() THEN 1 ELSE 0 END) AS aktif,
      SUM(CASE WHEN BaslangicTarihi > CURDATE() THEN 1 ELSE 0 END) AS gelecek,
      SUM(CASE WHEN BitisTarihi < CURDATE() THEN 1 ELSE 0 END) AS gecmis
    FROM sergiler
    WHERE GalericiID = :gid
");
$stmt->execute([':gid'=>$galericiId]);
$r = $stmt->fetch(PDO::FETCH_ASSOC);

$pie = [
    'aktif'   => (int)($r['aktif'] ?? 0),
    'gelecek' => (int)($r['gelecek'] ?? 0),
    'gecmis'  => (int)($r['gecmis'] ?? 0),
];

/* =========================================================
   3) SERGİ SAYILARI
   ========================================================= */
$stmt = $pdo->prepare("SELECT COUNT(*) FROM sergiler WHERE GalericiID = :gid");
$stmt->execute([':gid'=>$galericiId]);
$toplamSergi = (int)$stmt->fetchColumn();

$stmt = $pdo->prepare("
    SELECT
      SUM(CASE WHEN DATE(BaslangicTarihi)=CURDATE() THEN 1 ELSE 0 END) AS bugun,
      SUM(CASE WHEN BaslangicTarihi >= DATE_SUB(CURDATE(), INTERVAL 7 DAY) THEN 1 ELSE 0 END) AS hafta,
      SUM(CASE WHEN BaslangicTarihi >= DATE_SUB(CURDATE(), INTERVAL 30 DAY) THEN 1 ELSE 0 END) AS ay
    FROM sergiler
    WHERE GalericiID = :gid
");
$stmt->execute([':gid'=>$galericiId]);
$r = $stmt->fetch(PDO::FETCH_ASSOC);

$sergiBugun = (int)$r['bugun'];
$sergiHafta = (int)$r['hafta'];
$sergiAy    = (int)$r['ay'];

/* =========================================================
   4) AYLIK KAZANÇ (LINE)
   ========================================================= */
$dataMap = [];
$stmt = $pdo->prepare("
  SELECT DATE_FORMAT(KayitTarihi,'%m.%Y') AS label,
         SUM(Fiyat) AS toplam
  FROM sergiciler
  WHERE GalericiID = :gid
    AND KayitTarihi >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
  GROUP BY DATE_FORMAT(KayitTarihi,'%Y-%m'), label
  ORDER BY DATE_FORMAT(KayitTarihi,'%Y-%m')
");
$stmt->execute([':gid'=>$galericiId]);

while($r = $stmt->fetch(PDO::FETCH_ASSOC)){
    $dataMap[$r['label']] = (float)$r['toplam'];
}

$aylikLabels = [];
$aylikData = [];
for($i=5;$i>=0;$i--){
    $ts = strtotime(date('Y-m-01')." -$i month");
    $lab = date('m.Y',$ts);
    $aylikLabels[] = $lab;
    $aylikData[] = $dataMap[$lab] ?? 0;
}

/* =========================================================
   5) SERGİCİ LİSTESİ
   ========================================================= */
$stmt = $pdo->prepare("
    SELECT SergiciID, AdSoyad, Eposta, Sifre, Durum, Fiyat
    FROM sergiciler
    WHERE GalericiID = :gid
    ORDER BY SergiciID ASC
");
$stmt->execute([':gid'=>$galericiId]);
$sergiciler = $stmt->fetchAll(PDO::FETCH_ASSOC);
/* =========================================================
   6) TAKVİM İÇİN SERGİLER (RENKLİ GÜNLER)
   ========================================================= */
$stmt = $pdo->prepare("
    SELECT 
      s.SergiID,
      s.SergiAdi,
      DATE(s.BaslangicTarihi) AS BaslangicTarihi,
      DATE(s.BitisTarihi)     AS BitisTarihi,
      sc.AdSoyad AS SergiciAd
    FROM sergiler s
    LEFT JOIN sergiciler sc ON sc.SergiciID = s.SergiciID
    WHERE s.GalericiID = :gid
");
$stmt->execute([':gid'=>$galericiId]);
$takvimSergiler = $stmt->fetchAll(PDO::FETCH_ASSOC);


?>
<!DOCTYPE html>
<html lang="tr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>ART FLOW - Galerici Dashboard</title>

<link rel="stylesheet" href="style.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<style>
:root {
            --primary-color: #385A7E;
            --accent-color: #F8D8A0;
            --secondary-card-bg: #FFE5CC;
            --purple-color: #9370DB;
            --light-purple: #DCDCDC;
            --text-color: #333;
            --border-color: #C3C3C3;
        }

        .main-content {
            padding: 20px;
            display: flex;
            justify-content: center;
        }

        .dashboard-container {
            width: 95%;
            max-width: 1400px;
        }

        .top-section {
            display: flex;
            flex-wrap: wrap;
            gap: 20px;
            margin-bottom: 30px;
        }

        .info-card {
            flex: 1;
            min-width: 300px;
            background-color: white;
            padding: 20px;
            border-radius: 10px;
            box-shadow: 0 2px 5px rgba(0, 0, 0, 0.1);
        }

        .card-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 15px;
            color: var(--text-color);
            font-size: 16px;
        }

        .main-value {
            font-size: 30px;
            font-weight: bold;
            color: var(--primary-color);
            margin-bottom: 10px;
        }

        .chart-placeholder {
            height: 100px;
            border-radius: 5px;
            margin-bottom: 10px;
        }

        .earnings-chart {
            background-color: var(--light-purple);
            background-image: url('data:image/svg+xml;utf8,<svg xmlns="http://www.w3.org/2000/svg" width="100%" height="100%" viewBox="0 0 200 100"><path fill="none" stroke="%239370DB" stroke-width="2" d="M0,80 Q 50,20 100,50 T 200,70" /></svg>');
            background-repeat: no-repeat;
            background-size: cover;
        }

        .total-sergi-chart {
            background-color: var(--accent-color);
            display: flex;
            align-items: flex-end;
            justify-content: space-around;
            padding: 5px 10px;
            height: 100px;
        }

        .total-sergi-chart div {
            width: 10px;
            background-color: var(--purple-color);
            border-radius: 2px 2px 0 0;
        }

        .chart-stats-bottom {
            display: flex;
            justify-content: space-between;
            font-size: 12px;
            color: #777;
            text-align: center;
            padding: 0 10px;
        }

        .chart-stats-bottom .arrow-up {
            color: #4CAF50;
            font-weight: bold;
        }

        .summary-cards {
            display: flex;
            gap: 20px;
            margin-top: -10px;
            margin-bottom: 30px;
        }

        .summary-card {
            flex: 1;
            background-color: var(--accent-color);
            padding: 15px 20px;
            border-radius: 10px;
            text-align: center;
            box-shadow: 0 1px 3px rgba(0,0,0,0.1);
        }

        .summary-card h3 {
            font-size: 16px;
            color: var(--primary-color);
            margin-bottom: 5px;
        }

        .summary-card p {
            font-size: 24px;
            font-weight: bold;
            color: var(--text-color);
        }

        .pie-chart-card {
            flex: 0.5;
            min-width: 250px;
            background-color: white;
            padding: 20px;
            border-radius: 10px;
            box-shadow: 0 2px 5px rgba(0, 0, 0, 0.1);
        }

        .sergiciler-section {
            background-color: var(--accent-color);
            padding: 20px;
            border-radius: 10px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.1);
        }

        .sergiciler-section h2 {
            font-size: 24px;
            font-weight: bold;
            color: var(--text-color);
            margin-bottom: 20px;
            text-align: center;
        }

        .sergiciler-table {
            width: 100%;
            border-collapse: collapse;
            background-color: white;
            border: 1px solid var(--border-color);
        }

        .sergiciler-table th,
        .sergiciler-table td {
            padding: 12px 15px;
            border: 1px solid var(--border-color);
            text-align: left;
        }

        .sergiciler-table th {
            background-color: var(--primary-color);
            color: white;
            font-weight: bold;
        }

        .sergiciler-table td:nth-child(1),
        .sergiciler-table th:nth-child(1) {
            width: 5%;
            text-align: center;
        }

        .sergiciler-table td:nth-child(6),
        .sergiciler-table th:nth-child(6) {
            width: 10%;
            text-align: center;
        }

        .status-active {
            color: #4CAF50;
            font-weight: bold;
        }

        .status-passive {
            color: #f44336;
            font-weight: bold;
        }

        /* ✅ Şifre Göster/Gizle butonu */
        .pw-toggle{
            margin-left: 8px;
            padding: 4px 10px;
            font-size: 12px;
            border: 0;
            border-radius: 10px;
            cursor: pointer;
            background: #385A7E;
            color: #fff;
        }
        .pw-toggle:hover{ opacity: .9; }
/* ===== GALERICI NAVBAR (SERGICI TANIMLAMA ILE AYNI) ===== */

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
  color:#fff;
}

header.navbar .logo{
  display:flex;
  flex-direction:column;
  line-height:1.1;
}

header.navbar .logo .art-flow-logo{
  display:flex;
  gap:10px;
  align-items:baseline;
}

header.navbar .logo .art-text,
header.navbar .logo .flow-text{
  color:#fff;
  font-weight:800;
  letter-spacing:2px;
  font-size:22px;
}

header.navbar .logo .slogan{
  margin-top:2px;
  color:rgba(255,255,255,.75);
  font-size:12px;
  letter-spacing:1px;
}

/* Menu */
header.navbar .nav-links{
  display:flex;
  align-items:center;
  gap:28px;
  flex-wrap:wrap;
}

header.navbar .nav-links a{
  color:#fff;
  text-decoration:none;
  font-weight:600;
  font-size:14px;
  padding:10px 14px;
  border-radius:999px;           /* <-- pill görünüm */
  transition:background .15s ease, opacity .15s ease;
}

/* Hover */
header.navbar .nav-links a:hover{
  background:rgba(255,255,255,.08);
  opacity:.95;
}

/* ✅ AKTIF: sarı pill (Sergici Tanımlama gibi) */
header.navbar .nav-links a.active{
  background:#F8D8A0;
  color:#000;
  font-weight:700;
}

/* ❌ Alt çizgi yapan eski ::after kuralı varsa bunu sıfırla */
header.navbar .nav-links a.active::after{
  content:none !important;
}

/* Logout */
header.navbar .nav-links a.logout-btn,
header.navbar .nav-links a[href="cikis.php"]{
  background:#000;
  color:#fff;
  padding:10px 18px;
  border-radius:999px;
}

header.navbar .nav-links a.logout-btn:hover,
header.navbar .nav-links a[href="cikis.php"]:hover{
  background:rgba(0,0,0,.85);
  opacity:1;
}

/* Responsive */
@media (max-width:900px){
  header.navbar{
    padding:10px 18px;
    flex-direction:column;
    align-items:flex-start;
    gap:10px;
  }
  header.navbar .nav-links{ gap:14px; }
}
/* ====== DASHBOARD KARTLARI: GRAFİKLERİ EŞİTLE (EN ALTA EKLE) ====== */

/* 3 kart aynı hizada ve aynı boyda dursun */
.top-section{
  align-items: stretch;          /* önemli: yükseklikleri eşitler */
}

.info-card,
.pie-chart-card{
  display: flex;
  flex-direction: column;
  height: 320px;                 /* 3 kartın yüksekliği sabit */
}

/* başlık satırı sabit yükseklik */
.card-header{
  min-height: 34px;
}

/* değer satırı sabit dursun */
.main-value{
  min-height: 42px;
}

/* grafik alanları: hepsi aynı yükseklik */
.chart-placeholder{
  height: 170px !important;      /* mevcut 100px’i ezer */
  margin-top: 8px;
  margin-bottom: 8px;
}

/* earnings svg altta kesilmesin */
.earnings-chart{
  background-position: center bottom;
  background-size: 100% 100%;
  overflow: hidden;
}

/* toplam sergi barları aynı tabana otursun */
.total-sergi-chart{
  height: 170px !important;
  align-items: flex-end;
}

/* pasta grafiği kartı: içeriği ortala */
.pie-chart-card{
  justify-content: flex-start;
}
.pie-chart-card > div:nth-of-type(2){
  margin-top: 10px;
}
.top-section{ align-items: stretch; }
.info-card,.pie-chart-card{ display:flex; flex-direction:column; height:320px; }
.chart-box{ height:170px; }
/* ===== DASHBOARD: 4 KUTU SOLA ALT ALTA + SAĞA TAKVİM ===== */

.mid-row{
  display:grid;
  grid-template-columns: 520px 1fr; /* sol: 4 kutu, sağ: takvim */
  gap:20px;
  margin-top: 10px;
  margin-bottom: 30px;
}

.summary-cards{
  display:grid !important;
  grid-template-columns: 1fr 1fr;   /* ✅ 2’li yan yana */
  gap:14px !important;
  margin-top:0 !important;
  margin-bottom:0 !important;
}

.summary-card{
  min-height: 110px;   /* ister 100–120 arası oynayabilirsin */
  padding: 14px;
}

.summary-card h3{ margin-bottom:4px; }
.summary-card p{ margin:0; }


.calendar-card{
  background:#fff;
  border-radius:10px;
  padding:16px;
  box-shadow:0 2px 5px rgba(0,0,0,.1);
}

.calendar-card h3{
  margin:0 0 10px;
  font-size:16px;
  color:#333;
  display:flex;
  align-items:center;
  justify-content:space-between;
}

/* Takvim günlerinde sergi varsa renkli olsun */
.flatpickr-day.has-sergi{
  color:#fff !important;
  border-radius:50% !important;
}

@media (max-width:600px){
  .summary-cards{
    grid-template-columns: 1fr !important;
  }
}


</style>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
<script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>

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

  <nav class="nav-links">
    <a href="galericidashboard.php" class="active">Dashboard</a>
    <a href="galericisergicitanimlama.php">Sergici Tanımlama</a>
    <a href="galericimusteribilgileri.php">Müşteri Bilgileri</a>
    <a href="galericisergiler.php">Sergiler</a>
    <a href="galericiraporlar.php">Raporlar</a>
    <a href="galericiprofilim.php">Profilim</a>
    <a href="cikis.php" class="logout-btn">Çıkış Yap</a>
  </nav>
</header>

<main class="main-content">
<div class="dashboard-container">

  <!-- ÜST KARTLAR -->
  <section class="top-section">

    <!-- TOPLAM KAZANÇ -->
    <div class="info-card">
      <div class="card-header">
        Toplam Kazanç <i class="fas fa-ellipsis-v"></i>
      </div>
      <div class="main-value">
        ₺<?= number_format($toplamKazanc, 2, ',', '.') ?>
      </div>
      <div class="chart-box">
        <canvas id="kazancLine"></canvas>
      </div>
    </div>

    <!-- PIE: SERGİLER -->
    <div class="pie-chart-card">
      <div class="card-header">
        Sergiler <i class="fas fa-ellipsis-v"></i>
      </div>
      <div class="chart-box">
        <canvas id="sergiPie"></canvas>
      </div>
      <div style="display:flex;justify-content:space-around;font-size:12px;margin-top:6px;">
        <span>● Aktif (<?= (int)$pie['aktif'] ?>)</span>
        <span>● Gelecek (<?= (int)$pie['gelecek'] ?>)</span>
        <span>● Geçmiş (<?= (int)$pie['gecmis'] ?>)</span>
      </div>
    </div>

    <!-- BAR: TOPLAM SERGİ SAYISI -->
    <div class="info-card">
      <div class="card-header">
        Toplam Sergi Sayısı <i class="fas fa-ellipsis-v"></i>
      </div>
      <div class="main-value" style="color:#333;">
        <?= (int)$toplamSergi ?>
      </div>
      <div class="chart-box">
        <canvas id="sergiBar"></canvas>
      </div>

      <div class="chart-stats-bottom">
        <span>Bugün <span class="arrow-up">▲ <?= (int)$sergiBugun ?></span></span>
        <span>Geçen Hafta <span class="arrow-up">▲ <?= (int)$sergiHafta ?></span></span>
        <span>Geçen Ay <span class="arrow-up">▲ <?= (int)$sergiAy ?></span></span>
      </div>
    </div>

  </section>

  <!-- ÖZET KARTLAR (istersen sonra DB’den bağlarız) -->
 <!-- ✅ SOL: 4 KUTU (ALT ALTA)  |  SAĞ: TAKVİM -->
<section class="mid-row">

  <!-- SOL: ÖZET KARTLAR (AYNI KALDI) -->
  <section class="summary-cards">
    <div class="summary-card"><h3>Toplam Sergi:</h3><p><?= (int)$toplamSergi ?></p></div>
    <div class="summary-card"><h3>Sergilenen:</h3><p><?= (int)$pie['aktif'] ?></p></div>
    <div class="summary-card"><h3>Gelecek:</h3><p><?= (int)$pie['gelecek'] ?></p></div>
    <div class="summary-card"><h3>Geçmiş:</h3><p><?= (int)$pie['gecmis'] ?></p></div>
  </section>

  <!-- SAĞ: TAKVİM -->
  <div class="calendar-card">
    <h3>
      Sergi Takvimi
      <span style="font-size:12px;color:#666;">(renkli günler dolu)</span>
    </h3>
    <input id="dashboardTakvim" type="text" style="width:100%;padding:10px 12px;border:1px solid #C3C3C3;border-radius:10px;">
    <div style="font-size:12px;color:#666;margin-top:8px;">
      Bir günün üstüne gelince sergi adı + sergici görünür.
    </div>
  </div>

</section>


  <!-- SERGİCİLER TABLOSU -->
  <section class="sergiciler-section">
    <h2>SERGİCİLER</h2>

    <table class="sergiciler-table">
      <thead>
        <tr>
          <th>#</th>
          <th>Sergici</th>
          <th>E-posta</th>
          <th>Şifre</th>
          <th>Durum</th>
          <th>Fiyat</th>
        </tr>
      </thead>
      <tbody>
      <?php if (empty($sergiciler)): ?>
        <tr><td colspan="6">Bu galericiye ait sergici bulunmuyor.</td></tr>
      <?php else: ?>
        <?php foreach($sergiciler as $s): 
          $real = (string)($s['Sifre'] ?? '');
          $mask = str_repeat('*', max(6, mb_strlen($real)));
        ?>
        <tr>
          <td><?= (int)$s['SergiciID'] ?></td>
          <td><?= e($s['AdSoyad']) ?></td>
          <td><?= e($s['Eposta']) ?></td>
          <td>
            <span class="pw-mask"><?= $mask ?></span>
            <span class="pw-real" style="display:none;"><?= e($real) ?></span>
            <button type="button" class="pw-toggle" onclick="togglePw(this)">Göster</button>
          </td>
          <td class="<?= ((string)$s['Durum']==='1') ? 'status-active' : 'status-passive' ?>">
            <?= ((string)$s['Durum']==='1') ? 'Aktif' : 'Pasif' ?>
          </td>
          <td>₺<?= number_format((float)$s['Fiyat'], 2, ',', '.') ?></td>
        </tr>
        <?php endforeach; ?>
      <?php endif; ?>
      </tbody>
    </table>
  </section>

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
/* ====== CHART.JS VERİLERİ (PHP -> JS) ====== */
const aylikLabels = <?= json_encode($aylikLabels, JSON_UNESCAPED_UNICODE) ?>;
const aylikData   = <?= json_encode($aylikData, JSON_UNESCAPED_UNICODE) ?>;

const pieData = <?= json_encode([$pie['aktif'],$pie['gelecek'],$pie['gecmis']], JSON_UNESCAPED_UNICODE) ?>;

/* Bar: Bugün / 7g / 30g */
const barLabels = ["Bugün", "7 Gün", "30 Gün"];
const barData   = [<?= (int)$sergiBugun ?>, <?= (int)$sergiHafta ?>, <?= (int)$sergiAy ?>];

/* ====== 1) Line (Kazanç) ====== */
new Chart(document.getElementById('kazancLine'), {
  type: 'line',
  data: {
    labels: aylikLabels,
    datasets: [{
      label: 'Aylık Kazanç (₺)',
      data: aylikData,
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
      x: { grid: { display:false } },
      y: { beginAtZero: true }
    }
  }
});

/* ====== 2) Pie (Sergiler) ====== */
new Chart(document.getElementById('sergiPie'), {
  type: 'pie',
  data: {
    labels: ['Aktif', 'Gelecek', 'Geçmiş'],
    datasets: [{
      data: pieData,
      borderWidth: 0
    }]
  },
  options: {
    responsive: true,
    maintainAspectRatio: false,
    plugins: { legend: { display: false } }
  }
});

/* ====== 3) Bar (Sergi sayıları) ====== */
new Chart(document.getElementById('sergiBar'), {
  type: 'bar',
  data: {
    labels: barLabels,
    datasets: [{
      data: barData,
      borderWidth: 0,
      borderRadius: 6
    }]
  },
  options: {
    responsive: true,
    maintainAspectRatio: false,
    plugins: { legend: { display: false } },
    scales: {
      x: { grid: { display:false } },
      y: { beginAtZero: true }
    }
  }
});

/* Şifre Göster/Gizle */
function togglePw(btn) {
  const td = btn.closest('td');
  const mask = td.querySelector('.pw-mask');
  const real = td.querySelector('.pw-real');
  const hidden = (real.style.display === 'none');
  real.style.display = hidden ? 'inline' : 'none';
  mask.style.display = hidden ? 'none' : 'inline';
  btn.textContent = hidden ? 'Gizle' : 'Göster';
}
/* ===== DASHBOARD TAKVİM ===== */
const takvimSergiler = <?= json_encode($takvimSergiler, JSON_UNESCAPED_UNICODE) ?>;

// Her sergi farklı renk
const renkler = ["#5b75a6","#c0392b","#16a085","#8e44ad","#d35400","#2c3e50","#7f8c8d","#27ae60","#2980b9","#e67e22"];

function dateRangeToList(startStr, endStr){
  const out = [];
  const start = new Date(startStr + "T00:00:00");
  const end   = new Date(endStr   + "T00:00:00");
  for(let d = new Date(start); d <= end; d.setDate(d.getDate()+1)){
    out.push(d.toISOString().slice(0,10));
  }
  return out;
}

// date -> [{title,color}...]
const map = {};
takvimSergiler.forEach((s, idx) => {
  const c = renkler[idx % renkler.length];
  const days = dateRangeToList(s.BaslangicTarihi, s.BitisTarihi);
  days.forEach(day=>{
    if(!map[day]) map[day] = [];
    map[day].push({
      title: `${s.SergiAdi} — ${s.SergiciAd || ''}`.trim(),
      color: c
    });
  });
});

flatpickr("#dashboardTakvim",{
  inline:true,
  locale:"tr",
  onDayCreate: function(dObj, dStr, fp, dayElem){
    const day = dayElem.dateObj.toISOString().slice(0,10);
    const evs = map[day];
    if(evs && evs.length){
      dayElem.classList.add("has-sergi");

      // 1 sergi: tek renk, çok sergi: gradient
      if(evs.length === 1){
        dayElem.style.background = evs[0].color;
      }else{
        dayElem.style.background = `linear-gradient(45deg, ${evs.map(x=>x.color).join(",")})`;
      }

      dayElem.title = evs.map(x=>x.title).join("\n");
    }
  }
});

</script>

</body>
</html>
