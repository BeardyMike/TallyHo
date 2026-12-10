<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\SessionModel;
use App\Support\Security;

abstract class BaseController
{
    protected array $appConfig;

    public function __construct(array $appConfig)
    {
        $this->appConfig = $appConfig;
    }

    protected function render(string $view, array $data = []): void
    {
        $appConfig = $this->appConfig;
        $csrfToken = Security::csrfToken();
        extract($data, EXTR_SKIP);

        $viewFile = __DIR__ . '/../Views/' . $view . '.php';
        if (!is_file($viewFile)) {
            http_response_code(500);
            echo 'View not found.';
            return;
        }

        require __DIR__ . '/../Views/layout.php';
    }

    protected function json(array $payload, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, max-age=0');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    protected function readJsonBody(): array
    {
        $raw = file_get_contents('php://input');
        if ($raw === false || trim($raw) === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : [];
    }

    protected function requireCsrf(array $body = []): void
    {
        $headerToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;
        $postToken   = $body['csrf_token'] ?? ($_POST['csrf_token'] ?? null);
        if (!Security::verifyCsrf($headerToken ?? $postToken)) {
            $this->json(['error' => 'Invalid CSRF token'], 403);
            exit;
        }
    }

    protected function ssoUser(): ?string
    {
        if (empty($this->appConfig['sso_enabled'])) {
            return null;
        }
        $headerKey = (string) ($this->appConfig['sso_header'] ?? 'HTTP_X_FORWARDED_USER');
        $val = trim((string) ($_SERVER[$headerKey] ?? ''));
        return $val !== '' ? Security::cleanText($val, 80) : null;
    }

    protected function isHostAuthenticated(): bool
    {
        return !empty($_SESSION['is_host_authenticated']) || $this->ssoUser() !== null;
    }

    protected function actorLabel(string $prefix = 'master'): string
    {
        $sso = $this->ssoUser();
        if ($sso !== null) {
            return $prefix . ':' . $sso;
        }
        return $prefix . '_' . substr(session_id(), 0, 8);
    }

    protected function currentParticipantRole(int $sessionId, string $roomCode): string
    {
        $pid = (int) ($_SESSION['participant_id_' . $roomCode] ?? 0);
        if ($pid <= 0) {
            return 'attendee';
        }
        return (new SessionModel())->getParticipantRole($sessionId, $pid);
    }

    protected function isRoomMaster(int $sessionId, string $roomCode): bool
    {
        if ($this->isHostAuthenticated()) {
            return true;
        }
        return $this->currentParticipantRole($sessionId, $roomCode) === 'master';
    }

    protected function isRoomModerator(int $sessionId, string $roomCode): bool
    {
        if ($this->isRoomMaster($sessionId, $roomCode)) {
            return true;
        }
        if (!empty($_SESSION['is_moderator_' . $roomCode])) {
            return true;
        }
        return $this->currentParticipantRole($sessionId, $roomCode) === 'moderator';
    }
}
