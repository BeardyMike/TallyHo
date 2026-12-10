<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\SessionModel;

final class StageController extends BaseController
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

        $this->render('stage', [
            'pageTitle' => $session['title'] . ' — Stage',
            'session'   => $session,
            'darkStage' => true,
        ]);
    }
}
