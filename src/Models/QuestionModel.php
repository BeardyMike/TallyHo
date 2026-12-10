<?php

declare(strict_types=1);

namespace App\Models;

use Config\Database;

final class QuestionModel
{
    public function listBySession(int $sessionId): array
    {
        $pdo = Database::connection('read');
        $stmt = $pdo->prepare(
            'SELECT * FROM core.questions WHERE session_id = :sid ORDER BY order_index ASC, id ASC'
        );
        $stmt->execute([':sid' => $sessionId]);
        $questions = $stmt->fetchAll();

        foreach ($questions as &$q) {
            $q['options'] = $this->getOptions((int) $q['id']);
        }
        return $questions;
    }

    public function findById(int $questionId): ?array
    {
        $pdo = Database::connection('read');
        $stmt = $pdo->prepare('SELECT TOP 1 * FROM core.questions WHERE id = :id');
        $stmt->execute([':id' => $questionId]);
        $row = $stmt->fetch();
        if (!$row) {
            return null;
        }
        $row['options'] = $this->getOptions((int) $row['id']);
        return $row;
    }

    public function getOptions(int $questionId): array
    {
        $pdo = Database::connection('read');
        $stmt = $pdo->prepare(
            'SELECT id, question_id, label, order_index, is_correct
             FROM core.options WHERE question_id = :qid ORDER BY order_index ASC, id ASC'
        );
        $stmt->execute([':qid' => $questionId]);
        return $stmt->fetchAll();
    }

    /**
     * @param array<int, array{label: string, is_correct: bool}> $options
     */
    public function create(
        int $sessionId,
        string $type,
        string $prompt,
        int $timerSeconds,
        int $scaleMin,
        int $scaleMax,
        ?string $acceptedText,
        array $options
    ): int {
        $pdo = Database::connection('host');
        $pdo->beginTransaction();
        try {
            $orderStmt = $pdo->prepare('SELECT ISNULL(MAX(order_index), -1) + 1 FROM core.questions WHERE session_id = :sid');
            $orderStmt->execute([':sid' => $sessionId]);
            $nextOrder = (int) $orderStmt->fetchColumn();

            $stmt = $pdo->prepare(
                'INSERT INTO core.questions (session_id, order_index, question_type, prompt, timer_seconds, scale_min, scale_max, accepted_text)
                 OUTPUT INSERTED.id
                 VALUES (:sid, :ord, :type, :prompt, :timer, :smin, :smax, :acc)'
            );
            $stmt->execute([
                ':sid'    => $sessionId,
                ':ord'    => $nextOrder,
                ':type'   => $type,
                ':prompt' => $prompt,
                ':timer'  => $timerSeconds,
                ':smin'   => $scaleMin,
                ':smax'   => $scaleMax,
                ':acc'    => $acceptedText,
            ]);
            $questionId = (int) $stmt->fetchColumn();

            if ($options !== []) {
                $optStmt = $pdo->prepare(
                    'INSERT INTO core.options (question_id, label, order_index, is_correct)
                     VALUES (:qid, :label, :ord, :correct)'
                );
                foreach ($options as $idx => $opt) {
                    $optStmt->execute([
                        ':qid'     => $questionId,
                        ':label'   => $opt['label'],
                        ':ord'     => $idx,
                        ':correct' => $opt['is_correct'] ? 1 : 0,
                    ]);
                }
            }

            $pdo->commit();
            return $questionId;
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    public function markStarted(int $questionId): void
    {
        $pdo = Database::connection('host');
        $stmt = $pdo->prepare('UPDATE core.questions SET started_at = SYSUTCDATETIME() WHERE id = :id');
        $stmt->execute([':id' => $questionId]);
    }
}
