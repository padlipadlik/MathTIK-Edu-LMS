import { redirect } from 'next/navigation';
import { AppShell } from '@/components/AppShell';
import { AdminClient } from '@/components/AdminClient';
import { getCurrentProfile } from '@/lib/auth';
import { createClient } from '@/lib/supabase/server';
import { isSupabaseConfigured } from '@/lib/supabase/config';

export default async function AdminPage() {
  const profile = await getCurrentProfile();
  if (profile && !['admin', 'guru', 'wali_kelas'].includes(profile.role)) {
    redirect('/');
  }

  let classes: any[] = [];
  let subjects: any[] = [];
  let users: any[] = [];

  if (isSupabaseConfigured() && profile) {
    const supabase = createClient();
    const [cRes, sRes, uRes] = await Promise.all([
      supabase.from('classes').select('*').order('name'),
      supabase.from('subjects').select('*, classes(name)').order('name'),
      supabase.from('profiles').select('id, full_name, email, role, xp, level').order('created_at', { ascending: false }),
    ]);
    classes = cRes.data ?? [];
    subjects = sRes.data ?? [];
    users = uRes.data ?? [];
  }

  return (
    <AppShell profile={profile}>
      <AdminClient profile={profile} initialClasses={classes} initialSubjects={subjects} initialUsers={users} />
    </AppShell>
  );
}
