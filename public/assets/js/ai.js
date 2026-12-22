/**
 * MathTIK Edu LMS — EduBot AI Assistant & Quiz Generator (Vanilla JS)
 */
(() => {
    'use strict';

    const cfgEl = document.getElementById('aiConfig');
    if (!cfgEl) {
        return;
    }
    const cfg = JSON.parse(cfgEl.textContent || '{}');

    // Tab Switcher (Chat vs Quiz Generator)
    document.querySelectorAll('.ai-tab-btn').forEach((btn) => {
        btn.addEventListener('click', () => {
            const target = btn.getAttribute('data-tab');
            document.querySelectorAll('.ai-tab-btn').forEach((b) => b.classList.remove('is-active'));
            document.querySelectorAll('.ai-panel').forEach((p) => p.classList.remove('is-active'));
            btn.classList.add('is-active');
            const panel = document.getElementById(target);
            if (panel) {
                panel.classList.add('is-active');
            }
        });
    });

    // ------------------------------------------------------------------------
    // 1. STUDENT SMART VOCATIONAL STUDY ASSISTANT (CHAT + TYPING + HIGHLIGHT)
    // ------------------------------------------------------------------------
    const messagesEl = document.getElementById('aiMessages');
    const chatForm = document.getElementById('aiChatForm');
    const promptInput = document.getElementById('aiPromptInput');
    const sendBtn = document.getElementById('aiSendBtn');
    let activeTopic = 'PHP & Backend';

    document.querySelectorAll('.ai-topic-chip').forEach((chip) => {
        chip.addEventListener('click', () => {
            document.querySelectorAll('.ai-topic-chip').forEach((c) => c.classList.remove('is-active'));
            chip.classList.add('is-active');
            activeTopic = chip.getAttribute('data-topic') || 'Umum Vokasi';
        });
    });

    function escapeHtml(str) {
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function highlightCode(rawCode, lang) {
        const tokenPlaceholders = [];
        const stash = (html) => {
            const idx = tokenPlaceholders.length;
            tokenPlaceholders.push(html);
            return `@@TOK${idx}@@`;
        };

        let code = escapeHtml(rawCode);

        // Comments
        code = code.replace(/(\/\/[^\n]*|--[^\n]*|#[^\n]*)/g, (m) => stash(`<span class="tok-com">${m}</span>`));
        // Strings
        code = code.replace(/(&quot;[^&]*?&quot;|&#39;[^&]*?&#39;)/g, (m) => stash(`<span class="tok-str">${m}</span>`));
        // PHP variables
        code = code.replace(/(\$[a-zA-Z_][a-zA-Z0-9_]*)/g, '<span class="tok-var">$1</span>');
        // Keywords
        code = code.replace(
            /\b(function|class|const|let|var|return|if|else|foreach|for|while|try|catch|throw|new|async|await|echo|SELECT|FROM|INNER|LEFT|JOIN|ON|WHERE|INSERT|INTO|VALUES|UPDATE|SET|DELETE|ORDER|BY|LIMIT|GROUP|AS|AND|OR|add|chain|action|masquerade)\b/g,
            '<span class="tok-kw">$1</span>'
        );
        // Numbers
        code = code.replace(/\b(\d+(?:\.\d+)?)\b/g, '<span class="tok-num">$1</span>');

        code = code.replace(/@@TOK(\d+)@@/g, (_, idx) => tokenPlaceholders[Number(idx)] || '');
        return code;
    }

    function formatMarkdownToDom(text) {
        const container = document.createElement('div');
        const fenceRegex = /```([a-zA-Z0-9_-]*)\n([\s\S]*?)```/g;
        let lastIdx = 0;
        let match;

        const appendFormattedText = (chunk) => {
            const paragraphs = chunk.trim().split(/\n{2,}/);
            paragraphs.forEach((pText) => {
                if (!pText.trim()) {
                    return;
                }
                const p = document.createElement('p');
                let html = escapeHtml(pText)
                    .replace(/\*\*([^*]+)\*\*/g, '<strong>$1</strong>')
                    .replace(/\*([^*]+)\*/g, '<em>$1</em>')
                    .replace(/`([^`]+)`/g, '<code class="ai-inline-code">$1</code>')
                    .replace(/\n/g, '<br>');
                p.innerHTML = html;
                container.appendChild(p);
            });
        };

        while ((match = fenceRegex.exec(text)) !== null) {
            if (match.index > lastIdx) {
                appendFormattedText(text.slice(lastIdx, match.index));
            }

            const lang = match[1] || 'code';
            const rawCode = match[2].replace(/\n$/, '');

            const wrap = document.createElement('div');
            wrap.className = 'ai-code-wrap';

            const bar = document.createElement('div');
            bar.className = 'ai-code-bar';
            const langLabel = document.createElement('span');
            langLabel.textContent = lang;

            const copyBtn = document.createElement('button');
            copyBtn.type = 'button';
            copyBtn.className = 'ai-copy-btn';
            copyBtn.innerHTML = '<i class="fa-regular fa-copy"></i> Salin Kode';
            copyBtn.addEventListener('click', async () => {
                try {
                    await navigator.clipboard.writeText(rawCode);
                } catch (err) {
                    const tmp = document.createElement('textarea');
                    tmp.value = rawCode;
                    document.body.appendChild(tmp);
                    tmp.select();
                    document.execCommand('copy');
                    document.body.removeChild(tmp);
                }
                copyBtn.innerHTML = '<i class="fa-solid fa-check"></i> Tersalin!';
                setTimeout(() => {
                    copyBtn.innerHTML = '<i class="fa-regular fa-copy"></i> Salin Kode';
                }, 1600);
            });

            bar.appendChild(langLabel);
            bar.appendChild(copyBtn);

            const pre = document.createElement('pre');
            pre.className = 'ai-code-pre';
            const codeEl = document.createElement('code');
            codeEl.innerHTML = highlightCode(rawCode, lang);
            pre.appendChild(codeEl);

            wrap.appendChild(bar);
            wrap.appendChild(pre);
            container.appendChild(wrap);

            lastIdx = fenceRegex.lastIndex;
        }

        if (lastIdx < text.length) {
            appendFormattedText(text.slice(lastIdx));
        }

        return container;
    }

    function appendMessageBubble(role, contentNode) {
        const row = document.createElement('div');
        row.className = `ai-msg-row ${role === 'user' ? 'is-user' : 'is-bot'}`;

        const avatar = document.createElement('div');
        avatar.className = 'ai-msg-avatar';
        avatar.innerHTML = role === 'user'
            ? '<i class="fa-solid fa-user"></i>'
            : '<i class="fa-solid fa-robot"></i>';

        const bubble = document.createElement('div');
        bubble.className = 'ai-bubble';
        bubble.appendChild(contentNode);

        row.appendChild(avatar);
        row.appendChild(bubble);
        messagesEl.appendChild(row);
        messagesEl.scrollTop = messagesEl.scrollHeight;
        return bubble;
    }

    function typeReplyIntoBubble(bubble, fullText) {
        return new Promise((resolve) => {
            const plainPreview = fullText.replace(/```[\s\S]*?```/g, '[Blok Kode]');
            const words = plainPreview.split(/(\s+)/);
            let idx = 0;
            bubble.textContent = '';

            const stepTimer = setInterval(() => {
                const chunkSize = 3;
                for (let i = 0; i < chunkSize && idx < words.length; i++) {
                    bubble.textContent += words[idx++];
                }
                messagesEl.scrollTop = messagesEl.scrollHeight;

                if (idx >= words.length) {
                    clearInterval(stepTimer);
                    bubble.innerHTML = '';
                    bubble.appendChild(formatMarkdownToDom(fullText));
                    messagesEl.scrollTop = messagesEl.scrollHeight;
                    resolve();
                }
            }, 22);
        });
    }

    if (chatForm && promptInput && messagesEl) {
        chatForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const prompt = promptInput.value.trim();
            if (!prompt) {
                return;
            }

            const userP = document.createElement('p');
            userP.textContent = prompt;
            appendMessageBubble('user', userP);
            promptInput.value = '';
            sendBtn.disabled = true;

            const typingDots = document.createElement('div');
            typingDots.className = 'ai-typing-dots';
            typingDots.innerHTML = '<span></span><span></span><span></span>';
            const botBubble = appendMessageBubble('bot', typingDots);

            try {
                const res = await fetch(cfg.askUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': cfg.csrfToken,
                    },
                    body: JSON.stringify({ prompt, topic: activeTopic }),
                });

                const data = await res.json();
                if (!res.ok || data.status !== 'ok') {
                    throw new Error(data.message || 'Gagal menghubungi EduBot.');
                }

                await typeReplyIntoBubble(botBubble, data.reply || '');
            } catch (err) {
                botBubble.innerHTML = `<p style="color:var(--color-danger);">${escapeHtml(err.message)}</p>`;
            } finally {
                sendBtn.disabled = false;
                promptInput.focus();
            }
        });

        promptInput.addEventListener('keydown', (e) => {
            if (e.key === 'Enter' && !e.shiftKey) {
                e.preventDefault();
                chatForm.dispatchEvent(new Event('submit', { cancelable: true }));
            }
        });
    }

    // ------------------------------------------------------------------------
    // 2. TEACHER / ADMIN AI CBT QUIZ GENERATOR
    // ------------------------------------------------------------------------
    const genForm = document.getElementById('aiGenForm');
    const genBtn = document.getElementById('aiGenBtn');
    const genResultsEl = document.getElementById('aiGenResults');
    const saveAllBar = document.getElementById('aiSaveAllBar');
    const saveAllBtn = document.getElementById('aiSaveAllBtn');
    let generatedQuestions = [];

    async function saveQuestionsToBank(items, triggerBtn) {
        const quizSelect = document.getElementById('aiTargetQuiz');
        const subjectSelect = document.getElementById('aiTargetSubject');
        const quizId = quizSelect ? Number(quizSelect.value || 0) : 0;
        const subjectId = subjectSelect ? Number(subjectSelect.value || 0) : 0;
        const topicVal = (document.getElementById('aiGenTopic')?.value || '').trim();

        const origHtml = triggerBtn.innerHTML;
        triggerBtn.disabled = true;
        triggerBtn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Menyimpan...';

        try {
            const res = await fetch(cfg.saveUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': cfg.csrfToken,
                },
                body: JSON.stringify({
                    quiz_id: quizId,
                    subject_id: subjectId,
                    new_quiz_title: topicVal ? `Kuis AI: ${topicVal}` : 'Kuis AI',
                    questions: items,
                }),
            });

            const data = await res.json();
            if (!res.ok || data.status !== 'ok') {
                throw new Error(data.message || 'Gagal menyimpan soal.');
            }

            triggerBtn.innerHTML = '<i class="fa-solid fa-check"></i> Tersimpan di Bank Soal';
            triggerBtn.classList.add('cbt-btn--submit');

            // Perbarui dropdown jika kuis baru otomatis dibuat
            if (quizId === 0 && data.quiz_id && quizSelect) {
                const opt = document.createElement('option');
                opt.value = String(data.quiz_id);
                opt.textContent = `Kuis Baru (#${data.quiz_id}) - ${topicVal}`;
                opt.selected = true;
                quizSelect.appendChild(opt);
            }
        } catch (err) {
            triggerBtn.disabled = false;
            triggerBtn.innerHTML = origHtml;
            alert(err.message);
        }
    }

    function renderGeneratedQuestions(list) {
        genResultsEl.innerHTML = '';
        if (saveAllBar) {
            saveAllBar.style.display = list.length > 0 ? 'flex' : 'none';
        }

        list.forEach((q, idx) => {
            const card = document.createElement('article');
            card.className = 'ai-gen-card glass';

            const head = document.createElement('div');
            head.style.cssText = 'display:flex;justify-content:space-between;align-items:center;gap:.5rem;flex-wrap:wrap;';
            head.innerHTML = `<span class="subject-tag">Soal #${idx + 1} · ${Number(q.points || 10)} Poin</span>`;

            const useBtn = document.createElement('button');
            useBtn.type = 'button';
            useBtn.className = 'btn-primary';
            useBtn.style.cssText = 'padding:.45rem .85rem;font-size:.78rem;';
            useBtn.innerHTML = '<i class="fa-solid fa-plus"></i> Gunakan Soal Ini';
            useBtn.addEventListener('click', () => saveQuestionsToBank([q], useBtn));
            head.appendChild(useBtn);

            const qTitle = document.createElement('div');
            qTitle.style.fontWeight = '700';
            qTitle.textContent = q.question_text;

            const optsList = document.createElement('ul');
            optsList.className = 'ai-gen-opts';
            ['A', 'B', 'C', 'D'].forEach((key) => {
                const li = document.createElement('li');
                li.className = 'ai-gen-opt' + (q.correct_option === key ? ' is-correct' : '');
                li.textContent = `${key}. ${q['option_' + key.toLowerCase()]}`;
                optsList.appendChild(li);
            });

            const exp = document.createElement('p');
            exp.className = 'muted';
            exp.style.cssText = 'margin:0;font-size:.8rem;';
            exp.innerHTML = `<strong>Pembahasan:</strong> ${escapeHtml(q.explanation || '-')}`;

            card.appendChild(head);
            card.appendChild(qTitle);
            card.appendChild(optsList);
            card.appendChild(exp);
            genResultsEl.appendChild(card);
        });
    }

    if (genForm && genResultsEl) {
        genForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const subjectName = document.getElementById('aiGenSubject').value.trim();
            const topic = document.getElementById('aiGenTopic').value.trim();
            const count = Number(document.getElementById('aiGenCount').value || 5);

            genBtn.disabled = true;
            genBtn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Menghasilkan Soal...';
            genResultsEl.innerHTML = '<div class="skeleton skeleton-card"></div>';

            try {
                const res = await fetch(cfg.generateUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': cfg.csrfToken,
                    },
                    body: JSON.stringify({ subject_name: subjectName, topic, count }),
                });

                const data = await res.json();
                if (!res.ok || data.status !== 'ok') {
                    throw new Error(data.message || 'Gagal menghasilkan soal.');
                }

                generatedQuestions = Array.isArray(data.questions) ? data.questions : [];
                renderGeneratedQuestions(generatedQuestions);
            } catch (err) {
                genResultsEl.innerHTML = `<div class="alert alert-error">${escapeHtml(err.message)}</div>`;
            } finally {
                genBtn.disabled = false;
                genBtn.innerHTML = '<i class="fa-solid fa-wand-magic-sparkles"></i> Generate Soal CBT';
            }
        });
    }

    if (saveAllBtn) {
        saveAllBtn.addEventListener('click', () => {
            if (generatedQuestions.length > 0) {
                saveQuestionsToBank(generatedQuestions, saveAllBtn);
            }
        });
    }
})();
