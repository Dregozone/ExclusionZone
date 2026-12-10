<?php

use App\Actions\Game\BuildCityMenuData;
use App\Actions\Game\TrackPdaAlerts;
use App\Http\Controllers\AdminRoleController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\GameActionController;
use App\Http\Controllers\ManualController;
use App\Http\Controllers\ModerationController;
use App\Http\Controllers\PdaAlertController;
use App\Http\Controllers\PdaTabController;
use App\Http\Controllers\QuestController;
use App\Livewire\Admin\BalanceDashboard;
use App\Livewire\Admin\ChangeUserRole;
use App\Livewire\Admin\GiveItem;
use App\Livewire\Admin\GiveSkillExperience;
use App\Livewire\Admin\ManageCityActions;
use App\Livewire\Admin\ManageCountries;
use App\Livewire\Admin\ManageEnemies;
use App\Livewire\Admin\ManageFeedback;
use App\Livewire\Admin\ManageItems;
use App\Livewire\Admin\ManageLocations;
use App\Livewire\Admin\ManageQuests;
use App\Livewire\Admin\ManageSkills;
use App\Livewire\Admin\ManageTravelRoutes;
use App\Livewire\Admin\ManageTroubleTypes;
use App\Livewire\Admin\ManageWorldEvents;
use App\Livewire\Admin\MovePlayer;
use App\Livewire\Feedback;
use App\Livewire\RadioHistory;
use App\Livewire\WorldMap;
use Illuminate\Support\Facades\Route;

Route::livewire('/', 'pages::landing.page')->name('home');
Route::livewire('/landing', 'pages::landing.page')->name('landing');
Route::livewire('/world-map', WorldMap::class)->name('world-map');
Route::livewire('/high-scores', 'pages::high-scores')->name('high-scores');

Route::prefix('manual')->name('manual.')->controller(ManualController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('search.json', 'search')->name('search');
    Route::get('skills', 'skills')->name('skills');
    Route::get('skills/{skill:key}', 'skill')->name('skill');
    Route::get('locations', 'locations')->name('locations');
    Route::get('locations/{city}', 'location')->name('location');
    Route::get('items', 'items')->name('items');
    Route::get('items/{item:key}', 'item')->name('item');
    Route::get('quests', 'quests')->name('quests');
    Route::get('faq', 'faq')->name('faq');
    Route::get('{topic}', 'guide')->whereIn('topic', array_keys(config('manual.guides')))->name('guide');
});

