'use client';

import React, { useState } from 'react';
import { Bot, Check, Copy, Send, Sparkles } from 'lucide-react';
import type { Profile } from '@/types/lms';
import { createClient } from '@/lib/supabase/client';

interface Message {
  role: 'user' | 'bot';
  text: string;
}

function CodeBlock({ lang, code }: { lang: string; code: string }) {
  const [copied, setCopied] = useState(false);

  const handleCopy = async () => {
    await navigator.clipboard.writeText(code);
    setCopied(true);
    setTimeout(() => setCopied(false), 1500);
  };

  return (
    <div className="my-2 rounded-xl overflow-hidden bg-slate-950 border border-slate-700/60 text-slate-100">
      <div className="flex items-center justify-between px-3 py-1.5 bg-slate-900 border-b border-slate-800 text-[11px] font-bold text-slate-400 uppercase">
        <span>{lang || 'code'}</span>
        <button
          type="button"
          onClick={handleCopy}
          className="inline-flex items-center gap-1 px-2 py-0.5 rounded bg-slate-800 hover:text-white"
        >
          {copied ? <Check className="w-3 h-3 text-emerald-400" /> : <Copy className="w-3 h-3" />}
          {copied ? 'Tersalin!' : 'Salin Kode'}
        </button>
      </div>
      <pre className="p-3 overflow-x-auto text-xs font-mono leading-relaxed">{code}</pre>
    </div>
  );
}

function FormattedBotText({ text }: { text: string }) {
  const parts = text.split(/(```[a-zA-Z0-9_-]*\n[\s\S]*?```)/g);
  return (
    <div className="space-y-1.5 text-xs sm:text-sm leading-relaxed">
      {parts.map((part, idx) => {
        const match = part.match(/^```([a-zA-Z0-9_-]*)\n([\s\S]*?)```$/);
        if (match) {
          return <CodeBlock key={idx} lang={match[1]} code={match[2].trim()} />;
        }
        return (
          <p key={idx} className="whitespace-pre-wrap">
            {part}
          </p>
        );
      })}
    </div>
  );
}

