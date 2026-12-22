import { AppShell } from '@/components/AppShell';
import { PklClient } from '@/components/PklClient';
import { getCurrentProfile } from '@/lib/auth';
import { createClient } from '@/lib/supabase/server';
import { isSupabaseConfigured } from '@/lib/supabase/config';

export default async function PklPage() {
  const profile = await getCurrentProfile();
  let entries: any[] = [];

  if (isSupabaseConfigured() && profile) {
    const supabase = createClient();
    const { data } = await supabase
      .from('pkl_entries')
      .select('*, profiles(full_name)')
      .order('date', { ascending: false });
    entries = data ?? [];
  }

  return (
    <AppShell profile={profile}>
      <PklClient profile={profile} initialEntries={entries} />
    </AppShell>
  );
}
