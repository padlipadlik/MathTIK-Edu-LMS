import Link from 'next/link';
import { AppShell } from '@/components/AppShell';
import { CbtTakeClient } from '@/components/CbtTakeClient';
import { getCurrentProfile } from '@/lib/auth';
import { createClient } from '@/lib/supabase/server';
import { isSupabaseConfigured } from '@/lib/supabase/config';

export default async function CbtTakePage({ params }: { params: { id: string } }) {
  const profile = await getCurrentProfile();
  const quizId = Number(params.id);

  if (!isSupabaseConfigured() || !profile) {
    return (
      <AppShell profile={profile}>
        <div className="glass-panel rounded-2xl p-6 text-sm space-y-3">
          <p>Silakan login terlebih dahulu dan pastikan Supabase sudah dikonfigurasi di <code>.env.local</code>.</p>
          <Link href="/login" className="inline-block px-4 py-2 rounded-xl bg-indigo-500 text-white text-xs font-bold">
            Ke Halaman Login
          </Link>
        </div>
      </AppShell>
    );
  }

  const supabase = createClient();
  const { data: quiz } = await supabase
    .from('quizzes')
    .select('id, title, duration_minutes, passing_score, is_active, subjects(code, name)')
    .eq('id', quizId)
    .single();

  if (!quiz || !quiz.is_active) {
    return (
      <AppShell profile={profile}>
        <div className="glass-panel rounded-2xl p-6 text-sm space-y-3">
          <p>Kuis CBT tidak ditemukan atau sedang nonaktif.</p>
          <Link href="/cbt" className="inline-block px-4 py-2 rounded-xl bg-indigo-500 text-white text-xs font-bold">
            Kembali ke Daftar CBT
          </Link>
        </div>
      </AppShell>
    );
  }

  // Ambil soal TANPA correct_option agar kunci jawaban aman di server
  const { data: questions } = await supabase
    .from('quiz_questions')
    .select('id, quiz_id, question_text, option_a, option_b, option_c, option_d, points')
    .eq('quiz_id', quizId)
    .order('id', { ascending: true });

  if (!questions || questions.length === 0) {
    return (
      <AppShell profile={profile}>
        <div className="glass-panel rounded-2xl p-6 text-sm space-y-3">
          <p>Kuis ini belum memiliki butir soal.</p>
          <Link href="/cbt" className="inline-block px-4 py-2 rounded-xl bg-indigo-500 text-white text-xs font-bold">
            Kembali
          </Link>
        </div>
      </AppShell>
    );
  }

  // Resume attempt aktif jika ada (tahan reload browser), atau buat baru
  let { data: attempt } = await supabase
    .from('quiz_attempts')
    .select('id, started_at, finished_at')
    .eq('quiz_id', quizId)
    .eq('student_id', profile.id)
    .is('finished_at', null)
    .order('id', { ascending: false })
    .limit(1)
    .maybeSingle();

  if (!attempt) {
    const { data: inserted } = await supabase
      .from('quiz_attempts')
      .insert({
        quiz_id: quizId,
        student_id: profile.id,
        score: 0,
        total_correct: 0,
      })
      .select('id, started_at, finished_at')
      .single();
    attempt = inserted;
  }

  const startedMs = attempt ? new Date(attempt.started_at).getTime() : Date.now();
  const expiresMs = startedMs + Number(quiz.duration_minutes) * 60 * 1000;
  const remainingSeconds = Math.max(0, Math.floor((expiresMs - Date.now()) / 1000));

  return (
    <CbtTakeClient
      quiz={quiz as any}
      attemptId={Number(attempt?.id ?? 0)}
      userId={profile.id}
      questions={questions as any}
      initialRemainingSeconds={remainingSeconds}
    />
  );
}
