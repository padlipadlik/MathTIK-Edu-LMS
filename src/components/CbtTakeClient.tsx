'use client';

import React, { useEffect, useRef, useState } from 'react';
import Link from 'next/link';
import { Award, CheckCircle2, ChevronLeft, ChevronRight, Clock, Flag, Send, XCircle } from 'lucide-react';
import type { QuizQuestionPublic } from '@/types/lms';

interface Props {
  quiz: {
    id: number;
    title: string;
    duration_minutes: number;
    passing_score: number;
    subjects?: { code?: string; name?: string } | null;
  };
  attemptId: number;
  userId: string;
  questions: QuizQuestionPublic[];
  initialRemainingSeconds: number;
}

export function CbtTakeClient({ quiz, attemptId, userId, questions, initialRemainingSeconds }: Props) {
  const storageKey = `mathtik_cbt_a${attemptId}_u${userId}`;

  const [currentIndex, setCurrentIndex] = useState(0);
  const [answers, setAnswers] = useState<Record<number, string>>({});
  const [doubtful, setDoubtful] = useState<Record<number, boolean>>({});
  const [remainingSeconds, setRemainingSeconds] = useState(initialRemainingSeconds);
  const [showConfirm, setShowConfirm] = useState(false);
  const [submitting, setSubmitting] = useState(false);
  const [result, setResult] = useState<any | null>(null);

  const answersRef = useRef(answers);
  answersRef.current = answers;
  const submittedRef = useRef(false);

  // Restorasi jawaban dari localStorage saat browser reload
  useEffect(() => {
    try {
      const raw = localStorage.getItem(storageKey);
      if (raw) {
        const parsed = JSON.parse(raw);
        if (parsed.answers) setAnswers(parsed.answers);
        if (parsed.doubtful) setDoubtful(parsed.doubtful);
        if (typeof parsed.currentIndex === 'number' && parsed.currentIndex < questions.length) {
          setCurrentIndex(parsed.currentIndex);
        }
      }
    } catch {
      // ignore
    }
  }, [storageKey, questions.length]);

  // Simpan perubahan ke localStorage secara real-time
  useEffect(() => {
    if (result) return;
    try {
      localStorage.setItem(storageKey, JSON.stringify({ answers, doubtful, currentIndex }));
    } catch {
      // ignore
    }
  }, [answers, doubtful, currentIndex, storageKey, result]);

  const submitQuiz = async () => {
    if (submittedRef.current) return;
    submittedRef.current = true;
    setSubmitting(true);
    setShowConfirm(false);

    try {
      const res = await fetch('/api/cbt/submit', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          quizId: quiz.id,
          attemptId,
          answers: answersRef.current,
        }),
      });
      const data = await res.json();
      if (!res.ok) throw new Error(data.error || 'Gagal mengirim ujian.');
      localStorage.removeItem(storageKey);
      setResult(data);
    } catch (err: any) {
      submittedRef.current = false;
      setSubmitting(false);
      alert(err.message);
    }
  };

  // Timer monotonik + auto-submit di 00:00:00
  useEffect(() => {
    if (result) return;
    const anchorPerf = performance.now();
    const anchorSec = initialRemainingSeconds;

    const id = setInterval(() => {
      const elapsed = (performance.now() - anchorPerf) / 1000;
      const next = Math.max(0, Math.ceil(anchorSec - elapsed));
      setRemainingSeconds(next);
      if (next <= 0) {
        clearInterval(id);
        submitQuiz();
      }
    }, 250);

    return () => clearInterval(id);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [initialRemainingSeconds, result]);

  const formatTimer = (sec: number) => {
    const h = Math.floor(sec / 3600);
    const m = Math.floor((sec % 3600) / 60);
    const s = sec % 60;
    return [h, m, s].map((v) => String(v).padStart(2, '0')).join(':');
  };

  if (result) {
    return (
      <main className="max-w-2xl mx-auto px-4 py-8 space-y-4">
        <section className="glass-panel rounded-3xl p-6 text-center space-y-4">
          <div className="text-xs font-bold text-indigo-500">
            {quiz.subjects?.code ?? 'CBT'} · {quiz.title}
          </div>
          <div
            className={`w-28 h-28 mx-auto rounded-full border-4 flex items-center justify-center text-3xl font-extrabold ${
              result.passed
                ? 'border-emerald-500 bg-emerald-500/15 text-emerald-500'
                : 'border-red-500 bg-red-500/15 text-red-500'
            }`}
          >
            {Math.round(result.score)}
          </div>
          <div className="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-extrabold bg-slate-500/10">
            {result.passed ? (
              <span className="text-emerald-500 inline-flex items-center gap-1">
                <CheckCircle2 className="w-4 h-4" /> Lulus KKM ({quiz.passing_score})
              </span>
            ) : (
              <span className="text-red-500 inline-flex items-center gap-1">
                <XCircle className="w-4 h-4" /> Belum Lulus KKM ({quiz.passing_score})
              </span>
            )}
          </div>
          {result.xp_awarded > 0 && (
            <div className="text-xs font-extrabold text-amber-500">
              ⚡ +{result.xp_awarded} XP Diperoleh!
              {result.unlocked_badges?.length > 0 && ` · Badge: ${result.unlocked_badges.join(', ')}`}
            </div>
          )}
          <p className="text-xs text-slate-500">
            Benar: <strong>{result.total_correct}</strong> dari <strong>{result.total_questions}</strong> soal
          </p>
          <div className="flex justify-center gap-2">
            <Link href="/" className="px-4 py-2 rounded-xl bg-indigo-500 text-white text-xs font-bold">
              Ke Beranda
            </Link>
            <Link href="/gamification" className="px-4 py-2 rounded-xl border border-slate-400/30 text-xs font-bold inline-flex items-center gap-1">
              <Award className="w-3.5 h-3.5 text-amber-500" /> Lihat Leaderboard
            </Link>
          </div>
        </section>
      </main>
    );
  }

  const q = questions[currentIndex];
  const answeredCount = Object.keys(answers).length;
  const unansweredCount = questions.length - answeredCount;
  const doubtfulCount = Object.values(doubtful).filter(Boolean).length;
  const isCritical = remainingSeconds < 300;

  return (
    <div className="min-h-screen pb-8">
      {/* Sticky Countdown Header */}
      <header className="glass-panel sticky top-0 z-40 max-w-6xl mx-auto px-4 py-3 rounded-b-2xl flex items-center justify-between gap-3">
        <div className="min-w-0">
          <div className="text-[11px] font-bold text-indigo-500 uppercase">
            {quiz.subjects?.code ?? 'CBT'} · {quiz.subjects?.name ?? ''}
          </div>
          <h1 className="text-sm sm:text-base font-extrabold truncate">{quiz.title}</h1>
        </div>
        <div
          className={`px-3.5 py-1.5 rounded-full text-sm font-extrabold tabular-nums inline-flex items-center gap-1.5 border ${
            isCritical
              ? 'bg-red-500/15 text-red-500 border-red-500/40 animate-pulse'
              : 'bg-indigo-500/15 text-indigo-500 border-indigo-500/30'
          }`}
        >
          <Clock className="w-4 h-4" />
          {formatTimer(remainingSeconds)}
        </div>
      </header>

      <main className="max-w-6xl mx-auto px-4 mt-4 grid grid-cols-1 lg:grid-cols-3 gap-4">
        {/* Single Question View */}
        <section className="lg:col-span-2 glass-panel rounded-3xl p-5 space-y-4">
          <div className="flex justify-between items-center pb-3 border-b border-slate-400/20">
            <span className="text-xs font-extrabold text-indigo-500">
              Soal {currentIndex + 1} dari {questions.length}
            </span>
            <span className="text-xs text-slate-500">Tersimpan Lokal</span>
          </div>

          <p className="text-sm sm:text-base font-semibold leading-relaxed">{q.question_text}</p>

          <div className="space-y-2.5">
            {(['A', 'B', 'C', 'D'] as const).map((optKey) => {
              const text = q[`option_${optKey.toLowerCase()}` as keyof QuizQuestionPublic] as string;
              const selected = answers[q.id] === optKey;
              return (
                <button
                  key={optKey}
                  type="button"
                  onClick={() => setAnswers({ ...answers, [q.id]: optKey })}
                  className={`w-full text-left p-3.5 rounded-2xl border flex items-start gap-3 transition ${
                    selected
                      ? 'border-indigo-500 bg-indigo-500/10 shadow-sm'
                      : 'border-slate-400/25 hover:border-indigo-500/60'
                  }`}
                >
                  <span
                    className={`w-7 h-7 rounded-lg flex items-center justify-center text-xs font-extrabold shrink-0 ${
                      selected ? 'bg-indigo-500 text-white' : 'bg-slate-400/20'
                    }`}
                  >
                    {optKey}
                  </span>
                  <span className="text-sm pt-0.5">{text}</span>
                </button>
              );
            })}
          </div>

          <div className="grid grid-cols-3 gap-2 pt-3 border-t border-slate-400/20">
            <button
              type="button"
              disabled={currentIndex === 0}
              onClick={() => setCurrentIndex(currentIndex - 1)}
              className="px-3 py-2.5 rounded-xl border border-slate-400/25 text-xs font-bold inline-flex items-center justify-center gap-1 disabled:opacity-40"
            >
              <ChevronLeft className="w-4 h-4" /> Previous
            </button>

            <button
              type="button"
              onClick={() => setDoubtful({ ...doubtful, [q.id]: !doubtful[q.id] })}
              className={`px-3 py-2.5 rounded-xl border text-xs font-bold inline-flex items-center justify-center gap-1 ${
                doubtful[q.id]
                  ? 'bg-amber-500/15 border-amber-500 text-amber-500'
                  : 'border-slate-400/25'
              }`}
            >
              <Flag className="w-3.5 h-3.5" /> Ragu-ragu
            </button>

            <button
              type="button"
              disabled={currentIndex === questions.length - 1}
              onClick={() => setCurrentIndex(currentIndex + 1)}
              className="px-3 py-2.5 rounded-xl bg-indigo-500 text-white text-xs font-bold inline-flex items-center justify-center gap-1 disabled:opacity-40"
            >
              Next <ChevronRight className="w-4 h-4" />
            </button>
          </div>
        </section>

        {/* Navigator Grid (1-50+) */}
        <aside className="glass-panel rounded-3xl p-4 space-y-3 lg:sticky lg:top-20 h-fit">
          <div className="flex justify-between items-center">
            <h2 className="text-xs font-extrabold">Navigasi Soal</h2>
            <span className="text-xs text-slate-500">
              {answeredCount}/{questions.length} terjawab
            </span>
          </div>

          <div className="grid grid-cols-5 sm:grid-cols-10 lg:grid-cols-5 gap-1.5 max-h-72 overflow-y-auto p-0.5">
            {questions.map((item, idx) => {
              const isDoubt = Boolean(doubtful[item.id]);
              const isAns = Boolean(answers[item.id]);
              const isCurr = idx === currentIndex;
              return (
                <button
                  key={item.id}
                  type="button"
                  onClick={() => setCurrentIndex(idx)}
                  className={`aspect-square rounded-lg text-xs font-bold border transition ${
                    isDoubt
                      ? 'bg-amber-500 text-amber-950 border-amber-500'
                      : isAns
                        ? 'bg-emerald-500 text-white border-emerald-500'
                        : 'bg-slate-400/20 border-slate-400/30'
                  } ${isCurr ? 'ring-2 ring-indigo-500 ring-offset-1' : ''}`}
                >
                  {idx + 1}
                </button>
              );
            })}
          </div>

          <div className="flex flex-wrap gap-3 text-[11px] text-slate-500">
            <span>⬜ Belum</span>
            <span className="text-emerald-500 font-semibold">🟩 Terjawab</span>
            <span className="text-amber-500 font-semibold">🟨 Ragu-ragu</span>
          </div>

          <button
            type="button"
            disabled={submitting}
            onClick={() => setShowConfirm(true)}
            className="w-full py-2.5 rounded-xl bg-emerald-500 text-white text-xs font-extrabold inline-flex items-center justify-center gap-1.5 shadow-md shadow-emerald-500/30"
          >
            <Send className="w-3.5 h-3.5" />
            {submitting ? 'Mengirim...' : 'Selesai & Kirim'}
          </button>
        </aside>
      </main>

      {/* Modal Konfirmasi */}
      {showConfirm && (
        <div className="fixed inset-0 z-50 bg-slate-950/60 backdrop-blur-sm flex items-center justify-center p-4">
          <div className="glass-panel max-w-sm w-full rounded-3xl p-5 space-y-4">
            <h3 className="text-base font-extrabold">Konfirmasi Pengiriman</h3>
            <p className="text-xs text-slate-500 dark:text-slate-300 leading-relaxed">
              {unansweredCount > 0
                ? `Masih ada ${unansweredCount} soal belum terjawab`
                : 'Seluruh soal sudah terjawab'}
              {doubtfulCount > 0 ? ` dan ${doubtfulCount} soal ditandai ragu-ragu.` : '.'} Yakin ingin mengirim jawaban?
            </p>
            <div className="flex gap-2">
              <button
                type="button"
                onClick={() => setShowConfirm(false)}
                className="flex-1 py-2 rounded-xl border border-slate-400/30 text-xs font-bold"
              >
                Periksa Lagi
              </button>
              <button
                type="button"
                onClick={submitQuiz}
                className="flex-1 py-2 rounded-xl bg-indigo-500 text-white text-xs font-bold"
              >
                Ya, Kirim
              </button>
            </div>
          </div>
        </div>
      )}
    </div>
  );
}
