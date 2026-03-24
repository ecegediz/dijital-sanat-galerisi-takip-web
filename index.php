<?php
// Veritabanına bağlan (PDO)
require_once __DIR__ . '/config.php';

// Örnek: adminler tablosundan kayıt sayısını alalım (bağlantı testi)
$admin_sayisi = 0;
$stmt = $pdo->query("SELECT COUNT(*) FROM adminler");
$admin_sayisi = (int)$stmt->fetchColumn();

/* ✅ Güvenli yazdırma */
function e($str) {
    return htmlspecialchars($str ?? '', ENT_QUOTES, 'UTF-8');
}

/* ✅ Bize Ulaşın formu kaydetme */
$form_mesaj = '';
$form_mesaj_tur = ''; // success | error

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $adsoyad = trim($_POST['adsoyad'] ?? '');
    $eposta  = trim($_POST['eposta'] ?? '');
    $mesaj   = trim($_POST['mesaj'] ?? '');

    if ($adsoyad === '' || $eposta === '' || $mesaj === '') {
        $form_mesaj = 'Lütfen tüm alanları doldurun.';
        $form_mesaj_tur = 'error';
    } elseif (!filter_var($eposta, FILTER_VALIDATE_EMAIL)) {
        $form_mesaj = 'Geçerli bir e-posta girin.';
        $form_mesaj_tur = 'error';
    } else {
        try {
            $ins = $pdo->prepare("
                INSERT INTO iletisimmesajlari (AdSoyad, Eposta, Mesaj, KayitTarihi)
                VALUES (:adsoyad, :eposta, :mesaj, NOW())
            ");
            $ins->execute([
                ':adsoyad' => $adsoyad,
                ':eposta'  => $eposta,
                ':mesaj'   => $mesaj,
            ]);

            $form_mesaj = 'Mesajınız başarıyla gönderildi.';
            $form_mesaj_tur = 'success';

            // formu temizle
            $adsoyad = $eposta = $mesaj = '';
        } catch (PDOException $ex) {
            $form_mesaj = 'Kayıt sırasında hata oluştu: ' . $ex->getMessage();
            $form_mesaj_tur = 'error';
        }
    }
}
?>

