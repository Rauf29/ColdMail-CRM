<?php

namespace App\Http\Controllers;

use App\Services\Ai\GeminiService;
use Illuminate\Http\Request;

class AiController extends Controller
{
    public function __construct(
        protected GeminiService $gemini
    ) {}

    public function generateSequence(Request $request)
    {
        $validated = $request->validate([
            'offer' => ['required', 'string', 'max:500'],
            'audience' => ['required', 'string', 'max:300'],
            'tone' => ['nullable', 'string', 'max:50'],
            'variables' => ['nullable', 'array'],
        ]);

        $result = $this->gemini->generateColdEmail(
            $validated['offer'],
            $validated['audience'],
            $validated['tone'] ?? 'concise',
            $validated['variables'] ?? []
        );

        return response()->json($result, $result['success'] ? 200 : 422);
    }

    public function suggestReply(Request $request)
    {
        $validated = $request->validate([
            'subject' => ['nullable', 'string', 'max:255'],
            'body' => ['required', 'string', 'max:4000'],
            'goal' => ['nullable', 'string', 'max:300'],
        ]);

        $result = $this->gemini->suggestReply(
            $validated['subject'] ?? '',
            $validated['body'],
            $validated['goal'] ?? 'Book a quick 10-min intro call'
        );

        return response()->json($result, $result['success'] ? 200 : 422);
    }
}
