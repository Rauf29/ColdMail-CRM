<?php

namespace App\Http\Controllers;

use App\Models\Suppression;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class SuppressionController extends Controller
{
    public function index()
    {
        $suppressions = Suppression::where('user_id', Auth::id())->latest()->paginate(25);
        return view('suppressions.index', compact('suppressions'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
            'reason' => ['required', 'in:unsubscribed,hard_bounce,complaint,manual'],
        ]);

        Suppression::suppress(Auth::id(), $validated['email'], $validated['reason'], 'manual_admin');

        return back()->with('status', "Email {$validated['email']} added to suppression blocklist.");
    }

    public function destroy(Suppression $suppression)
    {
        abort_unless($suppression->user_id === Auth::id(), 403);

        $suppression->delete();
        return back()->with('status', 'Email removed from suppression blocklist.');
    }
}
