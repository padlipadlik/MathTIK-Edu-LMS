<link rel="stylesheet" href="<?= e(base_url('assets/css/ai.css')) ?>">

<section class="ai-shell">
    <header class="ai-header-card glass">
        <div class="ai-bot-identity">
            <div class="ai-bot-avatar" aria-hidden="true">
                <i class="fa-solid fa-robot"></i>
            </div>
            <div>
                <h1 style="font-size: 1.15rem; margin-bottom: 0.15rem;">EduBot AI Assistant</h1>
                <span class="muted" style="font-size: 0.8rem;">
                    Mentor Vokasi &amp; Generator Soal CBT ·
                    <?= !empty($hasApiKey) ? e(strtoupper((string) ($aiProvider ?? 'AI')) . ' Terhubung') : 'Mode Smart Fallback Aktif' ?>
                </span>
            </div>
        </div>

        <?php if (!empty($canGenerate)): ?>
            <div class="ai-tabs" role="tablist" aria-label="Mode EduBot">
                <button type="button" class="ai-tab-btn is-active" data-tab="panelChat">
                    <i class="fa-solid fa-comments"></i> Chat EduBot
                </button>
                <button type="button" class="ai-tab-btn" data-tab="panelGenerator">
                    <i class="fa-solid fa-wand-magic-sparkles"></i> Generator Soal CBT
                </button>
            </div>
        <?php endif; ?>
    </header>

    <!-- PANEL 1: SMART VOCATIONAL STUDY ASSISTANT -->
    <section id="panelChat" class="ai-panel is-active">
        <div class="ai-topics" aria-label="Pilih Topik Belajar">
            <?php
            $topics = [
                'PHP & Backend',
                'JavaScript',
                'SQL & Database',
                'Jaringan & Mikrotik',
                'Subnetting IPv4',
                'Matematika Terapan',
            ];
            foreach ($topics as $idx => $topicLabel):
            ?>
                <button type="button" class="ai-topic-chip <?= $idx === 0 ? 'is-active' : '' ?>" data-topic="<?= e($topicLabel) ?>">
                    <?= e($topicLabel) ?>
                </button>
            <?php endforeach; ?>
        </div>

        <div class="ai-chat-card glass">
            <div id="aiMessages" class="ai-messages" aria-live="polite">
                <div class="ai-msg-row is-bot">
                    <div class="ai-msg-avatar"><i class="fa-solid fa-robot"></i></div>
                    <div class="ai-bubble">
                        <p>Halo <strong><?= e($user['full_name'] ?? 'Sobat MathTIK') ?></strong>! Saya <strong>EduBot</strong>, mentor belajar vokasi Anda.</p>
                        <p>Tanyakan konsep <strong>PHP, JavaScript, SQL, Mikrotik, Subnetting</strong> (contoh: <code>192.168.10.0/26</code>), atau materi kejuruan lainnya.</p>
                    </div>
                </div>
            </div>

            <form id="aiChatForm" class="ai-composer">
                <textarea id="aiPromptInput" rows="2" placeholder="Ketik pertanyaan coding, SQL, jaringan, atau subnetting..." required></textarea>
                <button type="submit" id="aiSendBtn" class="btn-primary">
                    <i class="fa-solid fa-paper-plane"></i>
                    <span>Kirim</span>
                </button>
            </form>
        </div>
    </section>

    <!-- PANEL 2: AI CBT QUIZ QUESTION GENERATOR (KHUSUS GURU / ADMIN) -->
    <?php if (!empty($canGenerate)): ?>
        <section id="panelGenerator" class="ai-panel">
            <form id="aiGenForm" class="ai-gen-form glass stack-form">
                <label>
                    Nama Mata Pelajaran
                    <input type="text" id="aiGenSubject" value="Pemrograman Web" placeholder="Contoh: Pemrograman Web" required>
                </label>

                <label>
                    Topik Soal
                    <input type="text" id="aiGenTopic" value="RESTful API" placeholder="Contoh: RESTful API" required>
                </label>

                <label>
                    Jumlah Soal (1–10)
                    <input type="number" id="aiGenCount" min="1" max="10" value="5" required>
                </label>

                <label>
                    Simpan ke Kuis Tujuan
                    <select id="aiTargetQuiz">
                        <option value="0">+ Buat Kuis Baru Otomatis</option>
                        <?php foreach (($quizzes ?? []) as $qz): ?>
                            <option value="<?= e((string) $qz['id']) ?>">
                                <?= e($qz['title']) ?> (<?= e($qz['subject_code']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>

                <label>
                    Mapel (untuk Kuis Baru)
                    <select id="aiTargetSubject">
                        <?php foreach (($subjects ?? []) as $sub): ?>
                            <option value="<?= e((string) $sub['id']) ?>">
                                <?= e($sub['code']) ?> — <?= e($sub['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>

                <div style="display: flex; align-items: flex-end;">
                    <button type="submit" id="aiGenBtn" class="btn-primary" style="width: 100%;">
                        <i class="fa-solid fa-wand-magic-sparkles"></i> Generate Soal CBT
                    </button>
                </div>
            </form>

            <div id="aiSaveAllBar" style="display: none; justify-content: flex-end; margin-bottom: 0.75rem;">
                <button type="button" id="aiSaveAllBtn" class="btn-primary">
                    <i class="fa-solid fa-database"></i> Simpan Semua ke Bank Soal
                </button>
            </div>

            <div id="aiGenResults" class="ai-gen-results"></div>
        </section>
    <?php endif; ?>
</section>

<?php
$aiConfig = [
    'csrfToken'   => (string) ($csrfToken ?? ''),
    'askUrl'      => base_url('/?page=ai&action=ask'),
    'generateUrl' => base_url('/?page=ai&action=generate-quiz'),
    'saveUrl'     => base_url('/?page=ai&action=save-questions'),
];
?>
<script id="aiConfig" type="application/json"><?= json_encode($aiConfig, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?></script>
<script src="<?= e(base_url('assets/js/ai.js')) ?>" defer></script>
