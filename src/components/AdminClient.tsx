'use client';

import React, { useState } from 'react';
import { Shield } from 'lucide-react';
import type { Profile, UserRole } from '@/types/lms';
import { createClient } from '@/lib/supabase/client';

export function AdminClient({
  profile,
  initialClasses,
  initialSubjects,
  initialUsers,
}: {
  profile: Profile | null;
  initialClasses: any[];
  initialSubjects: any[];
  initialUsers: any[];
}) {
  const isAdmin = profile?.role === 'admin';
  const [classes, setClasses] = useState(initialClasses);
  const [subjects, setSubjects] = useState(initialSubjects);
  const [users, setUsers] = useState(initialUsers);

  const [className, setClassName] = useState('');
  const [major, setMajor] = useState('RPL');
  const [subName, setSubName] = useState('');
  const [subCode, setSubCode] = useState('');
  const [subClassId, setSubClassId] = useState(String(initialClasses[0]?.id ?? ''));

  const handleAddClass = async (e: React.FormEvent) => {
    e.preventDefault();
    const supabase = createClient();
    const { data } = await supabase
      .from('classes')
      .insert({ name: className, grade_level: 12, major, academic_year: '2026/2027' })
      .select('*')
      .single();
    if (data) {
      setClasses([...classes, data]);
      setClassName('');
    }
  };

  const handleAddSubject = async (e: React.FormEvent) => {
    e.preventDefault();
    const supabase = createClient();
    const { data } = await supabase
      .from('subjects')
      .insert({ name: subName, code: subCode, class_id: Number(subClassId), teacher_id: profile?.id })
      .select('*, classes(name)')
      .single();
    if (data) {
      setSubjects([...subjects, data]);
      setSubName('');
      setSubCode('');
    }
  };

  const handleRoleChange = async (userId: string, newRole: UserRole) => {
    const supabase = createClient();
    const { error } = await supabase.from('profiles').update({ role: newRole }).eq('id', userId);
    if (!error) {
      setUsers(users.map((u) => (u.id === userId ? { ...u, role: newRole } : u)));
    }
  };

  return (
    <div className="space-y-5">
      <div>
        <h1 className="text-xl font-extrabold flex items-center gap-2">
          <Shield className="w-5 h-5 text-amber-500" /> Panel Manajemen Guru &amp; Admin
        </h1>
        <p className="text-xs text-slate-500">Kelola kelas, mata pelajaran, dan hak akses peran RBAC.</p>
      </div>

      <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
        <form onSubmit={handleAddClass} className="glass-panel rounded-2xl p-4 space-y-3">
          <h2 className="text-sm font-extrabold">Tambah Kelas Baru</h2>
          <input
            type="text"
            value={className}
            onChange={(e) => setClassName(e.target.value)}
            placeholder="Contoh: XI RPL 2"
            required
            className="w-full px-3 py-2 rounded-xl border border-slate-400/30 bg-white/70 dark:bg-slate-900/70 text-sm"
          />
          <input
            type="text"
            value={major}
            onChange={(e) => setMajor(e.target.value)}
            placeholder="Jurusan (RPL / TKJ / IPA)"
            required
            className="w-full px-3 py-2 rounded-xl border border-slate-400/30 bg-white/70 dark:bg-slate-900/70 text-sm"
          />
          <button type="submit" className="px-4 py-2 rounded-xl bg-indigo-500 text-white text-xs font-bold">
            Simpan Kelas
          </button>
        </form>

        <form onSubmit={handleAddSubject} className="glass-panel rounded-2xl p-4 space-y-3">
          <h2 className="text-sm font-extrabold">Tambah Mata Pelajaran</h2>
          <div className="grid grid-cols-2 gap-2">
            <input
              type="text"
              value={subCode}
              onChange={(e) => setSubCode(e.target.value)}
              placeholder="Kode (MTK-11)"
              required
              className="px-3 py-2 rounded-xl border border-slate-400/30 bg-white/70 dark:bg-slate-900/70 text-sm"
            />
            <select
              value={subClassId}
              onChange={(e) => setSubClassId(e.target.value)}
              className="px-3 py-2 rounded-xl border border-slate-400/30 bg-white/70 dark:bg-slate-900/70 text-sm"
            >
              {classes.map((c) => (
                <option key={c.id} value={c.id}>
                  {c.name}
                </option>
              ))}
            </select>
          </div>
          <input
            type="text"
            value={subName}
            onChange={(e) => setSubName(e.target.value)}
            placeholder="Nama Mata Pelajaran"
            required
            className="w-full px-3 py-2 rounded-xl border border-slate-400/30 bg-white/70 dark:bg-slate-900/70 text-sm"
          />
          <button type="submit" className="px-4 py-2 rounded-xl bg-emerald-500 text-white text-xs font-bold">
            Simpan Mapel
          </button>
        </form>
      </div>

      {isAdmin && (
        <section className="glass-panel rounded-2xl p-4 space-y-3">
          <h2 className="text-sm font-extrabold">Manajemen Peran Pengguna (RBAC)</h2>
          <div className="space-y-2">
            {users.map((u) => (
              <div key={u.id} className="p-3 rounded-xl border border-slate-400/20 flex flex-wrap items-center justify-between gap-2 text-xs">
                <div>
                  <strong>{u.full_name}</strong> <span className="text-slate-500">({u.email})</span>
                </div>
                <select
                  value={u.role}
                  onChange={(e) => handleRoleChange(u.id, e.target.value as UserRole)}
                  className="px-2.5 py-1.5 rounded-lg border border-slate-400/30 bg-transparent font-bold"
                >
                  <option value="siswa">siswa</option>
                  <option value="guru">guru</option>
                  <option value="wali_kelas">wali_kelas</option>
                  <option value="admin">admin</option>
                </select>
              </div>
            ))}
          </div>
        </section>
      )}
    </div>
  );
}
