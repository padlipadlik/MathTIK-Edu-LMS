# MathTIK Edu LMS

Learning Management System (LMS) modern khusus Sekolah Menengah Atas (SMA) dengan pendekatan **Mobile-First**, dibangun menggunakan **Pure PHP Native (PHP 7.4 / 8.x)**, arsitektur MVC ringan, **MySQL/MariaDB (PDO Prepared Statements)**, serta frontend **HTML5 + Vanilla CSS (Glassmorphism, Dark/Light Mode, Bottom Nav) + Vanilla JS**.

## Struktur Direktori

```text
MATHTIK EDU LMS/
├── .htaccess                  # Rewrite root ke public/
├── README.md
├── app/
│   ├── Controllers/
│   │   ├── HomeController.php
│   │   └── InstallController.php
│   ├── Core/
│   │   ├── App.php            # Bootstrap, PSR-4 Autoloader & Middleware aliases
│   │   ├── Auth.php           # Multi-Role RBAC (admin, guru, wali_kelas, siswa)
│   │   ├── Controller.php     # Base Controller (view, json, redirect)
│   │   ├── Database.php       # PDO Singleton + Prepared Statements & Transactions
│   │   ├── Model.php          # Base Model
│   │   ├── Router.php         # Lightweight MVC Router (groups, params, middleware)
│   │   └── Session.php        # Hardened Session, Flash Data & CSRF Token
│   ├── Helpers/
│   │   └── functions.php      # Global helpers: e(), base_path(), base_url(), app_config()
│   ├── Models/                # Domain models
│   └── Views/
│       ├── home/index.php
│       ├── install/index.php
│       └── layouts/main.php
├── config/
│   ├── app.php                # Konfigurasi aplikasi, session, upload, AI
│   └── database.example.php   # Template koneksi database
├── database/
│   └── schema.sql             # 18 tabel berelasi penuh + dummy data seeder awal
├── public/
│   ├── .htaccess              # Front controller rewrite
│   ├── index.php              # Entry point aplikasi
│   └── assets/
│       ├── css/app.css        # Mobile-First Glassmorphism & Dark/Light mode
│       ├── js/app.js          # Vanilla JS theme switcher
│       └── uploads/
├── routes/
│   └── web.php                # Definisi route aplikasi
└── storage/
    ├── cache/
    └── logs/
```

## Menjalankan Secara Lokal

1. Jalankan server lokal PHP dengan document root di `public/`:
   ```bash
   php -S localhost:8000 -t public
   ```
2. Buka `http://localhost:8000/install` untuk menjalankan wizard instalasi database dan pembuatan akun Admin awal.
