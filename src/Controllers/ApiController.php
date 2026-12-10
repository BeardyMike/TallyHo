<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\QaModel;
use App\Models\QuestionModel;
use App\Models\ResponseModel;
use App\Models\SessionModel;
use App\Support\Security;

final class ApiController extends BaseController
{
    public function state(string $code): void
    {
        $this->json($this->buildStatePayload($code));
    }

    /**
     * Server-Sent Events (SSE) push stream for near-instant quiz pop-ups.
     * Releases the PHP session lock immediately so POST votes never block.
     */
    public function stream(string $code): void
    {
        $cleanCode = preg_replace('/\D/', '', $code);
        session_write_close();

        header('Content-Type: text/event-stream; charset=utf-8');
        header('Cache-Control: no-cache, no-store');
        header('X-Accel-Buffering: no');

        $lastSig = '';
        $startedAt = time();
        while (connection_aborted() === 0 && (time() - $startedAt) < 25) {
            $payload = $this->buildStatePayload($cleanCode);
            if (isset($payload['error'])) {
                echo "event: error\ndata: " . json_encode($payload) . "\n\n";
                @ob_flush();
                flush();
                break;
            }

            $sig = md5(json_encode([
                $payload['session']['status'],
                $payload['session']['active_question_id'],
                $payload['session']['participant_count'],
                $payload['session']['active_vote_count'],
                $payload['has_responded'],
                $payload['my_role'],
                count($payload['qa_items']),
                $payload['pinned_qa']['id'] ?? null,
                $payload['pulse'],
            ]));

            if ($sig !== $lastSig) {
                $lastSig = $sig;
                echo "event: state\ndata: " . json_encode($payload, JSON_UNESCAPED_UNICODE) . "\n\n";
                @ob_flush();
                flush();
            }

            usleep(650000);
        }
    }

    private function buildStatePayload(string $code): array
    {
        $cleanCode = preg_replace('/\D/', '', $code);
        $sessions = new SessionModel();
        $session = $sessions->findByCode($cleanCode);
        if (!$session) {
            return ['error' => 'Session not found'];
        }

        $sessionId = (int) $session['id'];
        $activeQid = $session['active_question_id'] !== null ? (int) $session['active_question_id'] : null;
        $question = null;
        $results = null;
        $hasResponded = false;
        $activeVoteCount = 0;

        $myRole = $this->currentParticipantRole($sessionId, $cleanCode);
        $isHostView = !empty($_GET['host']) && $this->isRoomMaster($sessionId, $cleanCode);
        $isModView = !empty($_GET['mod']) && $this->isRoomModerator($sessionId, $cleanCode);

        if ($activeQid !== null) {
            $question = (new QuestionModel())->findById($activeQid);
            if ($question) {
                $responseModel = new ResponseModel();
                $pid = $_SESSION['participant_id_' . $cleanCode] ?? null;
                if ($pid !== null) {
                    $hasResponded = $responseModel->hasResponded($activeQid, (int) $pid);
                }

                $shouldShowResults = $isHostView
                    || $session['status'] === 'RESULTS_REVEAL'
                    || (!(bool) $session['hide_results'] && $session['status'] !== 'LOBBY');

                if ($shouldShowResults || $isHostView || $isModView) {
                    $agg = $responseModel->getAggregatedResults($question);
                    $activeVoteCount = (int) ($agg['total'] ?? 0);
                    if ($shouldShowResults) {
                        $results = $agg;
                    }
                }

                if (!$isHostView && $session['status'] === 'QUESTION_ACTIVE') {
                    unset($question['accepted_text']);
                    foreach ($question['options'] as &$opt) {
                        unset($opt['is_correct']);
                    }
                }
            }
        }

        $qaModel = new QaModel();
        $qaItems = $qaModel->listBySession($sessionId, $isHostView || $isModView);
        $allQaForStats = ($isHostView || $isModView) ? $qaItems : $qaModel->listBySession($sessionId, true);
        $qaStats = ['pending' => 0, 'approved' => 0, 'answered' => 0];
        $pinnedQa = null;
        foreach ($allQaForStats as $item) {
            $st = $item['status'] ?? 'pending';
            if (isset($qaStats[$st])) {
                $qaStats[$st]++;
            }
            if (!empty($item['is_pinned']) && $st === 'approved') {
                $pinnedQa = $item;
            }
        }

        $leaderboard = $session['status'] === 'LEADERBOARD' ? $sessions->leaderboard($sessionId) : [];
        $roster = $isHostView ? $sessions->listParticipants($sessionId) : [];
        $pulse = $sessions->getRecentPulseCounts($sessionId);

        return [
            'session' => [
                'id'                 => $sessionId,
                'room_code'          => $session['room_code'],
                'title'              => $session['title'],
                'status'             => $session['status'],
                'active_question_id' => $activeQid,
                'hide_results'       => (bool) $session['hide_results'],
                'is_anonymous'       => (bool) $session['is_anonymous'],
                'qa_moderation'      => (bool) $session['qa_moderation'],
                'participant_count'  => $sessions->countParticipants($sessionId),
                'active_vote_count'  => $activeVoteCount,
            ],
            'my_role'       => $myRole,
            'question'      => $question,
            'results'       => $results,
            'has_responded' => $hasResponded,
            'qa_items'      => $qaItems,
            'qa_stats'      => $qaStats,
            'pinned_qa'     => $pinnedQa,
            'pulse'         => $pulse,
            'leaderboard'   => $leaderboard,
            'roster'        => $roster,
        ];
    }

