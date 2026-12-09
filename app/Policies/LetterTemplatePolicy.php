<?php

namespace App\Policies;

use App\Models\User;
use App\Support\LetterPermissions;

class LetterTemplatePolicy
{
    public function viewAny(User $user): bool
    {
        $identity = request()->attributes->get('letter.identity');

        return is_array($identity)
            && ($identity['user']['id'] ?? null) === $user->getAuthIdentifier()
            && app(LetterPermissions::class)->allows($identity, 'letter.templates.view');
    }

    public function create(User $user): bool
    {
        $identity = request()->attributes->get('letter.identity');

        return is_array($identity)
            && ($identity['user']['id'] ?? null) === $user->getAuthIdentifier()
            && app(LetterPermissions::class)->allows($identity, 'letter.templates.manage');
    }
}
