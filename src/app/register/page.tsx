'use client';

import React, { useState } from 'react';
import Link from 'next/link';
import { useRouter } from 'next/navigation';
import { UserPlus } from 'lucide-react';
import { createClient } from '@/lib/supabase/client';
import { isSupabaseConfigured } from '@/lib/supabase/config';

export default function RegisterPage() {
  const router = useRouter();
  const [fullName, setFullName] = useState('');
  const [username, setUsername] = useState('');
  const [email, setEmail] = useState('');
  const [role, setRole] = useState<'siswa' | 'guru' | 'wali_kelas'>('siswa');
  const [password, setPassword] = useState('');
  const [error, setError] = useState<string | null>(null);
  const [success, setSuccess] = useState<string | null>(null);
  const [loading, setLoading] = useState(false);

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    setError(null);
    setSuccess(null);

    if (!isSupabaseConfigured()) {
      setError('Konfigurasi Supabase di .env.local belum diisi.');
      return;
    }

    setLoading(true);
    const supabase = createClient();
    const { data, error: signErr } = await supabase.auth.signUp({
      email,
      password,
      options: {
        data: {
          full_name: fullName,
          username,
          role,
        },
      },
    });
    setLoading(false);

    if (signErr) {
      setError(signErr.message);
      return;
    }

    if (data.session) {
      router.push('/');
      router.refresh();
      return;
    }

    setSuccess('Registrasi berhasil! Cek email Anda untuk verifikasi atau login jika konfirmasi email dinonaktifkan.');
  };

  return (
    <main className="min-h-screen flex items-center justify-center p-4">
      <section className="glass-panel w-full max-w-md rounded-3xl p-6 sm:p-7 space-y-5 shadow-xl">
        <div>
          <span className="font-extrabold text-indigo-500 text-sm">MathTIK Edu LMS</span>
          <h1 className="text-xl font-extrabold mt-1">Registrasi Akun Baru</h1>
          <p className="text-xs text-slate-500 dark:text-slate-400">
            Profil otomatis dibuat di tabel <code>profiles</code> via trigger Supabase.
          </p>
        </div>

        {error && (
          <div className="p-3 rounded-xl bg-red-500/15 border border-red-500/30 text-red-500 text-xs font-semibold">
            {error}
          </div>
        )}
        {success && (
          <div className="p-3 rounded-xl bg-emerald-500/15 border border-emerald-500/30 text-emerald-600 dark:text-emerald-300 text-xs font-semibold">
            {success}
          </div>
        )}

        <form onSubmit={handleSubmit} className="space-y-3">
          <label className="block space-y-1 text-xs font-bold">
            <span>Nama Lengkap</span>
            <input
              type="text"
              value={fullName}
              onChange={(e) => setFullName(e.target.value)}
              placeholder="Dewi Lestari"
              required
              className="w-full px-3.5 py-2.5 rounded-xl border border-slate-400/30 bg-white/70 dark:bg-slate-900/70 text-sm"
            />
          </label>
          <label className="block space-y-1 text-xs font-bold">
            <span>Username</span>
            <input
              type="text"
              value={username}
              onChange={(e) => setUsername(e.target.value)}
              placeholder="dewi_rpl1"
              required
              className="w-full px-3.5 py-2.5 rounded-xl border border-slate-400/30 bg-white/70 dark:bg-slate-900/70 text-sm"
            />
          </label>
          <label className="block space-y-1 text-xs font-bold">
            <span>Email</span>
            <input
              type="email"
              value={email}
              onChange={(e) => setEmail(e.target.value)}
              placeholder="dewi@siswa.mathtik.sch.id"
              required
              className="w-full px-3.5 py-2.5 rounded-xl border border-slate-400/30 bg-white/70 dark:bg-slate-900/70 text-sm"
            />
          </label>
          <label className="block space-y-1 text-xs font-bold">
            <span>Peran</span>
            <select
              value={role}
              onChange={(e) => setRole(e.target.value as 'siswa' | 'guru' | 'wali_kelas')}
              className="w-full px-3.5 py-2.5 rounded-xl border border-slate-400/30 bg-white/70 dark:bg-slate-900/70 text-sm"
            >
              <option value="siswa">Siswa</option>
              <option value="guru">Guru Mata Pelajaran</option>
              <option value="wali_kelas">Wali Kelas</option>
            </select>
          </label>
          <label className="block space-y-1 text-xs font-bold">
            <span>Password (min. 6 karakter)</span>
            <input
              type="password"
              minLength={6}
              value={password}
              onChange={(e) => setPassword(e.target.value)}
              required
              className="w-full px-3.5 py-2.5 rounded-xl border border-slate-400/30 bg-white/70 dark:bg-slate-900/70 text-sm"
            />
          </label>

          <button
            type="submit"
            disabled={loading}
            className="w-full py-2.5 rounded-xl bg-gradient-to-r from-indigo-500 to-violet-500 text-white font-bold text-sm flex items-center justify-center gap-2 shadow-lg shadow-indigo-500/30"
          >
            <UserPlus className="w-4 h-4" />
            {loading ? 'Mendaftarkan...' : 'Daftar Sekarang'}
          </button>
        </form>

        <p className="text-center text-xs text-slate-500 dark:text-slate-400">
          Sudah punya akun?{' '}
          <Link href="/login" className="font-bold text-indigo-500 hover:underline">
            Login di sini
          </Link>
        </p>
      </section>
    </main>
  );
}
