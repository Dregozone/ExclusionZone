<?php

namespace App\Listeners;

use App\Actions\Game\GuideFirstDay;
use App\Models\User;
use Illuminate\Auth\Events\Registered;

/**
 * Survivors who sign up are walked through their first day. Accounts made any other way (existing
 * players, admin tools, seeders) aren't enrolled.
 */
class EnrolNewSurvivorInFirstDay
{
    public function __construct(public GuideFirstDay $guideFirstDay) {}

    public function handle(Registered $event): void
    {
        if ($event->user instanceof User) {
            $this->guideFirstDay->enrol($event->user);
        }
    }
}
