'use client';

import React from 'react';
import Link from 'next/link';
import { usePathname, useRouter } from 'next/navigation';
import {
  Bot,
  Briefcase,
  ClipboardCheck,
  Home,
  LogOut,
  MessageSquare,
  Moon,
  Shield,
  Sun,
  Trophy,
  Zap,
  BookOpen,
} from 'lucide-react';
import type { Profile } from '@/types/lms';
import { useTheme } from '@/components/ThemeProvider';
import { createClient } from '@/lib/supabase/client';
import { isSupabaseConfigured } from '@/lib/supabase/config';

interface AppShellProps {
  profile: Profile | null;
  children: React.ReactNode;
}

export function AppShell({ profile, children }: AppShellProps) {
  const pathname = usePathname();
  const router = useRouter();
  const { theme, toggleTheme } = useTheme();

  const handleLogout = async () => {
    if (isSupabaseConfigured()) {
      const supabase = createClient();
      await supabase.auth.signOut();
    }
    router.push('/login');
    router.refresh();
  };

  const navItems = [
    { href: '/', label: 'Home', icon: Home },
    { href: '/akademik', label: 'Tugas', icon: BookOpen },
    { href: '/cbt', label: 'CBT', icon: ClipboardCheck },
    { href: '/forum', label: 'Forum', icon: MessageSquare },
    { href: '/gamification', label: 'Rank', icon: Trophy },
    { href: '/edubot', label: 'EduBot', icon: Bot },
    { href: '/pkl', label: 'PKL', icon: Briefcase },
  ];

  const isStaff = profile?.role === 'admin' || profile?.role === 'guru' || profile?.role === 'wali_kelas';

  return (
    <div className="lg:pl-64">
      {/* Compact Sticky Header */}
      <header className="glass-panel sticky top-0 z-30 flex items-center justify-between gap-3 px-4 py-3 border-x-0 border-t-0">
        <div className="flex items-center gap-3 min-w-0">
          <div className="w-10 h-10 rounded-full bg-gradient-to-br from-indigo-500 to-violet-500 text-white font-extrabold flex items-center justify-center shrink-0 shadow-md shadow-indigo-500/30">
            {(profile?.full_name?.[0] || 'M').toUpperCase()}
          </div>
          <div className="px-3 py-1 rounded-full bg-indigo-500/10 border border-indigo-500/20 min-w-0">
            <div className="text-[11px] font-bold text-indigo-500 leading-tight">
              {profile ? `${profile.role.replace('_', ' ').toUpperCase()} · Lvl ${profile.level}` : 'Mode Preview'}
            </div>
            <div className="text-xs sm:text-sm font-bold truncate">
              {profile?.full_name ?? 'Tamu MathTIK'}
            </div>
          </div>
        </div>

        <div className="flex items-center gap-2 shrink-0">
          <span className="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-amber-500/15 text-amber-500 border border-amber-500/25 text-xs font-extrabold">
            <Zap className="w-3.5 h-3.5" />
            {profile?.xp ?? 0} XP
          </span>
          <button
            type="button"
            onClick={toggleTheme}
            aria-label="Ganti Tema Dark atau Light"
            className="w-9 h-9 rounded-xl glass-panel flex items-center justify-center hover:border-indigo-500 transition active:scale-95"
          >
            {theme === 'dark' ? <Sun className="w-4 h-4 text-amber-400" /> : <Moon className="w-4 h-4 text-indigo-500" />}
          </button>
          {profile && (
            <button
              type="button"
              onClick={handleLogout}
              title="Keluar"
              className="w-9 h-9 rounded-xl glass-panel flex items-center justify-center hover:border-red-500 hover:text-red-500 transition active:scale-95"
            >
              <LogOut className="w-4 h-4" />
            </button>
          )}
        </div>
      </header>

      {/* Main Content */}
      <main className="max-w-6xl mx-auto px-4 py-5">{children}</main>

      {/* Mobile Bottom Nav -> Desktop Sidebar (>1024px) */}
      <nav
        aria-label="Navigasi Utama"
        className="glass-panel fixed z-40 bottom-3 left-3 right-3 h-16 rounded-2xl grid grid-cols-5 items-center px-1 lg:inset-y-0 lg:left-0 lg:right-auto lg:w-64 lg:h-screen lg:rounded-none lg:border-y-0 lg:border-l-0 lg:flex lg:flex-col lg:items-stretch lg:gap-1 lg:p-4"
      >
        <div className="hidden lg:flex items-center gap-2.5 px-3 pb-4 mb-2 border-b border-slate-400/20 text-indigo-500 font-extrabold text-lg">
          <span>√x</span>
          <span>MathTIK Edu</span>
        </div>

        {navItems.slice(0, 5).map((item) => {
          const Icon = item.icon;
          const active = item.href === '/' ? pathname === '/' : pathname.startsWith(item.href);
          return (
            <Link
              key={item.href}
              href={item.href}
              className={`relative flex flex-col lg:flex-row items-center lg:justify-start justify-center gap-1 lg:gap-3 py-1.5 lg:px-3.5 lg:py-2.5 rounded-xl text-[11px] lg:text-sm font-semibold transition ${
                active
                  ? 'text-indigo-500 font-bold bg-indigo-500/10 shadow-[0_0_16px_-4px_rgba(99,102,241,0.45)]'
                  : 'text-slate-500 dark:text-slate-400 hover:text-indigo-500 hover:bg-indigo-500/5'
              }`}
            >
              <Icon className="w-5 h-5 lg:w-4 lg:h-4" />
              <span>{item.label}</span>
            </Link>
          );
        })}

        {/* Link tambahan khusus Desktop Sidebar */}
        {navItems.slice(5).map((item) => {
          const Icon = item.icon;
          const active = pathname.startsWith(item.href);
          return (
            <Link
              key={item.href}
              href={item.href}
              className={`hidden lg:flex items-center gap-3 px-3.5 py-2.5 rounded-xl text-sm font-semibold transition ${
                active
                  ? 'text-indigo-500 font-bold bg-indigo-500/10'
                  : 'text-slate-500 dark:text-slate-400 hover:text-indigo-500 hover:bg-indigo-500/5'
              }`}
            >
              <Icon className="w-4 h-4" />
              <span>{item.label}</span>
            </Link>
          );
        })}

        {isStaff && (
          <Link
            href="/admin"
            className={`hidden lg:flex items-center gap-3 px-3.5 py-2.5 rounded-xl text-sm font-semibold transition mt-auto ${
              pathname.startsWith('/admin')
                ? 'text-amber-500 font-bold bg-amber-500/10'
                : 'text-slate-500 dark:text-slate-400 hover:text-amber-500 hover:bg-amber-500/10'
            }`}
          >
            <Shield className="w-4 h-4" />
            <span>Panel Guru/Admin</span>
          </Link>
        )}
      </nav>
    </div>
  );
}
