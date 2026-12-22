'use client';

import React, { useState } from 'react';
import { useRouter } from 'next/navigation';
import { BookOpen, CheckCircle2, Plus, Send, Trash2 } from 'lucide-react';
import type { Profile } from '@/types/lms';
import { createClient } from '@/lib/supabase/client';
import { awardXpAndCheckBadges } from '@/lib/gamification';

interface Props {
  profile: Profile | null;
  initialSubjects: any[];
  initialMaterials: any[];
  initialAssignments: any[];
  initialSubmissions: any[];
}

export function AkademikClient({
  profile,
  initialSubjects,
  initialMaterials,
  initialAssignments,
  initialSubmissions,
}: Props) {
  const router = useRouter();
  const isStaff = profile?.role === 'admin' || profile?.role === 'guru' || profile?.role === 'wali_kelas';

  const [tab, setTab] = useState<'materi' | 'tugas'>('materi');
  const [materials, setMaterials] = useState(initialMaterials);
  const [assignments, setAssignments] = useState(initialAssignments);
  const [submissions, setSubmissions] = useState(initialSubmissions);

  // Create Material Form
  const [matTitle, setMatTitle] = useState('');
  const [matSubject, setMatSubject] = useState(String(initialSubjects[0]?.id ?? ''));
  const [matDesc, setMatDesc] = useState('');
  const [matContent, setMatContent] = useState('');

  // Create Assignment Form
  const [assTitle, setAssTitle] = useState('');
  const [assSubject, setAssSubject] = useState(String(initialSubjects[0]?.id ?? ''));
  const [assDesc, setAssDesc] = useState('');
  const [assDue, setAssDue] = useState('');

  // Student Submission
  const [submitAssignId, setSubmitAssignId] = useState<number | null>(null);
  const [submitNotes, setSubmitNotes] = useState('');
  const [submitLink, setSubmitLink] = useState('');
  const [msg, setMsg] = useState<string | null>(null);

  const handleCreateMaterial = async (e: React.FormEvent) => {
    e.preventDefault();
    const supabase = createClient();
    const { data, error } = await supabase
      .from('materials')
      .insert({
        subject_id: Number(matSubject),
        title: matTitle,
        description: matDesc,
        content: matContent,
      })
      .select('*, subjects(code, name)')
      .single();

    if (error) {
      setMsg(error.message);
      return;
    }
    setMaterials([data, ...materials]);
    setMatTitle('');
    setMatDesc('');
    setMatContent('');
    setMsg('Materi berhasil ditambahkan.');
    router.refresh();
  };

  const handleDeleteMaterial = async (id: number) => {
    const supabase = createClient();
    const { error } = await supabase.from('materials').delete().eq('id', id);
    if (!error) {
      setMaterials(materials.filter((m) => m.id !== id));
    }
  };

  const handleCreateAssignment = async (e: React.FormEvent) => {
    e.preventDefault();
    const supabase = createClient();
    const { data, error } = await supabase
      .from('assignments')
      .insert({
        subject_id: Number(assSubject),
        title: assTitle,
        description: assDesc,
        due_date: new Date(assDue).toISOString(),
        max_score: 100,
      })
      .select('*, subjects(code, name)')
      .single();

    if (error) {
      setMsg(error.message);
      return;
    }
    setAssignments([data, ...assignments]);
    setAssTitle('');
    setAssDesc('');
    setMsg('Tugas berhasil dibuat.');
    router.refresh();
  };

  const handleStudentSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!profile || !submitAssignId) return;
    const supabase = createClient();
    const { data, error } = await supabase
      .from('submissions')
      .upsert(
        {
          assignment_id: submitAssignId,
          student_id: profile.id,
          notes: submitNotes,
          file_path: submitLink || null,
          submitted_at: new Date().toISOString(),
        },
        { onConflict: 'assignment_id,student_id' }
      )
      .select('*, profiles(full_name), assignments(title)')
      .single();

    if (error) {
      setMsg(error.message);
      return;
    }

    await awardXpAndCheckBadges(supabase, profile.id, 25);
    setSubmissions([data, ...submissions.filter((s) => s.id !== data.id)]);
    setSubmitAssignId(null);
    setSubmitNotes('');
    setSubmitLink('');
    setMsg('Tugas berhasil dikumpulkan! (+25 XP)');
    router.refresh();
  };

  const handleGradeSubmission = async (subId: number, scoreVal: number) => {
    const supabase = createClient();
    const { error } = await supabase
      .from('submissions')
      .update({ score: scoreVal, graded_at: new Date().toISOString() })
      .eq('id', subId);

    if (!error) {
      setSubmissions(submissions.map((s) => (s.id === subId ? { ...s, score: scoreVal } : s)));
      setMsg('Nilai berhasil disimpan.');
    }
  };

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 className="text-xl font-extrabold">Akademik: Materi &amp; Tugas</h1>
          <p className="text-xs text-slate-500 dark:text-slate-400">
            Bahan ajar interaktif, pengumpulan tugas siswa, dan penilaian guru.
          </p>
        </div>

        <div className="inline-flex p-1 rounded-xl glass-panel gap-1">
          <button
            type="button"
            onClick={() => setTab('materi')}
            className={`px-3.5 py-1.5 rounded-lg text-xs font-bold transition ${
              tab === 'materi' ? 'bg-indigo-500 text-white' : 'text-slate-500'
            }`}
          >
            Materi ({materials.length})
          </button>
          <button
            type="button"
            onClick={() => setTab('tugas')}
            className={`px-3.5 py-1.5 rounded-lg text-xs font-bold transition ${
              tab === 'tugas' ? 'bg-indigo-500 text-white' : 'text-slate-500'
            }`}
          >
            Tugas ({assignments.length})
          </button>
        </div>
      </div>

      {msg && (
        <div className="p-3 rounded-xl bg-emerald-500/15 border border-emerald-500/30 text-emerald-600 dark:text-emerald-300 text-xs font-semibold">
          {msg}
        </div>
      )}

      {tab === 'materi' ? (
        <div className="space-y-4">
          {isStaff && initialSubjects.length > 0 && (
            <form onSubmit={handleCreateMaterial} className="glass-panel rounded-2xl p-4 space-y-3">
              <h2 className="text-sm font-extrabold flex items-center gap-1.5">
                <Plus className="w-4 h-4 text-indigo-500" /> Tambah Materi Baru
              </h2>
              <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <input
                  type="text"
                  value={matTitle}
                  onChange={(e) => setMatTitle(e.target.value)}
                  placeholder="Judul Materi"
                  required
                  className="px-3 py-2 rounded-xl border border-slate-400/30 bg-white/70 dark:bg-slate-900/70 text-sm"
                />
                <select
                  value={matSubject}
                  onChange={(e) => setMatSubject(e.target.value)}
                  className="px-3 py-2 rounded-xl border border-slate-400/30 bg-white/70 dark:bg-slate-900/70 text-sm"
                >
                  {initialSubjects.map((s) => (
                    <option key={s.id} value={s.id}>
                      {s.code} — {s.name}
                    </option>
                  ))}
                </select>
              </div>
              <input
                type="text"
                value={matDesc}
                onChange={(e) => setMatDesc(e.target.value)}
                placeholder="Ringkasan singkat materi"
                className="w-full px-3 py-2 rounded-xl border border-slate-400/30 bg-white/70 dark:bg-slate-900/70 text-sm"
              />
              <textarea
                value={matContent}
                onChange={(e) => setMatContent(e.target.value)}
                rows={3}
                placeholder="Konten lengkap bahan ajar..."
                required
                className="w-full px-3 py-2 rounded-xl border border-slate-400/30 bg-white/70 dark:bg-slate-900/70 text-sm"
              />
              <button type="submit" className="px-4 py-2 rounded-xl bg-indigo-500 text-white text-xs font-bold">
                Simpan Materi
              </button>
            </form>
          )}

          <div className="grid grid-cols-1 md:grid-cols-2 gap-3">
            {materials.map((m) => (
              <article key={m.id} className="glass-panel rounded-2xl p-4 space-y-2">
                <div className="flex items-center justify-between gap-2">
                  <span className="text-xs font-bold px-2.5 py-0.5 rounded-full bg-indigo-500/15 text-indigo-500 inline-flex items-center gap-1">
                    <BookOpen className="w-3 h-3" /> {m.subjects?.code ?? 'MAPEL'}
                  </span>
                  {isStaff && (
                    <button
                      type="button"
                      onClick={() => handleDeleteMaterial(m.id)}
                      className="text-red-500 hover:bg-red-500/10 p-1.5 rounded-lg"
                      title="Hapus Materi"
                    >
                      <Trash2 className="w-4 h-4" />
                    </button>
                  )}
                </div>
                <h3 className="text-sm font-extrabold">{m.title}</h3>
                <p className="text-xs text-slate-500 dark:text-slate-400">{m.description}</p>
                <div className="text-xs leading-relaxed pt-2 border-t border-slate-400/20">{m.content}</div>
              </article>
            ))}
          </div>
        </div>
      ) : (
        <div className="space-y-4">
          {isStaff && initialSubjects.length > 0 && (
            <form onSubmit={handleCreateAssignment} className="glass-panel rounded-2xl p-4 space-y-3">
              <h2 className="text-sm font-extrabold flex items-center gap-1.5">
                <Plus className="w-4 h-4 text-emerald-500" /> Buat Tugas Baru
              </h2>
              <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <input
                  type="text"
                  value={assTitle}
                  onChange={(e) => setAssTitle(e.target.value)}
                  placeholder="Judul Tugas"
                  required
                  className="px-3 py-2 rounded-xl border border-slate-400/30 bg-white/70 dark:bg-slate-900/70 text-sm"
                />
                <select
                  value={assSubject}
                  onChange={(e) => setAssSubject(e.target.value)}
                  className="px-3 py-2 rounded-xl border border-slate-400/30 bg-white/70 dark:bg-slate-900/70 text-sm"
                >
                  {initialSubjects.map((s) => (
                    <option key={s.id} value={s.id}>
                      {s.code} — {s.name}
                    </option>
                  ))}
                </select>
                <input
                  type="datetime-local"
                  value={assDue}
                  onChange={(e) => setAssDue(e.target.value)}
                  required
                  className="px-3 py-2 rounded-xl border border-slate-400/30 bg-white/70 dark:bg-slate-900/70 text-sm"
                />
              </div>
              <textarea
                value={assDesc}
                onChange={(e) => setAssDesc(e.target.value)}
                rows={2}
                placeholder="Instruksi pengerjaan tugas..."
                required
                className="w-full px-3 py-2 rounded-xl border border-slate-400/30 bg-white/70 dark:bg-slate-900/70 text-sm"
              />
              <button type="submit" className="px-4 py-2 rounded-xl bg-emerald-500 text-white text-xs font-bold">
                Publikasikan Tugas
              </button>
            </form>
          )}

          <div className="grid grid-cols-1 md:grid-cols-2 gap-3">
            {assignments.map((a) => {
              const mySub = submissions.find(
                (s) => Number(s.assignment_id) === Number(a.id) && s.student_id === profile?.id
              );
              return (
                <article key={a.id} className="glass-panel rounded-2xl p-4 space-y-2.5">
                  <div className="flex items-center justify-between gap-2">
                    <span className="text-xs font-bold px-2.5 py-0.5 rounded-full bg-indigo-500/15 text-indigo-500">
                      {a.subjects?.code ?? 'TUGAS'}
                    </span>
                    <span className="text-xs text-amber-500 font-bold">
                      Deadline: {new Date(a.due_date).toLocaleDateString('id-ID')}
                    </span>
                  </div>
                  <h3 className="text-sm font-extrabold">{a.title}</h3>
                  <p className="text-xs text-slate-500 dark:text-slate-400">{a.description}</p>

                  {mySub ? (
                    <div className="p-2.5 rounded-xl bg-emerald-500/10 border border-emerald-500/30 text-xs flex items-center justify-between">
                      <span className="font-bold text-emerald-500 inline-flex items-center gap-1">
                        <CheckCircle2 className="w-4 h-4" /> Sudah Dikumpulkan
                      </span>
                      <span className="font-extrabold">
                        {mySub.score !== null ? `Nilai: ${mySub.score}` : 'Menunggu Penilaian'}
                      </span>
                    </div>
                  ) : (
                    profile && (
                      <button
                        type="button"
                        onClick={() => setSubmitAssignId(a.id)}
                        className="px-3.5 py-2 rounded-xl bg-indigo-500 text-white text-xs font-bold inline-flex items-center gap-1.5"
                      >
                        <Send className="w-3.5 h-3.5" /> Kumpulkan Tugas
                      </button>
                    )
                  )}
                </article>
              );
            })}
          </div>

          {submitAssignId && (
            <form onSubmit={handleStudentSubmit} className="glass-panel rounded-2xl p-4 space-y-3 border-indigo-500">
              <h3 className="text-sm font-extrabold">Form Pengumpulan Tugas</h3>
              <input
                type="url"
                value={submitLink}
                onChange={(e) => setSubmitLink(e.target.value)}
                placeholder="Tautan Google Drive / GitHub (opsional)"
                className="w-full px-3 py-2 rounded-xl border border-slate-400/30 bg-white/70 dark:bg-slate-900/70 text-sm"
              />
              <textarea
                value={submitNotes}
                onChange={(e) => setSubmitNotes(e.target.value)}
                rows={3}
                placeholder="Catatan atau jawaban tugas..."
                required
                className="w-full px-3 py-2 rounded-xl border border-slate-400/30 bg-white/70 dark:bg-slate-900/70 text-sm"
              />
              <div className="flex gap-2">
                <button type="button" onClick={() => setSubmitAssignId(null)} className="px-3 py-2 rounded-xl border text-xs font-bold">
                  Batal
                </button>
                <button type="submit" className="px-4 py-2 rounded-xl bg-emerald-500 text-white text-xs font-bold">
                  Kirim Sekarang
                </button>
              </div>
            </form>
          )}

          {isStaff && submissions.length > 0 && (
            <section className="glass-panel rounded-2xl p-4 space-y-3">
              <h3 className="text-sm font-extrabold">Penilaian Pengumpulan Siswa</h3>
              <div className="space-y-2">
                {submissions.map((sub) => (
                  <div
                    key={sub.id}
                    className="p-3 rounded-xl border border-slate-400/20 flex flex-wrap items-center justify-between gap-2 text-xs"
                  >
                    <div>
                      <div className="font-bold">
                        {sub.profiles?.full_name} — <span className="text-indigo-500">{sub.assignments?.title}</span>
                      </div>
                      <div className="text-slate-500">{sub.notes}</div>
                    </div>
                    <div className="flex items-center gap-2">
                      <input
                        type="number"
                        min={0}
                        max={100}
                        defaultValue={sub.score ?? ''}
                        id={`score-${sub.id}`}
                        placeholder="0-100"
                        className="w-20 px-2 py-1 rounded-lg border border-slate-400/30 bg-transparent"
                      />
                      <button
                        type="button"
                        onClick={() => {
                          const el = document.getElementById(`score-${sub.id}`) as HTMLInputElement | null;
                          if (el && el.value !== '') handleGradeSubmission(sub.id, Number(el.value));
                        }}
                        className="px-3 py-1.5 rounded-lg bg-emerald-500 text-white font-bold"
                      >
                        Simpan Nilai
                      </button>
                    </div>
                  </div>
                ))}
              </div>
            </section>
          )}
        </div>
      )}
    </div>
  );
}
