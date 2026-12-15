<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

final class LetterReferenceNumberGenerator
{
    public function __construct(
        private readonly CoreMembershipLetterPersonCode $personCodes,
        private readonly LetterEntityCodeResolver $entityCodes,
    ) {}

    /**
     * Must be called inside a transaction on the Letter connection.
     */
    public function generate(
        string $organizationId,
        string $recipientMembershipId,
        ?string $recipientSubOrganizationId,
        int $issueYear,
    ): string {
        $personCode = $this->personCodes->ensureForMembership($organizationId, $recipientMembershipId);
        $entityCode = $this->entityCodes->resolve($organizationId, $recipientSubOrganizationId);
        $scopeKey = $recipientSubOrganizationId === null
            ? 'organization:'.$organizationId
            : 'sub_organization:'.$recipientSubOrganizationId;

        $letter = DB::connection('letter');
        $letter->table('letter_reference_sequences')->insertOrIgnore([
            'id' => (string) Str::ulid(),
            'organization_id' => $organizationId,
            'scope_key' => $scopeKey,
            'issue_year' => $issueYear,
            'current_value' => 0,
            'created_at' => now(),
        ]);
        $sequence = $letter->table('letter_reference_sequences')
            ->where('organization_id', $organizationId)
            ->where('scope_key', $scopeKey)
            ->where('issue_year', $issueYear)
            ->lockForUpdate()
            ->first();
        if ($sequence === null) {
            throw new RuntimeException('The reference-number sequence could not be allocated.');
        }

        $currentValue = (int) $sequence->current_value;
        if ($currentValue >= PHP_INT_MAX) {
            throw new RuntimeException('The reference-number sequence has reached its supported limit.');
        }
        $nextValue = $currentValue + 1;
        $letter->table('letter_reference_sequences')
            ->where('id', $sequence->id)
            ->update(['current_value' => $nextValue]);

        $number = str_pad((string) $nextValue, 4, '0', STR_PAD_LEFT);

        return implode('/', [$entityCode, 'HR', 'SW', (string) $issueYear, $number, $personCode]);
    }
}
