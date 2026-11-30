<?php

namespace App\Listeners;

use App\Events\RadioMessageSent;
use App\Events\SkillTierReached;
use App\Models\RadioMessage;

/**
 * Celebrate a tier milestone: the survivor gets a toast next time they open the city menu, the Zone hears
 * about it on the radio, and the new title is theirs to display.
 */
class AnnounceSkillMilestone
{
    public function handle(SkillTierReached $event): void
    {
        $userSkill = $event->userSkill->loadMissing('user', 'skill');
        $user = $userSkill->user;
        $title = "{$event->tier} {$userSkill->skill?->display_name}";

        if ($user === null) {
            return;
        }

        $user->forceFill([
            'milestone_report' => "You reached {$title}! The title is yours to display from your profile settings.",
        ])->save();

        $announcement = RadioMessage::query()->create([
            'user_id' => $user->id,
            'body' => "reached {$title}.",
            'is_announcement' => true,
        ]);

        rescue(fn () => broadcast(new RadioMessageSent($announcement)), report: false);
    }
}
