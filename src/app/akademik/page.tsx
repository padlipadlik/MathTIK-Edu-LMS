import { AppShell } from '@/components/AppShell';
import { AkademikClient } from '@/components/AkademikClient';
import { getCurrentProfile } from '@/lib/auth';
import { createClient } from '@/lib/supabase/server';
import { isSupabaseConfigured } from '@/lib/supabase/config';

export default async function AkademikPage() {
  const profile = await getCurrentProfile();
  let subjects: any[] = [];
  let materials: any[] = [];
  let assignments: any[] = [];
  let submissions: any[] = [];

  if (isSupabaseConfigured()) {
    const supabase = createClient();
    const [sRes, mRes, aRes, subRes] = await Promise.all([
      supabase.from('subjects').select('id, name, code').order('name'),
      supabase.from('materials').select('*, subjects(code, name)').order('created_at', { ascending: false }),
      supabase.from('assignments').select('*, subjects(code, name)').order('due_date', { ascending: true }),
      supabase
        .from('submissions')
        .select('*, profiles(full_name), assignments(title)')
        .order('submitted_at', { ascending: false }),
    ]);
    subjects = sRes.data ?? [];
    materials = mRes.data ?? [];
    assignments = aRes.data ?? [];
    submissions = subRes.data ?? [];
  }

  return (
    <AppShell profile={profile}>
      <AkademikClient
        profile={profile}
        initialSubjects={subjects}
        initialMaterials={materials}
        initialAssignments={assignments}
        initialSubmissions={submissions}
      />
    </AppShell>
  );
}
