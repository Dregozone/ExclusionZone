<?php

namespace App\Http\Controllers;

use App\Actions\Game\AdvanceTravel;
use App\Actions\Game\AdvanceWorkLoop;
use App\Actions\Game\BuildCityMenuData;
use App\Actions\Game\TrackSurvivalNeeds;
use App\Models\Achievement;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function show(Request $request, BuildCityMenuData $buildCityMenuData, AdvanceWorkLoop $advanceWorkLoop, AdvanceTravel $advanceTravel, TrackSurvivalNeeds $trackSurvivalNeeds): View
    {
        $advanceWorkLoop($request->user());
        $travel = $advanceTravel($request->user());

        if ($travel['last_status'] !== null) {
            $request->session()->now('status', $travel['last_status']);
        }

        $trackSurvivalNeeds->rest($request->user());

        // Read fresh: settling the loops above may have just paid the first win or reached a milestone.
        // One toast per visit: the first win goes first, and a milestone waits for the next visit.
        $reports = User::query()->whereKey($request->user()->id)->first(['first_win_report', 'milestone_report']);

        if ($reports->first_win_report !== null) {
            $request->session()->now('toast', ['heading' => 'First haul!', 'text' => $reports->first_win_report, 'variant' => 'success']);
            $request->user()->forceFill(['first_win_report' => null])->save();
        } elseif ($reports->milestone_report !== null) {
            $request->session()->now('toast', ['heading' => 'Milestone reached', 'text' => $reports->milestone_report, 'variant' => 'success']);
            $request->user()->forceFill(['milestone_report' => null])->save();
        } elseif (($achievement = $this->nextUnannouncedAchievement($request->user())) !== null) {
            $request->session()->now('toast', [
                'heading' => 'Achievement unlocked',
                'text' => $achievement->name.($achievement->title ? " The title \"{$achievement->title}\" is yours to display." : ''),
                'variant' => 'success',
            ]);
            $request->user()->achievements()->updateExistingPivot($achievement->id, ['notified_at' => now()]);
        }

        return view('dashboard', $buildCityMenuData($request->user()));
    }

    /**
     * The oldest achievement the survivor unlocked without a toast yet; one is announced per visit.
     */
    private function nextUnannouncedAchievement(User $user): ?Achievement
    {
        return $user->achievements()->wherePivotNull('notified_at')->orderByPivot('unlocked_at')->first();
    }
}
