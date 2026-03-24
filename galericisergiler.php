<?php
session_start();
require_once __DIR__ . '/config.php';

/* ---- SADECE GALERİCİ GİREBİLSİN ---- */
if (!isset($_SESSION['kullanici_rol']) || $_SESSION['kullanici_rol'] !== 'galerici') {
    header("Location: giris.php");
    exit;
}

function e($str) {
    return htmlspecialchars($str ?? '', ENT_QUOTES, 'UTF-8');
}

if (!isset($pdo) || !($pdo instanceof PDO)) {
    die("config.php içinde \$pdo (PDO) bulunamadı.");
}

$galericiId = (int)($_SESSION['kullanici_id'] ?? 0);
if ($galericiId <= 0) die("Geçersiz galerici oturumu.");

/* =============================
   SERGİLERİ ÇEK
   ============================= */
$ara   = trim($_GET['q'] ?? '');
$durum = $_GET['durum'] ?? '';

$sql = "
    SELECT 
        s.SergiID,
        s.SergiAdi,
        s.BaslangicTarihi,
        s.BitisTarihi,
        s.KapakGorsel,
        sc.AdSoyad AS SergiciAd,
        s.SergiciID
    FROM sergiler s
    LEFT JOIN sergiciler sc ON sc.SergiciID = s.SergiciID
    WHERE s.GalericiID = :gid
";

$params = [':gid' => $galericiId];

/* ARAMA */
if ($ara !== '') {
    $sql .= " AND (s.SergiAdi LIKE :q OR sc.AdSoyad LIKE :q)";
    $params[':q'] = "%{$ara}%";
}

/* DURUM FİLTRESİ */
if ($durum !== '' && in_array($durum, ['aktif','gecmis','gelecek'], true)) {
    if ($durum === 'aktif') {
        $sql .= " AND CURDATE() BETWEEN s.BaslangicTarihi AND s.BitisTarihi";
    } elseif ($durum === 'gecmis') {
        $sql .= " AND s.BitisTarihi < CURDATE()";
    } elseif ($durum === 'gelecek') {
        $sql .= " AND s.BaslangicTarihi > CURDATE()";
    }
}

$sql .= " ORDER BY s.BaslangicTarihi DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);

$sergiler = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* =============================
   TARİH + DURUM HESAPLA (PHP)
   ============================= */
$ayAdi = [1=>'Oca',2=>'Şub',3=>'Mar',4=>'Nis',5=>'May',6=>'Haz',7=>'Tem',8=>'Ağu',9=>'Eyl',10=>'Eki',11=>'Kas',12=>'Ara'];
$bugun = new DateTime();

