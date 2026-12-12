/**
 * MathTIK Edu LMS - Reload-Proof CBT Engine (Vanilla JS)
 *
 * Fitur:
 * - Timer countdown berbasis server remainingSeconds + monotonic performance.now()
 * - Auto-warning warna merah saat sisa waktu < 5 menit (300 detik)
 * - Single Question View (Previous, Next, Ragu-ragu, Navigator Grid)
 * - Persistensi jawaban & ragu-ragu pada localStorage + autosave session server
 * - Auto-submit otomatis saat timer mencapai 00:00:00
 * - Modal konfirmasi apabila masih ada soal belum terjawab / ragu-ragu
 */
(() => {
    'use strict';

    const root = document.getElementById('cbtApp');
    if (!root) {
        return;
    }

    const configEl = document.getElementById('cbtConfig');
    if (!configEl) {
        return;
    }

    const config = JSON.parse(configEl.textContent || '{}');
    const questions = Array.isArray(config.questions) ? config.questions : [];
    if (questions.length === 0) {
        return;
    }

    const attemptId = Number(config.attemptId);
    const userId = Number(config.userId || 0);
    const storageKey = `mathtik_cbt_a${attemptId}_u${userId}`;

    // Elemen DOM Utama
    const timerEl = document.getElementById('cbtTimer');
    const timerTextEl = document.getElementById('cbtTimerText');
    const qNumberEl = document.getElementById('cbtQuestionNumber');
    const qTextEl = document.getElementById('cbtQuestionText');
    const optionsEl = document.getElementById('cbtOptions');
    const syncStatusEl = document.getElementById('cbtSyncStatus');
    const navGridEl = document.getElementById('cbtNavGrid');
    const answeredCountEl = document.getElementById('cbtAnsweredCount');

    const prevBtn = document.getElementById('cbtPrevBtn');
    const nextBtn = document.getElementById('cbtNextBtn');
    const doubtBtn = document.getElementById('cbtDoubtBtn');
    const submitBtn = document.getElementById('cbtSubmitBtn');

    const modalEl = document.getElementById('cbtConfirmModal');
    const modalSummaryEl = document.getElementById('cbtModalSummary');
    const modalCancelBtn = document.getElementById('cbtModalCancel');
    const modalConfirmBtn = document.getElementById('cbtModalConfirm');
    const fallbackForm = document.getElementById('cbtFallbackForm');

    // State ujian
    let state = {
        answers: {},
        doubtful: {},
        currentIndex: 0,
    };

    let isSubmitting = false;
    let autosaveTimer = null;
    let remainingSeconds = Math.max(0, Number(config.remainingSeconds || 0));
    let timerAnchorPerf = performance.now();
    let timerAnchorRemaining = remainingSeconds;

    // 1. Muat & gabungkan state dari server draft + localStorage (tahan reload)
    function loadInitialState() {
        const serverDraft = config.savedDraft && typeof config.savedDraft === 'object'
            ? config.savedDraft
            : {};

        let localDraft = {};
        try {
            const raw = localStorage.getItem(storageKey);
            if (raw) {
                localDraft = JSON.parse(raw) || {};
            }
        } catch (err) {
            localDraft = {};
        }

        const serverTs = Number(serverDraft.updated_at || 0) * 1000;
        const localTs = Number(localDraft.updatedAt || 0);

        const primary = localTs >= serverTs ? localDraft : serverDraft;
        const secondary = localTs >= serverTs ? serverDraft : localDraft;

        state.answers = Object.assign(
            {},
            normalizeMap(secondary.answers),
            normalizeMap(primary.answers)
        );
        state.doubtful = Object.assign(
            {},
            normalizeBoolMap(secondary.doubtful),
            normalizeBoolMap(primary.doubtful)
        );

        const idx = Number(primary.currentIndex ?? primary.current_index ?? 0);
        state.currentIndex = Number.isInteger(idx) && idx >= 0 && idx < questions.length ? idx : 0;

        persistLocal();
    }

    function normalizeMap(obj) {
        const out = {};
        if (!obj || typeof obj !== 'object') {
            return out;
        }
        Object.keys(obj).forEach((k) => {
            const val = String(obj[k] || '').toUpperCase();
            if (['A', 'B', 'C', 'D'].includes(val)) {
                out[String(k)] = val;
            }
        });
        return out;
    }

    function normalizeBoolMap(obj) {
        const out = {};
        if (!obj || typeof obj !== 'object') {
            return out;
        }
        Object.keys(obj).forEach((k) => {
            if (obj[k]) {
                out[String(k)] = true;
            }
        });
        return out;
    }

    function persistLocal() {
        try {
            localStorage.setItem(storageKey, JSON.stringify({
                answers: state.answers,
                doubtful: state.doubtful,
                currentIndex: state.currentIndex,
                updatedAt: Date.now(),
            }));
        } catch (err) {
            // Abaikan bila kuota storage penuh; server autosave tetap berjalan
        }
    }

    function scheduleAutosave() {
        persistLocal();
        if (syncStatusEl) {
            syncStatusEl.textContent = 'Menyimpan...';
        }

        if (autosaveTimer) {
            clearTimeout(autosaveTimer);
        }
        autosaveTimer = setTimeout(() => {
            sendAutosave(false);
        }, 450);
    }

    async function sendAutosave(useBeacon = false) {
        if (isSubmitting || !config.autosaveUrl) {
            return;
        }

        const bodyObj = {
            attempt_id: attemptId,
            answers: state.answers,
            doubtful: state.doubtful,
            current_index: state.currentIndex,
        };

        if (useBeacon && navigator.sendBeacon) {
            const fd = new FormData();
            fd.append('_csrf', config.csrfToken);
            fd.append('attempt_id', String(attemptId));
            fd.append('current_index', String(state.currentIndex));
            Object.entries(state.answers).forEach(([qId, opt]) => {
                fd.append(`answers[${qId}]`, opt);
            });
            Object.entries(state.doubtful).forEach(([qId, flag]) => {
                if (flag) {
                    fd.append(`doubtful[${qId}]`, '1');
                }
            });
            navigator.sendBeacon(config.autosaveUrl, fd);
            return;
        }

        try {
            const res = await fetch(config.autosaveUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': config.csrfToken,
                },
                body: JSON.stringify(bodyObj),
            });

            if (res.ok) {
                const data = await res.json();
                if (typeof data.remaining_seconds === 'number') {
                    // Sinkronisasi sisa waktu dengan server (ambil yang lebih kecil agar konsisten)
                    const serverRem = Math.max(0, data.remaining_seconds);
                    if (Math.abs(serverRem - remainingSeconds) > 3) {
                        timerAnchorRemaining = Math.min(remainingSeconds, serverRem);
                        timerAnchorPerf = performance.now();
                    }
                }
                if (syncStatusEl) {
                    syncStatusEl.textContent = 'Tersimpan';
                }
            }
        } catch (err) {
            if (syncStatusEl) {
                syncStatusEl.textContent = 'Offline (tersimpan lokal)';
            }
        }
    }

    // 2. Render Soal Tunggal & Navigator Nomor Soal
    function renderQuestion() {
        const q = questions[state.currentIndex];
        const qId = String(q.id);
        const selected = state.answers[qId] || null;
        const isDoubtful = Boolean(state.doubtful[qId]);

        qNumberEl.textContent = `Soal ${state.currentIndex + 1} dari ${questions.length}`;
        qTextEl.textContent = q.question_text;

        const opts = [
            { key: 'A', text: q.option_a },
            { key: 'B', text: q.option_b },
            { key: 'C', text: q.option_c },
            { key: 'D', text: q.option_d },
        ];

        optionsEl.innerHTML = '';
        opts.forEach((opt) => {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'cbt-option-btn' + (selected === opt.key ? ' is-selected' : '');
            btn.setAttribute('role', 'radio');
            btn.setAttribute('aria-checked', selected === opt.key ? 'true' : 'false');

            const keySpan = document.createElement('span');
            keySpan.className = 'cbt-option-key';
            keySpan.textContent = opt.key;

            const textSpan = document.createElement('span');
            textSpan.className = 'cbt-option-text';
            textSpan.textContent = opt.text;

            btn.appendChild(keySpan);
            btn.appendChild(textSpan);

            btn.addEventListener('click', () => {
                if (isSubmitting) {
                    return;
                }
                state.answers[qId] = opt.key;
                renderQuestion();
                renderNavigator();
                scheduleAutosave();
            });

            optionsEl.appendChild(btn);
        });

        prevBtn.disabled = state.currentIndex === 0;
        nextBtn.disabled = state.currentIndex === questions.length - 1;
        doubtBtn.classList.toggle('is-active', isDoubtful);
        doubtBtn.setAttribute('aria-pressed', isDoubtful ? 'true' : 'false');
    }

    function renderNavigator() {
        navGridEl.innerHTML = '';
        let answeredTotal = 0;

        questions.forEach((q, idx) => {
            const qId = String(q.id);
            const hasAnswer = Boolean(state.answers[qId]);
            const isDoubtful = Boolean(state.doubtful[qId]);

            if (hasAnswer) {
                answeredTotal++;
            }

            const btn = document.createElement('button');
            btn.type = 'button';
            btn.textContent = String(idx + 1);
            btn.className = 'cbt-num-btn';

            if (isDoubtful) {
                btn.classList.add('is-doubtful');
            } else if (hasAnswer) {
                btn.classList.add('is-answered');
            }

            if (idx === state.currentIndex) {
                btn.classList.add('is-current');
            }

            btn.setAttribute('aria-label', `Nomor ${idx + 1}`);
            btn.addEventListener('click', () => {
                goToQuestion(idx);
            });

            navGridEl.appendChild(btn);
        });

        if (answeredCountEl) {
            answeredCountEl.textContent = `${answeredTotal}/${questions.length} terjawab`;
        }
    }

    function goToQuestion(index) {
        if (index < 0 || index >= questions.length || isSubmitting) {
            return;
        }
        state.currentIndex = index;
        persistLocal();
        renderQuestion();
        renderNavigator();
    }

    // 3. Countdown Timer Monotonik (< 5 menit otomatis merah, 00:00:00 auto-submit)
    function formatTime(totalSec) {
        const sec = Math.max(0, Math.floor(totalSec));
        const h = Math.floor(sec / 3600);
        const m = Math.floor((sec % 3600) / 60);
        const s = sec % 60;
        return [h, m, s].map((v) => String(v).padStart(2, '0')).join(':');
    }

    function updateTimerUI(sec) {
        timerTextEl.textContent = formatTime(sec);
        timerEl.classList.toggle('is-critical', sec < 300);
    }

    const countdownInterval = setInterval(() => {
        if (isSubmitting) {
            clearInterval(countdownInterval);
            return;
        }

        const elapsedSec = (performance.now() - timerAnchorPerf) / 1000;
        remainingSeconds = Math.max(0, Math.ceil(timerAnchorRemaining - elapsedSec));
        updateTimerUI(remainingSeconds);

        if (remainingSeconds <= 0) {
            clearInterval(countdownInterval);
            submitQuiz(true);
        }
    }, 250);

    // 4. Konfirmasi & Submit Handler
    function getCompletionStats() {
        let answered = 0;
        let doubtful = 0;
        questions.forEach((q) => {
            const qId = String(q.id);
            if (state.answers[qId]) {
                answered++;
            }
            if (state.doubtful[qId]) {
                doubtful++;
            }
        });
        return {
            answered,
            unanswered: questions.length - answered,
            doubtful,
        };
    }

    function openConfirmModal() {
        const stats = getCompletionStats();
        const parts = [];

        if (stats.unanswered > 0) {
            parts.push(`Masih ada <strong>${stats.unanswered} soal belum terjawab</strong>.`);
        } else {
            parts.push('Seluruh soal sudah terjawab.');
        }

        if (stats.doubtful > 0) {
            parts.push(`Terdapat <strong>${stats.doubtful} soal ditandai ragu-ragu</strong>.`);
        }

        parts.push('Apakah Anda yakin ingin mengirim jawaban sekarang?');
        modalSummaryEl.innerHTML = parts.join(' ');
        modalEl.classList.add('is-open');
    }

    function closeConfirmModal() {
        modalEl.classList.remove('is-open');
    }

    async function submitQuiz(isAutoSubmit = false) {
        if (isSubmitting) {
            return;
        }
        isSubmitting = true;
        closeConfirmModal();

        if (autosaveTimer) {
            clearTimeout(autosaveTimer);
        }

        submitBtn.disabled = true;
        submitBtn.innerHTML = isAutoSubmit
            ? '<i class="fa-solid fa-spinner fa-spin"></i> Waktu Habis! Mengirim...'
            : '<i class="fa-solid fa-spinner fa-spin"></i> Mengirim Jawaban...';

        try {
            const res = await fetch(config.submitUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': config.csrfToken,
                },
                body: JSON.stringify({
                    attempt_id: attemptId,
                    answers: state.answers,
                    auto_submit: isAutoSubmit,
                }),
            });

            const data = await res.json();
            if (res.ok && data.redirect_url) {
                try {
                    localStorage.removeItem(storageKey);
                } catch (err) {
                    // ignore
                }
                window.location.href = data.redirect_url;
                return;
            }
            throw new Error(data.message || 'Gagal mengirim kuis.');
        } catch (err) {
            // Fallback ke submit form HTML tradisional agar jawaban tidak hilang
            if (fallbackForm) {
                const container = document.getElementById('cbtFallbackAnswers');
                if (container) {
                    container.innerHTML = '';
                    Object.entries(state.answers).forEach(([qId, opt]) => {
                        const input = document.createElement('input');
                        input.type = 'hidden';
                        input.name = `answers[${qId}]`;
                        input.value = opt;
                        container.appendChild(input);
                    });
                }
                fallbackForm.submit();
                return;
            }

            isSubmitting = false;
            submitBtn.disabled = false;
            submitBtn.innerHTML = '<i class="fa-solid fa-paper-plane"></i> Selesai &amp; Kirim';
            alert('Terjadi gangguan jaringan saat mengirim ujian. Silakan klik kirim ulang.');
        }
    }

    // Event Listeners
    prevBtn.addEventListener('click', () => goToQuestion(state.currentIndex - 1));
    nextBtn.addEventListener('click', () => goToQuestion(state.currentIndex + 1));

    doubtBtn.addEventListener('click', () => {
        if (isSubmitting) {
            return;
        }
        const qId = String(questions[state.currentIndex].id);
        if (state.doubtful[qId]) {
            delete state.doubtful[qId];
        } else {
            state.doubtful[qId] = true;
        }
        renderQuestion();
        renderNavigator();
        scheduleAutosave();
    });

    submitBtn.addEventListener('click', () => {
        if (isSubmitting) {
            return;
        }
        openConfirmModal();
    });

    modalCancelBtn.addEventListener('click', closeConfirmModal);
    modalConfirmBtn.addEventListener('click', () => submitQuiz(false));

    // Simpan otomatis sebelum reload / pindah tab
    window.addEventListener('pagehide', () => sendAutosave(true));
    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'hidden') {
            sendAutosave(true);
        }
    });

    // Inisialisasi tampilan awal
    loadInitialState();
    updateTimerUI(remainingSeconds);
    renderQuestion();
    renderNavigator();
})();
