<?php use App\Support\Security; ?>
<div class="stage-shell" data-stage-code="<?= Security::e($session['room_code']) ?>">
    <div class="stage-banner">
        <div style="display:flex; align-items:center; gap: 20px;">
            <div class="qr-box" data-qr-url="<?= Security::e($appConfig['base_url'] . '/room/' . $session['room_code']) ?>" data-qr-size="88"></div>
            <div>
                <span class="eyebrow">SCAN OR JOIN AT <?= Security::e($appConfig['domain']) ?></span>
                <div class="stage-code mono"><?= Security::e(chunk_split($session['room_code'], 3, ' ')) ?></div>
            </div>
        </div>
        <div style="display:flex; align-items:center; gap: 24px;">
            <div class="stage-pulse mono muted" id="stage-pulse-strip">AGREE 0 · CLARITY 0 · GREAT 0</div>
            <div class="stage-meta">
                <span class="live-dot"></span>
                <span class="mono" id="stage-participant-count">0</span>
                <span class="muted">IN ROOM</span>
            </div>
        </div>
    </div>

    <div id="stage-canvas" class="stage-canvas">
        <h1 id="stage-prompt"><?= Security::e($session['title']) ?></h1>
        <div id="stage-body" class="stage-body">Waiting for host...</div>
    </div>

    <div id="stage-spotlight" class="stage-spotlight" style="display: none;">
        <span class="eyebrow">SPOTLIGHT QUESTION</span>
        <div id="stage-spotlight-text" class="spotlight-text"></div>
        <div id="stage-spotlight-meta" class="muted mono" style="font-size: 13px; margin-top: 6px;"></div>
    </div>
</div>
