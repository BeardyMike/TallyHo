<?php use App\Support\Security; ?>
<div class="page-head">
    <div>
        <span class="eyebrow">HOST CONSOLE<?= !empty($ssoUser) ? ' · SSO: ' . Security::e($ssoUser) : '' ?></span>
        <h1>Sessions</h1>
    </div>
    <?php if (empty($ssoUser)): ?>
        <form method="POST" action="<?= Security::e($appConfig['base_url']) ?>/host/logout">
            <input type="hidden" name="csrf_token" value="<?= Security::e($csrfToken) ?>">
            <button type="submit" class="btn btn-secondary">Sign Out</button>
        </form>
    <?php endif; ?>
</div>

<div class="grid-2">
    <div class="card">
        <div class="card-header">
            <h2>New Live Session</h2>
            <p class="muted">Generates a 6-digit room code, QR join link, and dedicated moderator link.</p>
        </div>
        <form method="POST" action="<?= Security::e($appConfig['base_url']) ?>/host/session" class="stack">
            <input type="hidden" name="csrf_token" value="<?= Security::e($csrfToken) ?>">
            <label class="field">
                <span class="field-label">Session Title</span>
                <input type="text" name="title" maxlength="160" placeholder="Q4 All-Hands Check-In" class="input" required>
            </label>
            <label class="checkbox-row">
                <input type="checkbox" name="is_anonymous" value="1" checked>
                <span>Strict anonymous mode (mask names &amp; timestamps in CSV export)</span>
            </label>
            <label class="checkbox-row">
                <input type="checkbox" name="qa_moderation" value="1" checked>
                <span>Moderator vets Q&amp;A submissions before they enter the public queue</span>
            </label>
            <button type="submit" class="btn btn-primary">Create Session</button>
        </form>
    </div>

    <div class="card">
        <div class="card-header">
            <h2>Recent Sessions</h2>
        </div>
        <?php if (empty($sessions)): ?>
            <p class="muted">No sessions yet.</p>
        <?php else: ?>
            <table class="table">
                <thead>
                    <tr>
                        <th>Code</th>
                        <th>Title</th>
                        <th>Status</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($sessions as $s): ?>
                        <tr>
                            <td class="mono"><?= Security::e($s['room_code']) ?></td>
                            <td><?= Security::e($s['title']) ?></td>
                            <td><span class="badge"><?= Security::e($s['status']) ?></span></td>
                            <td class="text-right">
                                <div class="btn-group" style="justify-content: flex-end;">
                                    <form method="POST" action="<?= Security::e($appConfig['base_url']) ?>/host/session/<?= (int) $s['id'] ?>/clone" style="display:inline;">
                                        <input type="hidden" name="csrf_token" value="<?= Security::e($csrfToken) ?>">
                                        <button type="submit" class="btn btn-secondary btn-sm">Clone</button>
                                    </form>
                                    <a href="<?= Security::e($appConfig['base_url']) ?>/host/session/<?= (int) $s['id'] ?>" class="btn btn-secondary btn-sm">Open</a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</div>
