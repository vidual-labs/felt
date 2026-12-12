<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The page at "/". Guests get the product landing page with a "Sign in" link. Signed-in operators go
 * to their clients; with FELT_LANDING_ENABLED=false guests go straight to the login form.
 */
final class LandingController
{
    public function __invoke(Request $request): View|RedirectResponse
    {
        if ($request->user() !== null) {
            return redirect()->route('projects.index');
        }

        if (! config('felt.landing.enabled')) {
            return redirect()->route('login');
        }

        return view('landing.index');
    }
}
