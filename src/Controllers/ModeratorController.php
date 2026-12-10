<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\QaModel;
use App\Models\SessionModel;

final class ModeratorController extends BaseController
{
    public function show(string $code): void
    {
        $cleanCode = preg_replace('/\D/', '', $code);
        $session = (new SessionModel())->findByCode($cleanCode);
        if (!$session) {
            http_response_code(404);
            echo 'Session not found';
            return;
        }

        if (!$this->verifyModeratorAccess($session)) {
            http_response_code(403);
            echo 'Invalid or missing moderator access.';
            return;
        }

        $this->render('moderator', [
            'pageTitle' => $session['title'] . ' — Moderator Queue',
            'session'   => $session,
        ]);
    }

    public function action(string $code): void
    {
        $cleanCode = preg_replace('/\D/', '', $code);
        $session = (new SessionModel())->findByCode($cleanCode);
        if (!$session) {
            $this->json(['error' => 'Session not found'], 404);
            return;
        }

        if (!$this->verifyModeratorAccess($session)) {
            $this->json(['error' => 'Unauthorized moderator'], 403);
            return;
        }

        $body = $this->readJsonBody();
        $this->requireCsrf($body);

        $sessionId = (int) $session['id'];
        $actor = $this->actorLabel('mod');
        $qaModel = new QaModel();

        $actionType = (string) ($body['action'] ?? 'status');
        if ($actionType === 'pin' || $actionType === 'unpin') {
            $qaId = (int) ($body['qa_id'] ?? 0);
            $qaModel->pinItem($qaId, $sessionId, $actionType === 'pin', $actor, 'moderator');
            $this->json(['ok' => true]);
            return;
        }

        if ($actionType === 'merge') {
            $sourceId = (int) ($body['source_id'] ?? 0);
            $targetId = (int) ($body['target_id'] ?? 0);
            $ok = $qaModel->mergeInto($sourceId, $targetId, $sessionId, $actor, 'moderator');
            $this->json(['ok' => $ok], $ok ? 200 : 422);
            return;
        }

        $qaId = (int) ($body['qa_id'] ?? 0);
        $qaStatus = (string) ($body['qa_status'] ?? '');
        if (!in_array($qaStatus, ['approved', 'rejected', 'answered'], true)) {
            $this->json(['error' => 'Invalid Q&A status'], 422);
            return;
        }

        $qaModel->moderate($qaId, $sessionId, $qaStatus, $actor, 'moderator');
        $this->json(['ok' => true]);
    }

    private function verifyModeratorAccess(array $session): bool
    {
        $sessionId = (int) $session['id'];
        $code = (string) $session['room_code'];

        if ($this->isRoomModerator($sessionId, $code)) {
            return true;
        }

        $token = (string) ($_GET['token'] ?? ($_SESSION['mod_token_' . $code] ?? ''));
        if ($token === '') {
            return false;
        }

        $hash = hash_hmac('sha256', $token, (string) $this->appConfig['secret']);
        if (hash_equals((string) $session['moderator_token_hash'], $hash)) {
            $_SESSION['mod_token_' . $code] = $token;
            $_SESSION['is_moderator_' . $code] = true;
            return true;
        }

        return false;
    }
}
