<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Auth;

class PublicPageController extends Controller
{
    /**
     * Public application homepage (required unauthenticated for Google OAuth verification).
     */
    public function home()
    {
        if (Auth::check()) {
            return redirect()->route('dashboard');
        }

        return view('public.home');
    }

    /**
     * Public Privacy Policy page with Google API User Data Policy & Limited Use disclosure.
     */
    public function privacy()
    {
        return view('public.privacy');
    }

    /**
     * Public Terms of Service page.
     */
    public function terms()
    {
        return view('public.terms');
    }
}