    public function submitVote(string $code): void
    {
        if (!Security::checkRateLimit('vote_' . $code, 30, 60)) {
            $this->json(['error' => 'Too many requests'], 429);
            return;
        }

        $body = $this->readJsonBody();
        $this->requireCsrf($body);

        $cleanCode = preg_replace('/\D/', '', $code);
        $sessions = new SessionModel();
        $session = $sessions->findByCode($cleanCode);
        if (!$session || $session['status'] !== 'QUESTION_ACTIVE') {
            $this->json(['error' => 'Voting is currently closed'], 409);
            return;
        }

        $pid = (int) ($_SESSION['participant_id_' . $cleanCode] ?? 0);
        if ($pid <= 0) {
            $this->json(['error' => 'Participant session not initialized'], 401);
            return;
        }

        $qid = (int) ($session['active_question_id'] ?? 0);
        $question = (new QuestionModel())->findById($qid);
        if (!$question) {
            $this->json(['error' => 'Active question not found'], 404);
            return;
        }

        $responseModel = new ResponseModel();
        if ($responseModel->hasResponded($qid, $pid)) {
            $this->json(['error' => 'Already submitted'], 409);
            return;
        }

        $type = $question['question_type'];
        $optionId = null;
        $textValue = null;
        $numericValue = null;
        $isCorrect = false;

        if (in_array($type, ['mcq', 'quiz_select'], true)) {
            $optionId = (int) ($body['option_id'] ?? 0);
            $validOption = null;
            foreach ($question['options'] as $opt) {
                if ((int) $opt['id'] === $optionId) {
                    $validOption = $opt;
                    break;
                }
            }
            if (!$validOption) {
                $this->json(['error' => 'Invalid option'], 422);
                return;
            }
            $isCorrect = (bool) $validOption['is_correct'];
        } elseif ($type === 'scale') {
            $numericValue = (int) ($body['numeric_value'] ?? 0);
            if ($numericValue < (int) $question['scale_min'] || $numericValue > (int) $question['scale_max']) {
                $this->json(['error' => 'Scale value out of range'], 422);
                return;
            }
        } else {
            $maxLen = $type === 'wordcloud' ? 40 : 250;
            $textValue = Security::cleanText((string) ($body['text_value'] ?? ''), $maxLen);
            if ($textValue === '') {
                $this->json(['error' => 'Response cannot be empty'], 422);
                return;
            }
            if ($type === 'quiz_type' && $question['accepted_text'] !== null) {
                $isCorrect = mb_strtolower($textValue) === mb_strtolower(trim((string) $question['accepted_text']));
            }
        }

        $elapsedMs = max(0, (int) ($body['elapsed_ms'] ?? 0));
        $points = 0;
        if (in_array($type, ['quiz_select', 'quiz_type'], true) && $isCorrect) {
            $timerMs = max(1000, ((int) $question['timer_seconds'] ?: 30) * 1000);
            $speedRatio = max(0.0, 1.0 - min(1.0, $elapsedMs / $timerMs));
            $points = (int) round(500 + (500 * $speedRatio));
        }

        $responseModel->submit(
            (int) $session['id'],
            $qid,
            $pid,
            $optionId,
            $textValue,
            $numericValue,
            $elapsedMs,
            $points
        );

        $this->json(['ok' => true, 'points_awarded' => $points]);
    }

