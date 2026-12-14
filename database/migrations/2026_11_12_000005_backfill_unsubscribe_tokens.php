<?php

use App\Models\Contact;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        Contact::whereNull('unsubscribe_token')
            ->select(['id', 'email'])
            ->chunkById(200, function ($contacts) {
                foreach ($contacts as $contact) {
                    if (!empty($contact->email)) {
                        $contact->update([
                            'unsubscribe_token' => Contact::generateUnsubscribeToken($contact->email),
                        ]);
                    }
                }
            });
    }

    public function down(): void
    {
        // Non-destructive backfill
    }
};
