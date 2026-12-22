import { NextResponse } from 'next/server';
import { createClient } from '@/lib/supabase/server';
import { awardXpAndCheckBadges } from '@/lib/gamification';

export async function POST(request: Request) {
  const supabase = createClient();
  const {
    data: { user },
  } = await supabase.auth.getUser();

  if (!user) {
    return NextResponse.json({ error: 'Unauthorized' }, { status: 401 });
  }

  const body = await request.json().catch(() => ({}));
  const quizId = Number(body.quizId ?? 0);
  const attemptId = Number(body.attemptId ?? 0);
  const answers: Record<string, string> = body.answers && typeof body.answers === 'object' ? body.answers : {};

  const { data: quiz } = await supabase
    .from('quizzes')
    .select('id, passing_score, duration_minutes')
    .eq('id', quizId)
    .single();

  if (!quiz) {
    return NextResponse.json({ error: 'Kuis tidak ditemukan.' }, { status: 404 });
  }

  const { data: attempt } = await supabase
    .from('quiz_attempts')
    .select('id, started_at, finished_at, score, total_correct')
    .eq('id', attemptId)
    .eq('quiz_id', quizId)
    .eq('student_id', user.id)
    .single();

  if (!attempt) {
    return NextResponse.json({ error: 'Sesi ujian tidak valid.' }, { status: 403 });
  }

  const { data: questions } = await supabase
    .from('quiz_questions')
    .select('id, correct_option, points')
    .eq('quiz_id', quizId);

  const qList = questions ?? [];

  // Cegah double-submit
  if (attempt.finished_at) {
    return NextResponse.json({
      score: Number(attempt.score),
      total_correct: Number(attempt.total_correct),
      total_questions: qList.length,
      passed: Number(attempt.score) >= Number(quiz.passing_score),
      xp_awarded: 0,
      unlocked_badges: [],
    });
  }

  let totalMax = 0;
  let earned = 0;
  let totalCorrect = 0;

  for (const q of qList) {
    const pts = Number(q.points ?? 10);
    totalMax += pts;
    const chosen = String(answers[String(q.id)] ?? '').toUpperCase();
    if (chosen === String(q.correct_option).toUpperCase()) {
      earned += pts;
      totalCorrect++;
    }
  }

  const finalScore = totalMax > 0 ? Math.round((earned / totalMax) * 10000) / 100 : 0;

  await supabase
    .from('quiz_attempts')
    .update({
      score: finalScore,
      total_correct: totalCorrect,
      finished_at: new Date().toISOString(),
    })
    .eq('id', attemptId)
    .eq('student_id', user.id);

  const passed = finalScore >= Number(quiz.passing_score);
  let xpAwarded = 0;
  let unlockedBadges: string[] = [];

  if (passed) {
    const { count: priorPasses } = await supabase
      .from('quiz_attempts')
      .select('id', { count: 'exact', head: true })
      .eq('quiz_id', quizId)
      .eq('student_id', user.id)
      .not('finished_at', 'is', null)
      .gte('score', Number(quiz.passing_score))
      .neq('id', attemptId);

    const baseXp = (priorPasses ?? 0) === 0 ? 100 : 0;
    const gami = await awardXpAndCheckBadges(supabase, user.id, baseXp);
    xpAwarded = baseXp;
    unlockedBadges = gami.unlockedBadges;
  }

  return NextResponse.json({
    score: finalScore,
    total_correct: totalCorrect,
    total_questions: qList.length,
    passed,
    xp_awarded: xpAwarded,
    unlocked_badges: unlockedBadges,
  });
}
