<?php
use App\Controllers\ForumController;

/**
 * Fungsi rekursif untuk merender pohon balasan bertingkat (Level 1, Level 2, Level 3+)
 *
 * @param array<int, array<string, mixed>> $nodes
 */
$renderReplyNodes = static function (array $nodes, int $depth = 1) use (&$renderReplyNodes): void {
    $visualDepth = min(3, max(1, $depth));
    foreach ($nodes as $reply):
        $rId   = (int) $reply['id'];
        $rRole = (string) ($reply['author_role'] ?? 'siswa');
?>
    <div class="reply-node depth-<?= e((string) $visualDepth) ?>" id="reply-<?= e((string) $rId) ?>" data-depth="<?= e((string) $visualDepth) ?>">
        <article class="reply-card glass">
            <div class="forum-author-row">
                <div class="forum-author-meta">
                    <span class="forum-avatar-sm"><?= e(strtoupper(substr((string) ($reply['author_name'] ?? 'U'), 0, 1))) ?></span>
                    <div>
                        <div style="display:flex;align-items:center;gap:.4rem;flex-wrap:wrap;">
                            <strong style="font-size:.86rem;"><?= e($reply['author_name']) ?></strong>
                            <?php if ($rRole === 'admin'): ?>
                                <span class="role-badge role-badge--admin">
                                    <i class="fa-solid fa-shield-halved"></i> Admin
                                </span>
                            <?php elseif (in_array($rRole, ['guru', 'wali_kelas'], true)): ?>
                                <span class="role-badge role-badge--guru">
                                    <i class="fa-solid fa-chalkboard-user"></i> Guru
                                </span>
                            <?php endif; ?>
                        </div>
                        <span class="muted" style="font-size:.74rem;"><?= e($reply['time_ago']) ?></span>
                    </div>
                </div>
            </div>

            <div class="reply-body" style="font-size:.9rem;line-height:1.58;">
                <?= ForumController::renderSafeMarkdown((string) $reply['content']) ?>
            </div>

            <div class="reply-actions">
                <button type="button"
                        class="forum-like-btn <?= !empty($reply['is_liked']) ? 'is-liked' : '' ?>"
                        data-type="reply"
                        data-id="<?= e((string) $rId) ?>">
                    <i class="fa-regular fa-heart"></i>
                    <span class="like-count"><?= e((string) ($reply['likes_count'] ?? 0)) ?></span>
                </button>

                <button type="button"
                        class="forum-reply-trigger"
                        data-parent-id="<?= e((string) $rId) ?>"
                        data-author="<?= e($reply['author_name']) ?>">
                    <i class="fa-solid fa-reply"></i> Balas Komentar Ini
                </button>
            </div>

            <!-- Slot Inline Reply Form muncul tepat di bawah komentar target tanpa reload -->
            <div class="inline-reply-slot" id="inline-reply-slot-<?= e((string) $rId) ?>"></div>
        </article>

        <div class="reply-children" id="reply-children-<?= e((string) $rId) ?>">
            <?php if (!empty($reply['children'])): ?>
                <?php $renderReplyNodes($reply['children'], $depth + 1); ?>
            <?php endif; ?>
        </div>
    </div>
<?php
    endforeach;
};
?>

<link rel="stylesheet" href="<?= e(base_url('assets/css/forum.css')) ?>">

<div style="margin-bottom: 0.85rem;">
    <a href="<?= e(base_url('/forum')) ?>" class="section-link">
        <i class="fa-solid fa-arrow-left"></i> Kembali ke Daftar Forum
    </a>
</div>

<?php if (!empty($success)): ?>
    <div class="alert alert-success glass"><?= e($success) ?></div>
<?php endif; ?>
<?php if (!empty($error)): ?>
    <div class="alert alert-error glass"><?= e($error) ?></div>
<?php endif; ?>
<?php if (!empty($xpNotice)): ?>
    <div class="alert alert-success glass">
        <i class="fa-solid fa-bolt"></i>
        <strong>+<?= e((string) ($xpNotice['amount'] ?? 10)) ?> XP</strong> — <?= e($xpNotice['reason'] ?? 'Aktif di forum!') ?>
    </div>
<?php endif; ?>

