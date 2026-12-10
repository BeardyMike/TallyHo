<?php use App\Support\Security; ?>
<div class="desktop-wide" data-moderator-code="<?= Security::e($session['room_code']) ?>">
    <div class="page-head">
        <div>
            <span class="eyebrow">MODERATOR CONSOLE · ROOM <strong class="mono"><?= Security::e($session['room_code']) ?></strong></span>
            <h1><?= Security::e($session['title']) ?></h1>
        </div>
        <div class="row-gap" style="align-items:center;">
            <span class="muted mono" style="font-size: 11px;">[A] Accept Top · [R] Reject Top</span>
            <span class="badge mono" id="mod-session-status"><?= Security::e($session['status']) ?></span>
        </div>
    </div>

    <div class="kpi-strip">
        <div class="kpi-card">
            <span class="kpi-label">Total Attendees</span>
            <span class="kpi-value mono" id="mod-attendee-count">0</span>
        </div>
        <div class="kpi-card">
            <span class="kpi-label">Pending Vetting</span>
            <span class="kpi-value mono" id="mod-pending-count">0</span>
        </div>
        <div class="kpi-card">
            <span class="kpi-label">Public Queue</span>
            <span class="kpi-value mono" id="mod-public-count">0</span>
        </div>
        <div class="kpi-card">
            <span class="kpi-label">Answered</span>
            <span class="kpi-value mono" id="mod-answered-count">0</span>
        </div>
    </div>

    <div class="grid-2">
        <div class="card">
            <div class="card-header">
                <h2>Pending Vetting</h2>
                <p class="muted">Accept to publish, Reject, or Merge into an existing public question.</p>
            </div>
            <div id="mod-pending-list" class="stack">
                <p class="muted">No pending questions.</p>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <h2>Public Queue</h2>
                <p class="muted">Pin one question to spotlight it on the Stage View.</p>
            </div>
            <div id="mod-public-list" class="stack">
                <p class="muted">No approved questions yet.</p>
            </div>
        </div>
    </div>
</div>
