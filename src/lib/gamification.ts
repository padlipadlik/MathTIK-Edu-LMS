import type { SupabaseClient } from '@supabase/supabase-js';

export function calculateLevel(totalXp: number): number {
  const safe = Math.max(0, totalXp);
  return Math.floor(Math.sqrt(safe / 100)) + 1;
}

export function minXpForLevel(level: number): number {
  const safeLvl = Math.max(1, level);
  return Math.pow(safeLvl - 1, 2) * 100;
}

export function levelProgress(totalXp: number) {
  const safeXp = Math.max(0, totalXp);
  const level = calculateLevel(safeXp);
  const currentLevelXp = minXpForLevel(level);
  const nextLevelXp = minXpForLevel(level + 1);
  const span = Math.max(1, nextLevelXp - currentLevelXp);
  const xpInLevel = Math.max(0, safeXp - currentLevelXp);
  const progressPercent = Math.min(100, Math.round((xpInLevel / span) * 100));

  return {
    totalXp: safeXp,
    level,
    currentLevelXp,
    nextLevelXp,
    progressPercent,
  };
}

export function timeAgo(isoDate: string): string {
  const ts = new Date(isoDate).getTime();
  if (Number.isNaN(ts)) return isoDate;
  const diffSec = Math.max(0, Math.floor((Date.now() - ts) / 1000));
  if (diffSec < 60) return 'Baru saja';
  if (diffSec < 3600) return `${Math.floor(diffSec / 60)} menit yang lalu`;
  if (diffSec < 86400) return `${Math.floor(diffSec / 3600)} jam yang lalu`;
  if (diffSec < 604800) return `${Math.floor(diffSec / 86400)} hari yang lalu`;
  return new Date(ts).toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' });
}

export async function awardXpAndCheckBadges(
  supabase: SupabaseClient,
  userId: string,
  xpAmount: number
): Promise<{ totalXp: number; newLevel: number; leveledUp: boolean; unlockedBadges: string[] }> {
  let totalXp = 0;
  let newLevel = 1;
  let leveledUp = false;

  if (xpAmount > 0) {
    const { data: rpcRes } = await supabase.rpc('award_user_xp', {
      p_user_id: userId,
      p_amount: xpAmount,
    });
    const row = Array.isArray(rpcRes) ? rpcRes[0] : rpcRes;
    if (row) {
      totalXp = Number(row.total_xp ?? 0);
      newLevel = Number(row.new_level ?? 1);
      leveledUp = newLevel > Number(row.old_level ?? 1);
    }
  }

  // Periksa milestone badge: First Step, Quiz Master, Forum Guru, PKL Champion
  const { data: allBadges } = await supabase.from('badges').select('id, name, xp_reward');
  const { data: owned } = await supabase.from('user_badges').select('badge_id').eq('user_id', userId);
  const ownedIds = new Set((owned ?? []).map((o) => Number(o.badge_id)));
  const unlockedBadges: string[] = [];

  for (const badge of allBadges ?? []) {
    if (ownedIds.has(Number(badge.id))) continue;

    let eligible = false;
    if (badge.name === 'First Step') {
      const { count } = await supabase.from('submissions').select('id', { count: 'exact', head: true }).eq('student_id', userId);
      eligible = (count ?? 0) >= 1;
    } else if (badge.name === 'Quiz Master') {
      const { count } = await supabase
        .from('quiz_attempts')
        .select('id', { count: 'exact', head: true })
        .eq('student_id', userId)
        .gte('score', 100);
      eligible = (count ?? 0) >= 1;
    } else if (badge.name === 'Forum Guru') {
      const { count: fCount } = await supabase.from('forums').select('id', { count: 'exact', head: true }).eq('user_id', userId);
      const { count: rCount } = await supabase.from('forum_replies').select('id', { count: 'exact', head: true }).eq('user_id', userId);
      eligible = ((fCount ?? 0) + (rCount ?? 0)) > 5;
    } else if (badge.name === 'PKL Champion') {
      const { count } = await supabase
        .from('pkl_entries')
        .select('id', { count: 'exact', head: true })
        .eq('student_id', userId)
        .eq('status', 'approved');
      eligible = (count ?? 0) >= 30;
    }

    if (eligible) {
      const { error } = await supabase.from('user_badges').insert({ user_id: userId, badge_id: badge.id });
      if (!error) {
        unlockedBadges.push(badge.name);
        if (badge.xp_reward > 0) {
          await supabase.rpc('award_user_xp', { p_user_id: userId, p_amount: badge.xp_reward });
        }
      }
    }
  }

  return { totalXp, newLevel, leveledUp, unlockedBadges };
}
