<?php

namespace App\Services\Checkin;

use App\Models\FaceProfile;

class FaceMatcher
{
    public const float DEFAULT_MAX_DISTANCE = 0.55;

    /**
     * @param  list<float>  $probeDescriptor
     * @return list<array{face_profile_id: string, subject_type: string, subject_id: string, display_name: string, distance: float, confidence: float}>
     */
    public function findBestMatches(
        string $churchId,
        array $probeDescriptor,
        ?string $subjectType = null,
        float $maxDistance = self::DEFAULT_MAX_DISTANCE,
        int $limit = 3,
    ): array {
        $profiles = FaceProfile::query()
            ->where('church_id', $churchId)
            ->where('is_active', true)
            ->when($subjectType !== null, fn ($query) => $query->where('subject_type', $subjectType))
            ->get();

        $matches = [];

        foreach ($profiles as $profile) {
            $stored = $profile->descriptor;

            if (! is_array($stored) || count($stored) !== count($probeDescriptor) || $stored === []) {
                continue;
            }

            $distance = $this->euclideanDistance($probeDescriptor, $stored);

            if ($distance <= $maxDistance) {
                $matches[] = [
                    'face_profile_id' => $profile->id,
                    'subject_type' => $profile->subject_type,
                    'subject_id' => $profile->subject_id,
                    'display_name' => $profile->display_name,
                    'distance' => round($distance, 4),
                    'confidence' => round(max(0.0, 1.0 - $distance), 4),
                ];
            }
        }

        usort($matches, fn (array $a, array $b): int => $a['distance'] <=> $b['distance']);

        return array_slice($matches, 0, $limit);
    }

    /**
     * @param  list<float>  $probeDescriptor
     */
    public function matchesProfile(
        FaceProfile $profile,
        array $probeDescriptor,
        float $maxDistance = self::DEFAULT_MAX_DISTANCE,
    ): bool {
        $stored = $profile->descriptor;

        if (! is_array($stored) || count($stored) !== count($probeDescriptor) || $stored === []) {
            return false;
        }

        return $this->euclideanDistance($probeDescriptor, $stored) <= $maxDistance;
    }

    /**
     * @param  list<float|int>  $a
     * @param  list<float|int>  $b
     */
    public function euclideanDistance(array $a, array $b): float
    {
        $sum = 0.0;

        foreach ($a as $index => $value) {
            $diff = (float) $value - (float) ($b[$index] ?? 0.0);
            $sum += $diff * $diff;
        }

        return sqrt($sum);
    }
}
