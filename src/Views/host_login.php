<?php use App\Support\Security; ?>
<section class="join-panel">
    <div class="card card-narrow">
        <div class="card-header">
            <span class="eyebrow">HOST ACCESS</span>
            <h1>Sign In to Host Console</h1>
            <p class="muted">Enter your internal host passcode to create and run sessions.</p>
        </div>

        <?php if (!empty($error)): ?>
            <div class="alert alert-error">Invalid passcode.</div>
        <?php endif; ?>

        <form method="POST" action="<?= Security::e($appConfig['base_url']) ?>/host/login" class="stack">
            <input type="hidden" name="csrf_token" value="<?= Security::e($csrfToken) ?>">
            <label class="field">
                <span class="field-label">Host Passcode</span>
                <input type="password" name="passcode" class="input" required autofocus>
            </label>
            <button type="submit" class="btn btn-primary btn-full">Unlock Console</button>
        </form>
    </div>
</section>
