<?php

namespace App\Support;

use App\Models\PpdbTargetSchool;
use Illuminate\Support\Collection;

/**
 * Normalises school names and matches applicant-origin labels against the target school master.
 * Matching is deliberately conservative: fuzzy hits are flagged with a confidence score so the
 * admin can review them instead of trusting a silent guess.
 */
class PpdbMatcher
{
    public const FUZZY_THRESHOLD = 85.0;

    public function normalize(?string $name): string
    {
        $value = mb_strtolower(trim((string) $name));

        // Expand the abbreviations that differ most often between a PDF export and the master data.
        $value = preg_replace('/\bmts\s*n\b/', 'mts negeri', $value) ?? $value;
        $value = preg_replace('/\bmtsn\b/', 'mts negeri', $value) ?? $value;
        $value = preg_replace('/\bsmp\s*n\b/', 'smp negeri', $value) ?? $value;
        $value = preg_replace('/\bsmpn\b/', 'smp negeri', $value) ?? $value;
        $value = preg_replace('/\bsman\b/', 'sma negeri', $value) ?? $value;
        $value = preg_replace('/[^a-z0-9]+/', ' ', $value) ?? $value;
        $value = preg_replace('/\b(negeri)\s+(negeri)\b/', '$1', $value) ?? $value;
        $value = preg_replace('/\s+/', ' ', $value) ?? $value;

        return trim($value);
    }

    /**
     * @param  Collection<int, PpdbTargetSchool>  $schools
     * @return array{target_school_id: ?string, match_type: string, confidence: ?float}
     */
    public function match(string $raw, Collection $schools): array
    {
        $normalized = $this->normalize($raw);

        if ($normalized === '') {
            return $this->miss();
        }

        $npsn = $this->extractNpsn($raw);

        if ($npsn !== null) {
            $byNpsn = $schools->first(fn (PpdbTargetSchool $school) => (string) $school->npsn === $npsn);

            if ($byNpsn) {
                return [
                    'target_school_id' => $byNpsn->id,
                    'match_type' => 'exact',
                    'confidence' => 100.0,
                ];
            }
        }

        foreach ($schools as $school) {
            if ($this->normalize($school->name) === $normalized) {
                return [
                    'target_school_id' => $school->id,
                    'match_type' => 'exact',
                    'confidence' => 100.0,
                ];
            }
        }

        foreach ($schools as $school) {
            foreach ($school->aliasList() as $alias) {
                if ($this->normalize($alias) === $normalized) {
                    return [
                        'target_school_id' => $school->id,
                        'match_type' => 'alias',
                        'confidence' => 100.0,
                    ];
                }
            }
        }

        // School numbers are identity, not noise: "SMPN 1 Kedungwuni" and "SMPN 2 Kedungwuni"
        // are more than 90% similar as strings, so fuzzy matching is only allowed between names
        // whose number tokens are identical (or both absent).
        $numbers = $this->numberTokens($normalized);
        $bestSchool = null;
        $bestScore = 0.0;

        foreach ($schools as $school) {
            foreach (array_merge([$school->name], $school->aliasList()) as $candidate) {
                $candidateNormalized = $this->normalize($candidate);

                if ($candidateNormalized === '' || $this->numberTokens($candidateNormalized) !== $numbers) {
                    continue;
                }

                $score = $this->similarity($normalized, $candidateNormalized);

                if ($score > $bestScore) {
                    $bestScore = $score;
                    $bestSchool = $school;
                }
            }
        }

        if ($bestSchool !== null && $bestScore >= self::FUZZY_THRESHOLD) {
            return [
                'target_school_id' => $bestSchool->id,
                'match_type' => 'fuzzy',
                'confidence' => round($bestScore, 1),
            ];
        }

        return $this->miss();
    }

    /**
     * Identity numbers of a school name, with leading zeros removed ("01" and "1" are the same school).
     *
     * @return array<int, string>
     */
    public function numberTokens(string $normalized): array
    {
        preg_match_all('/\d+/', $normalized, $matches);

        $tokens = array_map(fn ($value) => (string) (int) $value, $matches[0] ?? []);
        $tokens = array_values(array_unique($tokens));
        sort($tokens);

        return $tokens;
    }

    /**
     * "SMPN 1 Pekalongan 12" is a school plus a count, while "SMPN 1 Pekalongan" is only a name.
     * Only used as a fallback when the whole line did not match a school.
     *
     * @return array{name: string, count: int}|null
     */
    public function splitTrailingCount(string $raw): ?array
    {
        if (! preg_match('/^(.*?)[\s;|,\t]+(\d{1,5})$/u', trim($raw), $matches)) {
            return null;
        }

        $name = trim($matches[1]);

        if ($name === '' || mb_strlen($name) < 4) {
            return null;
        }

        return ['name' => $name, 'count' => max(1, (int) $matches[2])];
    }

    protected function similarity(string $a, string $b): float
    {
        if ($a === $b) {
            return 100.0;
        }

        // One name is a shorter variant of the other ("smp negeri 1 pekalongan" vs "smp 1 pekalongan").
        if (mb_strlen($a) >= 6 && mb_strlen($b) >= 6 && (str_contains($a, $b) || str_contains($b, $a))) {
            return 92.0;
        }

        similar_text($a, $b, $percent);

        return (float) $percent;
    }

    protected function extractNpsn(string $raw): ?string
    {
        return preg_match('/(?<!\d)(\d{8})(?!\d)/', $raw, $matches) ? $matches[1] : null;
    }

    /**
     * @return array{target_school_id: null, match_type: string, confidence: null}
     */
    protected function miss(): array
    {
        return ['target_school_id' => null, 'match_type' => 'none', 'confidence' => null];
    }
}