    public function submitQa(string $code): void
    {
        if (!Security::checkRateLimit('qa_' . $code, 10, 60)) {
            $this->json(['error' => 'Please wait before submitting another question'], 429);
            return;
        }

        $body = $this->readJsonBody();
        $this->requireCsrf($body);

        $cleanCode = preg_replace('/\D/', '', $code);
        $session = (new SessionModel())->findByCode($cleanCode);
        if (!$session) {
            $this->json(['error' => 'Session not found'], 404);
            return;
        }

        $pid = (int) ($_SESSION['participant_id_' . $cleanCode] ?? 0);
        if ($pid <= 0) {
            $this->json(['error' => 'Participant session not initialized'], 401);
            return;
        }

        $text = Security::cleanText((string) ($body['text'] ?? ''), 280);
        if ($text === '') {
            $this->json(['error' => 'Question cannot be empty'], 422);
            return;
        }

        $nickname = (string) ($_SESSION['nickname_' . $cleanCode] ?? 'Anonymous');
        $isAnonymous = !empty($body['is_anonymous']) || $nickname === 'Anonymous';

        $id = (new QaModel())->create(
            (int) $session['id'],
            $pid,
            $text,
            $isAnonymous,
            (bool) $session['qa_moderation']
        );

        $this->json([
            'ok'           => true,
            'id'           => $id,
            'pending'      => (bool) $session['qa_moderation'],
            'is_anonymous' => $isAnonymous,
        ]);
    }

    public function upvoteQa(string $code, int $qaId): void
    {
        $body = $this->readJsonBody();
        $this->requireCsrf($body);

        $cleanCode = preg_replace('/\D/', '', $code);
        $pid = (int) ($_SESSION['participant_id_' . $cleanCode] ?? 0);
        if ($pid <= 0) {
            $this->json(['error' => 'Participant session not initialized'], 401);
            return;
        }

        $added = (new QaModel())->upvote($qaId, $pid);
        $this->json(['ok' => true, 'upvoted' => $added]);
    }

    public function submitPulse(string $code): void
    {
        if (!Security::checkRateLimit('pulse_' . $code, 12, 60)) {
            $this->json(['error' => 'Reaction limit reached; try again in a moment'], 429);
            return;
        }

        $body = $this->readJsonBody();
        $this->requireCsrf($body);

        $cleanCode = preg_replace('/\D/', '', $code);
        $sessions = new SessionModel();
        $session = $sessions->findByCode($cleanCode);
        if (!$session || $session['status'] === 'ENDED') {
            $this->json(['error' => 'Session inactive'], 409);
            return;
        }

        $pid = (int) ($_SESSION['participant_id_' . $cleanCode] ?? 0);
        if ($pid <= 0) {
            $this->json(['error' => 'Participant session not initialized'], 401);
            return;
        }

        $pulseType = (string) ($body['pulse_type'] ?? '');
        if (!in_array($pulseType, ['agree', 'clarity', 'great'], true)) {
            $this->json(['error' => 'Invalid reaction'], 422);
            return;
        }

        $sessions->recordPulse((int) $session['id'], $pid, $pulseType);
        $this->json(['ok' => true]);
    }

