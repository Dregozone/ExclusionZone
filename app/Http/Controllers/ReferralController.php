<?php

namespace App\Http\Controllers;

use App\Actions\Recruiting\HandleCodes;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * A recruit or discount code as a link (/r/{code}): remembers it, then shows the sign-up page. A survivor already signed
 * in gets the supporters page with the code filled in.
 */
class ReferralController extends Controller
{
    public function __invoke(Request $request, string $code, HandleCodes $codes): RedirectResponse
    {
        if ($request->user() !== null) {
            return to_route('supporters', ['code' => $code]);
        }

        $codes->remember($code);

        return to_route('register');
    }
}