<!-- Thread Utama -->
<article class="card glass" style="padding: 1.25rem; margin-bottom: 1rem;">
    <div class="forum-author-row" style="margin-bottom: 0.75rem;">
        <div class="forum-author-meta">
            <span class="forum-avatar-sm" style="width: 40px; height: 40px;">
                <?= e(strtoupper(substr((string) ($thread['author_name'] ?? 'U'), 0, 1))) ?>
            </span>
            <div>
                <div style="display:flex;align-items:center;gap:.45rem;flex-wrap:wrap;">
                    <strong><?= e($thread['author_name']) ?></strong>
                    <?php if (($thread['author_role'] ?? '') === 'admin'): ?>
                        <span class="role-badge role-badge--admin"><i class="fa-solid fa-shield-halved"></i> Admin</span>
                    <?php elseif (in_array($thread['author_role'] ?? '', ['guru', 'wali_kelas'], true)): ?>
                        <span class="role-badge role-badge--guru"><i class="fa-solid fa-chalkboard-user"></i> Guru</span>
                    <?php endif; ?>
                </div>
                <span class="muted" style="font-size: 0.78rem;"><?= e($thread['time_ago']) ?></span>
            </div>
        </div>

        <?php if (!empty($thread['subject_name'])): ?>
            <span class="subject-tag"><i class="fa-solid fa-book-open"></i> <?= e($thread['subject_name']) ?></span>
        <?php else: ?>
            <span class="subject-tag"><i class="fa-solid fa-globe"></i> Umum</span>
        <?php endif; ?>
    </div>

    <h1 style="font-size: 1.28rem; margin-bottom: 0.75rem;"><?= e($thread['title']) ?></h1>

    <div style="font-size: 0.94rem; line-height: 1.68; margin-bottom: 1rem;">
        <?= ForumController::renderSafeMarkdown((string) $thread['content']) ?>
    </div>

    <div class="forum-stats-row">
        <div class="forum-stat-pills">
            <button type="button"
                    class="forum-like-btn <?= !empty($thread['is_liked']) ? 'is-liked' : '' ?>"
                    data-type="forum"
                    data-id="<?= e((string) $thread['id']) ?>">
                <i class="fa-regular fa-heart"></i>
                <span class="like-count"><?= e((string) ($thread['likes_count'] ?? 0)) ?></span> Suka
            </button>
            <span class="badge-pill" style="margin:0;">
                <i class="fa-regular fa-comment-dots"></i>
                <?= e((string) ($replyCount ?? 0)) ?> Balasan
            </span>
        </div>
    </div>
</article>

<!-- Form Balasan Utama (Level 1) -->
<section class="forum-compose-card glass" aria-label="Tulis Balasan">
    <form method="POST" action="<?= e(base_url('/forum/' . (int) $thread['id'] . '/reply')) ?>" class="stack-form">
        <input type="hidden" name="_csrf" value="<?= e($csrfToken ?? '') ?>">
        <label>
            Tulis Balasan Anda
            <textarea name="content" rows="3" placeholder="Bagikan penjelasan, solusi, atau potongan kode..." required></textarea>
        </label>
        <div style="display:flex;justify-content:flex-end;">
            <button type="submit" class="btn-primary">
                <i class="fa-solid fa-paper-plane"></i> Kirim Balasan
            </button>
        </div>
    </form>
</section>

<!-- Daftar Balasan Bertingkat (Nested / Threaded Replies) -->
<section aria-label="Komentar Diskusi">
    <div class="section-header">
        <h2 class="section-title">Diskusi &amp; Balasan (<?= e((string) ($replyCount ?? 0)) ?>)</h2>
    </div>

    <div class="reply-tree">
        <?php if (empty($replyTree)): ?>
            <div class="card glass muted" style="text-align:center;padding:1.5rem;">
                Belum ada balasan. Jadilah yang pertama membantu menjawab!
            </div>
        <?php else: ?>
            <?php $renderReplyNodes($replyTree, 1); ?>
        <?php endif; ?>
    </div>
</section>

<?php
$forumConfig = [
    'csrfToken' => (string) ($csrfToken ?? ''),
    'replyUrl'  => base_url('/forum/' . (int) $thread['id'] . '/reply'),
    'likeUrl'   => base_url('/forum/like'),
];
?>
<script id="forumConfig" type="application/json"><?= json_encode($forumConfig, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?></script>
<script src="<?= e(base_url('assets/js/forum.js')) ?>" defer></script>
