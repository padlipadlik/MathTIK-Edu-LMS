/**
 * MathTIK Edu LMS — Forum Diskusi (Like AJAX & Inline Nested Reply Form)
 */
(() => {
    'use strict';

    const cfgEl = document.getElementById('forumConfig');
    if (!cfgEl) {
        return;
    }
    const cfg = JSON.parse(cfgEl.textContent || '{}');

    function escapeHtml(str) {
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    // 1. AJAX Like Post / Reply (cegah multiple-like)
    document.addEventListener('click', async (e) => {
        const likeBtn = e.target.closest('.forum-like-btn');
        if (!likeBtn) {
            return;
        }

        const targetType = likeBtn.getAttribute('data-type');
        const targetId = Number(likeBtn.getAttribute('data-id') || 0);
        if (!targetType || targetId <= 0 || likeBtn.disabled) {
            return;
        }

        likeBtn.disabled = true;

        try {
            const res = await fetch(cfg.likeUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': cfg.csrfToken,
                },
                body: JSON.stringify({ target_type: targetType, target_id: targetId }),
            });

            const data = await res.json();
            if (!res.ok) {
                throw new Error(data.message || 'Gagal menyukai postingan.');
            }

            const countSpan = likeBtn.querySelector('.like-count');
            if (countSpan && typeof data.likes_count === 'number') {
                countSpan.textContent = String(data.likes_count);
            }
            likeBtn.classList.add('is-liked');
        } catch (err) {
            alert(err.message);
        } finally {
            likeBtn.disabled = false;
        }
    });

    // 2. Inline Reply Form ("Balas Komentar Ini" tanpa reload halaman)
    let activeSlot = null;

    function buildRoleBadgeHtml(role) {
        if (role === 'admin') {
            return '<span class="role-badge role-badge--admin"><i class="fa-solid fa-shield-halved"></i> Admin</span>';
        }
        if (role === 'guru' || role === 'wali_kelas') {
            return '<span class="role-badge role-badge--guru"><i class="fa-solid fa-chalkboard-user"></i> Guru</span>';
        }
        return '';
    }

    function createReplyNodeElement(reply, depth) {
        const clampedDepth = Math.min(3, Math.max(1, depth));
        const node = document.createElement('div');
        node.className = `reply-node depth-${clampedDepth}`;
        node.id = `reply-${reply.id}`;
        node.setAttribute('data-depth', String(clampedDepth));

        const initial = escapeHtml((reply.author_name || 'U').charAt(0).toUpperCase());
        const roleBadge = buildRoleBadgeHtml(reply.author_role);

        node.innerHTML = `
            <article class="reply-card glass">
                <div class="forum-author-row">
                    <div class="forum-author-meta">
                        <span class="forum-avatar-sm">${initial}</span>
                        <div>
                            <div style="display:flex;align-items:center;gap:.4rem;flex-wrap:wrap;">
                                <strong style="font-size:.86rem;">${escapeHtml(reply.author_name)}</strong>
                                ${roleBadge}
                            </div>
                            <span class="muted" style="font-size:.74rem;">${escapeHtml(reply.time_ago || 'Baru saja')}</span>
                        </div>
                    </div>
                </div>
                <div class="reply-body" style="font-size:.9rem;line-height:1.58;">${reply.content_html}</div>
                <div class="reply-actions">
                    <button type="button" class="forum-like-btn" data-type="reply" data-id="${Number(reply.id)}">
                        <i class="fa-regular fa-heart"></i>
                        <span class="like-count">${Number(reply.likes_count || 0)}</span>
                    </button>
                    <button type="button" class="forum-reply-trigger" data-parent-id="${Number(reply.id)}" data-author="${escapeHtml(reply.author_name)}">
                        <i class="fa-solid fa-reply"></i> Balas Komentar Ini
                    </button>
                </div>
                <div class="inline-reply-slot" id="inline-reply-slot-${Number(reply.id)}"></div>
            </article>
            <div class="reply-children" id="reply-children-${Number(reply.id)}"></div>
        `;
        return node;
    }

    document.addEventListener('click', (e) => {
        const trigger = e.target.closest('.forum-reply-trigger');
        if (!trigger) {
            return;
        }

        const parentId = Number(trigger.getAttribute('data-parent-id') || 0);
        const authorName = trigger.getAttribute('data-author') || 'komentar';
        const slot = document.getElementById(`inline-reply-slot-${parentId}`);
        if (!slot) {
            return;
        }

        // Toggle tutup jika slot yang sama sedang terbuka
        if (activeSlot === slot && slot.innerHTML !== '') {
            slot.innerHTML = '';
            activeSlot = null;
            return;
        }

        if (activeSlot && activeSlot !== slot) {
            activeSlot.innerHTML = '';
        }
        activeSlot = slot;

        slot.innerHTML = `
            <form class="inline-reply-form glass" method="POST" action="${escapeHtml(cfg.replyUrl)}">
                <input type="hidden" name="_csrf" value="${escapeHtml(cfg.csrfToken)}">
                <input type="hidden" name="parent_id" value="${parentId}">
                <div class="muted" style="font-size:.78rem;font-weight:600;">
                    <i class="fa-solid fa-reply"></i> Membalas <strong>${escapeHtml(authorName)}</strong>
                </div>
                <textarea name="content" placeholder="Tulis balasan Anda... (mendukung **tebal**, *miring*, \`kode\`)" required></textarea>
                <div style="display:flex;gap:.5rem;justify-content:flex-end;">
                    <button type="button" class="forum-reply-trigger js-cancel-inline">Batal</button>
                    <button type="submit" class="btn-primary" style="padding:.48rem .95rem;font-size:.82rem;">
                        <i class="fa-solid fa-paper-plane"></i> Kirim Balasan
                    </button>
                </div>
            </form>
        `;

        const textarea = slot.querySelector('textarea');
        if (textarea) {
            textarea.focus();
        }
    });

    document.addEventListener('click', (e) => {
        if (e.target.closest('.js-cancel-inline')) {
            if (activeSlot) {
                activeSlot.innerHTML = '';
                activeSlot = null;
            }
        }
    });

    // Submit inline reply via AJAX tanpa reload halaman
    document.addEventListener('submit', async (e) => {
        const form = e.target.closest('.inline-reply-form');
        if (!form) {
            return;
        }
        e.preventDefault();

        const submitBtn = form.querySelector('button[type="submit"]');
        const parentId = Number(form.querySelector('input[name="parent_id"]')?.value || 0);
        const content = (form.querySelector('textarea[name="content"]')?.value || '').trim();
        if (!content) {
            return;
        }

        if (submitBtn) {
            submitBtn.disabled = true;
            submitBtn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Mengirim...';
        }

        try {
            const res = await fetch(cfg.replyUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': cfg.csrfToken,
                },
                body: JSON.stringify({ parent_id: parentId, content }),
            });

            const data = await res.json();
            if (!res.ok || data.status !== 'ok' || !data.reply) {
                throw new Error(data.message || 'Gagal mengirim balasan.');
            }

            const parentNode = document.getElementById(`reply-${parentId}`);
            const parentDepth = Number(parentNode?.getAttribute('data-depth') || 1);
            const childrenWrap = document.getElementById(`reply-children-${parentId}`);

            if (childrenWrap) {
                const newNode = createReplyNodeElement(data.reply, parentDepth + 1);
                childrenWrap.appendChild(newNode);
                newNode.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            }

            if (activeSlot) {
                activeSlot.innerHTML = '';
                activeSlot = null;
            }
        } catch (err) {
            alert(err.message);
            if (submitBtn) {
                submitBtn.disabled = false;
                submitBtn.innerHTML = '<i class="fa-solid fa-paper-plane"></i> Kirim Balasan';
            }
        }
    });
})();
