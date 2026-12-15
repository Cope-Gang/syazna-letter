<?php

namespace App\Support;

use Normalizer;
use RuntimeException;

final class LetterPersonCodeGenerator
{
    private const MAX_CODE_LENGTH = 100;

    /**
     * @param  callable(string): bool  $isUsed
     */
    public function generate(string $name, string $membershipId, callable $isUsed): string
    {
        $words = $this->nameWords($name);
        if ($words === []) {
            $base = 'MEM'.mb_strtoupper(substr($membershipId, 0, 6));

            return $this->firstAvailable($base, $isUsed);
        }

        $positions = \count($words) === 1 ? [0, 1] : array_fill(0, \count($words), 0);
        $candidate = $this->candidateFromWords($words, $positions);
        if (! $isUsed($candidate)) {
            return $candidate;
        }

        while (true) {
            $advanced = false;
            foreach ($positions as $index => $position) {
                if ($position + 1 >= mb_strlen($words[$index])) {
                    continue;
                }

                $positions[$index] += 1;
                $advanced = true;
                $candidate = $this->candidateFromWords($words, $positions);
                if (! $isUsed($candidate)) {
                    return $candidate;
                }
                break;
            }

            if (! $advanced) {
                break;
            }
        }

        return $this->firstAvailable($this->candidateFromWords($words, $positions), $isUsed);
    }

    /**
     * @return list<string>
     */
    private function nameWords(string $name): array
    {
        if (! class_exists(Normalizer::class)) {
            throw new RuntimeException('The intl extension is required to generate Letter person codes.');
        }

        $normalized = Normalizer::normalize($name, Normalizer::FORM_D);
        if (! \is_string($normalized)) {
            throw new RuntimeException('The person name could not be normalized for a Letter person code.');
        }

        $withoutLatinMarks = preg_replace('/(\p{Latin})\p{Mn}+/u', '$1', $normalized);
        if (! \is_string($withoutLatinMarks)) {
            throw new RuntimeException('The person name could not be normalized for a Letter person code.');
        }

        $wordSeparated = str_replace('-', ' ', $withoutLatinMarks);
        $withoutPunctuation = preg_replace('/[\p{P}\p{S}]+/u', '', $wordSeparated);
        if (! \is_string($withoutPunctuation)) {
            throw new RuntimeException('The person name could not be normalized for a Letter person code.');
        }

        $rawWords = preg_split('/\s+/u', trim($withoutPunctuation), -1, PREG_SPLIT_NO_EMPTY);
        if (! \is_array($rawWords)) {
            throw new RuntimeException('The person name could not be split into Letter person code parts.');
        }

        $words = [];
        foreach ($rawWords as $word) {
            $letters = preg_replace('/[^\p{L}\p{M}]/u', '', $word);
            if (! \is_string($letters) || $letters === '') {
                continue;
            }

            $words[] = mb_strtoupper(Normalizer::normalize($letters, Normalizer::FORM_C) ?: $letters);
        }

        return $words;
    }

    /**
     * @param  list<string>  $words
     * @param  list<int>  $positions
     */
    private function candidateFromWords(array $words, array $positions): string
    {
        $candidate = '';
        foreach ($words as $index => $word) {
            $candidate .= mb_substr($word, $positions[$index], 1);
        }

        return mb_substr($candidate, 0, self::MAX_CODE_LENGTH);
    }

    /**
     * @param  callable(string): bool  $isUsed
     */
    private function firstAvailable(string $base, callable $isUsed): string
    {
        if (! $isUsed($base)) {
            return $base;
        }

        for ($suffix = 2; ; $suffix++) {
            $suffixString = (string) $suffix;
            $candidate = mb_substr($base, 0, self::MAX_CODE_LENGTH - mb_strlen($suffixString)).$suffixString;
            if (! $isUsed($candidate)) {
                return $candidate;
            }
        }
    }
}
