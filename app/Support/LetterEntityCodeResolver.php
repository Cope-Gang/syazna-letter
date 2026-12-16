<?php

namespace App\Support;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class LetterEntityCodeResolver
{
    public function resolve(string $organizationId, ?string $subOrganizationId): string
    {
        $core = DB::connection('core');
        $letter = DB::connection('letter');
        if ($subOrganizationId !== null) {
            $belongsToOrganization = $core->table('sub_organizations')
                ->where('id', $subOrganizationId)
                ->where('organization_id', $organizationId)
                ->exists();
            if (! $belongsToOrganization) {
                throw new RuntimeException('The subsidiary for this reference number does not belong to the organization.');
            }
        } elseif (! $core->table('organizations')->where('id', $organizationId)->exists()) {
            throw new RuntimeException('The organization or subsidiary for this reference number was not found.');
        }

        $entityType = $subOrganizationId === null ? 'organization' : 'sub_organization';
        $entityId = $subOrganizationId ?? $organizationId;
        $storedCode = $letter->table('letter_entity_codes')
            ->where('entity_type', $entityType)
            ->where('entity_id', $entityId)
            ->value('code');
        if (\is_string($storedCode)) {
            return $storedCode;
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

    public function allocateForOrganization(string $organizationId, string $slug): string
    {
        return $this->allocate('organization', $organizationId, $slug);
    }

    public function allocateForSubOrganization(string $subOrganizationId, string $slug): string
    {
        return $this->allocate('sub_organization', $subOrganizationId, $slug);
    }

    /**
     * @return array<string, string>
     */
    public function allCodes(): array
    {
        $core = DB::connection('core');
        $letter = DB::connection('letter');
        $entities = $this->currentEntities($core);
        $codes = $this->codesForEntities($letter, $entities);
        if (\count($codes) === \count($entities)) {
            return $codes;
        }

        return $letter->transaction(function () use ($core, $letter): array {
            $this->lockAllocator($letter);
            $entities = $this->currentEntities($core);
            $this->ensureCurrentEntitiesHaveCodes($letter, $entities);

            return $this->codesForEntities($letter, $entities);
        });
    }

    /**
     * @return array{organizations: int, subsidiaries: int, assigned: int, skipped: int}
     */
    public function backfillMissingCodes(): array
    {
        $core = DB::connection('core');
        $letter = DB::connection('letter');

        return $letter->transaction(function () use ($core, $letter): array {
            $this->lockAllocator($letter);
            $entities = $this->currentEntities($core);
            $assigned = $this->ensureCurrentEntitiesHaveCodes($letter, $entities);
            $organizationCount = \count(array_filter(
                $entities,
                static fn (array $entity): bool => str_starts_with($entity['key'], 'organization:'),
            ));

            return [
                'organizations' => $organizationCount,
                'subsidiaries' => \count($entities) - $organizationCount,
                'assigned' => $assigned,
                'skipped' => \count($entities) - $assigned,
            ];
        });
    }

    /**
     * @param  list<array{key: string, id: string, slug: string}>  $entities
     * @return array<string, string>
     */
    private function codesForEntities(Connection $letter, array $entities): array
    {
        $currentKeys = array_fill_keys(array_column($entities, 'key'), true);
        $codes = [];

        foreach ($letter->table('letter_entity_codes')->get(['entity_type', 'entity_id', 'code']) as $entity) {
            $key = $entity->entity_type.':'.$entity->entity_id;
            if (isset($currentKeys[$key])) {
                $codes[$key] = (string) $entity->code;
            }
        }

        return $codes;
    }

    private function allocate(string $entityType, string $entityId, string $slug): string
    {
        $core = DB::connection('core');
        $letter = DB::connection('letter');

        return $letter->transaction(function () use ($core, $letter, $entityType, $entityId, $slug): string {
            $this->lockAllocator($letter);
            $entities = $this->currentEntities($core);
            $this->ensureCurrentEntitiesHaveCodes($letter, $entities);

            $existingCode = $letter->table('letter_entity_codes')
                ->where('entity_type', $entityType)
                ->where('entity_id', $entityId)
                ->value('code');
            if (\is_string($existingCode)) {
                return $existingCode;
            }

            $used = array_fill_keys(
                $letter->table('letter_entity_codes')->pluck('code')->map(static fn ($code): string => (string) $code)->all(),
                true,
            );
            $code = $this->firstUnusedCode($slug, $entityId, $used);

            $letter->table('letter_entity_codes')->insert([
                'entity_type' => $entityType,
                'entity_id' => $entityId,
                'code' => $code,
                'created_at' => now(),
            ]);

            return $code;
        });
    }

    private function lockAllocator(Connection $letter): void
    {
        $allocator = $letter->table('letter_entity_code_allocator')
            ->where('id', 1)
            ->lockForUpdate()
            ->first();

        if ($allocator === null) {
            throw new RuntimeException('The Letter entity-code allocator is not configured.');
        }
    }

    /**
     * @return list<array{key: string, id: string, slug: string}>
     */
    private function currentEntities(Connection $core): array
    {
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

        return $entities;
    }

    /**
     * @param  list<array{key: string, id: string, slug: string}>  $entities
     */
    private function ensureCurrentEntitiesHaveCodes(Connection $letter, array $entities): int
    {
        $stored = $letter->table('letter_entity_codes')->get(['entity_type', 'entity_id', 'code']);
        $storedKeys = [];
        $used = [];
        foreach ($stored as $entity) {
            $storedKeys[$entity->entity_type.':'.$entity->entity_id] = true;
            $used[(string) $entity->code] = true;
        }

        $missing = array_values(array_filter(
            $entities,
            static fn (array $entity): bool => ! isset($storedKeys[$entity['key']]),
        ));
        if ($missing === []) {
            return 0;
        }

        if ($stored->isEmpty()) {
            $codes = $this->generateLegacyCodes($entities);
            foreach ($entities as $entity) {
                $this->insertCode($letter, $entity['key'], $entity['id'], $codes[$entity['key']]);
            }

            return \count($entities);
        }

        usort($missing, static fn (array $left, array $right): int => [$left['slug'], $left['key']] <=> [$right['slug'], $right['key']]);
        foreach ($missing as $entity) {
            $code = $this->firstUnusedCode($entity['slug'], $entity['id'], $used);
            $this->insertCode($letter, $entity['key'], $entity['id'], $code);
            $used[$code] = true;
        }

        return \count($missing);
    }

    private function insertCode(Connection $letter, string $key, string $entityId, string $code): void
    {
        [$entityType] = explode(':', $key, 2);

        $letter->table('letter_entity_codes')->insert([
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'code' => $code,
            'created_at' => now(),
        ]);
    }

    /**
     * @param  list<array{key: string, id: string, slug: string}>  $entities
     * @return array<string, string>
     */
    private function generateLegacyCodes(array $entities): array
    {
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
