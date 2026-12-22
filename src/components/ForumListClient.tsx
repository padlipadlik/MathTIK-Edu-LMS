'use client';

import React, { useState } from 'react';
import Link from 'next/link';
import { useRouter } from 'next/navigation';
import { Heart, MessageCircle, Plus, Send } from 'lucide-react';
import type { Profile } from '@/types/lms';
import { createClient } from '@/lib/supabase/client';
import { awardXpAndCheckBadges } from '@/lib/gamification';

interface Props {
  profile: Profile | null;
  initialThreads: any[];
  subjects: any[];
  activeCategory: string;
}

export function ForumListClient({ profile, initialThreads, subjects, activeCategory }: Props) {
  const router = useRouter();
  const [showCompose, setShowCompose] = useState(false);
  const [title, setTitle] = useState('');
  const [subjectId, setSubjectId] = useState('0');
  const [content, setContent] = useState('');
  const [submitting, setSubmitting] = useState(false);

  const handleCreate = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!profile) return;
    setSubmitting(true);
    const supabase = createClient();
    const { data, error } = await supabase
      .from('forums')
      .insert({
        user_id: profile.id,
        subject_id: Number(subjectId) > 0 ? Number(subjectId) : null,
        title: title.trim(),
        content: content.trim(),
      })
      .select('id')
      .single();

    if (!error && data) {
      if (profile.role === 'siswa') {
        await awardXpAndCheckBadges(supabase, profile.id, 10);
      }
      router.push(`/forum/${data.id}`);
      router.refresh();
    }
    setSubmitting(false);
  };

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 className="text-xl font-extrabold">Forum Diskusi Komunitas</h1>
          <p className="text-xs text-slate-500">Diskusi interaktif dengan balasan bertingkat (+10 XP bagi siswa).</p>
        </div>

        {profile && (
          <button
            type="button"
            onClick={() => setShowCompose(!showCompose)}
            className="px-4 py-2 rounded-xl bg-gradient-to-r from-indigo-500 to-violet-500 text-white text-xs font-bold inline-flex items-center gap-1.5"
          >
            <Plus className="w-4 h-4" /> Buat Topik Baru
          </button>
        )}
      </div>

      {showCompose && (
        <form onSubmit={handleCreate} className="glass-panel rounded-2xl p-4 space-y-3">
          <input
            type="text"
            value={title}
            onChange={(e) => setTitle(e.target.value)}
            placeholder="Judul diskusi..."
            required
            className="w-full px-3 py-2 rounded-xl border border-slate-400/30 bg-white/70 dark:bg-slate-900/70 text-sm"
          />
          <select
            value={subjectId}
            onChange={(e) => setSubjectId(e.target.value)}
            className="w-full px-3 py-2 rounded-xl border border-slate-400/30 bg-white/70 dark:bg-slate-900/70 text-sm"
          >
            <option value="0">Umum Sekolah</option>
            {subjects.map((s) => (
              <option key={s.id} value={s.id}>
                Tanya Mapel: {s.code} — {s.name}
              </option>
            ))}
          </select>
          <textarea
            value={content}
            onChange={(e) => setContent(e.target.value)}
            rows={3}
            placeholder="Tuliskan pertanyaan atau materi diskusi..."
            required
            className="w-full px-3 py-2 rounded-xl border border-slate-400/30 bg-white/70 dark:bg-slate-900/70 text-sm"
          />
          <div className="flex justify-end gap-2">
            <button type="button" onClick={() => setShowCompose(false)} className="px-3 py-2 rounded-xl border text-xs font-bold">
              Batal
            </button>
            <button type="submit" disabled={submitting} className="px-4 py-2 rounded-xl bg-indigo-500 text-white text-xs font-bold inline-flex items-center gap-1">
              <Send className="w-3.5 h-3.5" /> Publikasikan
            </button>
          </div>
        </form>
      )}

      {/* Filter Kategori */}
      <div className="flex gap-2 flex-wrap">
        {[
          { key: 'all', label: 'Semua', href: '/forum' },
          { key: 'umum', label: 'Umum', href: '/forum?category=umum' },
          { key: 'mapel', label: 'Tanya Mapel', href: '/forum?category=mapel' },
        ].map((f) => (
          <Link
            key={f.key}
            href={f.href}
            className={`px-3.5 py-1.5 rounded-full text-xs font-bold border transition ${
              activeCategory === f.key
                ? 'bg-indigo-500/15 border-indigo-500 text-indigo-500'
                : 'glass-panel text-slate-500'
            }`}
          >
            {f.label}
          </Link>
        ))}
      </div>

      {/* Daftar Thread */}
      <div className="space-y-3">
        {initialThreads.length === 0 ? (
          <div className="glass-panel rounded-2xl p-6 text-center text-xs text-slate-500">
            Belum ada topik diskusi pada kategori ini.
          </div>
        ) : (
          initialThreads.map((t) => (
            <Link
              key={t.id}
              href={`/forum/${t.id}`}
              className="block glass-panel rounded-2xl p-4 space-y-2 hover:-translate-y-0.5 transition"
            >
              <div className="flex items-center justify-between gap-2 flex-wrap">
                <div className="flex items-center gap-2 text-xs">
                  <strong>{t.profiles?.full_name ?? 'Pengguna'}</strong>
                  {t.profiles?.role === 'admin' && (
                    <span className="px-2 py-0.5 rounded-full bg-amber-500/15 text-amber-500 font-extrabold text-[10px]">
                      Admin
                    </span>
                  )}
                  {(t.profiles?.role === 'guru' || t.profiles?.role === 'wali_kelas') && (
                    <span className="px-2 py-0.5 rounded-full bg-emerald-500/15 text-emerald-500 font-extrabold text-[10px]">
                      Guru
                    </span>
                  )}
                  <span className="text-slate-500">· {t.time_ago}</span>
                </div>
                <span className="text-[11px] font-bold px-2.5 py-0.5 rounded-full bg-indigo-500/15 text-indigo-500">
                  {t.subjects?.name ?? 'Umum'}
                </span>
              </div>
              <h2 className="text-sm sm:text-base font-extrabold">{t.title}</h2>
              <p className="text-xs text-slate-500 dark:text-slate-400 line-clamp-2">{t.content}</p>
              <div className="flex items-center gap-4 pt-2 border-t border-slate-400/20 text-xs text-slate-500">
                <span className="inline-flex items-center gap-1 font-bold text-indigo-500">
                  <MessageCircle className="w-3.5 h-3.5" /> {t.reply_count} Balasan
                </span>
                <span className="inline-flex items-center gap-1">
                  <Heart className="w-3.5 h-3.5" /> {t.likes_count} Suka
                </span>
              </div>
            </Link>
          ))
        )}
      </div>
    </div>
  );
}
