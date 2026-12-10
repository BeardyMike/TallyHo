<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\SessionModel;
use App\Support\Security;

final class ParticipantController extends BaseController
{
    public function room(string $code): void
    {
        $cleanCode = preg_replace('/\D/', '', $code);
        $sessions = new SessionModel();
        $session = $sessions->findByCode($cleanCode);
        if (!$session) {
            header('Location: ' . $this->appConfig['base_url'] . '/?error=not_found');
            exit;
        }

        $nickname = $_SESSION['nickname_' . $cleanCode] ?? 'Anonymous';
        $participantId = $sessions->upsertParticipant(
            (int) $session['id'],
            Security::clientTokenHash(),
            $nickname
        );
        $_SESSION['participant_id_' . $cleanCode] = $participantId;

        $this->render('room', [
            'pageTitle'     => $session['title'] . ' — TallyHo',
            'session'       => $session,
            'participantId' => $participantId,
            'nickname'      => $nickname,
        ]);
    }
}
