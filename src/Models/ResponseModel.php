<?php

declare(strict_types=1);

namespace App\Models;

use Config\Database;

final class ResponseModel
{
    public function hasResponded(int $questionId, int $participantId): bool
    {
        $pdo = Database::connection('read');
        $stmt = $pdo->prepare(
            'SELECT TOP 1 1 FROM live.responses WHERE question_id = :qid AND participant_id = :pid'
        );
        $stmt->execute([':qid' => $questionId, ':pid' => $participantId]);
        return $stmt->fetchColumn() !== false;
    }

    public function submit(
        int $sessionId,
        int $questionId,
        int $participantId,
        ?int $optionId,
        ?string $textValue,
        ?int $numericValue,
        int $responseTimeMs,
        int $pointsAwarded
    ): void {
        $pdo = Database::connection('participant');
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare(
                'INSERT INTO live.responses
                 (session_id, question_id, participant_id, option_id, text_value, numeric_value, response_time_ms, points_awarded)
                 VALUES (:sid, :qid, :pid, :oid, :txt, :num, :ms, :pts)'
            );
            $stmt->execute([
                ':sid' => $sessionId,
                ':qid' => $questionId,
                ':pid' => $participantId,
                ':oid' => $optionId,
                ':txt' => $textValue,
                ':num' => $numericValue,
                ':ms'  => $responseTimeMs,
                ':pts' => $pointsAwarded,
            ]);

            if ($pointsAwarded > 0) {
                $scoreStmt = $pdo->prepare(
                    'UPDATE live.participants SET score = score + :pts WHERE id = :pid'
                );
                $scoreStmt->execute([':pts' => $pointsAwarded, ':pid' => $participantId]);
            }

            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    public function getAggregatedResults(array $question): array
    {
        $pdo = Database::connection('read');
        $qid = (int) $question['id'];
        $type = $question['question_type'];

        if (in_array($type, ['mcq', 'quiz_select'], true)) {
            $stmt = $pdo->prepare(
                'SELECT o.id, o.label, o.is_correct, COUNT(r.id) AS votes
                 FROM core.options o
                 LEFT JOIN live.responses r ON r.option_id = o.id AND r.is_hidden = 0
                 WHERE o.question_id = :qid
                 GROUP BY o.id, o.label, o.is_correct, o.order_index
                 ORDER BY o.order_index ASC, o.id ASC'
            );
            $stmt->execute([':qid' => $qid]);
            $rows = $stmt->fetchAll();
            $total = array_sum(array_map(static fn (array $r): int => (int) $r['votes'], $rows));
            return ['total' => $total, 'options' => $rows];
        }

        if ($type === 'scale') {
            $stmt = $pdo->prepare(
                'SELECT numeric_value AS value, COUNT(*) AS votes
                 FROM live.responses
                 WHERE question_id = :qid AND is_hidden = 0 AND numeric_value IS NOT NULL
                 GROUP BY numeric_value
                 ORDER BY numeric_value ASC'
            );
            $stmt->execute([':qid' => $qid]);
            $rows = $stmt->fetchAll();
            $total = 0;
            $sum = 0;
            foreach ($rows as $r) {
                $v = (int) $r['votes'];
                $total += $v;
                $sum += ((int) $r['value']) * $v;
            }
            return [
                'total'   => $total,
                'average' => $total > 0 ? round($sum / $total, 2) : 0,
                'buckets' => $rows,
            ];
        }

        // wordcloud, open, quiz_type
        $stmt = $pdo->prepare(
            'SELECT id, text_value, is_hidden, created_at
             FROM live.responses
             WHERE question_id = :qid AND text_value IS NOT NULL
             ORDER BY id DESC'
        );
        $stmt->execute([':qid' => $qid]);
        $rows = $stmt->fetchAll();
        $visible = array_values(array_filter($rows, static fn (array $r): bool => (int) $r['is_hidden'] === 0));

        if ($type === 'wordcloud') {
            $counts = [];
            foreach ($visible as $r) {
                $word = mb_strtolower(trim((string) $r['text_value']));
                if ($word !== '') {
                    $counts[$word] = ($counts[$word] ?? 0) + 1;
                }
            }
            arsort($counts);
            $words = [];
            foreach ($counts as $word => $count) {
                $words[] = ['word' => $word, 'count' => $count];
            }
            return ['total' => count($visible), 'words' => $words, 'raw' => $rows];
        }

        return ['total' => count($visible), 'items' => $visible, 'raw' => $rows];
    }

    public function setHidden(int $responseId, int $sessionId, bool $hidden, string $actor): void
    {
        $pdo = Database::connection('host');
        $stmt = $pdo->prepare('UPDATE live.responses SET is_hidden = :h WHERE id = :id AND session_id = :sid');
        $stmt->execute([':h' => $hidden ? 1 : 0, ':id' => $responseId, ':sid' => $sessionId]);

        $audit = $pdo->prepare(
            'INSERT INTO audit.moderation_logs (session_id, action_type, target_table, target_id, actor_label)
             VALUES (:sid, :act, :tbl, :tid, :actor)'
        );
        $audit->execute([
            ':sid'   => $sessionId,
            ':act'   => $hidden ? 'HIDE_RESPONSE' : 'RESTORE_RESPONSE',
            ':tbl'   => 'live.responses',
            ':tid'   => $responseId,
            ':actor' => $actor,
        ]);
    }

    public function exportSessionRows(int $sessionId, bool $isAnonymous): array
    {
        $pdo = Database::connection('host');
        $stmt = $pdo->prepare(
            'SELECT q.order_index, q.question_type, q.prompt,
                    p.nickname, o.label AS option_label, r.text_value, r.numeric_value,
                    r.points_awarded, r.is_hidden, r.created_at
             FROM live.responses r
             INNER JOIN core.questions q ON q.id = r.question_id
             INNER JOIN live.participants p ON p.id = r.participant_id
             LEFT JOIN core.options o ON o.id = r.option_id
             WHERE r.session_id = :sid
             ORDER BY q.order_index ASC, r.id ASC'
        );
        $stmt->execute([':sid' => $sessionId]);
        $rows = $stmt->fetchAll();

        if ($isAnonymous) {
            foreach ($rows as &$row) {
                $row['nickname'] = 'Anonymous';
                $row['created_at'] = substr((string) $row['created_at'], 0, 10);
            }
        }
        return $rows;
    }
}
