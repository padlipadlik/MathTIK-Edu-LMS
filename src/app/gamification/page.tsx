import { Award, Lock, Trophy, Zap } from 'lucide-react';
import { AppShell } from '@/components/AppShell';
import { getCurrentProfile } from '@/lib/auth';
import { createClient } from '@/lib/supabase/server';
import { isSupabaseConfigured } from '@/lib/supabase/config';
import { levelProgress } from '@/lib/gamification';

export default async function GamificationPage({
  searchParams,
}: {
  searchParams: { class_id?: string };
}) {
  const profile = await getCurrentProfile();
  const progress = levelProgress(profile?.xp ?? 0);

  let badges: any[] = [];
  let unlockedIds = new Set<number>();
  let schoolTop10: any[] = [];
  let classes: any[] = [];
  let classTop10: any[] = [];
  let selectedClassId = Number(searchParams.class_id ?? 0);
  let mySchoolRank: number | null = null;

  if (isSupabaseConfigured()) {
    const supabase = createClient();

    const [bRes, ubRes, topRes, clsRes] = await Promise.all([
      supabase.from('badges').select('*').order('xp_reward', { ascending: true }),
      profile
        ? supabase.from('user_badges').select('badge_id').eq('user_id', profile.id)
        : Promise.resolve({ data: [] }),
      supabase
        .from('profiles')
        .select('id, full_name, username, xp, level')
        .eq('role', 'siswa')
        .order('xp', { ascending: false })
        .order('created_at', { ascending: true })
        .limit(10),
      supabase.from('classes').select('id, name').order('name'),
    ]);

    badges = bRes.data ?? [];
    unlockedIds = new Set((ubRes.data ?? []).map((r: any) => Number(r.badge_id)));
    schoolTop10 = topRes.data ?? [];
    classes = clsRes.data ?? [];

    if (profile?.role === 'siswa' && !schoolTop10.some((s) => s.id === profile.id)) {
      const { count } = await supabase
        .from('profiles')
        .select('id', { count: 'exact', head: true })
        .eq('role', 'siswa')
        .gt('xp', profile.xp);
      mySchoolRank = (count ?? 0) + 1;
    }

    if (selectedClassId === 0 && classes.length > 0) {
      selectedClassId = Number(classes[0].id);
    }

    if (selectedClassId > 0) {
      const { data: cmData } = await supabase
        .from('class_members')
        .select('profiles(id, full_name, xp, level, role)')
        .eq('class_id', selectedClassId);
      classTop10 = (cmData ?? [])
        .map((r: any) => r.profiles)
        .filter((p: any) => p && p.role === 'siswa')
        .sort((a: any, b: any) => b.xp - a.xp)
        .slice(0, 10);
    }
  }

  return (
    <AppShell profile={profile}>
      <div className="space-y-5">
        {/* Header Profil & Progress Bar Level */}
        <section className="glass-panel rounded-3xl p-5 space-y-4">
          <div className="flex flex-wrap items-center justify-between gap-3">
            <div>
              <h1 className="text-lg sm:text-xl font-extrabold">{profile?.full_name ?? 'Profil Gamifikasi'}</h1>
              <p className="text-xs text-slate-500">
                Rumus Level Otomatis: <code>floor(sqrt(totalXp / 100)) + 1</code>
              </p>
            </div>
            <div className="flex items-center gap-2">
              <span className="px-3 py-1 rounded-full bg-amber-500/15 text-amber-500 text-xs font-extrabold inline-flex items-center gap-1">
                <Zap className="w-3.5 h-3.5" /> {progress.totalXp} XP
              </span>
              <span className="px-3.5 py-1 rounded-full bg-gradient-to-r from-indigo-500 to-violet-500 text-white text-xs font-extrabold">
                Level {progress.level}
              </span>
            </div>
          </div>

          <div className="space-y-1.5">
            <div className="flex justify-between text-xs font-semibold">
              <span>Progres Menuju Level {progress.level + 1}</span>
              <span>
                {progress.totalXp} / {progress.nextLevelXp} XP untuk Level {progress.level + 1}
              </span>
            </div>
            <div className="w-full h-3 rounded-full bg-slate-400/20 overflow-hidden">
              <div
                className="h-full bg-gradient-to-r from-emerald-500 to-teal-400 rounded-full transition-all"
                style={{ width: `${progress.progressPercent}%` }}
              />
            </div>
          </div>
        </section>

        {/* Showcase Koleksi Lencana (Unlocked vs Locked Grayscale) */}
        <section className="space-y-3">
          <div className="flex items-center justify-between">
            <h2 className="text-base font-extrabold flex items-center gap-1.5">
              <Award className="w-4 h-4 text-amber-500" /> Koleksi Lencana
            </h2>
            <span className="text-xs text-slate-500">
              {unlockedIds.size} / {badges.length} terbuka
            </span>
          </div>

          <div className="grid grid-cols-2 sm:grid-cols-4 gap-3">
            {badges.map((b) => {
              const unlocked = unlockedIds.has(Number(b.id));
              return (
                <article
                  key={b.id}
                  className={`glass-panel rounded-2xl p-4 text-center space-y-2 relative transition ${
                    unlocked ? 'hover:-translate-y-0.5' : 'grayscale opacity-55'
                  }`}
                >
                  {!unlocked && <Lock className="w-3.5 h-3.5 text-slate-400 absolute top-3 right-3" />}
                  <div className="w-12 h-12 mx-auto rounded-xl bg-amber-500/15 text-amber-500 flex items-center justify-center">
                    <Award className="w-6 h-6" />
                  </div>
                  <h3 className="text-xs sm:text-sm font-extrabold">{b.name}</h3>
                  <p className="text-[11px] text-slate-500 leading-snug">{b.description}</p>
                  <span
                    className={`inline-block text-[11px] font-extrabold px-2.5 py-0.5 rounded-full ${
                      unlocked ? 'bg-emerald-500/15 text-emerald-500' : 'bg-amber-500/15 text-amber-500'
                    }`}
                  >
                    +{b.xp_reward} XP
                  </span>
                </article>
              );
            })}
          </div>
        </section>

        {/* Leaderboard Sekolah & Per-Kelas */}
        <div className="grid grid-cols-1 lg:grid-cols-2 gap-5">
          <section className="space-y-3">
            <h2 className="text-base font-extrabold flex items-center gap-1.5">
              <Trophy className="w-4 h-4 text-amber-500" /> Top 10 Siswa Se-Sekolah
            </h2>
            <div className="space-y-2">
              {schoolTop10.map((s, idx) => (
                <div
                  key={s.id}
                  className={`glass-panel rounded-2xl p-3 flex items-center justify-between gap-2 ${
                    s.id === profile?.id ? 'border-indigo-500 bg-indigo-500/10' : ''
                  }`}
                >
                  <div className="flex items-center gap-3">
                    <span
                      className={`w-8 h-8 rounded-lg flex items-center justify-center text-xs font-extrabold ${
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
                    <div>
                      <div className="text-xs font-bold">{s.full_name}</div>
                      <div className="text-[11px] text-slate-500">Level {s.level}</div>
                    </div>
                  </div>
                  <span className="text-xs font-extrabold text-amber-500">{s.xp} XP</span>
                </div>
              ))}

              {mySchoolRank !== null && profile && (
                <>
                  <div className="text-center text-[11px] font-bold text-slate-400 py-1">
                    — Posisi Peringkat Anda Saat Ini —
                  </div>
                  <div className="glass-panel rounded-2xl p-3 flex items-center justify-between border-indigo-500 bg-indigo-500/10">
                    <div className="flex items-center gap-3">
                      <span className="w-8 h-8 rounded-lg bg-indigo-500 text-white flex items-center justify-center text-xs font-extrabold">
                        #{mySchoolRank}
                      </span>
                      <div>
                        <div className="text-xs font-bold">{profile.full_name} (Anda)</div>
                        <div className="text-[11px] text-slate-500">Level {profile.level}</div>
                      </div>
                    </div>
                    <span className="text-xs font-extrabold text-amber-500">{profile.xp} XP</span>
                  </div>
                </>
              )}
            </div>
          </section>

          <section className="space-y-3">
            <div className="flex items-center justify-between gap-2">
              <h2 className="text-base font-extrabold">Peringkat Per-Kelas</h2>
              {classes.length > 0 && (
                <form method="GET" className="flex items-center gap-1.5">
                  <select
                    name="class_id"
                    defaultValue={String(selectedClassId)}
                    className="px-3 py-1.5 rounded-xl glass-panel text-xs font-bold"
                  >
                    {classes.map((c) => (
                      <option key={c.id} value={c.id}>
                        {c.name}
                      </option>
                    ))}
                  </select>
                  <button
                    type="submit"
                    className="px-2.5 py-1.5 rounded-xl bg-indigo-500 text-white text-xs font-bold"
                  >
                    Lihat
                  </button>
                </form>
              )}
            </div>
            <div className="space-y-2">
              {classTop10.length === 0 ? (
                <div className="glass-panel rounded-2xl p-4 text-xs text-slate-500">
                  Belum ada siswa terdaftar pada kelas ini.
                </div>
              ) : (
                classTop10.map((s, idx) => (
                  <div key={s.id} className="glass-panel rounded-2xl p-3 flex items-center justify-between">
                    <div className="flex items-center gap-3">
                      <span className="w-7 h-7 rounded-lg bg-slate-500/20 flex items-center justify-center text-xs font-extrabold">
                        {idx + 1}
                      </span>
                      <div>
                        <div className="text-xs font-bold">{s.full_name}</div>
                        <div className="text-[11px] text-slate-500">Level {s.level}</div>
                      </div>
                    </div>
                    <span className="text-xs font-extrabold text-amber-500">{s.xp} XP</span>
                  </div>
                ))
              )}
            </div>
          </section>
        </div>
      </div>
    </AppShell>
  );
}
