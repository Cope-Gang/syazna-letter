<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

class LetterTemplate extends Model
{
    use HasUlids;

    protected $connection = 'letter';

    protected $fillable = [
        'organization_id',
        'sub_organization_id',
        'scope',
        'title',
        'description',
        'category',
        'letter_type_id',
        'tag',
        'status',
        'created_by_user_id',
        'updated_by_user_id',
    ];
}
