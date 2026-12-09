<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

class GeneratedLetter extends Model
{
    use HasUlids;

    protected $connection = 'letter';

    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'generated_at' => 'datetime',
        ];
    }
}
