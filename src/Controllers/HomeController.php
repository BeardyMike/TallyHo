<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\SessionModel;
use App\Support\Security;

final class HomeController extends BaseController
{
    public function index(): void
    {
        $this->render('join', [
            'pageTitle' => 'Join a Session — TallyHo',
            'error'     => $_GET['error'] ?? null,
        ]);
    }

    public function joinSubmit(): void
    {
        $this->requireCsrf();

        $code = preg_replace('/\D/', '', (string) ($_POST['code'] ?? ''));
        $nickname = Security::cleanText((string) ($_POST['nickname'] ?? 'Anonymous'), 40);

        if (strlen($code) !== 6) {
            header('Location: ' . $this->appConfig['base_url'] . '/?error=invalid_code');
            exit;
        }

        $sessions = new SessionModel();
        $session = $sessions->findByCode($code);
        if (!$session || $session['status'] === 'ENDED') {
            header('Location: ' . $this->appConfig['base_url'] . '/?error=not_found');
            exit;
        }

        if ($nickname !== '') {
            $_SESSION['nickname_' . $code] = $nickname;
        }

        header('Location: ' . $this->appConfig['base_url'] . '/room/' . $code);
        exit;
    }
}
