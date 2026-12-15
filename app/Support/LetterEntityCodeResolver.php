<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use RuntimeException;

final class LetterEntityCodeResolver
{
    public function resolve(string $organizationId, ?string $subOrganizationId): string
    {
        $core = DB::connection('core');
        if ($subOrganizationId !== null) {
            $belongsToOrganization = $core->table('sub_organizations')
                ->where('id', $subOrganizationId)
                ->where('organization_id', $organizationId)
                ->exists();
            if (! $belongsToOrganization) {
                throw new RuntimeException('The subsidiary for this reference number does not belong to the organization.');
            }
        }

        $targetKey = $subOrganizationId === null
            ? 'organization:'.$organizationId
            : 'sub_organization:'.$subOrganizationId;
        $code = $this->allCodes()[$targetKey] ?? null;
        if (! \is_string($code)) {
            throw new RuntimeException('The organization or subsidiary for this reference number was not found.');
        }

        return $code;
    }

    /**
     * @return array<string, string>
     */
    public function allCodes(): array
    {
        $core = DB::connection('core');
        $entities = $core->table('organizations')
            ->get(['id', 'slug'])
            ->map(static fn (object $entity): array => [
                'key' => 'organization:'.$entity->id,
                'id' => (string) $entity->id,
                'slug' => (string) ($entity->slug ?? ''),
            ])
            ->all();

        foreach ($core->table('sub_organizations')->get(['id', 'slug']) as $entity) {
            $entities[] = [
                'key' => 'sub_organization:'.$entity->id,
                'id' => (string) $entity->id,
                'slug' => (string) ($entity->slug ?? ''),
            ];
        }

        usort($entities, static fn (array $left, array $right): int => [$left['slug'], $left['key']] <=> [$right['slug'], $right['key']]);
        $used = [];
        $codes = [];

        foreach ($entities as $entity) {
            $code = $this->firstUnusedCode($entity['slug'], $entity['id'], $used);
            $used[$code] = true;
            $codes[$entity['key']] = $code;
        }

        return $codes;
    }

    /**
     * @param  array<string, true>  $used
     */
    private function firstUnusedCode(string $slug, string $id, array $used): string
    {
        $words = $this->slugWords($slug, $id);
        $prefixLengths = array_fill(0, \count($words), 1);
        $candidate = \count($words) === 1
            ? $words[0]
            : $this->codeFromPrefixLengths($words, $prefixLengths);
        if (! isset($used[$candidate])) {
            return $candidate;
        }

        if (\count($words) === 1) {
            $word = $words[0];
            for ($length = mb_strlen($word) - 1; $length > 0; $length--) {
                $candidate = mb_substr($word, 0, $length);
                if (! isset($used[$candidate])) {
                    return $candidate;
                }
            }
        } else {
            $maxWordLength = max(array_map('mb_strlen', $words));
            for ($length = 2; $length <= $maxWordLength; $length++) {
                $prefixLengths = array_map(
                    static fn (string $word): int => min($length, mb_strlen($word)),
                    $words,
                );
                $candidate = $this->codeFromPrefixLengths($words, $prefixLengths);
                if (! isset($used[$candidate])) {
                    return $candidate;
                }
            }
        }

        $base = $this->codeFromPrefixLengths($words, array_map('mb_strlen', $words));
        for ($suffix = 2; ; $suffix++) {
            $candidate = $base.$suffix;
            if (! isset($used[$candidate])) {
                return $candidate;
            }
        }
    }

    /**
     * @return list<string>
     */
    private function slugWords(string $slug, string $id): array
    {
        $cleanSlug = preg_replace('/[^\p{L}\p{N}-]+/u', '', mb_strtolower($slug));
        if (! \is_string($cleanSlug) || trim($cleanSlug, '-') === '') {
            return ['E'.mb_strtoupper(substr($id, 0, 5))];
        }

        $words = preg_split('/-+/u', trim($cleanSlug, '-'), -1, PREG_SPLIT_NO_EMPTY);
        if (! \is_array($words) || $words === []) {
            return ['E'.mb_strtoupper(substr($id, 0, 5))];
        }

        return array_map(static fn (string $word): string => mb_strtoupper($word), $words);
    }

    /**
     * @param  list<string>  $words
     * @param  list<int>  $prefixLengths
     */
    private function codeFromPrefixLengths(array $words, array $prefixLengths): string
    {
        $code = '';
        foreach ($words as $index => $word) {
            $code .= mb_substr($word, 0, $prefixLengths[$index]);
        }

        return $code;
    }
}
