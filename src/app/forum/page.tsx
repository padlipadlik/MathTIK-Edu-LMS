import { AppShell } from '@/components/AppShell';
import { ForumListClient } from '@/components/ForumListClient';
import { getCurrentProfile } from '@/lib/auth';
import { createClient } from '@/lib/supabase/server';
import { isSupabaseConfigured } from '@/lib/supabase/config';
import { timeAgo } from '@/lib/gamification';

export default async function ForumPage({
  searchParams,
}: {
  searchParams: { category?: string; subject_id?: string };
}) {
  const profile = await getCurrentProfile();
  const category = searchParams.category ?? 'all';
  const subjectId = Number(searchParams.subject_id ?? 0);

  let threads: any[] = [];
  let subjects: any[] = [];

  if (isSupabaseConfigured()) {
    const supabase = createClient();

    let query = supabase
      .from('forums')
      .select('*, profiles(full_name, role), subjects(name, code), forum_replies(id)')
      .order('created_at', { ascending: false });

    if (category === 'umum') {
      query = query.is('subject_id', null);
    } else if (category === 'mapel') {
      query = query.not('subject_id', 'is', null);
      if (subjectId > 0) {
        query = query.eq('subject_id', subjectId);
      }
    }

    const [tRes, sRes] = await Promise.all([
      query,
      supabase.from('subjects').select('id, name, code').order('name'),
    ]);

    threads = (tRes.data ?? []).map((t: any) => ({
      ...t,
      reply_count: Array.isArray(t.forum_replies) ? t.forum_replies.length : 0,
      time_ago: timeAgo(t.created_at),
    }));
    subjects = sRes.data ?? [];
  }

  return (
    <AppShell profile={profile}>
      <ForumListClient
        profile={profile}
        initialThreads={threads}
        subjects={subjects}
        activeCategory={category}
      />
    </AppShell>
  );
}
