<?php

namespace App\Http\Controllers;

use App\Models\EmailTemplate;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class TemplateController extends Controller
{
    public function index()
    {
        $templates = EmailTemplate::where('user_id', Auth::id())->latest()->get();
        return view('templates.index', compact('templates'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'category' => ['nullable', 'string', 'max:100'],
            'subject' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string'],
        ]);

        EmailTemplate::create([
            'user_id' => Auth::id(),
            'name' => $validated['name'],
            'category' => $validated['category'] ?: 'Cold Outreach',
            'subject' => $validated['subject'],
            'body' => $validated['body'],
        ]);

        return back()->with('status', "Template '{$validated['name']}' saved to your library.");
    }

    public function destroy(EmailTemplate $template)
    {
        abort_unless($template->user_id === Auth::id(), 403);
        $template->delete();

        return back()->with('status', 'Template deleted.');
    }
}
