<?php use App\Support\Security; ?>
<div class="desktop-wide" data-host-session-id="<?= (int) $session['id'] ?>" data-room-code="<?= Security::e($session['room_code']) ?>">
    <div class="page-head">
        <div>
            <span class="eyebrow">ROOM MASTER CONSOLE · CODE <strong class="mono"><?= Security::e(chunk_split($session['room_code'], 3, ' ')) ?></strong></span>
            <h1><?= Security::e($session['title']) ?></h1>
        </div>
        <div class="btn-group">
            <a href="<?= Security::e($moderatorUrl) ?>" target="_blank" class="btn btn-secondary">Moderator View</a>
            <a href="<?= Security::e($appConfig['base_url']) ?>/stage/<?= Security::e($session['room_code']) ?>" target="_blank" class="btn btn-secondary">Stage View</a>
            <a href="<?= Security::e($appConfig['base_url']) ?>/host/session/<?= (int) $session['id'] ?>/export" class="btn btn-secondary">Export CSV</a>
        </div>
    </div>

    <div class="kpi-strip">
        <div class="kpi-card">
            <span class="kpi-label">Total Attendees</span>
            <span class="kpi-value mono" id="host-participant-count">0</span>
        </div>
        <div class="kpi-card">
            <span class="kpi-label">Active Votes</span>
            <span class="kpi-value mono" id="host-vote-count">0</span>
        </div>
        <div class="kpi-card">
            <span class="kpi-label">Pending Q&amp;A</span>
            <span class="kpi-value mono" id="host-qa-pending">0</span>
        </div>
        <div class="kpi-card">
            <span class="kpi-label">Public Q&amp;A</span>
            <span class="kpi-value mono" id="host-qa-approved">0</span>
        </div>
        <div class="kpi-card">
            <span class="kpi-label">60s Pulse</span>
            <span class="kpi-value mono" id="host-pulse-summary" style="font-size: 14px;">0 · 0 · 0</span>
        </div>
        <div class="kpi-card">
            <span class="kpi-label">Session State</span>
            <span class="kpi-value mono" id="host-status-label" style="font-size: 15px;"><?= Security::e($session['status']) ?></span>
        </div>
    </div>

    <div class="card" style="margin-bottom: 24px;">
        <div class="row-between" style="flex-wrap: wrap;">
            <div style="display:flex; align-items:center; gap: 16px;">
                <div class="qr-box" data-qr-url="<?= Security::e($joinUrl) ?>" data-qr-size="76"></div>
                <div>
                    <span class="field-label">Phone Join QR &amp; Shareable Moderator Link</span>
                    <div class="muted" style="font-size: 13px;">Attendees scan to join on mobile; send the link on the right to your room moderator.</div>
                </div>
            </div>
            <input type="text" readonly value="<?= Security::e($moderatorUrl) ?>" class="input mono" style="max-width: 440px;" onclick="this.select()">
        </div>
    </div>

    <div class="grid-host">
        <div class="stack">
            <div class="card">
                <div class="card-header">
                    <h2>Add Prompt to Queue</h2>
                </div>
                <form id="add-question-form" class="stack">
                    <label class="field">
                        <span class="field-label">Format</span>
                        <select name="type" id="q-type" class="input">
                            <option value="mcq">Multiple Choice Poll</option>
                            <option value="wordcloud">Word Cloud</option>
                            <option value="open">Open-Ended</option>
                            <option value="scale">Rating Scale (1–5)</option>
                            <option value="quiz_select">Quiz: Select Answer</option>
                            <option value="quiz_type">Quiz: Type Answer</option>
                        </select>
                    </label>
                    <label class="field">
                        <span class="field-label">Prompt</span>
                        <input type="text" name="prompt" maxlength="400" placeholder="What should we prioritize next quarter?" class="input" required>
                    </label>
                    <div id="q-options-wrap" class="stack">
                        <span class="field-label">Options (mark correct for Quiz)</span>
                        <div class="option-row"><input type="text" class="input opt-label" placeholder="Option 1"><label class="checkbox-inline"><input type="checkbox" class="opt-correct"> Correct</label></div>
                        <div class="option-row"><input type="text" class="input opt-label" placeholder="Option 2"><label class="checkbox-inline"><input type="checkbox" class="opt-correct"> Correct</label></div>
                        <div class="option-row"><input type="text" class="input opt-label" placeholder="Option 3"><label class="checkbox-inline"><input type="checkbox" class="opt-correct"> Correct</label></div>
                    </div>
                    <div id="q-accepted-wrap" class="field" style="display:none;">
                        <span class="field-label">Accepted Exact Answer (Quiz Type)</span>
                        <input type="text" name="accepted_text" maxlength="250" class="input">
                    </div>
                    <label class="field">
                        <span class="field-label">Timer Seconds (0 = untimed)</span>
                        <input type="number" name="timer_seconds" min="0" max="300" value="0" class="input">
                    </label>
                    <button type="submit" class="btn btn-primary">Add Prompt</button>
                </form>
            </div>

            <div class="card">
                <div class="card-header">
                    <h2>Prompt Queue</h2>
                </div>
                <div id="question-queue" class="stack">
                    <?php foreach ($questions as $q): ?>
                        <div class="queue-item" data-qid="<?= (int) $q['id'] ?>">
                            <div>
                                <span class="badge"><?= Security::e($q['question_type']) ?></span>
                                <strong><?= Security::e($q['prompt']) ?></strong>
                            </div>
                            <div class="btn-group">
                                <button type="button" class="btn btn-primary btn-sm js-activate-q" data-qid="<?= (int) $q['id'] ?>">Go Live</button>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <div class="stack">
            <div class="card">
                <div class="card-header row-between">
                    <h2>Live Poll &amp; Quiz Controls</h2>
                    <span class="muted mono" style="font-size: 11px;">[L] Lock · [V] Reveal · [B] Board</span>
                </div>
                <div class="btn-group">
                    <button type="button" class="btn btn-secondary btn-sm js-state-btn" data-status="LOBBY">Lobby</button>
                    <button type="button" class="btn btn-secondary btn-sm js-state-btn" data-status="VOTING_LOCKED">Lock Voting</button>
                    <button type="button" class="btn btn-primary btn-sm js-state-btn" data-status="RESULTS_REVEAL">Reveal Results</button>
                    <button type="button" class="btn btn-secondary btn-sm js-state-btn" data-status="LEADERBOARD">Leaderboard</button>
                    <button type="button" class="btn btn-secondary btn-sm js-state-btn" data-status="ENDED">End</button>
                </div>
                <div id="host-live-results" class="results-box"></div>
            </div>

            <div class="card">
                <div class="card-header">
                    <h2>Room Roster &amp; Roles</h2>
                    <p class="muted">Invite attendees to moderate Q&amp;A or pass Room Master control (multiple masters supported).</p>
                </div>
                <div id="host-roster-list" class="stack">
                    <p class="muted">No attendees have joined yet.</p>
                </div>
            </div>

            <div class="card">
                <div class="card-header">
                    <h2>Q&amp;A Moderation Queue</h2>
                </div>
                <div id="host-qa-list" class="stack"></div>
            </div>
        </div>
    </div>
</div>
