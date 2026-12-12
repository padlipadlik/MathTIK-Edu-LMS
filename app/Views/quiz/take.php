<!DOCTYPE html>
<html lang="id" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title><?= e($title ?? 'Ujian CBT - MathTIK Edu LMS') ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <link rel="stylesheet" href="<?= e(base_url('assets/css/app.css')) ?>">
    <link rel="stylesheet" href="<?= e(base_url('assets/css/cbt.css')) ?>">
</head>
<body class="cbt-body">
    <header class="cbt-sticky-header glass">
        <div class="cbt-header-meta">
            <div class="cbt-header-meta__subject">
                <?= e($quiz['subject_code'] ?? '') ?> · <?= e($quiz['subject_name'] ?? '') ?>
            </div>
            <h1 class="cbt-header-meta__title"><?= e($quiz['title'] ?? 'Ujian CBT') ?></h1>
        </div>

        <div class="cbt-header-controls">
            <div id="cbtTimer" class="cbt-timer" role="timer" aria-live="polite" title="Sisa Waktu Ujian">
                <i class="fa-regular fa-clock"></i>
                <span id="cbtTimerText">00:00:00</span>
            </div>
            <button type="button" id="themeToggle" class="theme-toggle" aria-label="Ganti Tema">
                <i class="fa-solid fa-moon"></i>
            </button>
        </div>
    </header>

    <main id="cbtApp" class="cbt-container">
        <!-- Single Question View -->
        <section class="cbt-question-card glass" aria-label="Soal Ujian">
            <div class="cbt-question-head">
                <span id="cbtQuestionNumber" class="cbt-question-number">Soal 1</span>
                <span id="cbtSyncStatus" class="cbt-sync-status">Tersimpan</span>
            </div>

            <div id="cbtQuestionText" class="cbt-question-text"></div>

            <div id="cbtOptions" class="cbt-options" role="radiogroup" aria-label="Pilihan Jawaban"></div>

            <div class="cbt-actions-bar">
                <button type="button" id="cbtPrevBtn" class="cbt-btn">
                    <i class="fa-solid fa-chevron-left"></i>
                    <span>Previous</span>
                </button>
                <button type="button" id="cbtDoubtBtn" class="cbt-btn cbt-btn--doubtful" aria-pressed="false">
                    <i class="fa-solid fa-flag"></i>
                    <span>Ragu-ragu</span>
                </button>
                <button type="button" id="cbtNextBtn" class="cbt-btn cbt-btn--primary">
                    <span>Next</span>
                    <i class="fa-solid fa-chevron-right"></i>
                </button>
            </div>
        </section>

        <!-- Kotak Navigasi Nomor Soal (Samping di Desktop, Bawah di Mobile) -->
        <aside class="cbt-nav-panel glass" aria-label="Navigasi Nomor Soal">
            <h2 class="cbt-nav-title">
                <span>Navigasi Soal</span>
                <span id="cbtAnsweredCount" class="muted" style="font-size: 0.78rem;">0/0</span>
            </h2>

            <div class="cbt-legend">
                <span class="cbt-legend-item"><span class="cbt-dot cbt-dot--unanswered"></span> Belum</span>
                <span class="cbt-legend-item"><span class="cbt-dot cbt-dot--answered"></span> Terjawab</span>
                <span class="cbt-legend-item"><span class="cbt-dot cbt-dot--doubtful"></span> Ragu-ragu</span>
            </div>

            <div id="cbtNavGrid" class="cbt-nav-grid"></div>

            <button type="button" id="cbtSubmitBtn" class="cbt-btn cbt-btn--submit">
                <i class="fa-solid fa-paper-plane"></i>
                <span>Selesai &amp; Kirim</span>
            </button>
        </aside>
    </main>

    <!-- Modal Konfirmasi Submit -->
    <div id="cbtConfirmModal" class="cbt-modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="cbtModalTitle">
        <div class="cbt-modal glass">
            <h3 id="cbtModalTitle" style="margin-bottom: 0.5rem;">
                <i class="fa-solid fa-circle-exclamation" style="color: var(--color-xp);"></i>
                Konfirmasi Pengiriman
            </h3>
            <p id="cbtModalSummary" class="muted" style="font-size: 0.92rem; margin-bottom: 0;"></p>
            <div class="cbt-modal__actions">
                <button type="button" id="cbtModalCancel" class="cbt-btn">Periksa Lagi</button>
                <button type="button" id="cbtModalConfirm" class="cbt-btn cbt-btn--primary">Ya, Kirim Sekarang</button>
            </div>
        </div>
    </div>

    <!-- Fallback Form jika koneksi fetch terganggu -->
    <form id="cbtFallbackForm" method="POST" action="<?= e(base_url('/quiz/' . (int) $quiz['id'] . '/submit')) ?>" style="display:none;">
        <input type="hidden" name="_csrf" value="<?= e($csrfToken ?? '') ?>">
        <input type="hidden" name="attempt_id" value="<?= e((string) $attempt['id']) ?>">
        <div id="cbtFallbackAnswers"></div>
    </form>

    <?php
    $cbtPayload = [
        'quizId'           => (int) $quiz['id'],
        'attemptId'        => (int) $attempt['id'],
        'userId'           => (int) ($user['id'] ?? 0),
        'remainingSeconds' => (int) $remainingSeconds,
        'csrfToken'        => (string) ($csrfToken ?? ''),
        'autosaveUrl'      => base_url('/quiz/' . (int) $quiz['id'] . '/autosave'),
        'submitUrl'        => base_url('/quiz/' . (int) $quiz['id'] . '/submit'),
        'savedDraft'       => $savedDraft ?? [],
        'questions'        => $questions ?? [],
    ];
    ?>
    <script id="cbtConfig" type="application/json"><?= json_encode($cbtPayload, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?></script>
    <script src="<?= e(base_url('assets/js/app.js')) ?>" defer></script>
    <script src="<?= e(base_url('assets/js/cbt.js')) ?>" defer></script>
</body>
</html>
