<?php
session_start();
require_once __DIR__ . '/config.php'; // $pdo (PDO) olmalı

// SADECE SERGİCİ
if (!isset($_SESSION['kullanici_id']) || ($_SESSION['kullanici_rol'] ?? '') !== 'sergici') {
    header("Location: giris.php");
    exit;
}

if (!isset($pdo) || !($pdo instanceof PDO)) {
    die("config.php içinde \$pdo (PDO) bulunamadı.");
}

function e($s){ return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8'); }

$sergiciId = (int)($_SESSION['kullanici_id'] ?? 0);
if ($sergiciId <= 0) die("Geçersiz oturum.");

$mesaj = "";
$mesaj_tur = ""; // success | error

// İPTAL
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['iptal'])) {
    header("Location: sergicidashboard.php"); // istersen profil sayfasında kalacaksa farklı yönlendir
    exit;
}

// GÜNCELLE
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['guncelle'])) {

    $adsoyad = trim($_POST['adsoyad'] ?? '');
    $eposta  = trim($_POST['eposta'] ?? '');

    // --- VALIDATION (PHP asıl kontrol) ---
    if ($adsoyad === '' || $eposta === '') {
        $mesaj = "Lütfen tüm alanları doldurun.";
        $mesaj_tur = "error";
    } elseif (ctype_digit(str_replace(' ', '', $adsoyad))) {
        // boşlukları çıkarıp tamamı sayı mı diye bakıyoruz
        $mesaj = "Kullanıcı adı sadece sayı olamaz.";
        $mesaj_tur = "error";
    } elseif (!filter_var($eposta, FILTER_VALIDATE_EMAIL)) {
        $mesaj = "E-posta formatı geçersiz. Örn: isim@domain.com";
        $mesaj_tur = "error";
    } else {
        // İstersen adsoyad için daha sıkı kural:
        // harf, boşluk, nokta ve tire dışında karakter olmasın:
        if (!preg_match('/^[\p{L}\s\.\-]{2,80}$/u', $adsoyad)) {
            $mesaj = "Kullanıcı adı sadece harf/boşluk (.-) içerebilir ve en az 2 karakter olmalı.";
            $mesaj_tur = "error";
        } else {
            try {
                // ====== TABLO/KOLONLARINI BURADA GEREKİRSE DEĞİŞTİR ======
                // Varsayım: kullanicilar tablosu
                $stmt = $pdo->prepare("
                    UPDATE sergiciler
                    SET AdSoyad = :ad, Eposta = :ep
                    WHERE SergiciID = :id
                    LIMIT 1
                ");
                $ok = $stmt->execute([
                    ':ad' => $adsoyad,
                    ':ep' => $eposta,
                    ':id' => $sergiciId
                ]);

                if ($ok) {
                    $mesaj = "Profil başarıyla güncellendi.";
                    $mesaj_tur = "success";
                } else {
                    $mesaj = "Güncelleme sırasında bir hata oluştu.";
                    $mesaj_tur = "error";
                }
            } catch (PDOException $ex) {
                $mesaj = "DB Hatası: " . $ex->getMessage();
                $mesaj_tur = "error";
            }
        }
    }
}

// PROFİLİ ÇEK
try {
    // ====== TABLO/KOLONLARINI BURADA GEREKİRSE DEĞİŞTİR ======
    $stmt = $pdo->prepare("
        SELECT AdSoyad, Eposta
        FROM sergiciler
        WHERE SergiciID = :id
        LIMIT 1
    ");
    $stmt->execute([':id' => $sergiciId]);
    $profil = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$profil) {
        die("Profil bulunamadı.");
    }
} catch (PDOException $ex) {
    die("DB Hatası: " . $ex->getMessage());
}

// Formda gösterilecek değerler (POST başarısızsa kullanıcının yazdığını kaybetmesin)
$form_adsoyad = ($_SERVER['REQUEST_METHOD'] === 'POST') ? ($_POST['adsoyad'] ?? $profil['AdSoyad']) : $profil['AdSoyad'];
$form_eposta  = ($_SERVER['REQUEST_METHOD'] === 'POST') ? ($_POST['eposta'] ?? $profil['Eposta']) : $profil['Eposta'];
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sergici Profili - Art Flow</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;600;700;800&display=swap" rel="stylesheet">

    <style>
        :root{
            --primary:#4f5b72;
            --logoStrip:#5d6d9c;
            --accent:#f6c04f;
            --bg:#f0f0f0;
            --text:#333;
            --card:#edebe1;
            --cardBorder:#d4c7a6;
            --btn:#5d6d9c;
            --btnHover:#4a5980;
            --danger:#b94a48;
            --success:#2d7a46;
            --footer:#0d1a26;
        }

        *{ box-sizing:border-box; }
        body{
            font-family:'Poppins', sans-serif;
            margin:0;
            background:var(--bg);
            color:var(--text);
            min-height:100vh;
            display:flex;
            flex-direction:column;
        }

        /* HEADER */
        header.header{
            height:60px;
            background:var(--primary);
            color:#fff;
            display:flex;
            align-items:center;
            padding:0 20px;
            position:relative;
        }
        header .logo{
            position:absolute;
            left:0; top:0;
            height:100%;
            width:250px;
            background:var(--logoStrip);
            display:flex;
            flex-direction:column;
            justify-content:center;
            align-items:center;
        }
        .logo-text{ font-weight:800; letter-spacing:1px; font-size:22px; line-height:1; }
        .logo-subtext{ font-size:9px; opacity:.75; letter-spacing:1px; margin-top:-2px; }

        nav.sergicidashboard-nav{
            margin-left:270px;
            display:flex;
            gap:18px;
            height:100%;
            align-items:center;
            flex-wrap:wrap;
        }
        .nav-item{
            color:#d8d8d8;
            text-decoration:none;
            font-size:14px;
            padding:10px 10px;
            border-radius:8px;
            transition:.2s;
        }
        .nav-item:hover{ color:#fff; background:rgba(255,255,255,.08); }
        .nav-item.active{
            background:var(--accent);
            color:#222;
            font-weight:600;
        }
        .logout-btn{
            background:#111;
            color:#fff;
            padding:10px 14px;
            border-radius:999px;
        }

        .page-header{
            padding:18px 20px;
            text-align:center;
            font-size:18px;
            font-weight:700;
            color:#444;
        }

        main{
            flex:1;
            display:flex;
            justify-content:center;
            align-items:center;
            padding:20px;
        }

        .profile-box{
            width:95%;
            max-width:520px;
            background:var(--card);
            border:1px solid var(--cardBorder);
            border-radius:10px;
            padding:36px 44px;
            box-shadow:0 4px 10px rgba(0,0,0,.10);
            text-align:center;
        }
        .profile-box h2{
            margin:0 0 22px 0;
            text-transform:uppercase;
            font-size:22px;
            color:#5d4037;
            letter-spacing:.5px;
        }

        .profile-icon{
            width:86px; height:86px;
            border-radius:50%;
            background:#e0e0e0;
            display:flex;
            justify-content:center;
            align-items:center;
            margin:0 auto 22px auto;
            font-size:48px;
        }

        .alert{
            padding:10px 12px;
            border-radius:10px;
            margin:0 0 14px 0;
            font-size:14px;
            text-align:left;
        }
        .alert-success{ background:rgba(45,122,70,.12); color:var(--success); border:1px solid rgba(45,122,70,.30); }
        .alert-error{ background:rgba(185,74,72,.12); color:var(--danger); border:1px solid rgba(185,74,72,.30); }

        .form-row{
            display:flex;
            align-items:center;
            gap:12px;
            margin:12px 0;
        }
        .form-row label{
            width:120px;
            text-align:left;
            font-weight:600;
            color:#5d4037;
            font-size:14px;
        }
        .form-row input{
            flex:1;
            padding:10px 12px;
            border-radius:8px;
            border:1px solid #cfc6ad;
            outline:none;
            font-size:14px;
            background:#fff;
        }
        .form-row input:focus{
            border-color:rgba(93,109,156,.75);
            box-shadow:0 0 0 3px rgba(93,109,156,.15);
        }
        .hint{
            text-align:left;
            font-size:12px;
            opacity:.75;
            margin-top:4px;
        }

        .btn-row{
            display:flex;
            justify-content:center;
            gap:12px;
            margin-top:20px;
            flex-wrap:wrap;
        }
        .btn{
            border:none;
            cursor:pointer;
            border-radius:8px;
            padding:10px 24px;
            font-weight:700;
            font-size:14px;
            transition:.2s;
        }
        .btn-primary{
            background:var(--btn);
            color:#fff;
        }
        .btn-primary:hover{ background:var(--btnHover); }
        .btn-ghost{
            background:transparent;
            color:#222;
            border:1px solid rgba(0,0,0,.18);
        }
        .btn-ghost:hover{
            background:rgba(0,0,0,.04);
        }

        footer{
            background:var(--footer);
            color:#fff;
            padding:10px 20px;
            font-size:12px;
            display:flex;
            align-items:center;
            justify-content:space-between;
            gap:12px;
            flex-wrap:wrap;
        }
        footer a{ color:#fff; text-decoration:none; opacity:.9; }
        .help-icon{
            width:18px;height:18px;border-radius:50%;
            background:#fff;color:var(--footer);
            display:inline-flex;justify-content:center;align-items:center;
            font-weight:800;font-size:10px;
            margin-left:6px;
        }
        .social-icons span{
            margin-left:8px;
            border:1px solid rgba(255,255,255,.7);
            padding:2px 6px;
            border-radius:4px;
            font-size:10px;
            font-weight:700;
        }

        @media (max-width:700px){
            header .logo{ width:200px; }
            nav.sergicidashboard-nav{ margin-left:220px; gap:8px; }
            .form-row{ flex-direction:column; align-items:stretch; }
            .form-row label{ width:auto; }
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
        <a href="sergicidashboard.php" class="nav-item">Dashboard</a>
        <a href="sergicieserlerim.php" class="nav-item">Eserlerim</a>
        <a href="sergiciraporlar.php" class="nav-item">Raporlar</a>
        <a href="sergiciprofilim.php" class="nav-item active">Profilim</a>
        <a href="cikis.php" class="nav-item logout-btn">Çıkış Yap</a>
    </nav>
</header>

<div class="page-header">PROFİLİM</div>

<main>
    <div class="profile-box">
        <h2>PROFİLİM</h2>

        <?php if ($mesaj !== ''): ?>
            <div class="alert <?= $mesaj_tur === 'success' ? 'alert-success' : 'alert-error' ?>">
                <?= e($mesaj) ?>
            </div>
        <?php endif; ?>

        <div class="profile-icon">👤</div>

        <form method="post" action="" id="profilForm" novalidate>
            <div class="form-row">
                <label for="adsoyad">Sergici Adı:</label>
                <input
                    type="text"
                    id="adsoyad"
                    name="adsoyad"
                    value="<?= e($form_adsoyad) ?>"
                    required
                    minlength="2"
                    maxlength="80"
                    placeholder="Ad Soyad"
                >
            </div>
            <div class="hint" id="adHint"></div>

            <div class="form-row">
                <label for="eposta">E-posta:</label>
                <input
                    type="email"
                    id="eposta"
                    name="eposta"
                    value="<?= e($form_eposta) ?>"
                    required
                    maxlength="120"
                    placeholder="isim@domain.com"
                >
            </div>
            <div class="hint" id="mailHint"></div>

            <div class="btn-row">
                <button type="submit" name="guncelle" class="btn btn-primary">Güncelle</button>
                <button type="submit" name="iptal" class="btn btn-ghost">İptal</button>
            </div>
        </form>
    </div>
</main>

<footer>
    <p>@2025 Tüm Hakları Saklıdır</p>
    <div>
        <a href="#">Hakkımızda</a>
        <span class="help-icon">?</span>
    </div>
    <div class="social-icons">
        <span>X</span><span>İ</span><span>f</span><span>▶️</span>
    </div>
</footer>

<script>
(function(){
    const form = document.getElementById('profilForm');
    const ad = document.getElementById('adsoyad');
    const mail = document.getElementById('eposta');
    const adHint = document.getElementById('adHint');
    const mailHint = document.getElementById('mailHint');

    function onlyDigitsOrSpaces(str){
        const s = (str || '').replace(/\s+/g,'');
        return s.length > 0 && /^\d+$/.test(s);
    }

    function validateLive(){
        adHint.textContent = '';
        mailHint.textContent = '';

        if (ad.value.trim() === '') {
            adHint.textContent = 'Kullanıcı adı boş olamaz.';
        } else if (onlyDigitsOrSpaces(ad.value)) {
            adHint.textContent = 'Kullanıcı adı sadece sayı olamaz.';
        }

        if (mail.value.trim() === '') {
            mailHint.textContent = 'E-posta boş olamaz.';
        } else {
            // basit email kontrolü
            const ok = /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(mail.value.trim());
            if (!ok) mailHint.textContent = 'E-posta formatı örn: isim@domain.com olmalı.';
        }
    }

    ad.addEventListener('input', validateLive);
    mail.addEventListener('input', validateLive);

    form.addEventListener('submit', function(e){
        // İptal butonu ile gelirse doğrulama yapma (form post olur, PHP yönlendirir)
        const submitter = e.submitter;
        if (submitter && submitter.name === 'iptal') return;

        validateLive();

        const hasAdErr = adHint.textContent.trim() !== '';
        const hasMailErr = mailHint.textContent.trim() !== '';

        if (hasAdErr || hasMailErr) {
            e.preventDefault();
        }
    });

    validateLive();
})();
</script>

</body>
</html>
