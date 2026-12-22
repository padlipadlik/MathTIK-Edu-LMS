# MathTIK Edu LMS (Next.js App Router + Supabase + Tailwind CSS)

Platform Learning Management System (LMS) modern berpendekatan **Mobile-First**, **Glassmorphism**, dan **Dark/Light Mode** berbasis **Next.js 14 (App Router)**, **Tailwind CSS**, dan **Supabase (PostgreSQL + Auth + Row Level Security)**.

## Fitur Utama
- **Autentikasi & Multi-Role RBAC** (`/login`, `/register`, `profiles`, `middleware.ts`): Admin, Guru, Wali Kelas, dan Siswa dengan Row Level Security (RLS).
- **Dashboard Mobile-First** (`/`): Header ringkas, Quick Actions 4 kolom, Tugas Aktif, Materi Terbaru, Leaderboard mini, serta Sticky Bottom Bar (mobile) yang bertransformasi menjadi Sidebar (desktop).
- **Akademik CRUD** (`/akademik`): Kelola materi, buat tugas, pengumpulan tugas siswa (+XP), dan penilaian guru.
- **Ujian Online CBT** (`/cbt`, `/cbt/[id]`, `/api/cbt/submit`): Timer server-side tahan reload browser, navigasi nomor soal 1–50+, tombol ragu-ragu, konfirmasi submit, auto-grading 0–100, serta reward XP & badge otomatis.
- **Gamifikasi & Leaderboard** (`/gamification`): Progress bar level (`floor(sqrt(xp / 100)) + 1`), koleksi lencana terbuka/terkunci (*grayscale*), serta peringkat Top 10 Sekolah & Per-Kelas.
- **Forum Diskusi Komunitas** (`/forum`, `/forum/[id]`): Filter kategori, balasan bertingkat (*nested replies*), badge **Guru/Admin**, inline reply tanpa reload, dan anti duplicate-like via RPC `toggle_forum_like`.
- **EduBot AI** (`/edubot`, `/api/ai/ask`, `/api/ai/generate-quiz`): Asisten belajar vokasi dengan syntax highlighting + Copy Code dan Generator Soal CBT untuk Guru/Admin.
- **Jurnal PKL & Panel Admin** (`/pkl`, `/admin`): Catatan & persetujuan PKL, kelola kelas, mapel, dan peran pengguna.

## Langkah Menjalankan Secara Lokal
1. Pasang Node.js LTS (`>= 18.x`).
2. Buat project baru di [Supabase](https://supabase.com), lalu jalankan seluruh isi `supabase_schema.sql` pada menu **SQL Editor**.
3. Isi `.env.local`:
   ```env
   NEXT_PUBLIC_SUPABASE_URL=https://YOUR_PROJECT_ID.supabase.co
   NEXT_PUBLIC_SUPABASE_ANON_KEY=YOUR_SUPABASE_ANON_KEY
   ```
4. Instal dependensi dan jalankan server pengembangan:
   ```bash
   npm install
   npm run dev
   ```
5. Buka `http://localhost:3000` di browser.

## Deploy ke Vercel
Push repository ke GitHub/GitLab/Bitbucket, import di Vercel, tambahkan environment variables `NEXT_PUBLIC_SUPABASE_URL` dan `NEXT_PUBLIC_SUPABASE_ANON_KEY` (serta opsional `AI_PROVIDER`, `AI_API_KEY`), lalu klik **Deploy**.
