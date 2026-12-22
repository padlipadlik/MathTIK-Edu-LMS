import Link from 'next/link';
import { ClipboardCheck, Clock, Play } from 'lucide-react';
import { AppShell } from '@/components/AppShell';
import { getCurrentProfile } from '@/lib/auth';
import { createClient } from '@/lib/supabase/server';
import { isSupabaseConfigured } from '@/lib/supabase/config';

export default async function CbtListPage() {
  const profile = await getCurrentProfile();
  let quizzes: any[] = [];
  let attempts: any[] = [];

  if (isSupabaseConfigured()) {
    const supabase = createClient();
    const { data: qData } = await supabase
      .from('quizzes')
      .select('id, title, duration_minutes, passing_score, is_active, subjects(code, name)')
      .eq('is_active', true)
      .order('id', { ascending: false });
    quizzes = qData ?? [];

    if (profile) {
      const { data: aData } = await supabase
        .from('quiz_attempts')
        .select('id, quiz_id, score, total_correct, finished_at')
        .eq('student_id', profile.id)
        .not('finished_at', 'is', null)
        .order('id', { ascending: false });
      attempts = aData ?? [];
    }
  }

  return (
    <AppShell profile={profile}>
      <div className="space-y-4">
        <div>
          <h1 className="text-xl font-extrabold">Ujian Online (CBT)</h1>
          <p className="text-xs text-slate-500 dark:text-slate-400">
            Kuis interaktif dengan timer server-side, navigasi nomor soal, dan auto-grading 0–100.
          </p>
        </div>

        <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
          {quizzes.length === 0 ? (
            <div className="glass-panel rounded-2xl p-6 text-sm text-slate-500 md:col-span-2">
              Belum ada ujian CBT aktif. Guru dapat membuat kuis baru atau menggunakan EduBot AI Quiz Generator.
            </div>
          ) : (
            quizzes.map((q) => {
              const lastAttempt = attempts.find((a) => Number(a.quiz_id) === Number(q.id));
              return (
                <article key={q.id} className="glass-panel rounded-2xl p-5 space-y-3">
                  <div className="flex items-center justify-between gap-2">
                    <span className="text-xs font-bold px-2.5 py-0.5 rounded-full bg-indigo-500/15 text-indigo-500">
                      {q.subjects?.code ?? 'CBT'}
                    </span>
                    <span className="inline-flex items-center gap-1 text-xs font-bold text-slate-500">
                      <Clock className="w-3.5 h-3.5" /> {q.duration_minutes} Menit
                    </span>
                  </div>
                  <h2 className="text-base font-extrabold">{q.title}</h2>
                  <div className="text-xs text-slate-500 dark:text-slate-400">
                    Passing Grade (KKM): <strong>{q.passing_score}</strong>
                    {lastAttempt && (
                      <span className="ml-3 font-bold text-emerald-500">
                        · Nilai Terakhir: {lastAttempt.score}
                      </span>
                    )}
                  </div>
                  <Link
                    href={`/cbt/${q.id}`}
                    className="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-gradient-to-r from-indigo-500 to-violet-500 text-white text-xs font-bold shadow-md shadow-indigo-500/30"
                  >
                    <Play className="w-3.5 h-3.5" />
                    {lastAttempt ? 'Kerjakan Ulang' : 'Mulai Ujian'}
                  </Link>
                </article>
              );
            })
          )}
        </div>
      </div>
    </AppShell>
  );
}
