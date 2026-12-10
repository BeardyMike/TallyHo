(() => {
    'use strict';

    const baseUrl = document.body.dataset.baseUrl || '';
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';

    // Render any QR code containers on the page
    document.querySelectorAll('.qr-box[data-qr-url]').forEach((box) => {
        if (typeof window.renderMiniQR === 'function') {
            window.renderMiniQR(box, box.dataset.qrUrl, Number(box.dataset.qrSize || 84));
        }
    });

    async function apiFetch(path, options = {}) {
        const headers = Object.assign({ 'Content-Type': 'application/json' }, options.headers || {});
        if (options.method && options.method !== 'GET') {
            headers['X-CSRF-Token'] = csrfToken;
        }
        const res = await fetch(baseUrl + path, Object.assign({}, options, { headers }));
        const data = await res.json().catch(() => ({}));
        if (!res.ok) {
            throw new Error(data.error || 'Request failed');
        }
        return data;
    }

    function el(tag, className, text) {
        const node = document.createElement(tag);
        if (className) node.className = className;
        if (text !== undefined && text !== null) node.textContent = String(text);
        return node;
    }

    function subscribeLive(code, querySuffix, onState) {
        let es = null;
        let fallbackTimer = null;

        const fetchOnce = () => {
            apiFetch(`/api/session/${code}/state${querySuffix}`).then(onState).catch(() => {});
        };

        if (typeof window.EventSource === 'function' && !querySuffix) {
            es = new EventSource(`${baseUrl}/api/session/${code}/stream`);
            es.addEventListener('state', (ev) => {
                try {
                    onState(JSON.parse(ev.data));
                } catch (_) {}
            });
            es.onerror = () => {
                if (!fallbackTimer) {
                    fallbackTimer = setInterval(fetchOnce, 2500);
                }
            };
        } else {
            fetchOnce();
            fallbackTimer = setInterval(fetchOnce, 2000);
        }

        return () => {
            if (es) es.close();
            if (fallbackTimer) clearInterval(fallbackTimer);
        };
    }

    function renderResults(container, question, results) {
        container.replaceChildren();
        if (!question || !results) {
            container.appendChild(el('p', 'muted', 'Results hidden until reveal.'));
            return;
        }

        const type = question.question_type;
        if (type === 'mcq' || type === 'quiz_select') {
            const total = results.total || 0;
            (results.options || []).forEach((opt) => {
                const votes = Number(opt.votes || 0);
                const pct = total > 0 ? Math.round((votes / total) * 100) : 0;
                const row = el('div', 'bar-row');
                const meta = el('div', 'bar-meta');
                meta.appendChild(el('span', '', opt.label));
                meta.appendChild(el('span', 'mono', `${pct}% (${votes})`));
                const track = el('div', 'bar-track');
                const fill = el('div', 'bar-fill' + (Number(opt.is_correct) === 1 ? ' is-correct' : ''));
                fill.style.width = `${pct}%`;
                track.appendChild(fill);
                row.append(meta, track);
                container.appendChild(row);
            });
            return;
        }

        if (type === 'scale') {
            container.appendChild(el('div', 'mono', `Average: ${results.average ?? 0} (${results.total ?? 0} votes)`));
            return;
        }

        if (type === 'wordcloud') {
            const cloud = el('div', 'word-cloud');
            const words = results.words || [];
            const max = words.length ? words[0].count : 1;
            words.slice(0, 40).forEach((w) => {
                const chip = el('span', 'word-chip', w.word);
                const size = 14 + Math.round((w.count / max) * 24);
                chip.style.fontSize = `${size}px`;
                cloud.appendChild(chip);
            });
            container.appendChild(cloud);
            return;
        }

        (results.items || []).slice(0, 30).forEach((item) => {
            const card = el('div', 'queue-item');
            card.appendChild(el('span', '', item.text_value));
            container.appendChild(card);
        });
    }

    function renderLeaderboard(container, rows) {
        container.replaceChildren();
        const table = el('table', 'table');
        const thead = el('thead');
        const hr = el('tr');
        ['Rank', 'Participant', 'Score'].forEach((h) => hr.appendChild(el('th', '', h)));
        thead.appendChild(hr);
        const tbody = el('tbody');
        rows.forEach((r, idx) => {
            const tr = el('tr');
            tr.appendChild(el('td', 'mono', `#${idx + 1}`));
            tr.appendChild(el('td', '', r.nickname));
            tr.appendChild(el('td', 'mono', r.score));
            tbody.appendChild(tr);
        });
        table.append(thead, tbody);
        container.appendChild(table);
    }

    function buildQaCard(item, rightNode) {
        const row = el('div', 'qa-item');
        const left = el('div');
        const pinTag = Number(item.is_pinned) === 1 ? ' · PINNED' : '';
        const meta = el('div', 'muted', `${item.author_name || 'Anonymous'} · ${item.status}${pinTag}`);
        meta.style.fontSize = '11px';
        meta.style.textTransform = 'uppercase';
        meta.style.marginBottom = '2px';
        left.appendChild(meta);
        left.appendChild(el('div', '', item.question_text));
        row.append(left, rightNode);
        return row;
    }

    // ----------------------------------------------------------------------
    // 1. PARTICIPANT MOBILE ROOM VIEW (SSE Push + Quiz Pop-Up Modal + Pulse)
    // ----------------------------------------------------------------------
    const roomShell = document.querySelector('.room-shell');
    if (roomShell) {
        const code = roomShell.dataset.roomCode;
        const sessionId = roomShell.dataset.sessionId;
        const interactive = document.getElementById('room-interactive');
        const badge = document.getElementById('room-status-badge');
        const myRoleEl = document.getElementById('room-my-role');
        const roleBanner = document.getElementById('room-role-banner');
        const roleMsg = document.getElementById('room-role-msg');
        const roleActions = document.getElementById('room-role-actions');
        const qaList = document.getElementById('room-qa-list');
        const qaCountEl = document.getElementById('room-qa-count');
        const qaForm = document.getElementById('qa-submit-form');
        const qaFeedback = document.getElementById('qa-feedback');

        const modalBackdrop = document.getElementById('quiz-modal-backdrop');
        const modalBody = document.getElementById('quiz-modal-body');
        const modalTimerEl = document.getElementById('quiz-modal-timer');
        const timerTrack = document.getElementById('quiz-timer-track');
        const timerFill = document.getElementById('quiz-timer-fill');

        let renderedKey = '';
        let lastRole = '';
        let lastPoppedQid = null;
        let questionOpenedAt = Date.now();
        let timerInterval = null;

        document.querySelectorAll('.js-pulse-btn').forEach((btn) => {
            btn.addEventListener('click', async () => {
                btn.disabled = true;
                try {
                    await apiFetch(`/api/session/${code}/pulse`, {
                        method: 'POST',
                        body: JSON.stringify({ pulse_type: btn.dataset.pulse }),
                    });
                } catch (_) {}
                setTimeout(() => { btn.disabled = false; }, 1200);
            });
        });

        qaForm?.addEventListener('submit', async (e) => {
            e.preventDefault();
            const input = document.getElementById('qa-input');
            const anonBox = document.getElementById('qa-anonymous');
            const text = input.value.trim();
            if (!text) return;
            const res = await apiFetch(`/api/session/${code}/qa`, {
                method: 'POST',
                body: JSON.stringify({
                    text,
                    is_anonymous: anonBox ? anonBox.checked : true,
                }),
            });
            input.value = '';
            if (qaFeedback) {
                qaFeedback.textContent = res.pending
                    ? 'Sent to moderator for review.'
                    : 'Added to public queue.';
            }
            refreshRoom();
        });

        function closeQuizModal() {
            if (modalBackdrop) modalBackdrop.style.display = 'none';
            if (timerInterval) {
                clearInterval(timerInterval);
                timerInterval = null;
            }
        }

        function buildInputWidget(q, onVoted) {
            const wrap = el('div', 'stack');
            wrap.appendChild(el('h3', '', q.prompt));

            if (q.question_type === 'mcq' || q.question_type === 'quiz_select') {
                (q.options || []).forEach((opt) => {
                    const btn = el('button', 'tile-btn', opt.label);
                    btn.type = 'button';
                    btn.addEventListener('click', async () => {
                        await apiFetch(`/api/session/${code}/vote`, {
                            method: 'POST',
                            body: JSON.stringify({
                                option_id: opt.id,
                                elapsed_ms: Date.now() - questionOpenedAt,
                            }),
                        });
                        onVoted();
                    });
                    wrap.appendChild(btn);
                });
            } else if (q.question_type === 'scale') {
                const row = el('div', 'btn-group');
                for (let v = Number(q.scale_min); v <= Number(q.scale_max); v++) {
                    const btn = el('button', 'btn btn-secondary mono', String(v));
                    btn.type = 'button';
                    btn.addEventListener('click', async () => {
                        await apiFetch(`/api/session/${code}/vote`, {
                            method: 'POST',
                            body: JSON.stringify({ numeric_value: v }),
                        });
                        onVoted();
                    });
                    row.appendChild(btn);
                }
                wrap.appendChild(row);
            } else {
                const form = el('form', 'stack');
                const input = el('input', 'input');
                input.type = 'text';
                input.maxLength = q.question_type === 'wordcloud' ? 40 : 250;
                input.placeholder = q.question_type === 'wordcloud' ? 'Enter 1–3 words...' : 'Type your answer...';
                input.required = true;
                const submit = el('button', 'btn btn-primary', 'Submit');
                submit.type = 'submit';
                form.append(input, submit);
                form.addEventListener('submit', async (e) => {
                    e.preventDefault();
                    await apiFetch(`/api/session/${code}/vote`, {
                        method: 'POST',
                        body: JSON.stringify({
                            text_value: input.value.trim(),
                            elapsed_ms: Date.now() - questionOpenedAt,
                        }),
                    });
                    onVoted();
                });
                wrap.appendChild(form);
            }
            return wrap;
        }

        function openQuizModal(q) {
            if (!modalBackdrop || !modalBody) return;
            questionOpenedAt = Date.now();
            if (navigator.vibrate) navigator.vibrate(120);

            modalBody.replaceChildren(buildInputWidget(q, () => {
                closeQuizModal();
                renderedKey = '';
                refreshRoom();
            }));

            const timerSec = Number(q.timer_seconds || 0);
            if (timerInterval) clearInterval(timerInterval);
            if (timerSec > 0 && timerTrack && timerFill && modalTimerEl) {
                timerTrack.style.display = 'block';
                const endAt = Date.now() + timerSec * 1000;
                const tick = () => {
                    const remMs = Math.max(0, endAt - Date.now());
                    modalTimerEl.textContent = `${Math.ceil(remMs / 1000)}s`;
                    timerFill.style.width = `${Math.round((remMs / (timerSec * 1000)) * 100)}%`;
                    if (remMs <= 0) {
                        clearInterval(timerInterval);
                        timerInterval = null;
                    }
                };
                tick();
                timerInterval = setInterval(tick, 250);
            } else if (timerTrack && modalTimerEl) {
                timerTrack.style.display = 'none';
                modalTimerEl.textContent = '';
            }

            modalBackdrop.style.display = 'flex';
        }

        function handleRoomState(data) {
            if (!data || !data.session) return;
            const sess = data.session;
            badge.textContent = sess.status;

            const myRole = data.my_role || 'attendee';
            if (myRole !== lastRole) {
                lastRole = myRole;
                if (myRoleEl) myRoleEl.textContent = myRole.toUpperCase();
                if (roleBanner && roleActions && roleMsg) {
                    roleActions.replaceChildren();
                    if (myRole === 'moderator') {
                        roleBanner.style.display = 'block';
                        roleMsg.textContent = 'You were invited to moderate Q&A for this room.';
                        const a = el('a', 'btn btn-primary btn-sm', 'Moderator Queue');
                        a.href = `${baseUrl}/moderate/${code}`;
                        a.target = '_blank';
                        roleActions.appendChild(a);
                    } else if (myRole === 'master') {
                        roleBanner.style.display = 'block';
                        roleMsg.textContent = 'You now have Room Master control.';
                        const m = el('a', 'btn btn-secondary btn-sm', 'Moderator');
                        m.href = `${baseUrl}/moderate/${code}`;
                        m.target = '_blank';
                        const h = el('a', 'btn btn-primary btn-sm', 'Master Console');
                        h.href = `${baseUrl}/host/session/${sessionId}`;
                        h.target = '_blank';
                        roleActions.append(m, h);
                    } else {
                        roleBanner.style.display = 'none';
                    }
                }
            }

            const items = data.qa_items || [];
            if (qaCountEl) qaCountEl.textContent = String(items.length);
            qaList.replaceChildren();
            if (!items.length) {
                qaList.appendChild(el('p', 'muted', 'No questions in the public queue yet.'));
            } else {
                items.forEach((item) => {
                    const btn = el('button', 'btn btn-secondary btn-sm mono', `▲ ${item.upvotes}`);
                    btn.type = 'button';
                    btn.addEventListener('click', async () => {
                        await apiFetch(`/api/session/${code}/qa/${item.id}/upvote`, { method: 'POST', body: '{}' });
                        refreshRoom();
                    });
                    qaList.appendChild(buildQaCard(item, btn));
                });
            }

            if (sess.status === 'QUESTION_ACTIVE' && !data.has_responded && data.question) {
                if (lastPoppedQid !== data.question.id) {
                    lastPoppedQid = data.question.id;
                    openQuizModal(data.question);
                }
            } else {
                closeQuizModal();
                if (sess.status !== 'QUESTION_ACTIVE') {
                    lastPoppedQid = null;
                }
            }

            const key = `${sess.status}:${sess.active_question_id}:${data.has_responded}`;
            if (key === renderedKey && sess.status !== 'RESULTS_REVEAL') {
                return;
            }
            renderedKey = key;
            interactive.replaceChildren();

            if (sess.status === 'LOBBY') {
                interactive.appendChild(el('p', 'muted', 'Waiting for the host to start the first prompt...'));
            } else if (sess.status === 'ENDED') {
                interactive.appendChild(el('p', 'muted', 'This session has ended.'));
            } else if (sess.status === 'LEADERBOARD') {
                renderLeaderboard(interactive, data.leaderboard || []);
            } else if (data.has_responded || sess.status === 'VOTING_LOCKED' || sess.status === 'RESULTS_REVEAL') {
                if (data.question) interactive.appendChild(el('h3', '', data.question.prompt));
                if (data.has_responded && sess.status === 'QUESTION_ACTIVE') {
                    interactive.appendChild(el('p', 'muted', 'Response recorded. Waiting for results...'));
                }
                if (data.results) {
                    const resBox = el('div', 'results-box');
                    renderResults(resBox, data.question, data.results);
                    interactive.appendChild(resBox);
                }
            } else if (data.question) {
                interactive.appendChild(buildInputWidget(data.question, () => {
                    closeQuizModal();
                    renderedKey = '';
                    refreshRoom();
                }));
            }
        }

        function refreshRoom() {
            apiFetch(`/api/session/${code}/state`).then(handleRoomState).catch(() => {});
        }

        refreshRoom();
        subscribeLive(code, '', handleRoomState);
    }

    // ----------------------------------------------------------------------
    // 2. LAPTOP MODERATOR CONSOLE (Spotlight Pin, Merge & Keyboard Shortcuts)
    // ----------------------------------------------------------------------
    const modHead = document.querySelector('[data-moderator-code]');
    if (modHead) {
        const code = modHead.dataset.moderatorCode;
        const pendingList = document.getElementById('mod-pending-list');
        const publicList = document.getElementById('mod-public-list');
        const pendingEl = document.getElementById('mod-pending-count');
        const publicEl = document.getElementById('mod-public-count');
        const answeredEl = document.getElementById('mod-answered-count');
        const attendeeEl = document.getElementById('mod-attendee-count');
        const statusEl = document.getElementById('mod-session-status');
        let topPendingId = null;

        async function modRequest(payload) {
            await apiFetch(`/api/moderate/${code}/action`, {
                method: 'POST',
                body: JSON.stringify(payload),
            });
            pollModerator();
        }

        document.addEventListener('keydown', (e) => {
            if (e.target.tagName === 'INPUT' || e.target.tagName === 'TEXTAREA' || !topPendingId) return;
            if (e.key.toLowerCase() === 'a') {
                modRequest({ qa_id: topPendingId, qa_status: 'approved' });
            } else if (e.key.toLowerCase() === 'r') {
                modRequest({ qa_id: topPendingId, qa_status: 'rejected' });
            }
        });

        async function pollModerator() {
            try {
                const data = await apiFetch(`/api/session/${code}/state?mod=1`);
                const items = data.qa_items || [];
                const pending = items.filter((i) => i.status === 'pending');
                const pub = items.filter((i) => i.status === 'approved' || i.status === 'answered');
                const stats = data.qa_stats || { pending: pending.length, approved: 0, answered: 0 };

                topPendingId = pending.length ? pending[0].id : null;
                if (attendeeEl) attendeeEl.textContent = String(data.session.participant_count ?? 0);
                if (pendingEl) pendingEl.textContent = String(stats.pending);
                if (publicEl) publicEl.textContent = String(stats.approved);
                if (answeredEl) answeredEl.textContent = String(stats.answered);
                if (statusEl) statusEl.textContent = data.session.status;

                pendingList.replaceChildren();
                publicList.replaceChildren();

                if (!pending.length) {
                    pendingList.appendChild(el('p', 'muted', 'No pending questions.'));
                } else {
                    pending.forEach((item) => {
                        const actions = el('div', 'btn-group');
                        const accept = el('button', 'btn btn-primary btn-sm', 'Accept');
                        accept.type = 'button';
                        accept.addEventListener('click', () => modRequest({ qa_id: item.id, qa_status: 'approved' }));
                        const reject = el('button', 'btn btn-secondary btn-sm', 'Reject');
                        reject.type = 'button';
                        reject.addEventListener('click', () => modRequest({ qa_id: item.id, qa_status: 'rejected' }));
                        actions.append(accept, reject);

                        if (pub.length) {
                            const mergeBtn = el('button', 'btn btn-secondary btn-sm', 'Merge Top');
                            mergeBtn.type = 'button';
                            mergeBtn.title = 'Merge into top approved question';
                            mergeBtn.addEventListener('click', () => modRequest({ action: 'merge', source_id: item.id, target_id: pub[0].id }));
                            actions.appendChild(mergeBtn);
                        }
                        pendingList.appendChild(buildQaCard(item, actions));
                    });
                }

                if (!pub.length) {
                    publicList.appendChild(el('p', 'muted', 'No approved questions yet.'));
                } else {
                    pub.forEach((item) => {
                        const actions = el('div', 'btn-group');
                        if (item.status === 'approved') {
                            const isPinned = Number(item.is_pinned) === 1;
                            const pinBtn = el('button', isPinned ? 'btn btn-primary btn-sm' : 'btn btn-secondary btn-sm', isPinned ? 'Unpin' : 'Spotlight');
                            pinBtn.type = 'button';
                            pinBtn.addEventListener('click', () => modRequest({ action: isPinned ? 'unpin' : 'pin', qa_id: item.id }));
                            actions.appendChild(pinBtn);

                            const ans = el('button', 'btn btn-secondary btn-sm', 'Answered');
                            ans.type = 'button';
                            ans.addEventListener('click', () => modRequest({ qa_id: item.id, qa_status: 'answered' }));
                            actions.appendChild(ans);
                        }
                        const rem = el('button', 'btn btn-secondary btn-sm', 'Remove');
                        rem.type = 'button';
                        rem.addEventListener('click', () => modRequest({ qa_id: item.id, qa_status: 'rejected' }));
                        actions.appendChild(rem);
                        publicList.appendChild(buildQaCard(item, actions));
                    });
                }
            } catch (_) {}
        }

        pollModerator();
        setInterval(pollModerator, 2000);
    }

    // ----------------------------------------------------------------------
    // 3. STAGE / PROJECTOR VIEW (QR + Pulse + Spotlight Question)
    // ----------------------------------------------------------------------
    const stageShell = document.querySelector('.stage-shell');
    if (stageShell) {
        const code = stageShell.dataset.stageCode;
        const countEl = document.getElementById('stage-participant-count');
        const pulseEl = document.getElementById('stage-pulse-strip');
        const promptEl = document.getElementById('stage-prompt');
        const bodyEl = document.getElementById('stage-body');
        const spotBox = document.getElementById('stage-spotlight');
        const spotText = document.getElementById('stage-spotlight-text');
        const spotMeta = document.getElementById('stage-spotlight-meta');

        function handleStage(data) {
            if (!data || !data.session) return;
            countEl.textContent = data.session.participant_count;
            if (pulseEl && data.pulse) {
                pulseEl.textContent = `AGREE ${data.pulse.agree} · CLARITY ${data.pulse.clarity} · GREAT ${data.pulse.great}`;
            }

            if (spotBox && spotText && spotMeta) {
                if (data.pinned_qa) {
                    spotBox.style.display = 'block';
                    spotText.textContent = data.pinned_qa.question_text;
                    spotMeta.textContent = `${data.pinned_qa.author_name || 'Anonymous'} · ▲ ${data.pinned_qa.upvotes}`;
                } else {
                    spotBox.style.display = 'none';
                }
            }

            if (data.session.status === 'LEADERBOARD') {
                promptEl.textContent = 'Leaderboard';
                renderLeaderboard(bodyEl, data.leaderboard || []);
            } else if (data.question) {
                promptEl.textContent = data.question.prompt;
                renderResults(bodyEl, data.question, data.results);
            } else {
                promptEl.textContent = data.session.title;
                bodyEl.textContent = 'Waiting for host to launch the first prompt...';
            }
        }

        subscribeLive(code, '', handleStage);
    }

    // ----------------------------------------------------------------------
    // 4. LAPTOP HOST / ROOM MASTER CONSOLE
    // ----------------------------------------------------------------------
    const hostHead = document.querySelector('[data-host-session-id]');
    if (hostHead) {
        const sessionId = hostHead.dataset.hostSessionId;
        const code = hostHead.dataset.roomCode;
        const typeSelect = document.getElementById('q-type');
        const optsWrap = document.getElementById('q-options-wrap');
        const accWrap = document.getElementById('q-accepted-wrap');

        typeSelect?.addEventListener('change', () => {
            const val = typeSelect.value;
            optsWrap.style.display = (val === 'mcq' || val === 'quiz_select') ? 'flex' : 'none';
            accWrap.style.display = val === 'quiz_type' ? 'flex' : 'none';
        });

        document.getElementById('add-question-form')?.addEventListener('submit', async (e) => {
            e.preventDefault();
            const fd = new FormData(e.target);
            const options = [];
            document.querySelectorAll('#q-options-wrap .option-row').forEach((row) => {
                const label = row.querySelector('.opt-label').value.trim();
                const is_correct = row.querySelector('.opt-correct').checked;
                if (label) options.push({ label, is_correct });
            });
            await apiFetch(`/api/host/session/${sessionId}/action`, {
                method: 'POST',
                body: JSON.stringify({
                    action: 'add_question',
                    type: fd.get('type'),
                    prompt: fd.get('prompt'),
                    timer_seconds: Number(fd.get('timer_seconds') || 0),
                    accepted_text: fd.get('accepted_text') || null,
                    options,
                }),
            });
            window.location.reload();
        });

        let activeQid = null;
        async function setState(status) {
            await apiFetch(`/api/host/session/${sessionId}/action`, {
                method: 'POST',
                body: JSON.stringify({ action: 'set_state', status, question_id: activeQid }),
            });
            pollHost();
        }

        document.querySelectorAll('.js-activate-q').forEach((btn) => {
            btn.addEventListener('click', async () => {
                activeQid = Number(btn.dataset.qid);
                await setState('QUESTION_ACTIVE');
            });
        });

        document.querySelectorAll('.js-state-btn').forEach((btn) => {
            btn.addEventListener('click', () => setState(btn.dataset.status));
        });

        document.addEventListener('keydown', (e) => {
            if (e.target.tagName === 'INPUT' || e.target.tagName === 'TEXTAREA' || e.target.tagName === 'SELECT') return;
            const k = e.key.toLowerCase();
            if (k === 'l') setState('VOTING_LOCKED');
            else if (k === 'v') setState('RESULTS_REVEAL');
            else if (k === 'b') setState('LEADERBOARD');
        });

        async function setParticipantRole(pid, role) {
            await apiFetch(`/api/host/session/${sessionId}/action`, {
                method: 'POST',
                body: JSON.stringify({ action: 'set_role', participant_id: pid, role }),
            });
            pollHost();
        }

        async function pollHost() {
            try {
                const data = await apiFetch(`/api/session/${code}/state?host=1`);
                activeQid = data.session.active_question_id;
                document.getElementById('host-status-label').textContent = data.session.status;
                document.getElementById('host-participant-count').textContent = String(data.session.participant_count ?? 0);

                const voteEl = document.getElementById('host-vote-count');
                if (voteEl) voteEl.textContent = String(data.session.active_vote_count ?? 0);

                const stats = data.qa_stats || { pending: 0, approved: 0, answered: 0 };
                const pendEl = document.getElementById('host-qa-pending');
                const appEl = document.getElementById('host-qa-approved');
                if (pendEl) pendEl.textContent = String(stats.pending);
                if (appEl) appEl.textContent = String(stats.approved + stats.answered);

                const pulseEl = document.getElementById('host-pulse-summary');
                if (pulseEl && data.pulse) {
                    pulseEl.textContent = `${data.pulse.agree} · ${data.pulse.clarity} · ${data.pulse.great}`;
                }

                renderResults(document.getElementById('host-live-results'), data.question, data.results);

                const rosterBox = document.getElementById('host-roster-list');
                if (rosterBox) {
                    const roster = data.roster || [];
                    rosterBox.replaceChildren();
                    if (!roster.length) {
                        rosterBox.appendChild(el('p', 'muted', 'No attendees have joined yet.'));
                    } else {
                        roster.forEach((p) => {
                            const row = el('div', 'queue-item');
                            const left = el('div');
                            left.appendChild(el('span', 'badge', p.role));
                            left.appendChild(document.createTextNode(' ' + p.nickname));
                            const actions = el('div', 'btn-group');
                            ['attendee', 'moderator', 'master'].forEach((r) => {
                                const b = el('button', r === p.role ? 'btn btn-primary btn-sm' : 'btn btn-secondary btn-sm', r);
                                b.type = 'button';
                                b.disabled = (r === p.role);
                                b.addEventListener('click', () => setParticipantRole(p.id, r));
                                actions.appendChild(b);
                            });
                            row.append(left, actions);
                            rosterBox.appendChild(row);
                        });
                    }
                }

                const qaBox = document.getElementById('host-qa-list');
                qaBox.replaceChildren();
                (data.qa_items || []).forEach((item) => {
                    const actions = el('div', 'btn-group');
                    ['approved', 'answered', 'rejected'].forEach((st) => {
                        const b = el('button', 'btn btn-secondary btn-sm', st);
                        b.type = 'button';
                        b.addEventListener('click', async () => {
                            await apiFetch(`/api/host/session/${sessionId}/action`, {
                                method: 'POST',
                                body: JSON.stringify({ action: 'moderate_qa', qa_id: item.id, qa_status: st }),
                            });
                            pollHost();
                        });
                        actions.appendChild(b);
                    });
                    qaBox.appendChild(buildQaCard(item, actions));
                });
            } catch (_) {}
        }

        pollHost();
        setInterval(pollHost, 2500);
    }
})();