    public function hostAction(int $sessionId): void
    {
        $sessions = new SessionModel();
        $session = $sessions->findById($sessionId);
        if (!$session) {
            $this->json(['error' => 'Session not found'], 404);
            return;
        }

        if (!$this->isRoomMaster($sessionId, (string) $session['room_code'])) {
            $this->json(['error' => 'Unauthorized: Room Master access required'], 403);
            return;
        }

        $body = $this->readJsonBody();
        $this->requireCsrf($body);

        $action = (string) ($body['action'] ?? '');
        $actor = $this->actorLabel('master');

        if ($action === 'set_role') {
            $targetPid = (int) ($body['participant_id'] ?? 0);
            $newRole = (string) ($body['role'] ?? 'attendee');
            if (!in_array($newRole, ['attendee', 'moderator', 'master'], true) || $targetPid <= 0) {
                $this->json(['error' => 'Invalid role or participant'], 422);
                return;
            }
            $sessions->setParticipantRole($sessionId, $targetPid, $newRole, $actor);
            $this->json(['ok' => true]);
            return;
        }

        if ($action === 'set_state') {
            $status = (string) ($body['status'] ?? 'LOBBY');
            $allowed = ['LOBBY', 'QUESTION_ACTIVE', 'VOTING_LOCKED', 'RESULTS_REVEAL', 'LEADERBOARD', 'ENDED'];
            if (!in_array($status, $allowed, true)) {
                $this->json(['error' => 'Invalid state'], 422);
                return;
            }
            $qid = isset($body['question_id']) && $body['question_id'] !== null ? (int) $body['question_id'] : null;
            $hideResults = isset($body['hide_results']) ? (bool) $body['hide_results'] : null;

            $sessions->updateState($sessionId, $status, $qid, $hideResults);
            if ($status === 'QUESTION_ACTIVE' && $qid !== null) {
                (new QuestionModel())->markStarted($qid);
            }
            $this->json(['ok' => true]);
            return;
        }

        if ($action === 'add_question') {
            $type = (string) ($body['type'] ?? 'mcq');
            $allowedTypes = ['mcq', 'wordcloud', 'open', 'scale', 'quiz_select', 'quiz_type'];
            if (!in_array($type, $allowedTypes, true)) {
                $this->json(['error' => 'Invalid question type'], 422);
                return;
            }
            $prompt = Security::cleanText((string) ($body['prompt'] ?? ''), 400);
            if ($prompt === '') {
                $this->json(['error' => 'Prompt is required'], 422);
                return;
            }
            $timer = max(0, min(300, (int) ($body['timer_seconds'] ?? 0)));
            $scaleMin = (int) ($body['scale_min'] ?? 1);
            $scaleMax = max($scaleMin + 1, (int) ($body['scale_max'] ?? 5));
            $accepted = isset($body['accepted_text']) ? Security::cleanText((string) $body['accepted_text'], 250) : null;

            $options = [];
            if (!empty($body['options']) && is_array($body['options'])) {
                foreach ($body['options'] as $opt) {
                    $label = Security::cleanText((string) ($opt['label'] ?? ''), 200);
                    if ($label !== '') {
                        $options[] = [
                            'label'      => $label,
                            'is_correct' => !empty($opt['is_correct']),
                        ];
                    }
                }
            }

            $qid = (new QuestionModel())->create($sessionId, $type, $prompt, $timer, $scaleMin, $scaleMax, $accepted, $options);
            $this->json(['ok' => true, 'question_id' => $qid]);
            return;
        }

        if ($action === 'hide_response' || $action === 'restore_response') {
            $rid = (int) ($body['response_id'] ?? 0);
            (new ResponseModel())->setHidden($rid, $sessionId, $action === 'hide_response', $actor);
            $this->json(['ok' => true]);
            return;
        }

        if ($action === 'moderate_qa') {
            $qaId = (int) ($body['qa_id'] ?? 0);
            $qaStatus = (string) ($body['qa_status'] ?? 'approved');
            if (!in_array($qaStatus, ['approved', 'rejected', 'answered'], true)) {
                $this->json(['error' => 'Invalid Q&A status'], 422);
                return;
            }
            (new QaModel())->moderate($qaId, $sessionId, $qaStatus, $actor, 'host');
            $this->json(['ok' => true]);
            return;
        }

        if ($action === 'pin_qa' || $action === 'unpin_qa') {
            $qaId = (int) ($body['qa_id'] ?? 0);
            (new QaModel())->pinItem($qaId, $sessionId, $action === 'pin_qa', $actor, 'host');
            $this->json(['ok' => true]);
            return;
        }

        $this->json(['error' => 'Unknown action'], 400);
    }
}
