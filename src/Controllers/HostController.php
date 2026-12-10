<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\QuestionModel;
use App\Models\ResponseModel;
use App\Models\SessionModel;
use App\Support\Security;

final class HostController extends BaseController
{
    public function dashboard(): void
    {
        if (!$this->isHostAuthenticated()) {
            $this->render('host_login', [
                'pageTitle' => 'Host Sign-In — TallyHo',
                'error'     => $_GET['error'] ?? null,
            ]);
            return;
        }

        $sessions = new SessionModel();
        $this->render('host_dashboard', [
            'pageTitle' => 'Host Console — TallyHo',
            'sessions'  => $sessions->listRecent(),
            'ssoUser'   => $this->ssoUser(),
        ]);
    }

    public function login(): void
    {
        $this->requireCsrf();
        $passcode = (string) ($_POST['passcode'] ?? '');
        $expected = (string) $this->appConfig['host_passcode'];

        if ($expected !== '' && hash_equals($expected, $passcode)) {
            session_regenerate_id(true);
            $_SESSION['is_host_authenticated'] = true;
            header('Location: ' . $this->appConfig['base_url'] . '/host');
            exit;
        }

        header('Location: ' . $this->appConfig['base_url'] . '/host?error=bad_passcode');
        exit;
    }

    public function logout(): void
    {
        $this->requireCsrf();
        unset($_SESSION['is_host_authenticated']);
        header('Location: ' . $this->appConfig['base_url'] . '/host');
        exit;
    }

    public function createSession(): void
    {
        if (!$this->isHostAuthenticated()) {
            http_response_code(403);
            exit('Unauthorized');
        }
        $this->requireCsrf();

        $title = Security::cleanText((string) ($_POST['title'] ?? 'Untitled Session'), 160);
        if ($title === '') {
            $title = 'Untitled Session';
        }
        $isAnonymous = !empty($_POST['is_anonymous']);
        $qaModeration = !empty($_POST['qa_moderation']);

        $sessions = new SessionModel();
        $code = Security::generateRoomCode();
        while ($sessions->findByCode($code) !== null) {
            $code = Security::generateRoomCode();
        }

        $hostHash = hash_hmac('sha256', session_id(), (string) $this->appConfig['secret']);
        $rawModToken = bin2hex(random_bytes(16));
        $modHash = hash_hmac('sha256', $rawModToken, (string) $this->appConfig['secret']);

        $sessionId = $sessions->create($code, $title, $isAnonymous, $qaModeration, $hostHash, $modHash);
        $_SESSION['mod_raw_token_' . $sessionId] = $rawModToken;

        header('Location: ' . $this->appConfig['base_url'] . '/host/session/' . $sessionId);
        exit;
    }

    public function cloneSession(int $sessionId): void
    {
        if (!$this->isHostAuthenticated()) {
            http_response_code(403);
            exit('Unauthorized');
        }
        $this->requireCsrf();

        $sessions = new SessionModel();
        $code = Security::generateRoomCode();
        while ($sessions->findByCode($code) !== null) {
            $code = Security::generateRoomCode();
        }

        $hostHash = hash_hmac('sha256', session_id(), (string) $this->appConfig['secret']);
        $rawModToken = bin2hex(random_bytes(16));
        $modHash = hash_hmac('sha256', $rawModToken, (string) $this->appConfig['secret']);

        $newId = $sessions->cloneSession($sessionId, $code, $hostHash, $modHash);
        if ($newId === null) {
            http_response_code(404);
            exit('Source session not found');
        }
        $_SESSION['mod_raw_token_' . $newId] = $rawModToken;

        header('Location: ' . $this->appConfig['base_url'] . '/host/session/' . $newId);
        exit;
    }

    public function manageSession(int $sessionId): void
    {
        $sessions = new SessionModel();
        $session = $sessions->findById($sessionId);
        if (!$session) {
            http_response_code(404);
            echo 'Session not found';
            return;
        }

        if (!$this->isRoomMaster($sessionId, (string) $session['room_code'])) {
            header('Location: ' . $this->appConfig['base_url'] . '/host');
            exit;
        }

        $questions = (new QuestionModel())->listBySession($sessionId);
        $rawModToken = $_SESSION['mod_raw_token_' . $sessionId] ?? null;
        $moderatorUrl = $rawModToken
            ? $this->appConfig['base_url'] . '/moderate/' . $session['room_code'] . '?token=' . urlencode($rawModToken)
            : $this->appConfig['base_url'] . '/moderate/' . $session['room_code'];

        $this->render('host_session', [
            'pageTitle'    => $session['title'] . ' — Room Master Console',
            'session'      => $session,
            'questions'    => $questions,
            'moderatorUrl' => $moderatorUrl,
            'joinUrl'      => $this->appConfig['base_url'] . '/room/' . $session['room_code'],
        ]);
    }

    public function exportCsv(int $sessionId): void
    {
        $sessions = new SessionModel();
        $session = $sessions->findById($sessionId);
        if (!$session) {
            http_response_code(404);
            exit('Not found');
        }

        if (!$this->isRoomMaster($sessionId, (string) $session['room_code'])) {
            http_response_code(403);
            exit('Unauthorized');
        }

        $rows = (new ResponseModel())->exportSessionRows($sessionId, (bool) $session['is_anonymous']);

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="tallyho_' . $session['room_code'] . '.csv"');
        header('Cache-Control: no-store');

        $out = fopen('php://output', 'w');
        if ($out === false) {
            return;
        }
        fputcsv($out, ['Order', 'Type', 'Prompt', 'Participant', 'Option', 'Text', 'Numeric', 'Points', 'Hidden', 'Timestamp']);
        foreach ($rows as $row) {
            fputcsv($out, [
                $row['order_index'],
                $row['question_type'],
                $row['prompt'],
                $row['nickname'],
                $row['option_label'] ?? '',
                $row['text_value'] ?? '',
                $row['numeric_value'] ?? '',
                $row['points_awarded'],
                $row['is_hidden'],
                $row['created_at'],
            ]);
        }
        fclose($out);
    }
}
