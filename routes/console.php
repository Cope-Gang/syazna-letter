<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use App\Support\CoreMembershipLetterPersonCode;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('letters:backfill-person-codes', function (CoreMembershipLetterPersonCode $personCodes): void {
    $assigned = $personCodes->backfillActiveMemberships();
    $this->info("Assigned Letter person codes to {$assigned} active memberships.");
})->purpose('Assign Letter person codes to active Core memberships');
