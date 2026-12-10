<?php

declare(strict_types=1);

namespace App\Models;

use Config\Database;
use PDO;

final class SessionModel
{
    public function findByCode(string $code): ?array
    {
        $pdo = Database::connection('read');
        $stmt = $pdo->prepare('SELECT TOP 1 * FROM core.sessions WHERE room_code = :code');
        $stmt->execute([':code' => $code]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function findById(int $id): ?array
    {
        $pdo = Database::connection('read');
        $stmt = $pdo->prepare('SELECT TOP 1 * FROM core.sessions WHERE id = :id');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function listRecent(): array
    {
        $pdo = Database::connection('read');
        $stmt = $pdo->query(
            'SELECT TOP 25 id, room_code, title, status, is_anonymous, qa_moderation, created_at
             FROM core.sessions ORDER BY id DESC'
        );
        return $stmt->fetchAll();
    }

    public function create(
        string $roomCode,
        string $title,
        bool $isAnonymous,
        bool $qaModeration,
        string $hostTokenHash,
        string $moderatorTokenHash
    ): int {
        $pdo = Database::connection('host');
        $stmt = $pdo->prepare(
            'INSERT INTO core.sessions (room_code, title, is_anonymous, qa_moderation, host_token_hash, moderator_token_hash)
             OUTPUT INSERTED.id
             VALUES (:code, :title, :anon, :mod, :hhash, :mhash)'
        );
        $stmt->execute([
            ':code'  => $roomCode,
            ':title' => $title,
            ':anon'  => $isAnonymous ? 1 : 0,
            ':mod'   => $qaModeration ? 1 : 0,
            ':hhash' => $hostTokenHash,
            ':mhash' => $moderatorTokenHash,
        ]);
        return (int) $stmt->fetchColumn();
    }

    public function cloneSession(int $sourceSessionId, string $newCode, string $hostTokenHash, string $modTokenHash): ?int
    {
        $source = $this->findById($sourceSessionId);
        if (!$source) {
            return null;
        }

        $pdo = Database::connection('host');
        $pdo->beginTransaction();
        try {
            $insSess = $pdo->prepare(
                'INSERT INTO core.sessions (room_code, title, is_anonymous, qa_moderation, hide_results, host_token_hash, moderator_token_hash)
                 OUTPUT INSERTED.id
                 VALUES (:code, :title, :anon, :mod, :hide, :hhash, :mhash)'
            );
            $insSess->execute([
                ':code'  => $newCode,
                ':title' => mb_substr($source['title'] . ' (Copy)', 0, 160),
                ':anon'  => (int) $source['is_anonymous'],
                ':mod'   => (int) $source['qa_moderation'],
                ':hide'  => (int) $source['hide_results'],
                ':hhash' => $hostTokenHash,
                ':mhash' => $modTokenHash,
            ]);
            $newSessionId = (int) $insSess->fetchColumn();

            $qStmt = $pdo->prepare('SELECT * FROM core.questions WHERE session_id = :sid ORDER BY order_index ASC, id ASC');
            $qStmt->execute([':sid' => $sourceSessionId]);
            $questions = $qStmt->fetchAll();

            $insQ = $pdo->prepare(
                'INSERT INTO core.questions (session_id, order_index, question_type, prompt, timer_seconds, scale_min, scale_max, accepted_text)
                 OUTPUT INSERTED.id
                 VALUES (:sid, :ord, :type, :prompt, :timer, :smin, :smax, :acc)'
            );
            $oStmt = $pdo->prepare('SELECT label, order_index, is_correct FROM core.options WHERE question_id = :qid ORDER BY order_index ASC, id ASC');
            $insO = $pdo->prepare('INSERT INTO core.options (question_id, label, order_index, is_correct) VALUES (:qid, :lbl, :ord, :cor)');

            foreach ($questions as $q) {
                $insQ->execute([
                    ':sid'    => $newSessionId,
                    ':ord'    => (int) $q['order_index'],
                    ':type'   => $q['question_type'],
                    ':prompt' => $q['prompt'],
                    ':timer'  => (int) $q['timer_seconds'],
                    ':smin'   => (int) $q['scale_min'],
                    ':smax'   => (int) $q['scale_max'],
                    ':acc'    => $q['accepted_text'],
                ]);
                $newQid = (int) $insQ->fetchColumn();

                $oStmt->execute([':qid' => (int) $q['id']]);
                foreach ($oStmt->fetchAll() as $opt) {
                    $insO->execute([
                        ':qid' => $newQid,
                        ':lbl' => $opt['label'],
                        ':ord' => (int) $opt['order_index'],
                        ':cor' => (int) $opt['is_correct'],
                    ]);
                }
            }

            $pdo->commit();
            return $newSessionId;
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    public function updateState(int $sessionId, string $status, ?int $activeQuestionId, ?bool $hideResults = null): void
    {
        $pdo = Database::connection('host');
        $sql = 'UPDATE core.sessions
                SET status = :status,
                    active_question_id = :qid,
                    updated_at = SYSUTCDATETIME()';
        $params = [
            ':status' => $status,
            ':qid'    => $activeQuestionId,
            ':id'     => $sessionId,
        ];
        if ($hideResults !== null) {
            $sql .= ', hide_results = :hide';
            $params[':hide'] = $hideResults ? 1 : 0;
        }
        $sql .= ' WHERE id = :id';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
    }

    public function upsertParticipant(int $sessionId, string $tokenHash, string $nickname): int
    {
        $pdo = Database::connection('participant');
        $check = $pdo->prepare(
            'SELECT TOP 1 id FROM live.participants WHERE session_id = :sid AND client_token_hash = :hash'
        );
        $check->execute([':sid' => $sessionId, ':hash' => $tokenHash]);
        $existingId = $check->fetchColumn();

        if ($existingId !== false) {
            if ($nickname !== '' && $nickname !== 'Anonymous') {
                $upd = $pdo->prepare('UPDATE live.participants SET nickname = :nick WHERE id = :id');
                $upd->execute([':nick' => $nickname, ':id' => (int) $existingId]);
            }
            return (int) $existingId;
        }

        $ins = $pdo->prepare(
            'INSERT INTO live.participants (session_id, client_token_hash, nickname)
             OUTPUT INSERTED.id
             VALUES (:sid, :hash, :nick)'
        );
        $ins->execute([
            ':sid'  => $sessionId,
            ':hash' => $tokenHash,
            ':nick' => $nickname !== '' ? $nickname : 'Anonymous',
        ]);
        return (int) $ins->fetchColumn();
    }

    public function listParticipants(int $sessionId): array
    {
        $pdo = Database::connection('read');
        $stmt = $pdo->prepare(
            "SELECT id, nickname, role, score, joined_at
             FROM live.participants
             WHERE session_id = :sid
             ORDER BY CASE role WHEN 'master' THEN 0 WHEN 'moderator' THEN 1 ELSE 2 END ASC, id ASC"
        );
        $stmt->execute([':sid' => $sessionId]);
        return $stmt->fetchAll();
    }

    public function getParticipantRole(int $sessionId, int $participantId): string
    {
        $pdo = Database::connection('read');
        $stmt = $pdo->prepare(
            'SELECT TOP 1 role FROM live.participants WHERE session_id = :sid AND id = :pid'
        );
        $stmt->execute([':sid' => $sessionId, ':pid' => $participantId]);
        $role = $stmt->fetchColumn();
        return is_string($role) ? $role : 'attendee';
    }

    public function setParticipantRole(int $sessionId, int $participantId, string $role, string $actor): void
    {
        $pdo = Database::connection('host');
        $stmt = $pdo->prepare(
            'UPDATE live.participants SET role = :role WHERE id = :pid AND session_id = :sid'
        );
        $stmt->execute([':role' => $role, ':pid' => $participantId, ':sid' => $sessionId]);

        $audit = $pdo->prepare(
            'INSERT INTO audit.moderation_logs (session_id, action_type, target_table, target_id, actor_label)
             VALUES (:sid, :act, :tbl, :tid, :actor)'
        );
        $audit->execute([
            ':sid'   => $sessionId,
            ':act'   => 'ROLE_' . strtoupper($role),
            ':tbl'   => 'live.participants',
            ':tid'   => $participantId,
            ':actor' => $actor,
        ]);
    }

    public function recordPulse(int $sessionId, int $participantId, string $pulseType): void
    {
        $pdo = Database::connection('participant');
        $stmt = $pdo->prepare(
            'INSERT INTO live.pulse_events (session_id, participant_id, pulse_type) VALUES (:sid, :pid, :ptype)'
        );
        $stmt->execute([':sid' => $sessionId, ':pid' => $participantId, ':ptype' => $pulseType]);
    }

    public function getRecentPulseCounts(int $sessionId): array
    {
        $pdo = Database::connection('read');
        $stmt = $pdo->prepare(
            'SELECT pulse_type, COUNT(*) AS cnt
             FROM live.pulse_events
             WHERE session_id = :sid AND created_at >= DATEADD(SECOND, -60, SYSUTCDATETIME())
             GROUP BY pulse_type'
        );
        $stmt->execute([':sid' => $sessionId]);
        $counts = ['agree' => 0, 'clarity' => 0, 'great' => 0];
        foreach ($stmt->fetchAll() as $row) {
            $t = $row['pulse_type'];
            if (isset($counts[$t])) {
                $counts[$t] = (int) $row['cnt'];
            }
        }
        return $counts;
    }

    public function countParticipants(int $sessionId): int
    {
        $pdo = Database::connection('read');
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM live.participants WHERE session_id = :sid');
        $stmt->execute([':sid' => $sessionId]);
        return (int) $stmt->fetchColumn();
    }

    public function leaderboard(int $sessionId, int $limit = 10): array
    {
        $pdo = Database::connection('read');
        $stmt = $pdo->prepare(
            'SELECT TOP (:lim) id, nickname, score
             FROM live.participants
             WHERE session_id = :sid
             ORDER BY score DESC, id ASC'
        );
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':sid', $sessionId, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }
}