Route::middleware(['auth'])->group(function () {
    Route::get('dashboard', [DashboardController::class, 'show'])->name('dashboard');
    Route::post('dashboard/travel', [GameActionController::class, 'travel'])->name('travel.store');
    Route::post('dashboard/actions', [GameActionController::class, 'performAction'])->name('city-action.store');
    Route::post('dashboard/brain-scorcher', [GameActionController::class, 'feedBrainScorcher'])->name('brain-scorcher.store');
    Route::post('dashboard/library', [GameActionController::class, 'studyAtLibrary'])->name('library.store');
    Route::post('dashboard/eat', [GameActionController::class, 'eat'])->name('food.eat');
    Route::post('dashboard/world-events/{worldEvent}/supply-drop', [GameActionController::class, 'searchSupplyDrop'])->name('world-events.search-supply-drop');
    Route::post('dashboard/trouble/attack', [GameActionController::class, 'attackTrouble'])->name('trouble.attack');
    Route::post('dashboard/trouble/buy-in', [GameActionController::class, 'buyWayPastTrouble'])->name('trouble.buy-in');
    Route::post('dashboard/trouble/run', [GameActionController::class, 'runFromTrouble'])->name('trouble.run');
    Route::post('dashboard/medical', [GameActionController::class, 'useMedicalItem'])->name('medical.use');
    Route::post('dashboard/gear/equip', [GameActionController::class, 'equip'])->name('gear.equip');
    Route::post('dashboard/gear/unequip', [GameActionController::class, 'unequip'])->name('gear.unequip');
    Route::post('dashboard/gear/repair', [GameActionController::class, 'repairGear'])->name('gear.repair');
    Route::post('dashboard/bazaar/sell', [GameActionController::class, 'sellToBazaar'])->name('bazaar.sell');
    Route::post('dashboard/bazaar/buy', [GameActionController::class, 'buyFromBazaar'])->name('bazaar.buy');
    Route::get('dashboard/pda-alerts', [PdaAlertController::class, 'index'])->name('pda-alerts.index');
    Route::get('dashboard/pda/{tab}', [PdaTabController::class, 'show'])->whereIn('tab', BuildCityMenuData::LAZY_PDA_TABS)->name('pda-tabs.show');
    Route::post('dashboard/pda-alerts/{tab}/seen', [PdaAlertController::class, 'markSeen'])->whereIn('tab', TrackPdaAlerts::TABS)->name('pda-alerts.seen');
    Route::post('dashboard/death-report/dismiss', [GameActionController::class, 'dismissDeathReport'])->name('death-report.dismiss');
    Route::post('dashboard/work/complete', [GameActionController::class, 'completeWork'])->name('work.complete');
    Route::post('dashboard/work/cancel', [GameActionController::class, 'cancelWork'])->name('work.cancel');
    Route::post('dashboard/work/queue', [GameActionController::class, 'queueNextAction'])->name('work.queue');
    Route::post('dashboard/work/queue/clear', [GameActionController::class, 'clearQueuedAction'])->name('work.queue.clear');
    Route::post('dashboard/first-day/skip', [GameActionController::class, 'skipFirstDay'])->name('first-day.skip');
    Route::post('dashboard/hooks/{feature}', [GameActionController::class, 'visitHook'])->name('feature-hook.store');
    Route::post('dashboard/cosmetics', [GameActionController::class, 'equipCosmetic'])->name('cosmetics.store');
    Route::post('dashboard/moderation/mutes', [ModerationController::class, 'store'])->name('moderation.mutes.store');
    Route::post('dashboard/quests/{quest}/accept', [QuestController::class, 'accept'])->name('quest.accept');
    Route::post('dashboard/quest-steps/{questStep}/interact', [QuestController::class, 'interact'])->name('quest-step.interact');
    Route::livewire('radio/history', RadioHistory::class)->name('radio.history');
    Route::livewire('survivors/{user}', 'pages::survivor-profile')->name('survivors.show');
    Route::livewire('feedback', Feedback::class)->name('feedback');

    Route::middleware('admin')->group(function () {
        Route::livewire('admin/change-user-role', ChangeUserRole::class)->name('admin.change-user-role');
        Route::livewire('admin/move-player', MovePlayer::class)->name('admin.move-player');
        Route::livewire('admin/give-item', GiveItem::class)->name('admin.give-item');
        Route::livewire('admin/give-skill-experience', GiveSkillExperience::class)->name('admin.give-skill-experience');
        Route::livewire('admin/locations', ManageLocations::class)->name('admin.locations');
        Route::livewire('admin/countries', ManageCountries::class)->name('admin.countries');
        Route::livewire('admin/city-actions', ManageCityActions::class)->name('admin.city-actions');
        Route::livewire('admin/items', ManageItems::class)->name('admin.items');
        Route::livewire('admin/enemies', ManageEnemies::class)->name('admin.enemies');
        Route::livewire('admin/skills', ManageSkills::class)->name('admin.skills');
        Route::livewire('admin/quests', ManageQuests::class)->name('admin.quests');
        Route::livewire('admin/travel-routes', ManageTravelRoutes::class)->name('admin.travel-routes');
        Route::livewire('admin/trouble-types', ManageTroubleTypes::class)->name('admin.trouble-types');
        Route::livewire('admin/feedback', ManageFeedback::class)->name('admin.feedback');
        Route::livewire('admin/world-events', ManageWorldEvents::class)->name('admin.world-events');
        Route::livewire('admin/balance', BalanceDashboard::class)->name('admin.balance');
        Route::post('dashboard/admin/roles', [AdminRoleController::class, 'update'])->name('admin.roles.update');
    });
});

require __DIR__.'/settings.php';
