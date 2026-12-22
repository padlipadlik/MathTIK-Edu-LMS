import Link from 'next/link';
import { AppShell } from '@/components/AppShell';
import { ForumThreadClient } from '@/components/ForumThreadClient';
import { getCurrentProfile } from '@/lib/auth';
import { createClient } from '@/lib/supabase/server';
import { isSupabaseConfigured } from '@/lib/supabase/config';
import { timeAgo } from '@/lib/gamification';
import type { ForumReplyNode, UserRole } from '@/types/lms';

function buildReplyTree(flat: any[], likedReplyIds: Set<number>): ForumReplyNode[] {
  const byParent = new Map<number, any[]>();
  const validIds = new Set(flat.map((r) => Number(r.id)));

  for (const r of flat) {
    const pId = r.parent_id && validIds.has(Number(r.parent_id)) ? Number(r.parent_id) : 0;
    const list = byParent.get(pId) ?? [];
    list.push(r);
    byParent.set(pId, list);
  }

  const walk = (parentId: number): ForumReplyNode[] =>
    (byParent.get(parentId) ?? []).map((item) => ({
      id: Number(item.id),
      forum_id: Number(item.forum_id),
      parent_id: item.parent_id ? Number(item.parent_id) : null,
      user_id: item.user_id,
      content: item.content,
      likes_count: Number(item.likes_count ?? 0),
      created_at: item.created_at,
      author_name: item.profiles?.full_name ?? 'Pengguna',
      author_role: (item.profiles?.role ?? 'siswa') as UserRole,
      is_liked: likedReplyIds.has(Number(item.id)),
      children: walk(Number(item.id)),
    }));

  return walk(0);
}

export default async function ForumThreadPage({ params }: { params: { id: string } }) {
  const profile = await getCurrentProfile();
  const forumId = Number(params.id);

  if (!isSupabaseConfigured()) {
    return (
      <AppShell profile={profile}>
        <div className="glass-panel rounded-2xl p-6 text-sm">Supabase belum dikonfigurasi.</div>
      </AppShell>
    );
  }

  const supabase = createClient();
  const { data: thread } = await supabase
    .from('forums')
    .select('*, profiles(full_name, role), subjects(name, code)')
    .eq('id', forumId)
    .single();

  if (!thread) {
    return (
      <AppShell profile={profile}>
        <div className="glass-panel rounded-2xl p-6 text-sm space-y-3">
          <p>Topik diskusi tidak ditemukan.</p>
          <Link href="/forum" className="text-indigo-500 font-bold">← Kembali ke Forum</Link>
        </div>
      </AppShell>
    );
  }

  const { data: rawReplies } = await supabase
    .from('forum_replies')
    .select('*, profiles(full_name, role)')
    .eq('forum_id', forumId)
    .order('created_at', { ascending: true });

  const likedReplyIds = new Set<number>();
  let threadLiked = false;

  if (profile) {
    const { data: likes } = await supabase
      .from('forum_likes')
      .select('target_type, target_id')
      .eq('user_id', profile.id);
    for (const l of likes ?? []) {
      if (l.target_type === 'forum' && Number(l.target_id) === forumId) threadLiked = true;
      if (l.target_type === 'reply') likedReplyIds.add(Number(l.target_id));
    }
  }

  const tree = buildReplyTree(rawReplies ?? [], likedReplyIds);

  return (
    <AppShell profile={profile}>
      <ForumThreadClient
        profile={profile}
        thread={{ ...thread, time_ago: timeAgo(thread.created_at), is_liked: threadLiked }}
        initialTree={tree}
        totalReplies={(rawReplies ?? []).length}
      />
    </AppShell>
  );
}
