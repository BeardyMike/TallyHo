<?php use App\Support\Security; ?>
<section class="join-panel">
    <div class="card card-narrow">
        <div class="card-header">
            <span class="eyebrow">LIVE SESSION</span>
            <h1>Enter Room Code</h1>
            <p class="muted">Join a live poll, Q&amp;A, or quiz—no account needed.</p>
        </div>

        <?php if (!empty($error)): ?>
            <div class="alert alert-error">
                <?= $error === 'not_found' ? 'Session not found or already ended.' : 'Please enter a valid 6-digit room code.' ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="<?= Security::e($appConfig['base_url']) ?>/join" class="stack">
            <input type="hidden" name="csrf_token" value="<?= Security::e($csrfToken) ?>">
            <label class="field">
                <span class="field-label">6-Digit Code</span>
                <input type="text" name="code" inputmode="numeric" maxlength="6" pattern="\d{6}" placeholder="482910" class="input input-code" required autofocus>
            </label>
            <label class="field">
                <span class="field-label">Display Name <span class="muted">(optional)</span></span>
                <input type="text" name="nickname" maxlength="40" placeholder="Anonymous" class="input">
            </label>
            <button type="submit" class="btn btn-primary btn-full">Join Room</button>
        </form>
    </div>
</section>
