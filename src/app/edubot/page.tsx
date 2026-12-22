import { AppShell } from '@/components/AppShell';
import { EduBotClient } from '@/components/EduBotClient';
import { getCurrentProfile } from '@/lib/auth';
import { createClient } from '@/lib/supabase/server';
import { isSupabaseConfigured } from '@/lib/supabase/config';

export default async function EduBotPage() {
  const profile = await getCurrentProfile();
  const canGenerate = profile?.role === 'admin' || profile?.role === 'guru' || profile?.role === 'wali_kelas';

  let quizzes: any[] = [];
  let subjects: any[] = [];

  if (canGenerate && isSupabaseConfigured()) {
    const supabase = createClient();
    const [qRes, sRes] = await Promise.all([
      supabase.from('quizzes').select('id, title, subjects(code)').order('id', { ascending: false }),
      supabase.from('subjects').select('id, name, code').order('name'),
    ]);
    quizzes = qRes.data ?? [];
    subjects = sRes.data ?? [];
  }

  return (
    <AppShell profile={profile}>
      <EduBotClient profile={profile} canGenerate={canGenerate} quizzes={quizzes} subjects={subjects} />
    </AppShell>
  );
}
