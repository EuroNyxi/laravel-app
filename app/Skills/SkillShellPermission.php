<?php

namespace App\Skills;

enum SkillShellPermission: string
{
    case None = 'none';
    case Restricted = 'restricted';
    case Full = 'full';
}
