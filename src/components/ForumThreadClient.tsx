'use client';

import React, { useState } from 'react';
import Link from 'next/link';
import { ArrowLeft, Heart, Reply, Send } from 'lucide-react';
import type { ForumReplyNode, Profile, UserRole } from '@/types/lms';
import { createClient } from '@/lib/supabase/client';
import { awardXpAndCheckBadges, timeAgo } from '@/lib/gamification';

function RoleBadge({ role }: { role: UserRole }) {
  if (role === 'admin') {
    return (
      <span className="px-2 py-0.5 rounded-full bg-amber-500/15 text-amber-500 font-extrabold text-[10px]">
        Admin
      </span>
    );
  }
  if (role === 'guru' || role === 'wali_kelas') {
    return (
      <span className="px-2 py-0.5 rounded-full bg-emerald-500/15 text-emerald-500 font-extrabold text-[10px]">
        Guru
      </span>
    );
  }
  return null;
}

function insertReplyIntoTree(nodes: ForumReplyNode[], newNode: ForumReplyNode): ForumReplyNode[] {
  if (!newNode.parent_id) {
    return [...nodes, newNode];
  }
  return nodes.map((n) => {
    if (n.id === newNode.parent_id) {
      return { ...n, children: [...n.children, newNode] };
    }
    if (n.children.length > 0) {
      return { ...n, children: insertReplyIntoTree(n.children, newNode) };
    }
    return n;
  });
}

