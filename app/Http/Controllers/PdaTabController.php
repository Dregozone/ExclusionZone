<?php

namespace App\Http\Controllers;

use App\Actions\Game\BuildCityMenuData;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * The heavier PDA tabs (skills, pack, gear, bazaar, jobs, achievements and cosmetics) are fetched from here the
 * first time the survivor opens them, so the city menu itself stays small on a phone.
 */
class PdaTabController extends Controller
{
    public function show(Request $request, string $tab, BuildCityMenuData $buildCityMenuData): View
    {
        return view("partials.pda.{$tab}", $buildCityMenuData->pdaTab($request->user(), $tab));
    }
}
