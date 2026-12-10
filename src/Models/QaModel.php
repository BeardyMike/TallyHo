<?php

declare(strict_types=1);

namespace App\Models;

use Config\Database;

final class QaModel
{
    public function listBySession(int $sessionId, bool $includePending = false): array
    {
        $pdo = Database::connection('read');
        $sql = "SELECT q.id,
                       q.question_text,
                       q.is_anonymous,
                       q.is_pinned,
                       CASE WHEN q.is_anonymous = 1 THEN N'Anonymous' ELSE p.nickname END AS author_name,
                       q.upvotes,
                       q.status,
                       q.created_at
                FROM live.qa_items q
                INNER JOIN live.participants p ON p.id = q.participant_id
                WHERE q.session_id = :sid";

        if ($includePending) {
            $sql .= " AND q.status IN ('pending', 'approved', 'answered')";
        } else {
            $sql .= " AND q.status IN ('approved', 'answered')";
        }
        $sql .= " ORDER BY q.is_pinned DESC, CASE WHEN q.status = 'pending' THEN 0 WHEN q.status = 'approved' THEN 1 ELSE 2 END ASC, q.upvotes DESC, q.id DESC";

        $stmt = $pdo->prepare($sql);
        $stmt->execute([':sid' => $sessionId]);
        return $stmt->fetchAll();
    }

    public function create(int $sessionId, int $participantId, string $text, bool $isAnonymous, bool $requiresModeration): int
    {
        $pdo = Database::connection('participant');
        $stmt = $pdo->prepare(
            'INSERT INTO live.qa_items (session_id, participant_id, question_text, is_anonymous, status)
             OUTPUT INSERTED.id
             VALUES (:sid, :pid, :txt, :anon, :status)'
        );
        $stmt->execute([
            ':sid'    => $sessionId,
            ':pid'    => $participantId,
            ':txt'    => $text,
            ':anon'   => $isAnonymous ? 1 : 0,
            ':status' => $requiresModeration ? 'pending' : 'approved',
        ]);
        return (int) $stmt->fetchColumn();
    }

    public function upvote(int $qaItemId, int $participantId): bool
    {
        $pdo = Database::connection('participant');
        $pdo->beginTransaction();
        try {
            $check = $pdo->prepare('SELECT TOP 1 1 FROM live.qa_votes WHERE qa_item_id = :qid AND participant_id = :pid');
            $check->execute([':qid' => $qaItemId, ':pid' => $participantId]);
            if ($check->fetchColumn() !== false) {
                $pdo->rollBack();
                return false;
            }

            $ins = $pdo->prepare('INSERT INTO live.qa_votes (qa_item_id, participant_id) VALUES (:qid, :pid)');
            $ins->execute([':qid' => $qaItemId, ':pid' => $participantId]);

            $upd = $pdo->prepare("UPDATE live.qa_items SET upvotes = upvotes + 1 WHERE id = :qid AND status IN ('approved', 'answered')");
            $upd->execute([':qid' => $qaItemId]);

            $pdo->commit();
            return true;
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    public function moderate(int $qaItemId, int $sessionId, string $status, string $actor, string $dbRole = 'moderator'): void
    {
        $pdo = Database::connection($dbRole);
        $unpin = ($status === 'rejected' || $status === 'answered') ? ', is_pinned = 0' : '';
        $stmt = $pdo->prepare("UPDATE live.qa_items SET status = :st{$unpin} WHERE id = :id AND session_id = :sid");
        $stmt->execute([':st' => $status, ':id' => $qaItemId, ':sid' => $sessionId]);

        $this->logAudit($pdo, $sessionId, 'QA_' . strtoupper($status), $qaItemId, $actor);
    }

    public function pinItem(int $qaItemId, int $sessionId, bool $pin, string $actor, string $dbRole = 'moderator'): void
    {
        $pdo = Database::connection($dbRole);
        $pdo->beginTransaction();
        try {
            $clear = $pdo->prepare('UPDATE live.qa_items SET is_pinned = 0 WHERE session_id = :sid AND is_pinned = 1');
            $clear->execute([':sid' => $sessionId]);

            if ($pin) {
                $set = $pdo->prepare("UPDATE live.qa_items SET is_pinned = 1, status = 'approved' WHERE id = :id AND session_id = :sid");
                $set->execute([':id' => $qaItemId, ':sid' => $sessionId]);
            }

            $this->logAudit($pdo, $sessionId, $pin ? 'QA_PIN' : 'QA_UNPIN', $qaItemId, $actor);
            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    public function mergeInto(int $sourceId, int $targetId, int $sessionId, string $actor, string $dbRole = 'moderator'): bool
    {
        if ($sourceId <= 0 || $targetId <= 0 || $sourceId === $targetId) {
            return false;
        }

        $pdo = Database::connection($dbRole);
        $pdo->beginTransaction();
        try {
            $srcStmt = $pdo->prepare('SELECT TOP 1 upvotes FROM live.qa_items WHERE id = :id AND session_id = :sid');
            $srcStmt->execute([':id' => $sourceId, ':sid' => $sessionId]);
            $srcVotes = $srcStmt->fetchColumn();
            if ($srcVotes === false) {
                $pdo->rollBack();
                return false;
            }

            $boost = ((int) $srcVotes) + 1;
            $updTarget = $pdo->prepare('UPDATE live.qa_items SET upvotes = upvotes + :boost WHERE id = :tid AND session_id = :sid');
            $updTarget->execute([':boost' => $boost, ':tid' => $targetId, ':sid' => $sessionId]);

            $updSrc = $pdo->prepare("UPDATE live.qa_items SET status = 'rejected', is_pinned = 0, merged_into_id = :tid WHERE id = :sid_item AND session_id = :sid");
            $updSrc->execute([':tid' => $targetId, ':sid_item' => $sourceId, ':sid' => $sessionId]);

            $this->logAudit($pdo, $sessionId, 'QA_MERGE', $sourceId, $actor);
            $pdo->commit();
            return true;
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    private function logAudit(\PDO $pdo, int $sessionId, string $action, int $targetId, string $actor): void
    {
        $audit = $pdo->prepare(
            'INSERT INTO audit.moderation_logs (session_id, action_type, target_table, target_id, actor_label)
             VALUES (:sid, :act, :tbl, :tid, :actor)'
        );
        $audit->execute([
            ':sid'   => $sessionId,
            ':act'   => $action,
            ':tbl'   => 'live.qa_items',
            ':tid'   => $targetId,
            ':actor' => $actor,
        ]);
    }
}