export function ForumThreadClient({
  profile,
  thread,
  initialTree,
  totalReplies,
}: {
  profile: Profile | null;
  thread: any;
  initialTree: ForumReplyNode[];
  totalReplies: number;
}) {
  const [tree, setTree] = useState<ForumReplyNode[]>(initialTree);
  const [replyCount, setReplyCount] = useState(totalReplies);
  const [threadLikes, setThreadLikes] = useState<number>(Number(thread.likes_count ?? 0));
  const [threadLiked, setThreadLiked] = useState<boolean>(Boolean(thread.is_liked));

  const [rootContent, setRootContent] = useState('');
  const [activeInlineParentId, setActiveInlineParentId] = useState<number | null>(null);
  const [inlineContent, setInlineContent] = useState('');

  const handleLike = async (targetType: 'forum' | 'reply', targetId: number, onSuccess: (cnt: number) => void) => {
    if (!profile) return;
    const supabase = createClient();
    const { data, error } = await supabase.rpc('toggle_forum_like', {
      p_target_type: targetType,
      p_target_id: targetId,
    });
    if (!error && data) {
      const row = Array.isArray(data) ? data[0] : data;
      if (row) onSuccess(Number(row.likes_count ?? 0));
    }
  };

  const submitReply = async (parentId: number | null, contentText: string) => {
    if (!profile || !contentText.trim()) return;
    const supabase = createClient();
    const { data, error } = await supabase
      .from('forum_replies')
      .insert({
        forum_id: thread.id,
        parent_id: parentId,
        user_id: profile.id,
        content: contentText.trim(),
      })
      .select('id, forum_id, parent_id, user_id, content, likes_count, created_at')
      .single();

    if (error || !data) {
      alert(error?.message ?? 'Gagal mengirim balasan.');
      return;
    }

    if (profile.role === 'siswa') {
      await awardXpAndCheckBadges(supabase, profile.id, 10);
    }

    const newNode: ForumReplyNode = {
      id: Number(data.id),
      forum_id: Number(data.forum_id),
      parent_id: data.parent_id ? Number(data.parent_id) : null,
      user_id: data.user_id,
      content: data.content,
      likes_count: 0,
      created_at: data.created_at,
      author_name: profile.full_name,
      author_role: profile.role,
      is_liked: false,
      children: [],
    };

    setTree((prev) => insertReplyIntoTree(prev, newNode));
    setReplyCount((c) => c + 1);
  };

  const renderNodes = (nodes: ForumReplyNode[], depth: number): React.ReactNode =>
    nodes.map((node) => {
      const indentClass =
        depth === 1
          ? ''
          : depth === 2
            ? 'ml-4 sm:ml-7 pl-3.5 border-l-2 border-indigo-500/40'
            : 'ml-4 sm:ml-7 pl-3.5 border-l-2 border-emerald-500/40';

      return (
        <div key={node.id} className={`space-y-2.5 ${indentClass}`}>
          <article className="glass-panel rounded-2xl p-3.5 space-y-2">
            <div className="flex items-center gap-2 text-xs">
              <strong>{node.author_name}</strong>
              <RoleBadge role={node.author_role} />
              <span className="text-slate-500">· {timeAgo(node.created_at)}</span>
            </div>

            <p className="text-xs sm:text-sm leading-relaxed whitespace-pre-wrap">{node.content}</p>

            <div className="flex items-center gap-2">
              <button
                type="button"
                onClick={() =>
                  handleLike('reply', node.id, (cnt) => {
                    const updateLikes = (arr: ForumReplyNode[]): ForumReplyNode[] =>
                      arr.map((n) =>
                        n.id === node.id
                          ? { ...n, likes_count: cnt, is_liked: true }
                          : { ...n, children: updateLikes(n.children) }
                      );
                    setTree(updateLikes);
                  })
                }
                className={`px-2.5 py-1 rounded-full border text-xs font-bold inline-flex items-center gap-1 ${
                  node.is_liked ? 'border-indigo-500 bg-indigo-500/15 text-indigo-500' : 'border-slate-400/25'
                }`}
              >
                <Heart className="w-3 h-3" /> {node.likes_count}
              </button>

              {profile && (
                <button
                  type="button"
                  onClick={() => {
                    setActiveInlineParentId(activeInlineParentId === node.id ? null : node.id);
                    setInlineContent('');
                  }}
                  className="px-2.5 py-1 rounded-full border border-slate-400/25 text-xs font-bold inline-flex items-center gap-1 hover:border-indigo-500"
                >
                  <Reply className="w-3 h-3" /> Balas Komentar Ini
                </button>
              )}
            </div>

            {activeInlineParentId === node.id && (
              <form
                onSubmit={async (e) => {
                  e.preventDefault();
                  await submitReply(node.id, inlineContent);
                  setActiveInlineParentId(null);
                  setInlineContent('');
                }}
                className="pt-2 space-y-2"
              >
                <textarea
                  value={inlineContent}
                  onChange={(e) => setInlineContent(e.target.value)}
                  rows={2}
                  placeholder={`Membalas ${node.author_name}...`}
                  required
                  className="w-full px-3 py-2 rounded-xl border border-slate-400/30 bg-white/70 dark:bg-slate-900/70 text-xs"
                />
                <div className="flex justify-end gap-2">
                  <button
                    type="button"
                    onClick={() => setActiveInlineParentId(null)}
                    className="px-3 py-1.5 rounded-lg border text-xs font-bold"
                  >
                    Batal
                  </button>
                  <button type="submit" className="px-3 py-1.5 rounded-lg bg-indigo-500 text-white text-xs font-bold">
                    Kirim Balasan
                  </button>
                </div>
              </form>
            )}
          </article>

          {node.children.length > 0 && <div className="space-y-2.5">{renderNodes(node.children, depth + 1)}</div>}
        </div>
      );
    });

  return (
    <div className="space-y-4">
      <Link href="/forum" className="inline-flex items-center gap-1 text-xs font-bold text-indigo-500 hover:underline">
        <ArrowLeft className="w-3.5 h-3.5" /> Kembali ke Forum
      </Link>

      {/* Thread Utama */}
      <article className="glass-panel rounded-3xl p-5 space-y-3">
        <div className="flex items-center justify-between gap-2 flex-wrap">
          <div className="flex items-center gap-2 text-xs">
            <strong>{thread.profiles?.full_name ?? 'Pengguna'}</strong>
            <RoleBadge role={(thread.profiles?.role ?? 'siswa') as UserRole} />
            <span className="text-slate-500">· {thread.time_ago}</span>
          </div>
          <span className="text-xs font-bold px-2.5 py-0.5 rounded-full bg-indigo-500/15 text-indigo-500">
            {thread.subjects?.name ?? 'Umum'}
          </span>
        </div>

        <h1 className="text-lg sm:text-xl font-extrabold">{thread.title}</h1>
        <p className="text-sm leading-relaxed whitespace-pre-wrap">{thread.content}</p>

        <div className="flex items-center gap-3 pt-2 border-t border-slate-400/20">
          <button
            type="button"
            onClick={() =>
              handleLike('forum', thread.id, (cnt) => {
                setThreadLikes(cnt);
                setThreadLiked(true);
              })
            }
            className={`px-3 py-1 rounded-full border text-xs font-bold inline-flex items-center gap-1 ${
              threadLiked ? 'border-indigo-500 bg-indigo-500/15 text-indigo-500' : 'border-slate-400/25'
            }`}
          >
            <Heart className="w-3.5 h-3.5" /> {threadLikes} Suka
          </button>
          <span className="text-xs font-bold text-slate-500">{replyCount} Balasan</span>
        </div>
      </article>

      {/* Form Balasan Root */}
      {profile && (
        <form
          onSubmit={async (e) => {
            e.preventDefault();
            await submitReply(null, rootContent);
            setRootContent('');
          }}
          className="glass-panel rounded-2xl p-4 space-y-2.5"
        >
          <textarea
            value={rootContent}
            onChange={(e) => setRootContent(e.target.value)}
            rows={3}
            placeholder="Tulis balasan Anda pada topik ini..."
            required
            className="w-full px-3 py-2 rounded-xl border border-slate-400/30 bg-white/70 dark:bg-slate-900/70 text-sm"
          />
          <div className="flex justify-end">
            <button
              type="submit"
              className="px-4 py-2 rounded-xl bg-indigo-500 text-white text-xs font-bold inline-flex items-center gap-1.5"
            >
              <Send className="w-3.5 h-3.5" /> Kirim Balasan
            </button>
          </div>
        </form>
      )}

      {/* Pohon Balasan Bertingkat */}
      <section className="space-y-3">
        <h2 className="text-sm font-extrabold">Diskusi &amp; Balasan ({replyCount})</h2>
        {tree.length === 0 ? (
          <div className="glass-panel rounded-2xl p-5 text-center text-xs text-slate-500">
            Belum ada balasan. Jadilah yang pertama membantu menjawab!
          </div>
        ) : (
          <div className="space-y-3">{renderNodes(tree, 1)}</div>
        )}
      </section>
    </div>
  );
}
