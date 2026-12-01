<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AgentConfigurationSkill extends Model
{
    public $incrementing = false;

    protected $table = 'agentconfiguration_skill';

    protected $fillable = [
        'agent_configuration_id',
        'skill_id',
    ];

    public function agentConfiguration(): BelongsTo
    {
        return $this->belongsTo(AgentConfiguration::class);
    }
}
