'use client';

import React, { useState } from 'react';
import Link from 'next/link';
import { useRouter } from 'next/navigation';
import { LogIn, Moon, Sun } from 'lucide-react';
import { createClient } from '@/lib/supabase/client';
import { isSupabaseConfigured } from '@/lib/supabase/config';
import { useTheme } from '@/components/ThemeProvider';

export default function LoginPage() {
  const router = useRouter();
  const { theme, toggleTheme } = useTheme();
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [error, setError] = useState<string | null>(null);
  const [loading, setLoading] = useState(false);

  const configured = isSupabaseConfigured();

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    setError(null);

    if (!configured) {
      setError('Konfigurasi Supabase di .env.local belum diisi.');
      return;
    }

    setLoading(true);
    const supabase = createClient();
    const { error: authErr } = await supabase.auth.signInWithPassword({ email, password });
    setLoading(false);

    if (authErr) {
      setError(authErr.message);
      return;
    }

    router.push('/');
    router.refresh();
  };

  return (
    <main className="min-h-screen flex items-center justify-center p-4">
      <section className="glass-panel w-full max-w-md rounded-3xl p-6 sm:p-7 space-y-5 shadow-xl">
        <div className="flex items-center justify-between">
          <span className="font-extrabold text-indigo-500 text-lg">√x MathTIK Edu LMS</span>
          <button
            type="button"
            onClick={toggleTheme}
            className="w-9 h-9 rounded-xl glass-panel flex items-center justify-center"
            aria-label="Ganti Tema"
          >
            {theme === 'dark' ? <Sun className="w-4 h-4 text-amber-400" /> : <Moon className="w-4 h-4 text-indigo-500" />}
          </button>
        </div>

        <div>
          <h1 className="text-xl font-extrabold">Masuk ke Akun Anda</h1>
          <p className="text-xs sm:text-sm text-slate-500 dark:text-slate-400 mt-1">
            Autentikasi aman berbasis Supabase Auth &amp; Multi-Role RBAC.
          </p>
        </div>

        {!configured && (
          <div className="p-3 rounded-xl bg-amber-500/15 border border-amber-500/30 text-amber-600 dark:text-amber-300 text-xs font-medium">
            <strong>Setup Dibutuhkan:</strong> Isi <code>NEXT_PUBLIC_SUPABASE_URL</code> dan{' '}
            <code>NEXT_PUBLIC_SUPABASE_ANON_KEY</code> pada file <code>.env.local</code>, lalu restart{' '}
            <code>npm run dev</code>.
          </div>
        )}

        {error && (
          <div className="p-3 rounded-xl bg-red-500/15 border border-red-500/30 text-red-500 text-xs font-semibold">
            {error}
          </div>
        )}

        <form onSubmit={handleSubmit} className="space-y-3.5">
          <label className="block space-y-1 text-xs font-bold">
            <span>Email Sekolah</span>
            <input
              type="email"
              value={email}
              onChange={(e) => setEmail(e.target.value)}
              placeholder="nama@mathtik.sch.id"
              required
              className="w-full px-3.5 py-2.5 rounded-xl border border-slate-400/30 bg-white/70 dark:bg-slate-900/70 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500"
            />
          </label>

          <label className="block space-y-1 text-xs font-bold">
            <span>Password</span>
            <input
              type="password"
              value={password}
              onChange={(e) => setPassword(e.target.value)}
              placeholder="Masukkan password"
              required
              className="w-full px-3.5 py-2.5 rounded-xl border border-slate-400/30 bg-white/70 dark:bg-slate-900/70 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500"
            />
          </label>

          <button
            type="submit"
            disabled={loading}
            className="w-full py-2.5 rounded-xl bg-gradient-to-r from-indigo-500 to-violet-500 text-white font-bold text-sm flex items-center justify-center gap-2 shadow-lg shadow-indigo-500/30 hover:brightness-105 transition disabled:opacity-60"
          >
            <LogIn className="w-4 h-4" />
            {loading ? 'Memproses...' : 'Masuk Sekarang'}
          </button>
        </form>

        <p className="text-center text-xs text-slate-500 dark:text-slate-400">
          Belum punya akun?{' '}
          <Link href="/register" className="font-bold text-indigo-500 hover:underline">
            Daftar Akun Baru
          </Link>
        </p>
      </section>
    </main>
  );
}