<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Art Flow - Sanat Galerisi</title>
    <link rel="stylesheet" href="style.css">

    <!-- Font Awesome varsa kullanmak için (ikonlar için) -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

    <!-- 🔽 SADECE BU BLOĞU EKLİYORSUN 🔽 -->
    <style>
        :root {
            --primary-color: #2f3b52;
            --text-color: #333;
            --muted-text: #666;
            --bg-light: #f5f5f5;
            --white: #ffffff;
        }

        /* GENEL */
        * { box-sizing: border-box; margin: 0; padding: 0; }

        body {
            font-family: Arial, Helvetica, sans-serif;
            background-color: var(--bg-light);
            color: var(--text-color);
            line-height: 1.5;
            padding-top: 80px; /* sabit header için */
        }

        a { text-decoration: none; color: inherit; }

        .container {
            width: 90%;
            max-width: 1200px;
            margin: 0 auto;
        }

        /* ====== ANASAYFA HEADER / MENÜ ====== */
        header {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            background-color: var(--primary-color);
            z-index: 999;
            box-shadow: 0 2px 5px rgba(0,0,0,0.25);
        }

        header .container {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 12px 0;
        }

        header .logo h1 { font-size: 22px; color: var(--white); margin-bottom: 2px; }
        header .logo p { font-size: 12px; letter-spacing: 0.08em; color: #d0d6e0; }

        header nav ul {
            list-style: none;
            display: flex;
            align-items: center;
            gap: 12px;
        }

        header nav ul li a {
            padding: 8px 18px;
            border-radius: 20px;
            color: var(--white);
            font-size: 14px;
            font-weight: 500;
            transition: background-color 0.2s ease, color 0.2s ease;
        }

        header nav ul li a:hover { background-color: rgba(255,255,255,0.15); }
        header nav ul li a.active { background-color: var(--white); color: var(--primary-color); }

        /* ====== HERO BÖLÜMÜ ====== */
        .hero {
            background-color: var(--white);
            padding: 60px 0 40px;
            text-align: center;
        }

        .hero h2 { font-size: 32px; margin-bottom: 10px; color: var(--text-color); }
        .hero p  { font-size: 15px; color: var(--muted-text); margin-bottom: 30px; }

        .gallery-preview {
            display: flex;
            justify-content: center;
            flex-wrap: wrap;
            gap: 30px;
        }

        .gallery-preview img {
            width: 260px;
            height: 380px;
            object-fit: cover;
            border-radius: 14px;
            box-shadow: 0 10px 25px rgba(0,0,0,0.18);
            background-color: var(--white);
        }

        /* ====== HİZMETLER ====== */
        .services {
            padding: 40px 0 55px;
            background-color: var(--bg-light);
            text-align: center;
        }

        .services h3 { font-size: 22px; margin-bottom: 25px; }

        .services-items-wrapper {
            display: flex;
            justify-content: center;
            flex-wrap: wrap;
            gap: 24px;
        }

        .service-item {
            background-color: var(--white);
            min-width: 190px;
            padding: 18px 26px;
            border-radius: 12px;
            box-shadow: 0 6px 15px rgba(0,0,0,0.10);
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 8px;
        }

        .service-item i { font-size: 26px; color: var(--primary-color); }
        .service-item span { font-size: 14px; font-weight: 500; }

        /* ====== İLETİŞİM FORMU ====== */
        .contact-section {
            padding: 40px 0 55px;
            background-color: var(--white);
        }

        .contact-form {
            max-width: 500px;
            margin: 0 auto;
            background-color: #f7f7f7;
            padding: 25px 30px;
            border-radius: 12px;
            box-shadow: 0 8px 20px rgba(0,0,0,0.10);
        }

        .contact-form h3 {
            font-size: 20px;
            margin-bottom: 18px;
            text-align: center;
        }

        .contact-form form {
            display: flex;
            flex-direction: column;
            gap: 12px;
        }

        .contact-form input,
        .contact-form textarea {
            border: 1px solid #ccc;
            border-radius: 6px;
            padding: 10px 12px;
            font-size: 14px;
            font-family: inherit;
            resize: vertical;
        }

        .contact-form textarea { min-height: 120px; }

        .contact-form button {
            margin-top: 4px;
            padding: 10px 0;
            background-color: var(--primary-color);
            color: var(--white);
            border: none;
            border-radius: 20px;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            transition: background-color 0.2s ease;
        }

        .contact-form button:hover { background-color: #263146; }

        /* ✅ küçük mesaj kutusu */
        .form-alert { padding: 10px 12px; border-radius: 8px; font-size: 14px; margin-bottom: 12px; }
        .form-alert.success { background:#e1f6e8; border:1px solid #b5e2c1; color:#1f7a3a; }
        .form-alert.error   { background:#fde2e2; border:1px solid #f5b6b6; color:#b33939; }

        /* ====== FOOTER ====== */
        footer {
            background-color: var(--primary-color);
            color: var(--white);
            padding: 12px 0;
            margin-top: auto;
        }

        footer .container {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            font-size: 13px;
        }

        .footer-links { display: flex; align-items: center; gap: 18px; }

        .footer-links a { font-size: 13px; color: var(--white); }
        .footer-links a:hover { text-decoration: underline; }

        .social-icons { display: flex; align-items: center; gap: 8px; }

        .social-icon {
            width: 26px;
            height: 26px;
            border-radius: 50%;
            border: 1px solid var(--white);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 13px;
        }

        /* ====== MOBILE ====== */
        @media (max-width: 768px) {
            header .container { flex-direction: column; align-items: flex-start; gap: 8px; }
            header nav ul { flex-wrap: wrap; justify-content: flex-start; }
            body { padding-top: 100px; }
            .gallery-preview img { width: 220px; height: 320px; }
            footer .container { flex-direction: column; align-items: flex-start; }
        }
    </style>
    <!-- 🔼 SADECE BU BLOĞU EKLİYORSUN 🔼 -->
</head>
<body>
<header>
    <div class="container">
        <div class="logo">
            <h1>ART FLOW - Anasayfa</h1>
            <p>DIGITAL SANAT GALERİSİ</p>
        </div>
        <nav>
            <ul>
                <li><a href="#" class="active">Ana Sayfa</a></li>
                <li><a href="#">Hizmetlerimiz</a></li>
                <li><a href="#">Bize Ulaşın</a></li>
                <li><a href="giris.php">Giriş yap</a></li>
            </ul>
        </nav>
    </div>
</header>

<main>
    <section class="hero">
        <div class="container">
            <h2>Sanatın Büyülü Dünyasına Hoş Geldiniz!</h2>
            <p>Profesyonel sanat galerisi yönetim sistemi ile sergilerinizi kolayca planlayın</p>
            <div class="gallery-preview">
                <img src="klasikdönem.jpeg" alt="Klasik Portre">
                <img src="kadınportresi.jpg" alt="Dönem Kostümü">
                <img src="klasikgüzel.jpg" alt="Grup Tablosu">
            </div>

            <p style="margin-top: 20px; font-size: 14px;">
                Sistemde kayıtlı admin sayısı: <strong><?= $admin_sayisi ?></strong>
            </p>
        </div>
    </section>

    <section class="services">
        <div class="container">
            <h3>HİZMETLERİMİZ</h3>

            <div class="services-items-wrapper">
                <div class="service-item">
                    <i class="icon-gallery fas fa-hand-pointer"></i>
                    <span>Kolay Sergi Planlama</span>
                </div>

                <div class="service-item">
                    <i class="icon-price fas fa-dollar-sign"></i>
                    <span>Fiyatlandırma</span>
                </div>

                <div class="service-item">
                    <i class="icon-sales fas fa-receipt"></i>
                    <span>Eser & Satış Takibi</span>
                </div>
            </div>
        </div>
    </section>

    <section class="contact-section">
        <div class="container">
            <div class="contact-form">
                <h3>BİZE ULAŞIN</h3>

                <?php if ($form_mesaj !== ''): ?>
                    <div class="form-alert <?= $form_mesaj_tur === 'success' ? 'success' : 'error' ?>">
                        <?= e($form_mesaj) ?>
                    </div>
                <?php endif; ?>

                <form action="" method="post">
                    <input type="text" name="adsoyad" placeholder="Ad-Soyad:" required value="<?= e($adsoyad ?? '') ?>">
                    <input type="email" name="eposta" placeholder="E-posta:" required value="<?= e($eposta ?? '') ?>">
                    <textarea name="mesaj" placeholder="Mesaj:" required><?= e($mesaj ?? '') ?></textarea>
                    <button type="submit">GÖNDER</button>
                </form>
            </div>
        </div>
    </section>
</main>

<footer>
    <div class="container">
        <p>©<?= date('Y') ?> Tüm Hakları Saklıdır</p>
        <div class="footer-links">
            <a href="#">Hakkımızda</a>
            <div class="social-icons">
                <a href="#" class="social-icon">X</a>
                <a href="#" class="social-icon">f</a>
                <a href="#" class="social-icon">▶</a>
            </div>
        </div>
    </div>
</footer>
</body>
</html>