foreach ($sergiler as &$row) {
    if (!empty($row['BaslangicTarihi']) && !empty($row['BitisTarihi'])) {
        $bas = new DateTime($row['BaslangicTarihi']);
        $bit = new DateTime($row['BitisTarihi']);

        $row['TarihYazi'] = $bas->format("j") . "–" . $bit->format("j") . " " . $ayAdi[(int)$bas->format("n")];

        if ($bugun < $bas) {
            $row['Durum'] = "GELECEK";
        } elseif ($bugun > $bit) {
            $row['Durum'] = "GEÇMİŞ";
        } else {
            $row['Durum'] = "AKTİF";
        }
    } else {
        $row['TarihYazi'] = "";
        $row['Durum'] = "";
    }
}
unset($row);
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sergiler - ART FLOW</title>

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <link rel="stylesheet" href="style.css">

    <style>
        /* NAVBAR (senin HTML class'larına uygun) */
        header.navbar{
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
        header.navbar .logo{
            display:flex;
            flex-direction:column;
            line-height:1.1;
        }
        header.navbar .logo .logo-main{
            color:#fff;
            font-weight:800;
            letter-spacing:2px;
            font-size:22px;
        }
        header.navbar .logo .logo-sub{
            margin-top:2px;
            color: rgba(255,255,255,.75);
            font-size:12px;
            letter-spacing:1px;
        }

        nav.admindashboard-nav{
            display:flex;
            align-items:center;
            gap: 26px;
            flex-wrap:wrap;
        }
        nav.admindashboard-nav a.nav-item{
            color:#fff;
            text-decoration:none;
            font-weight:600;
            font-size:14px;
            padding: 10px 10px;
            border-radius: 10px;
            transition: background .15s ease, opacity .15s ease;
        }
        nav.admindashboard-nav a.nav-item:hover{
            background: rgba(255,255,255,.08);
            opacity: .95;
        }
        nav.admindashboard-nav a.nav-item.active-dash-nav{
            position: relative;
        }
        nav.admindashboard-nav a.nav-item.active-dash-nav::after{
            content:"";
            position:absolute;
            left: 10px;
            right: 10px;
            bottom: -8px;
            height: 3px;
            border-radius: 6px;
            background: #F8D8A0;
        }
        nav.admindashboard-nav a.logout-btn{
            background:#000;
            padding: 10px 18px;
            border-radius: 999px;
        }
        nav.admindashboard-nav a.logout-btn:hover{
            background: rgba(0,0,0,.85);
            opacity: 1;
        }
        @media (max-width: 900px){
            header.navbar{
                padding: 10px 18px;
                flex-direction: column;
                align-items: flex-start;
                gap: 10px;
            }
            nav.admindashboard-nav{
                gap: 14px;
            }
            nav.admindashboard-nav a.nav-item.active-dash-nav::after{
                bottom: -6px;
            }
        }

        /* Sergiler sayfası */
        .exhibitions-wrapper {
            width: 100%;
            display: flex;
            justify-content: center;
            padding: 30px 0 60px;
        }

        .exhibitions-box {
            background-color: #ebe4d5;
            padding: 30px;
            border-radius: 18px;
            width: 100%;
            max-width: 1100px;
        }

        .exhibitions-box h1 {
            font-size: 26px;
            text-align: center;
            margin-bottom: 25px;
            color: #333;
        }

        .search-filter-area {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 35px;
            gap: 20px;
        }

        .search-left {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .search-label {
            font-size: 14px;
            color: #333;
        }

        .search-input-group {
            display: flex;
            align-items: center;
            border: 1px solid #aaa;
            border-radius: 999px;
            padding: 5px 12px;
            background-color: #fff;
        }

        .search-input-group span {
            margin-right: 6px;
            color: #777;
            font-size: 13px;
        }

        .search-input-group input {
            border: none;
            outline: none;
            padding: 6px 4px;
            font-size: 14px;
            width: 220px;
            background: transparent;
        }

        .add-exhibition-btn {
            background-color: #777;
            color: #fff;
            border: none;
            padding: 9px 18px;
            border-radius: 999px;
            font-size: 14px;
            cursor: pointer;
            transition: background-color .2s;
            white-space: nowrap;
            text-decoration: none;
            display:inline-block;
        }

        .add-exhibition-btn:hover {
            background-color: #666;
        }

        .filter-select {
            padding: 9px 14px;
            border-radius: 999px;
            border: 1px solid #aaa;
            background-color: #fff;
            font-size: 14px;
            outline: none;
            cursor: pointer;
        }

        .exhibition-cards-grid {
            display: flex;
            flex-wrap: wrap;
            gap: 30px;
            justify-content: center;
        }

        .exhibition-card {
            width: 320px;
            background-color: #fff;
            border-radius: 16px;
            overflow: hidden;
            box-shadow: 0 4px 10px rgba(0,0,0,0.08);
            text-align: center;
        }

        .exhibition-card img {
            width: 100%;
            height: 280px;
            object-fit: cover;
            object-position: center; /* istersen: top da yapabilirsin */
            display: block;
        }

        .card-body {
            padding: 16px;
            color: #333;
        }

        .card-body h3 {
            margin: 0 0 6px;
            font-size: 18px;
        }

        .card-body p {
            margin: 3px 0;
            font-size: 14px;
        }

        .card-body .status {
            font-weight: bold;
            color: #5b75a6;
            margin-top: 8px;
            text-transform: uppercase;
            letter-spacing: .5px;
        }

        /* ✅ Eser Yönetimi butonu */
        .manage-art-btn {
            background-color: #5b75a6;
            color: #fff;
            border: none;
            padding: 9px 18px;
            border-radius: 999px;
            font-size: 14px;
            cursor: pointer;
            transition: background-color .2s;
            margin-top: 12px;
            text-decoration: none;
            display: inline-block;
        }
        .manage-art-btn:hover {
            background-color: #4a6391;
        }

        .no-exhibition {
            text-align: center;
            font-style: italic;
            color: #555;
            margin-top: 20px;
        }

        @media (max-width: 768px) {
            .search-filter-area {
                flex-direction: column;
                align-items: stretch;
            }

            .search-left {
                width: 100%;
                justify-content: flex-start;
                flex-wrap: wrap;
            }

            .search-input-group input {
                width: 100%;
            }

            .filter-select {
                align-self: flex-end;
            }
        }
        .search-btn{
    background:#5b75a6;
    color:#fff;
    border:none;
    padding:8px 18px;
    border-radius:999px;
    font-size:14px;
    cursor:pointer;
    transition:background .2s;
}

.search-btn:hover{
    background:#4a6391;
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

<main class="main-content">
    <div class="exhibitions-wrapper">
        <div class="exhibitions-box">
            <h1>SERGİLER</h1>

            <form method="get" class="search-filter-area">
                <div class="search-left">
                    <span class="search-label">Sergi:</span>
                    <div class="search-input-group">
    <span>Q</span>
    <input type="text" id="search-exhibition" name="q"
           value="<?= e($ara) ?>" placeholder="Ara">
</div>

<button type="submit" class="search-btn">
    Ara
</button>

                    <a href="galericisergiekle.php" class="add-exhibition-btn">Sergi Ekle</a>
                </div>

                <select class="filter-select" name="durum" onchange="this.form.submit()">
                    <option value=""        <?= $durum===''        ? 'selected' : '' ?>>Tümü</option>
                    <option value="aktif"   <?= $durum==='aktif'   ? 'selected' : '' ?>>Aktif Sergi</option>
                    <option value="gecmis"  <?= $durum==='gecmis'  ? 'selected' : '' ?>>Geçmiş Sergi</option>
                    <option value="gelecek" <?= $durum==='gelecek' ? 'selected' : '' ?>>Gelecek Sergi</option>
                </select>
            </form>

            <?php if (empty($sergiler)): ?>
                <p class="no-exhibition">Bu galericiye ait sergi bulunmuyor.</p>
            <?php else: ?>

                <div class="exhibition-cards-grid">
                    <?php foreach ($sergiler as $s): ?>
                        <?php
                        if (!empty($s['KapakGorsel'])) {
                            $kapak = 'uploads/sergiler/' . $s['KapakGorsel'];
                        } else {
                            $kapak = 'uploads/default_sergi.jpg';
                        }
                        ?>
                        <div class="exhibition-card">
                            <img src="<?= e($kapak) ?>" alt="<?= e($s['SergiAdi']) ?> Görseli">

                            <div class="card-body">
                                <h3><?= e($s['SergiAdi']) ?></h3>
                                <p><?= e($s['TarihYazi']) ?></p>
                                <p><?= e($s['SergiciAd'] ?? '') ?></p>
                                <p class="status"><?= e($s['Durum']) ?></p>

                                <!-- ✅ BUTON GİBİ -->
                               <a class="manage-art-btn"
   style="background:#777;margin-top:10px;"
   href="galericisergiduzenle.php?sergi_id=<?= (int)$s['SergiID'] ?>">
   Sergi Düzenle
</a>

<a class="manage-art-btn"
   href="galericieseryonetimi.php?sergi_id=<?= (int)$s['SergiID'] ?>">
   Eser Yönetimi
</a>

                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

            <?php endif; ?>

        </div>
    </div>
</main>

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

</body>
</html>
