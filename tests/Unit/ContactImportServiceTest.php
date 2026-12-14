<?php

namespace Tests\Unit;

use App\Models\ContactList;
use App\Models\Suppression;
use App\Models\User;
use App\Services\Contacts\ContactImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ContactImportServiceTest extends TestCase
{
    use RefreshDatabase;

    private ContactImportService $service;
    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new ContactImportService();
        $this->user = User::create([
            'name' => 'Admin',
            'email' => 'admin@agency.com',
            'password' => 'secret123',
        ]);
    }

    public function test_it_imports_contacts_filters_invalid_and_suppressed_and_handles_duplicates(): void
    {
        // Suppress one lead in advance
        Suppression::suppress($this->user->id, 'blocked@domain.com', 'unsubscribed');

        // Create a contact list
        $list = ContactList::create([
            'user_id' => $this->user->id,
            'name' => 'Tech Leads Q4',
        ]);

        // Create temporary CSV file
        $tempCsv = tempnam(sys_get_temp_dir(), 'csv_test_');
        $csvContent = implode("\n", [
            'Email,First Name,Last Name,Company,Website',
            'john@example.com,John,Doe,Acme Inc,https://acme.com',
            'invalid-email-address,Bad,Lead,No Company,',
            'blocked@domain.com,Blocked,User,Blocked LLC,',
            'john@example.com,Duplicate,John,Acme Inc,', // duplicate in same file
            'sara@example.com,Sara,Connor,Cyberdyne,https://cyber.com',
        ]);
        file_put_contents($tempCsv, $csvContent);

        $mapping = [
            'email' => 'Email',
            'first_name' => 'First Name',
            'last_name' => 'Last Name',
            'company' => 'Company',
            'website' => 'Website',
        ];

        $stats = $this->service->importFromCsv($this->user, $tempCsv, $mapping, $list->id);

        $this->assertEquals(2, $stats['imported']);   // john & sara
        $this->assertEquals(1, $stats['invalid']);    // invalid-email-address
        $this->assertEquals(1, $stats['suppressed']); // blocked@domain.com
        $this->assertEquals(1, $stats['duplicates']); // duplicate john

        // Verify contacts created in database
        $this->assertDatabaseHas('contacts', [
            'email' => 'john@example.com',
            'first_name' => 'John',
            'company' => 'Acme Inc',
        ]);
        $this->assertDatabaseHas('contacts', [
            'email' => 'sara@example.com',
            'first_name' => 'Sara',
        ]);

        // Verify attachment to list
        $this->assertCount(2, $list->fresh()->contacts);

        @unlink($tempCsv);
    }

    public function test_it_imports_contacts_from_pasted_text(): void
    {
        Suppression::suppress($this->user->id, 'bad@domain.com', 'unsubscribed');

        $pastedText = implode("\n", [
            'alex@startup.io, Alex, Startup IO',
            'invalid_email_format, Invalid, None',
            'bad@domain.com, Blocked, Suppressed Co',
            'alex@startup.io, Duplicate, Startup IO', // duplicate
            'emma@creative.com, Emma, Creative Labs',
            'justemail@simple.org',
        ]);

        $stats = $this->service->importFromText($this->user, $pastedText);

        $this->assertEquals(3, $stats['imported']);   // alex, emma, justemail
        $this->assertEquals(1, $stats['invalid']);    // invalid_email_format
        $this->assertEquals(1, $stats['suppressed']); // bad@domain.com
        $this->assertEquals(1, $stats['duplicates']); // duplicate alex

        $this->assertDatabaseHas('contacts', [
            'email' => 'alex@startup.io',
            'first_name' => 'Alex',
            'company' => 'Startup IO',
        ]);

        $this->assertDatabaseHas('contacts', [
            'email' => 'justemail@simple.org',
            'first_name' => null,
        ]);
    }
}
