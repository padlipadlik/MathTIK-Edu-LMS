import Link from 'next/link';
import { BookOpen, Bot, ClipboardCheck, Clock, MessageSquare, Trophy, Zap } from 'lucide-react';
import { AppShell } from '@/components/AppShell';
import { getCurrentProfile } from '@/lib/auth';
import { createClient } from '@/lib/supabase/server';
import { isSupabaseConfigured } from '@/lib/supabase/config';

export default async function HomePage() {
  const profile = await getCurrentProfile();
  const configured = isSupabaseConfigured();

  let assignments: any[] = [];
  let materials: any[] = [];
  let topStudents: any[] = [];

  if (configured) {
    const supabase = createClient();
    const [aRes, mRes, lRes] = await Promise.all([
      supabase
        .from('assignments')
        .select('id, title, due_date, max_score, subjects(code, name)')
        .order('due_date', { ascending: true })
        .limit(4),
      supabase
        .from('materials')
        .select('id, title, description, views_count, subjects(code, name)')
        .order('created_at', { ascending: false })
        .limit(4),
      supabase
        .from('profiles')
        .select('id, full_name, level, xp')
        .eq('role', 'siswa')
        .order('xp', { ascending: false })
        .limit(5),
    ]);
    assignments = aRes.data ?? [];
    materials = mRes.data ?? [];
    topStudents = lRes.data ?? [];
  }

  return (
    <AppShell profile={profile}>
      {!configured && (
        <div className="mb-4 p-4 rounded-2xl bg-amber-500/15 border border-amber-500/30 text-sm">
          <strong>Supabase Belum Dikonfigurasi:</strong> Masukkan <code>NEXT_PUBLIC_SUPABASE_URL</code> dan{' '}
          <code>NEXT_PUBLIC_SUPABASE_ANON_KEY</code> pada <code>.env.local</code> lalu jalankan{' '}
          <code>supabase_schema.sql</code> di SQL Editor Supabase.
        </div>
      )}

      {/* Hero Card */}
      <section className="glass-panel rounded-3xl p-5 sm:p-6 mb-5">
        <span className="inline-flex items-center gap-1.5 text-xs font-bold px-3 py-1 rounded-full bg-indigo-500/15 text-indigo-500 mb-2">
          Next.js App Router + Supabase
        </span>
        <h1 className="text-xl sm:text-2xl font-extrabold tracking-tight">
          Selamat Datang di MathTIK Edu LMS
        </h1>
        <p className="text-sm text-slate-500 dark:text-slate-400 mt-1">
          Akses materi ajar, tugas terstruktur, ujian CBT otomatis, jurnal PKL, forum diskusi, dan asisten belajar EduBot AI.
        </p>
      </section>

      {/* 4-Column Quick Actions */}
      <section aria-label="Menu Cepat" className="grid grid-cols-4 gap-2.5 sm:gap-4 mb-6">
        <Link
          href="/akademik"
          className="glass-panel rounded-2xl p-3 flex flex-col items-center gap-2 text-center hover:-translate-y-0.5 active:scale-95 transition"
        >
          <span className="w-11 h-11 rounded-xl bg-indigo-500/15 text-indigo-500 flex items-center justify-center">
            <BookOpen className="w-5 h-5" />
          </span>
          <span className="text-xs font-bold">Materi &amp; Tugas</span>
        </Link>

        <Link
          href="/cbt"
          className="glass-panel rounded-2xl p-3 flex flex-col items-center gap-2 text-center hover:-translate-y-0.5 active:scale-95 transition"
        >
          <span className="w-11 h-11 rounded-xl bg-emerald-500/15 text-emerald-500 flex items-center justify-center">
            <ClipboardCheck className="w-5 h-5" />
          </span>
          <span className="text-xs font-bold">Ujian CBT</span>
        </Link>

        <Link
          href="/edubot"
          className="glass-panel rounded-2xl p-3 flex flex-col items-center gap-2 text-center hover:-translate-y-0.5 active:scale-95 transition"
        >
          <span className="w-11 h-11 rounded-xl bg-amber-500/15 text-amber-500 flex items-center justify-center">
            <Bot className="w-5 h-5" />
          </span>
          <span className="text-xs font-bold">EduBot AI</span>
        </Link>

        <Link
          href="/forum"
          className="glass-panel rounded-2xl p-3 flex flex-col items-center gap-2 text-center hover:-translate-y-0.5 active:scale-95 transition"
        >
          <span className="w-11 h-11 rounded-xl bg-sky-500/15 text-sky-500 flex items-center justify-center">
            <MessageSquare className="w-5 h-5" />
          </span>
          <span className="text-xs font-bold">Forum</span>
        </Link>
      </section>

      <div className="grid grid-cols-1 lg:grid-cols-3 gap-5">
        {/* Tugas & Materi */}
        <div className="lg:col-span-2 space-y-5">
          <section className="space-y-3">
            <div className="flex items-center justify-between">
              <h2 className="text-base font-extrabold">Tugas Aktif</h2>
              <Link href="/akademik" className="text-xs font-bold text-indigo-500 hover:underline">
                Kelola Semua →
              </Link>
            </div>
            <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
              {assignments.length === 0 ? (
                <div className="glass-panel rounded-2xl p-4 text-xs text-slate-500 sm:col-span-2">
                  Belum ada tugas aktif. Guru/Admin dapat menambah tugas pada menu Materi &amp; Tugas.
                </div>
              ) : (
                assignments.map((a) => (
                  <Link
                    key={a.id}
                    href="/akademik"
                    className="glass-panel rounded-2xl p-4 space-y-2.5 hover:-translate-y-0.5 transition"
                  >
                    <div className="flex items-center justify-between gap-2">
                      <span className="text-[11px] font-bold px-2.5 py-0.5 rounded-full bg-indigo-500/15 text-indigo-500">
                        {a.subjects?.code ?? 'MAPEL'}
                      </span>
                      <span className="inline-flex items-center gap-1 text-[11px] font-bold text-amber-500">
                        <Clock className="w-3 h-3" />
                        {new Date(a.due_date).toLocaleDateString('id-ID')}
                      </span>
                    </div>
                    <h3 className="text-sm font-bold line-clamp-2">{a.title}</h3>
                    <div className="text-xs text-slate-500 dark:text-slate-400">
                      Skor Maksimal: <strong>{a.max_score}</strong>
                    </div>
                  </Link>
                ))
              )}
            </div>
          </section>

          <section className="space-y-3">
            <div className="flex items-center justify-between">
              <h2 className="text-base font-extrabold">Materi Terbaru</h2>
              <Link href="/akademik" className="text-xs font-bold text-indigo-500 hover:underline">
                Lihat Semua →
              </Link>
            </div>
            <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
              {materials.length === 0 ? (
                <div className="glass-panel rounded-2xl p-4 text-xs text-slate-500 sm:col-span-2">
                  Belum ada materi ajar.
                </div>
              ) : (
                materials.map((m) => (
                  <Link
                    key={m.id}
                    href="/akademik"
                    className="glass-panel rounded-2xl p-4 space-y-1.5 hover:-translate-y-0.5 transition"
                  >
                    <span className="text-[11px] font-bold text-indigo-500">{m.subjects?.code ?? 'MATERI'}</span>
                    <h3 className="text-sm font-bold line-clamp-2">{m.title}</h3>
                    <p className="text-xs text-slate-500 dark:text-slate-400 line-clamp-2">{m.description}</p>
                  </Link>
                ))
              )}
            </div>
          </section>
        </div>

        {/* Leaderboard Mini */}
        <aside className="space-y-3">
          <div className="flex items-center justify-between">
            <h2 className="text-base font-extrabold flex items-center gap-1.5">
              <Trophy className="w-4 h-4 text-amber-500" /> Top Leaderboard
            </h2>
            <Link href="/gamification" className="text-xs font-bold text-indigo-500 hover:underline">
              Detail →
            </Link>
          </div>
          <div className="space-y-2">
            {topStudents.length === 0 ? (
              <div className="glass-panel rounded-2xl p-4 text-xs text-slate-500">
                Belum ada peringkat siswa.
              </div>
            ) : (
              topStudents.map((s, idx) => (
                <div
                  key={s.id}
                  className={`glass-panel rounded-2xl p-3 flex items-center justify-between gap-2 ${
                    s.id === profile?.id ? 'border-indigo-500 bg-indigo-500/10' : ''
                  }`}
                >
                  <div className="flex items-center gap-2.5 min-w-0">
                    <span
                      className={`w-7 h-7 rounded-lg flex items-center justify-center text-xs font-extrabold shrink-0 ${
                        idx === 0
                          ? 'bg-amber-400 text-amber-950'
                          : idx === 1
                            ? 'bg-slate-300 text-slate-900'
                            : idx === 2
                              ? 'bg-amber-700 text-white'
                              : 'bg-slate-500/20'
                      }`}
                    >
                      {idx + 1}
                    </span>
                    <div className="min-w-0">
                      <div className="text-xs font-bold truncate">{s.full_name}</div>
                      <div className="text-[11px] text-slate-500">Level {s.level}</div>
                    </div>
                  </div>
                  <span className="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full bg-amber-500/15 text-amber-500 text-xs font-extrabold shrink-0">
                    <Zap className="w-3 h-3" /> {s.xp}
                  </span>
                </div>
              ))
            )}
          </div>
        </aside>
      </div>
    </AppShell>
  );
}
