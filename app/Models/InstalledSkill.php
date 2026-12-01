<?php

namespace App\Models;

use App\Enums\SkillSource;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class InstalledSkill extends Model
{
    use HasFactory, HasUuids;

    protected $fillable = [
        'skill_id',
        'source',
        'version',
        'secrets',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'source' => SkillSource::class,
            'secrets' => 'encrypted:array',
        ];
    }
}