export function EduBotClient({
  profile,
  canGenerate,
  quizzes: initialQuizzes,
  subjects,
}: {
  profile: Profile | null;
  canGenerate: boolean;
  quizzes: any[];
  subjects: any[];
}) {
  const [tab, setTab] = useState<'chat' | 'generator'>('chat');
  const [topic, setTopic] = useState('PHP & Backend');
  const [prompt, setPrompt] = useState('');
  const [messages, setMessages] = useState<Message[]>([
    {
      role: 'bot',
      text: `Halo ${profile?.full_name ?? 'Sobat MathTIK'}! Saya EduBot, mentor vokasi Anda. Tanyakan konsep coding, SQL, Mikrotik, atau subnetting seperti 192.168.10.0/26.`,
    },
  ]);
  const [asking, setAsking] = useState(false);

  // Quiz Generator state
  const [genSubject, setGenSubject] = useState('Pemrograman Web');
  const [genTopic, setGenTopic] = useState('RESTful API');
  const [genCount, setGenCount] = useState(5);
  const [targetQuizId, setTargetQuizId] = useState('0');
  const [targetSubjectId, setTargetSubjectId] = useState(String(subjects[0]?.id ?? ''));
  const [quizzes, setQuizzes] = useState(initialQuizzes);
  const [generated, setGenerated] = useState<any[]>([]);
  const [generating, setGenerating] = useState(false);
  const [savedIndices, setSavedIndices] = useState<Set<number>>(new Set());

  const handleAsk = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!prompt.trim() || asking) return;

    const q = prompt.trim();
    setMessages((prev) => [...prev, { role: 'user', text: q }]);
    setPrompt('');
    setAsking(true);

    try {
      const res = await fetch('/api/ai/ask', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ prompt: q, topic }),
      });
      const data = await res.json();
      setMessages((prev) => [...prev, { role: 'bot', text: data.reply || data.error || 'Terjadi kendala.' }]);
    } finally {
      setAsking(false);
    }
  };

  const handleGenerate = async (e: React.FormEvent) => {
    e.preventDefault();
    setGenerating(true);
    setSavedIndices(new Set());
    try {
      const res = await fetch('/api/ai/generate-quiz', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ subjectName: genSubject, topic: genTopic, count: genCount }),
      });
      const data = await res.json();
      setGenerated(data.questions ?? []);
    } finally {
      setGenerating(false);
    }
  };

  const saveQuestion = async (item: any, idx: number) => {
    const supabase = createClient();
    let qId = Number(targetQuizId);
    if (qId <= 0) {
      const { data: newQ } = await supabase
        .from('quizzes')
        .insert({
          subject_id: Number(targetSubjectId),
          title: `Kuis AI: ${genTopic}`,
          duration_minutes: 30,
          passing_score: 75,
          is_active: true,
        })
        .select('id, title')
        .single();
      if (!newQ) return;
      qId = Number(newQ.id);
      setQuizzes([{ ...newQ, subjects: { code: 'AI' } }, ...quizzes]);
      setTargetQuizId(String(qId));
    }

    const { error } = await supabase.from('quiz_questions').insert({
      quiz_id: qId,
      question_text: item.question_text,
      option_a: item.option_a,
      option_b: item.option_b,
      option_c: item.option_c,
      option_d: item.option_d,
      correct_option: item.correct_option,
      points: item.points ?? 10,
    });

    if (!error) {
      setSavedIndices((prev) => new Set(prev).add(idx));
    }
  };

  return (
    <div className="space-y-4">
      <div className="glass-panel rounded-3xl p-4 flex flex-wrap items-center justify-between gap-3">
        <div className="flex items-center gap-3">
          <div className="w-11 h-11 rounded-2xl bg-gradient-to-br from-indigo-500 to-violet-500 text-white flex items-center justify-center shadow-lg shadow-indigo-500/30">
            <Bot className="w-6 h-6" />
          </div>
          <div>
            <h1 className="text-base sm:text-lg font-extrabold">EduBot AI Assistant</h1>
            <p className="text-xs text-slate-500">Asisten Belajar Vokasi &amp; Generator Soal CBT</p>
          </div>
        </div>

        {canGenerate && (
          <div className="inline-flex p-1 rounded-xl glass-panel gap-1">
            <button
              type="button"
              onClick={() => setTab('chat')}
              className={`px-3 py-1.5 rounded-lg text-xs font-bold ${
                tab === 'chat' ? 'bg-indigo-500 text-white' : 'text-slate-500'
              }`}
            >
              Chat EduBot
            </button>
            <button
              type="button"
              onClick={() => setTab('generator')}
              className={`px-3 py-1.5 rounded-lg text-xs font-bold ${
                tab === 'generator' ? 'bg-indigo-500 text-white' : 'text-slate-500'
              }`}
            >
              Generator Soal CBT
            </button>
          </div>
        )}
      </div>

      {tab === 'chat' ? (
        <div className="space-y-3">
          <div className="flex gap-2 overflow-x-auto pb-1">
            {['PHP & Backend', 'Next.js & TypeScript', 'SQL & Supabase', 'Mikrotik', 'Subnetting IPv4'].map((t) => (
              <button
                key={t}
                type="button"
                onClick={() => setTopic(t)}
                className={`px-3 py-1.5 rounded-full text-xs font-bold border whitespace-nowrap ${
                  topic === t ? 'bg-indigo-500/15 border-indigo-500 text-indigo-500' : 'glass-panel text-slate-500'
                }`}
              >
                {t}
              </button>
            ))}
          </div>

          <div className="glass-panel rounded-3xl p-4 space-y-4">
            <div className="space-y-3 max-h-[54vh] overflow-y-auto pr-1">
              {messages.map((m, idx) => (
                <div key={idx} className={`flex ${m.role === 'user' ? 'justify-end' : 'justify-start'}`}>
                  <div
                    className={`max-w-[85%] rounded-2xl px-4 py-3 ${
                      m.role === 'user'
                        ? 'bg-gradient-to-r from-indigo-500 to-violet-500 text-white text-xs sm:text-sm'
                        : 'glass-panel'
                    }`}
                  >
                    {m.role === 'user' ? m.text : <FormattedBotText text={m.text} />}
                  </div>
                </div>
              ))}
              {asking && (
                <div className="text-xs text-indigo-500 font-bold animate-pulse">EduBot sedang mengetik...</div>
              )}
            </div>

            <form onSubmit={handleAsk} className="flex gap-2 pt-3 border-t border-slate-400/20">
              <input
                type="text"
                value={prompt}
                onChange={(e) => setPrompt(e.target.value)}
                placeholder="Tanya konsep coding, Mikrotik, atau subnetting..."
                required
                className="flex-1 px-3.5 py-2.5 rounded-xl border border-slate-400/30 bg-white/70 dark:bg-slate-900/70 text-sm"
              />
              <button
                type="submit"
                disabled={asking}
                className="px-4 py-2.5 rounded-xl bg-indigo-500 text-white text-xs font-bold inline-flex items-center gap-1.5"
              >
                <Send className="w-4 h-4" /> Kirim
              </button>
            </form>
          </div>
        </div>
      ) : (
        <div className="space-y-4">
          <form onSubmit={handleGenerate} className="glass-panel rounded-3xl p-4 grid grid-cols-1 sm:grid-cols-3 gap-3">
            <input
              type="text"
              value={genSubject}
              onChange={(e) => setGenSubject(e.target.value)}
              placeholder="Nama Mapel"
              required
              className="px-3 py-2 rounded-xl border border-slate-400/30 bg-white/70 dark:bg-slate-900/70 text-sm"
            />
            <input
              type="text"
              value={genTopic}
              onChange={(e) => setGenTopic(e.target.value)}
              placeholder="Topik (mis. RESTful API)"
              required
              className="px-3 py-2 rounded-xl border border-slate-400/30 bg-white/70 dark:bg-slate-900/70 text-sm"
            />
            <input
              type="number"
              min={1}
              max={10}
              value={genCount}
              onChange={(e) => setGenCount(Number(e.target.value))}
              className="px-3 py-2 rounded-xl border border-slate-400/30 bg-white/70 dark:bg-slate-900/70 text-sm"
            />
            <select
              value={targetQuizId}
              onChange={(e) => setTargetQuizId(e.target.value)}
              className="px-3 py-2 rounded-xl border border-slate-400/30 bg-white/70 dark:bg-slate-900/70 text-sm"
            >
              <option value="0">+ Buat Kuis Baru Otomatis</option>
              {quizzes.map((qz) => (
                <option key={qz.id} value={qz.id}>
                  {qz.title}
                </option>
              ))}
            </select>
            <select
              value={targetSubjectId}
              onChange={(e) => setTargetSubjectId(e.target.value)}
              className="px-3 py-2 rounded-xl border border-slate-400/30 bg-white/70 dark:bg-slate-900/70 text-sm"
            >
              {subjects.map((s) => (
                <option key={s.id} value={s.id}>
                  {s.code} — {s.name}
                </option>
              ))}
            </select>
            <button
              type="submit"
              disabled={generating}
              className="px-4 py-2 rounded-xl bg-gradient-to-r from-indigo-500 to-violet-500 text-white text-xs font-bold inline-flex items-center justify-center gap-1.5"
            >
              <Sparkles className="w-4 h-4" />
              {generating ? 'Membuat Soal...' : 'Generate Soal CBT'}
            </button>
          </form>

          <div className="space-y-3">
            {generated.map((item, idx) => (
              <article key={idx} className="glass-panel rounded-2xl p-4 space-y-2.5">
                <div className="flex items-center justify-between gap-2">
                  <span className="text-xs font-bold text-indigo-500">Soal #{idx + 1}</span>
                  <button
                    type="button"
                    disabled={savedIndices.has(idx)}
                    onClick={() => saveQuestion(item, idx)}
                    className={`px-3 py-1.5 rounded-xl text-xs font-bold ${
                      savedIndices.has(idx) ? 'bg-emerald-500 text-white' : 'bg-indigo-500 text-white'
                    }`}
                  >
                    {savedIndices.has(idx) ? 'Tersimpan di Bank Soal' : 'Gunakan Soal Ini'}
                  </button>
                </div>
                <p className="text-sm font-bold">{item.question_text}</p>
                <div className="grid grid-cols-1 sm:grid-cols-2 gap-1.5 text-xs">
                  {(['A', 'B', 'C', 'D'] as const).map((k) => (
                    <div
                      key={k}
                      className={`p-2 rounded-lg border ${
                        item.correct_option === k
                          ? 'border-emerald-500 bg-emerald-500/10 text-emerald-600 dark:text-emerald-300 font-bold'
                          : 'border-slate-400/20'
                      }`}
                    >
                      {k}. {item[`option_${k.toLowerCase()}`]}
                    </div>
                  ))}
                </div>
                <p className="text-xs text-slate-500">Pembahasan: {item.explanation}</p>
              </article>
            ))}
          </div>
        </div>
      )}
    </div>
  );
}
