'use client';

import React, { useState } from 'react';
import { Briefcase, CheckCircle2, Clock } from 'lucide-react';
import type { Profile } from '@/types/lms';
import { createClient } from '@/lib/supabase/client';
import { awardXpAndCheckBadges } from '@/lib/gamification';

export function PklClient({ profile, initialEntries }: { profile: Profile | null; initialEntries: any[] }) {
  const isStaff = profile?.role === 'admin' || profile?.role === 'guru' || profile?.role === 'wali_kelas';
  const [entries, setEntries] = useState(initialEntries);
  const [company, setCompany] = useState('');
  const [activity, setActivity] = useState('');
  const [date, setDate] = useState(new Date().toISOString().slice(0, 10));

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!profile) return;
    const supabase = createClient();
    const { data, error } = await supabase
      .from('pkl_entries')
      .insert({
        student_id: profile.id,
        company_name: company,
        date,
        activity_description: activity,
        status: 'pending',
      })
      .select('*, profiles(full_name)')
      .single();

    if (!error && data) {
      setEntries([data, ...entries]);
      setCompany('');
      setActivity('');
    }
  };

  const handleApprove = async (entry: any) => {
    const supabase = createClient();
    const { error } = await supabase
      .from('pkl_entries')
      .update({ status: 'approved', mentor_notes: 'Disetujui oleh pembimbing.' })
      .eq('id', entry.id);

    if (!error) {
      setEntries(entries.map((it) => (it.id === entry.id ? { ...it, status: 'approved' } : it)));
      await awardXpAndCheckBadges(supabase, entry.student_id, 15);
    }
  };

  return (
    <div className="space-y-4">
      <div>
        <h1 className="text-xl font-extrabold flex items-center gap-2">
          <Briefcase className="w-5 h-5 text-indigo-500" /> Jurnal Magang / PKL
        </h1>
        <p className="text-xs text-slate-500">
          Catat aktivitas harian PKL untuk meraih lencana PKL Champion (30 hari disetujui).
        </p>
      </div>

      {profile?.role === 'siswa' && (
        <form onSubmit={handleSubmit} className="glass-panel rounded-2xl p-4 space-y-3">
          <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <input
              type="text"
              value={company}
              onChange={(e) => setCompany(e.target.value)}
              placeholder="Nama Perusahaan / DUDI"
              required
              className="px-3 py-2 rounded-xl border border-slate-400/30 bg-white/70 dark:bg-slate-900/70 text-sm"
            />
            <input
              type="date"
              value={date}
              onChange={(e) => setDate(e.target.value)}
              required
              className="px-3 py-2 rounded-xl border border-slate-400/30 bg-white/70 dark:bg-slate-900/70 text-sm"
            />
          </div>
          <textarea
            value={activity}
            onChange={(e) => setActivity(e.target.value)}
            rows={2}
            placeholder="Deskripsi kegiatan PKL hari ini..."
            required
            className="w-full px-3 py-2 rounded-xl border border-slate-400/30 bg-white/70 dark:bg-slate-900/70 text-sm"
          />
          <button type="submit" className="px-4 py-2 rounded-xl bg-indigo-500 text-white text-xs font-bold">
            Simpan Jurnal PKL
          </button>
        </form>
      )}

      <div className="space-y-2.5">
        {entries.length === 0 ? (
          <div className="glass-panel rounded-2xl p-5 text-xs text-slate-500">Belum ada jurnal PKL tercatat.</div>
        ) : (
          entries.map((entry) => (
            <article key={entry.id} className="glass-panel rounded-2xl p-4 flex flex-wrap items-center justify-between gap-3">
              <div className="space-y-1">
                <div className="text-xs font-bold">
                  {entry.company_name} · <span className="text-slate-500">{entry.date}</span>
                  {isStaff && entry.profiles?.full_name && (
                    <span className="ml-2 text-indigo-500">({entry.profiles.full_name})</span>
                  )}
                </div>
                <p className="text-xs text-slate-500 dark:text-slate-300">{entry.activity_description}</p>
              </div>
              <div className="flex items-center gap-2">
                {entry.status === 'approved' ? (
                  <span className="px-2.5 py-1 rounded-full bg-emerald-500/15 text-emerald-500 text-xs font-bold inline-flex items-center gap-1">
                    <CheckCircle2 className="w-3.5 h-3.5" /> Disetujui
                  </span>
                ) : (
                  <>
                    <span className="px-2.5 py-1 rounded-full bg-amber-500/15 text-amber-500 text-xs font-bold inline-flex items-center gap-1">
                      <Clock className="w-3.5 h-3.5" /> Pending
                    </span>
                    {isStaff && (
                      <button
                        type="button"
                        onClick={() => handleApprove(entry)}
                        className="px-3 py-1 rounded-lg bg-emerald-500 text-white text-xs font-bold"
                      >
                        Setujui
                      </button>
                    )}
                  </>
                )}
              </div>
            </article>
          ))
        )}
      </div>
    </div>
  );
}
