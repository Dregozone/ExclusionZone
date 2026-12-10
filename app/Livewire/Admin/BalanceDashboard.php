<?php

namespace App\Livewire\Admin;

use App\Actions\Game\BuildBalanceReport;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Admin view of the economy: scrip created and destroyed, scrip in circulation, what each action pays
 * per hour, deaths by cause, busiest routes and top earners, so inflation or a dominant money-maker shows.
 */
#[Title('Balance')]
class BalanceDashboard extends Component
{
    public const PERIODS = [7, 14, 30];

    #[Url]
    public int $days = 14;

    public function boot(): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);
    }

    /**
     * @return array<string, mixed>
     */
    #[Computed]
    public function report(): array
    {
        return app(BuildBalanceReport::class)(in_array($this->days, self::PERIODS, true) ? $this->days : 14);
    }
}
