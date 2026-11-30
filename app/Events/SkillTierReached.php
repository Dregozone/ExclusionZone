<?php

namespace App\Events;

use App\Models\UserSkill;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A survivor's skill reached a tier milestone (see config/progression.php), such as level 25: Veteran.
 */
class SkillTierReached
{
    use Dispatchable;

    public function __construct(
        public UserSkill $userSkill,
        public string $tier,
    ) {}
}
