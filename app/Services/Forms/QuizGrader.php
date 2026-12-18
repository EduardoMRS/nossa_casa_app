<?php

namespace App\Services\Forms;

use App\Models\Form;

class QuizGrader
{
    /**
     * @param  array<string, mixed>  $answers
     * @return array{score: float, max_score: float, percentage: float, passed: bool|null, details: array<string, array{correct: bool, points_earned: float, points_possible: float, expected?: mixed}>}
     */
    public function grade(Form $form, array $answers): array
    {
        $fields = isset($form->schema['fields']) && is_array($form->schema['fields'])
            ? $form->schema['fields']
            : (is_array($form->schema) ? $form->schema : []);

        $score = 0.0;
        $maxScore = 0.0;
        $details = [];

        foreach ($fields as $field) {
            if (! is_array($field) || ! array_key_exists('correct_answer', $field)) {
                continue;
            }

            $key = $field['name'] ?? $field['key'] ?? $field['id'] ?? null;
            $expected = $field['correct_answer'];

            if (! is_string($key) || $key === '' || $expected === null || $expected === '') {
                continue;
            }

            $points = is_numeric($field['points'] ?? null) ? max(0.0, (float) $field['points']) : 1.0;
            $maxScore += $points;
            $given = $answers[$key] ?? null;

            $isCorrect = $this->answersMatch($given, $expected);
            $earned = $isCorrect ? $points : 0.0;
            $score += $earned;

            $entry = [
                'correct' => $isCorrect,
                'points_earned' => $earned,
                'points_possible' => $points,
            ];

            if ($form->show_correct_answers) {
                $entry['expected'] = $expected;
            }

            $details[$key] = $entry;
        }

        $percentage = $maxScore > 0 ? round(($score / $maxScore) * 100, 2) : 0.0;
        $passed = $form->passing_score !== null ? $percentage >= (float) $form->passing_score : null;

        return [
            'score' => round($score, 2),
            'max_score' => round($maxScore, 2),
            'percentage' => $percentage,
            'passed' => $passed,
            'details' => $details,
        ];
    }

    private function answersMatch(mixed $given, mixed $expected): bool
    {
        if (is_array($expected)) {
            if (! is_array($given)) {
                return false;
            }

            $normalizeList = fn (array $items): array => collect($items)
                ->map(fn (mixed $item): string => mb_strtolower(trim((string) $item)))
                ->sort()
                ->values()
                ->all();

            return $normalizeList($given) === $normalizeList($expected);
        }

        if (is_array($given)) {
            return false;
        }

        return mb_strtolower(trim((string) $given)) === mb_strtolower(trim((string) $expected));
    }
}
