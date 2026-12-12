<link rel="stylesheet" href="<?= e(base_url('assets/css/cbt.css')) ?>">

<section class="cbt-result-shell">
    <?php if (!empty($error) || empty($attempt)): ?>
        <div class="card glass">
            <div class="alert alert-error"><?= e($error ?? 'Hasil ujian tidak tersedia.') ?></div>
            <a href="<?= e(base_url('/')) ?>" class="btn-primary">
                <i class="fa-solid fa-house"></i> Kembali ke Beranda
            </a>
        </div>
    <?php else: ?>
        <?php
        $scoreVal = (float) $attempt['score'];
        $isPassed = !empty($passed);
        ?>
        <div class="card glass" style="text-align: center; padding: 1.75rem 1.25rem;">
            <span class="subject-tag" style="margin-bottom: 0.75rem;">
                <?= e($attempt['subject_code'] ?? '') ?> · <?= e($attempt['subject_name'] ?? '') ?>
            </span>
            <h1 style="font-size: 1.3rem; margin-bottom: 1.25rem;"><?= e($attempt['quiz_title'] ?? 'Hasil Ujian') ?></h1>

            <div class="cbt-score-ring <?= $isPassed ? '' : 'is-failed' ?>">
                <?= e(number_format($scoreVal, 0)) ?>
            </div>

            <?php if ($isPassed): ?>
                <span class="grade-badge" style="font-size: 0.85rem;">
                    <i class="fa-solid fa-circle-check"></i> Lulus (KKM <?= e(number_format((float) $attempt['passing_score'], 0)) ?>)
                </span>
            <?php else: ?>
                <span class="deadline-countdown is-urgent" style="font-size: 0.85rem;">
                    <i class="fa-solid fa-circle-xmark"></i> Belum Lulus (KKM <?= e(number_format((float) $attempt['passing_score'], 0)) ?>)
                </span>
            <?php endif; ?>

            <?php if (!empty($xpAwarded) && (int) $xpAwarded > 0): ?>
                <div style="margin-top: 0.85rem;">
                    <span class="xp-badge" style="font-size: 0.88rem; padding: 0.4rem 0.9rem;">
                        <i class="fa-solid fa-bolt"></i> +<?= e((string) $xpAwarded) ?> XP Diperoleh!
                    </span>
                </div>
            <?php endif; ?>

            <p class="muted" style="margin: 1rem 0 1.25rem; font-size: 0.9rem;">
                Jawaban Benar: <strong><?= e((string) $attempt['total_correct']) ?></strong> dari
                <strong><?= e((string) ($totalQuestions ?? 0)) ?></strong> soal
            </p>

            <div style="display: flex; gap: 0.65rem; justify-content: center; flex-wrap: wrap;">
                <a href="<?= e(base_url('/')) ?>" class="btn-primary">
                    <i class="fa-solid fa-house"></i> Kembali ke Beranda
                </a>
                <?php if (!$isPassed): ?>
                    <a href="<?= e(base_url('/quiz/' . (int) $attempt['quiz_id'])) ?>" class="cbt-btn">
                        <i class="fa-solid fa-rotate-right"></i> Coba Lagi
                    </a>
                <?php endif; ?>
            </div>
        </div>

        <?php if (!empty($breakdown) && is_array($breakdown)): ?>
            <div class="cbt-review-list">
                <h2 class="section-title" style="margin-top: 0.5rem;">Ringkasan Jawaban</h2>
                <?php foreach ($breakdown as $idx => $item): ?>
                    <article class="cbt-review-item glass">
                        <div style="display: flex; justify-content: space-between; gap: 0.5rem; margin-bottom: 0.35rem;">
                            <strong>Soal #<?= e((string) ($idx + 1)) ?></strong>
                            <?php if (!empty($item['is_correct'])): ?>
                                <span class="grade-badge"><i class="fa-solid fa-check"></i> Benar</span>
                            <?php else: ?>
                                <span class="deadline-countdown is-urgent"><i class="fa-solid fa-xmark"></i> Salah</span>
                            <?php endif; ?>
                        </div>
                        <p style="margin-bottom: 0.45rem; font-size: 0.92rem;"><?= e($item['question_text'] ?? '') ?></p>
                        <div class="muted" style="font-size: 0.82rem;">
                            Jawaban Anda: <strong><?= e($item['chosen_option'] ?? '-') ?></strong> ·
                            Kunci Jawaban: <strong><?= e($item['correct_option'] ?? '-') ?></strong>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</section>
