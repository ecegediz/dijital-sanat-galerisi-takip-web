<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sergici Profili - Art Flow</title>
    <link rel="stylesheet" href="style.css">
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

        /* --- HEADER / Üst Menü --- */
        header {
            display: flex;
            align-items: center;
            background-color: #0d1a26; /* Koyu Mavi/Siyah menü arkaplanı */
            color: white;
            padding: 0 20px;
            height: 60px;
            position: relative;
        }

        .logo-section {
            background-color: #5d6d9c; /* Sol Logo Şeridi Rengi */
            height: 100%;
            width: 250px;
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
            position: absolute;
            left: 0;
            top: 0;
        }

        .logo {
            font-size: 24px;
            font-weight: 800;
            color: white;
            letter-spacing: 1px;
            line-height: 1;
        }

        .subtitle {
            font-size: 8px;
            font-weight: 300;
            letter-spacing: 1px;
            opacity: 0.7;
            margin-top: -3px;
        }

        .main-nav {
            display: flex;
            gap: 20px;
            flex-grow: 1;
            justify-content: flex-start;
            margin-left: 270px; /* Logo şeridi genişliği + boşluk */
            height: 100%;
        }

            .main-nav a {
                color: #ccc;
                text-decoration: none;
                font-size: 14px;
                padding: 0 5px;
                display: flex;
                align-items: center;
                transition: color 0.3s, border-bottom 0.3s;
            }

                .main-nav a.active {
                    color: white;
                    background-color: #3f51b5; /* Aktif menü öğesi arkaplanı */
                    border-bottom: 3px solid #f6c04f; /* Sarı alt çizgi */
                    font-weight: 600;
                }

                .main-nav a:hover:not(.active) {
                    color: white;
                }

        /* --- SAYFA BAŞLIĞI (Üst sol taraftaki metin) --- */
        .page-title-left {
            position: absolute;
            top: 20px;
            left: 20px;
            font-size: 18px;
            font-weight: 600;
            color: #444;
        }

        /* --- ANA İÇERİK --- */
        main {
            flex-grow: 1;
            padding: 40px 20px;
            display: flex;
            justify-content: center;
            align-items: center;
        }

        .profile-box {
            background-color: #edebe1; /* Bej/Açık Kahve arkaplan */
            border: 1px solid #d4c7a6;
            border-radius: 8px;
            padding: 40px 50px;
            width: 90%;
            max-width: 450px;
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.1);
            text-align: center;
        }

            .profile-box h2 {
                color: #5d4037; /* Koyu Kahve başlık rengi */
                font-size: 22px;
                font-weight: 600;
                margin-bottom: 30px;
                text-transform: uppercase;
            }

        .profile-icon {
            font-size: 70px;
            color: #0d1a26; /* Koyu ikon rengi */
            margin-bottom: 25px;
            /* Placeholder: İkon fontu yerine bir SVG/Font Awesome ikonu kullanılamayacağından,
               burada basit bir yuvarlak ve ikon şeklini taklit ediyoruz. */
            display: inline-block;
            background: #e0e0e0;
            border-radius: 50%;
            width: 80px;
            height: 80px;
            line-height: 80px;
        }

            .profile-icon::before {
                /* Kullanıcı ikonu (Placeholder) */
                content: '👤';
                font-size: 50px;
                line-height: 80px;
                display: block;
            }

        .info-group {
            display: flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 15px;
            font-size: 15px;
            color: #333;
        }

            .info-group label {
                width: 120px; /* Label'ların sabit genişliği */
                text-align: left;
                font-weight: 600;
                color: #5d4037;
            }

            .info-group span {
                flex-grow: 1;
                text-align: left;
                font-weight: 400;
            }

        /* Güncelle Butonu */
        .update-button {
            background-color: #5d6d9c; /* Mavi/Gri düğme rengi */
            color: white;
            border: none;
            padding: 10px 40px;
            font-size: 14px;
            font-weight: 600;
            border-radius: 4px;
            cursor: pointer;
            margin-top: 25px;
            transition: background-color 0.3s;
        }

            .update-button:hover {
                background-color: #4a5980;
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
        }

            footer p {
                margin: 0;
            }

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
            /* İkonların temsili şekli */
            .social-icons span:nth-child(1) {
                content: 'X';
            }

            .social-icons span:nth-child(2) {
                content: 'İ';
            }

            .social-icons span:nth-child(3) {
                content: 'f';
            }

            .social-icons span:nth-child(4) {
                content: '▶';
            }

        /* Dahili CSS Bitişi */
        /* =========================
   GALERICI MENÜ (NAVBAR) - TEK BLOK
   style.css EN ALTINA EKLE
   ========================= */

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

/* Sol logo alanı */
header.navbar .logo{
  display: flex;
  flex-direction: column;
  line-height: 1.1;
}

header.navbar .logo .art-flow-logo{
  display:flex;
  gap: 10px;
  align-items: baseline;
}

header.navbar .logo .art-text,
header.navbar .logo .flow-text{
  color:#fff;
  font-weight: 800;
  letter-spacing: 2px;
  font-size: 22px;
}

header.navbar .logo .slogan{
  margin-top: 2px;
  color: rgba(255,255,255,.75);
  font-size: 12px;
  letter-spacing: 1px;
}

/* Sağ menü */
header.navbar .nav-links{
  display:flex;
  align-items:center;
  gap: 28px;
  flex-wrap: wrap;
}

/* Linkler */
header.navbar .nav-links a{
  color:#fff;
  text-decoration:none;
  font-weight:600;
  font-size:14px;
  padding: 10px 10px;
  border-radius: 10px;
  transition: background .15s ease, opacity .15s ease;
}

header.navbar .nav-links a:hover{
  background: rgba(255,255,255,.08);
  opacity: .95;
}

/* Aktif sayfa */
header.navbar .nav-links a.active{
  position: relative;
}

header.navbar .nav-links a.active::after{
  content:"";
  position:absolute;
  left: 10px;
  right: 10px;
  bottom: -8px;
  height: 3px;
  border-radius: 6px;
  background: #F8D8A0;
}

/* Çıkış Yap butonu:
   - eğer a tag'ine class vermediysen bile çalışsın diye href ile yakalıyor
*/
header.navbar .nav-links a.logout-btn,
header.navbar .nav-links a[href="cikis.php"]{
  background:#000;
  padding: 10px 18px;
  border-radius: 999px;
}

header.navbar .nav-links a.logout-btn:hover,
header.navbar .nav-links a[href="cikis.php"]:hover{
  background: rgba(0,0,0,.85);
  opacity: 1;
}

/* Responsive */
@media (max-width: 900px){
  header.navbar{
    padding: 10px 18px;
    flex-direction: column;
    align-items: flex-start;
    gap: 10px;
  }
  header.navbar .nav-links{
    gap: 14px;
  }
  header.navbar .nav-links a.active::after{
    bottom: -6px;
  }
}

    </style>
</head>
<body>
    <div class="page-title-left">Sergici Profili</div>

    <header>
        <div class="logo-section">
            <div class="logo">ART FLOW</div>
            <div class="subtitle">DİJİTAL SANAT GALERİSİ</div>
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

    <main>
        <div class="profile-box">
            <h2>PROFİLİM</h2>

            <div class="profile-icon"></div>

            <div class="info-group">
                <label>Kullanıcı Adı:</label>
                <span>Ali Yılmaz</span>
            </div>

            <div class="info-group">
                <label>E-posta:</label>
                <span>Aliyilmz@gmail.com</span>
            </div>

            <button class="update-button">Güncelle</button>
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
</body>
</html>