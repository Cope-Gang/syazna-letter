<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use RuntimeException;

final class CoreMembershipLetterPersonCode
{
    public function __construct(private readonly LetterPersonCodeGenerator $generator) {}

    public function ensureForMembership(string $organizationId, string $membershipId): string
    {
        $core = DB::connection('core');

        return $core->transaction(function () use ($core, $organizationId, $membershipId): string {
            $organization = $core->table('organizations')
                ->where('id', $organizationId)
                ->lockForUpdate()
                ->first(['id']);
            if ($organization === null) {
                throw new RuntimeException('The organization for this Letter person code was not found.');
            }

            $membership = $core->table('memberships')
                ->join('users', 'users.id', '=', 'memberships.user_id')
                ->where('memberships.organization_id', $organizationId)
                ->where('memberships.id', $membershipId)
                ->lockForUpdate()
                ->first([
                    'memberships.letter_person_code',
                    'users.name',
                ]);
            if ($membership === null) {
                throw new RuntimeException('The membership for this Letter person code was not found.');
            }

            if (\is_string($membership->letter_person_code) && $membership->letter_person_code !== '') {
                return $membership->letter_person_code;
            }

            $code = $this->generator->generate(
                (string) $membership->name,
                $membershipId,
                static fn (string $candidate): bool => $core->table('memberships')
                    ->where('organization_id', $organizationId)
                    ->where('letter_person_code', $candidate)
                    ->exists(),
            );

            $core->table('memberships')
                ->where('organization_id', $organizationId)
                ->where('id', $membershipId)
                ->update([
                    'letter_person_code' => $code,
                    'updated_at' => now(),
                ]);

            return $code;
        });
    }

    public function backfillActiveMemberships(int $chunkSize = 100): int
    {
        $core = DB::connection('core');
        $assigned = 0;
        $core->table('memberships')
            ->where('status', 'active')
            ->whereNull('letter_person_code')
            ->orderBy('organization_id')
            ->orderBy('id')
            ->chunkById($chunkSize, function ($memberships) use (&$assigned): void {
                foreach ($memberships as $membership) {
                    $this->ensureForMembership(
                        (string) $membership->organization_id,
                        (string) $membership->id,
                    );
                    $assigned++;
                }
            }, 'id');

        return $assigned;
    }
}
