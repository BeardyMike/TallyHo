<?php use App\Support\Security; ?>
<div class="room-shell mobile-room" data-room-code="<?= Security::e($session['room_code']) ?>" data-session-id="<?= (int) $session['id'] ?>">
    <div id="room-role-banner" class="card card-compact" style="display: none;">
        <div class="row-between">
            <div>
                <span class="eyebrow">ELEVATED ACCESS</span>
                <strong id="room-role-msg" style="font-size: 13px;"></strong>
            </div>
            <div id="room-role-actions" class="btn-group"></div>
        </div>
    </div>

    <div class="card card-compact">
        <div class="row-between">
            <div>
                <span class="eyebrow">ROOM <span class="mono"><?= Security::e($session['room_code']) ?></span> · <span id="room-my-role" class="mono">ATTENDEE</span></span>
                <h2><?= Security::e($session['title']) ?></h2>
            </div>
            <span class="badge mono" id="room-status-badge"><?= Security::e($session['status']) ?></span>
        </div>
        <div id="room-interactive" class="stack" style="margin-top: 14px;">
            <p class="muted">Connecting...</p>
        </div>
    </div>

    <div class="pulse-bar">
        <button type="button" class="btn btn-secondary btn-sm js-pulse-btn" data-pulse="agree">Agree</button>
        <button type="button" class="btn btn-secondary btn-sm js-pulse-btn" data-pulse="clarity">Need Clarity</button>
        <button type="button" class="btn btn-secondary btn-sm js-pulse-btn" data-pulse="great">Great Point</button>
    </div>

    <div class="mobile-qa-section">
        <div class="row-between" style="margin-bottom: 10px;">
            <h3>Questions</h3>
            <span class="muted mono" id="room-qa-count" style="font-size: 12px;">0</span>
        </div>
        <div id="room-qa-list" class="stack">
            <p class="muted">No questions in the public queue yet.</p>
        </div>
    </div>

    <form id="qa-submit-form" class="mobile-composer">
        <div id="qa-feedback" class="muted" style="font-size: 12px;"></div>
        <div class="row-gap">
            <input type="text" id="qa-input" maxlength="280" placeholder="Ask a question..." class="input" required>
            <button type="submit" class="btn btn-primary">Send</button>
        </div>
        <label class="checkbox-row">
            <input type="checkbox" id="qa-anonymous" <?= $nickname === 'Anonymous' ? 'checked disabled' : 'checked' ?>>
            <span>
                Post anonymously
                <?php if ($nickname !== 'Anonymous'): ?>
                    <span class="muted">(or as <strong><?= Security::e($nickname) ?></strong>)</span>
                <?php endif; ?>
            </span>
        </label>
    </form>
</div>

<!-- Quiz Push Pop-Up Modal -->
<div id="quiz-modal-backdrop" class="quiz-modal-backdrop" style="display: none;">
    <div class="quiz-modal">
        <div class="row-between" style="margin-bottom: 8px;">
            <span class="eyebrow" style="margin:0;">LIVE PROMPT</span>
            <span class="mono" id="quiz-modal-timer" style="font-size: 13px; font-weight: 700;"></span>
        </div>
        <div class="bar-track" id="quiz-timer-track" style="height: 6px; margin-bottom: 14px; display: none;">
            <div class="bar-fill" id="quiz-timer-fill" style="width: 100%;"></div>
        </div>
        <div id="quiz-modal-body" class="stack"></div>
    </div>
</div>
