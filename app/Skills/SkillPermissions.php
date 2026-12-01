<?php

namespace App\Skills;

final class SkillPermissions
{
    /**
     * @param  array<int, string>  $network
     * @param  array<int, string>  $mcp
     */
    public function __construct(
        public readonly SkillShellPermission $shell,
        public readonly array $network,
        public readonly array $mcp,
    ) {}
}
