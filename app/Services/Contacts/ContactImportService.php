<?php

namespace App\Services\Contacts;

use App\Models\Campaign;
use App\Models\CampaignRecipient;
use App\Models\Contact;
use App\Models\ContactList;
use App\Models\Suppression;
use App\Models\User;

class ContactImportService
{
    /**
     * Import contacts from a CSV file.
     *
     * @param User $user
     * @param string $csvFilePath
     * @param array $columnMapping ['email' => 'col_index_or_name', 'first_name' => ..., ...]
     * @param int|null $contactListId
     * @param string $duplicateMode 'skip' or 'update'
     * @return array Summary of import stats
     */
    public function importFromCsv(User $user, string $csvFilePath, array $columnMapping, ?int $contactListId = null, string $duplicateMode = 'skip', ?string $autoBatchName = null): array
    {
        if (!file_exists($csvFilePath) || !is_readable($csvFilePath)) {
            throw new \InvalidArgumentException("CSV file not found or not readable: {$csvFilePath}");
        }

        $list = $contactListId ? ContactList::where('user_id', $user->id)->find($contactListId) : null;
        $fallbackList = (!$list && !empty($autoBatchName))
            ? ContactList::firstOrCreate(['user_id' => $user->id, 'name' => $autoBatchName])
            : null;

        $handle = fopen($csvFilePath, 'r');
        $header = fgetcsv($handle);

        if ($header === false) {
            fclose($handle);
            return ['imported' => 0, 'duplicates' => 0, 'invalid' => 0, 'suppressed' => 0];
        }

        // Clean headers: trim and lowercase
        $headerMap = [];
        foreach ($header as $index => $colName) {
            $headerMap[strtolower(trim($colName))] = $index;
        }

        $stats = [
            'imported' => 0,
            'updated' => 0,
            'duplicates' => 0,
            'invalid' => 0,
            'suppressed' => 0,
        ];

        $mappedLowerNames = array_map(fn ($v) => strtolower(trim((string) $v)), array_values($columnMapping));

        while (($row = fgetcsv($handle)) !== false) {
            // Extract email
            $rawEmail = $this->getValueByMapping($row, $headerMap, $columnMapping['email'] ?? 'email');
            $normalizedEmail = strtolower(trim((string) $rawEmail));

            // Extract phone with intelligent aliases
            $phone = $this->getValueByMapping($row, $headerMap, $columnMapping['phone'] ?? 'phone', ['phone number', 'phone_number', 'telephone', 'mobile', 'cell', 'clinic phone', 'contact number']);

            // Validate email (Support Phone-Only cold calling leads)
            if (empty($normalizedEmail) || !filter_var($normalizedEmail, FILTER_VALIDATE_EMAIL)) {
                $phoneDigits = !empty($phone) ? preg_replace('/\D/', '', (string) $phone) : '';
                if (!empty($phoneDigits) && strlen($phoneDigits) >= 7) {
                    $normalizedEmail = "phone_{$phoneDigits}@coldlead.local";
                } else {
                    $stats['invalid']++;
                    continue;
                }
            }

            // Check suppression list
            if (Suppression::isSuppressed($user->id, $normalizedEmail)) {
                $stats['suppressed']++;
                continue;
            }

            // Extract other fields with intelligent aliases
            $firstName = $this->getValueByMapping($row, $headerMap, $columnMapping['first_name'] ?? 'first_name', ['first name', 'firstname', 'contact name', 'owner name', 'doctor name', 'name']);
            $lastName = $this->getValueByMapping($row, $headerMap, $columnMapping['last_name'] ?? 'last_name', ['last name', 'lastname', 'surname']);
            $company = $this->getValueByMapping($row, $headerMap, $columnMapping['company'] ?? 'company', ['business name', 'business_name', 'clinic name', 'company name', 'practice name']);
            $website = $this->getValueByMapping($row, $headerMap, $columnMapping['website'] ?? 'website', ['site', 'url', 'web url', 'website url']);
            $explicitTz = $this->getValueByMapping($row, $headerMap, 'timezone');

            // Sanitize field lengths to ensure strict SQL safety
            $firstName = $firstName ? mb_substr($firstName, 0, 190) : null;
            $lastName = $lastName ? mb_substr($lastName, 0, 190) : null;
            $company = $company ? mb_substr($company, 0, 190) : null;
            $phone = $phone ? mb_substr($phone, 0, 50) : null;
            $website = $website ? mb_substr($website, 0, 2048) : null;

            // Collect any unmapped columns into custom_variables
            $customVariables = [];
            foreach ($headerMap as $headerName => $colIndex) {
                if (!in_array($headerName, $mappedLowerNames, true) && !in_array($headerName, ['email', 'first_name', 'last_name', 'company', 'website', 'timezone'], true) && isset($row[$colIndex])) {
                    $val = trim((string) $row[$colIndex]);
                    if ($val !== '') {
                        $customVariables[$headerName] = mb_substr($val, 0, 500);
                    }
                }
            }

            $inferredTimezone = Contact::inferTimezone($explicitTz, $customVariables, $website, $phone);

            try {
                // Determine target list for this row: either chosen list, or auto-detected batch id list, or fallback file list
                $targetList = $list;
                if (!$targetList) {
                    $batchVal = $this->getValueByMapping($row, $headerMap, 'batch id', ['batch', 'batch_id', 'batch number', 'batchid']);
                    if (!empty($batchVal)) {
                        $targetList = ContactList::firstOrCreate([
                            'user_id' => $user->id,
                            'name' => "Batch {$batchVal} Leads",
                        ]);
                    } elseif ($fallbackList) {
                        $targetList = $fallbackList;
                    }
                }

                // Check duplicate
                $existing = Contact::where('user_id', $user->id)
                    ->where('email', $normalizedEmail)
                    ->first();

                if ($existing) {
                    if ($duplicateMode === 'update') {
                        $mergedCustom = array_merge($existing->custom_variables ?? [], $customVariables);
                        $existing->update([
                            'first_name' => $firstName ?: $existing->first_name,
                            'last_name' => $lastName ?: $existing->last_name,
                            'company' => $company ?: $existing->company,
                            'website' => $website ?: $existing->website,
                            'phone' => $phone ?: $existing->phone,
                            'timezone' => $inferredTimezone ?: $existing->timezone,
                            'custom_variables' => !empty($mergedCustom) ? $mergedCustom : null,
                        ]);
                        $stats['updated']++;
                    } else {
                        $stats['duplicates']++;
                    }

                    if ($targetList && !$targetList->contacts()->where('contact_id', $existing->id)->exists()) {
                        $targetList->contacts()->attach($existing->id);
                        $this->autoEnrollContact($targetList, $existing);
                    }
                    continue;
                }

                $contact = Contact::create([
                    'user_id' => $user->id,
                    'assigned_to' => !$user->isAdmin() ? $user->id : null,
                    'email' => $normalizedEmail,
                    'first_name' => $firstName ?: null,
                    'last_name' => $lastName ?: null,
                    'company' => $company ?: null,
                    'website' => $website ?: null,
                    'phone' => $phone ?: null,
                    'timezone' => $inferredTimezone,
                    'custom_variables' => !empty($customVariables) ? $customVariables : null,
                    'validation_status' => 'valid',
                    'lead_status' => 'new',
                ]);

                if ($targetList) {
                    $targetList->contacts()->attach($contact->id);
                    $this->autoEnrollContact($targetList, $contact);
                }

                $stats['imported']++;
            } catch (\Throwable $rowException) {
                \Log::warning("Row import failed: " . $rowException->getMessage());
                $stats['invalid']++;
            }
        }

        fclose($handle);
        return $stats;
    }

    /**
     * Import contacts from raw copy-pasted text.
     * Supports formats per line:
     *   - email@example.com
     *   - email@example.com, First Name, Company
     *   - email@example.com, First Name, Last Name, Company
     *   - Tab or comma or semicolon separated
     */
    public function importFromText(User $user, string $rawText, ?int $contactListId = null): array
    {
        $list = $contactListId ? ContactList::where('user_id', $user->id)->find($contactListId) : null;

        $lines = preg_split('/\r\n|\r|\n/', trim($rawText));
        $stats = [
            'imported' => 0,
            'duplicates' => 0,
            'invalid' => 0,
            'suppressed' => 0,
        ];

        foreach ($lines as $line) {
            $line = trim($line);
            if (empty($line)) continue;

            // Split by comma, tab, or semicolon
            $parts = preg_split('/[,;\t]/', $line);
            $rawEmail = trim($parts[0] ?? '');
            $normalizedEmail = strtolower($rawEmail);

            $phone = null;
            if (empty($normalizedEmail) || !filter_var($normalizedEmail, FILTER_VALIDATE_EMAIL)) {
                $digits = preg_replace('/\D/', '', $rawEmail);
                if (strlen($digits) >= 7) {
                    $phone = $rawEmail;
                    $normalizedEmail = "phone_{$digits}@coldlead.local";
                } else {
                    $stats['invalid']++;
                    continue;
                }
            }

            if (Suppression::isSuppressed($user->id, $normalizedEmail)) {
                $stats['suppressed']++;
                continue;
            }

            $existing = Contact::where('user_id', $user->id)
                ->where('email', $normalizedEmail)
                ->first();

            if ($existing) {
                if ($phone && empty($existing->phone)) {
                    $existing->update(['phone' => $phone]);
                }
                if ($list && !$list->contacts()->where('contact_id', $existing->id)->exists()) {
                    $list->contacts()->attach($existing->id);
                }
                $stats['duplicates']++;
                continue;
            }

            $firstName = isset($parts[1]) ? trim($parts[1]) : null;
            $company = null;
            $lastName = null;

            if (count($parts) >= 4) {
                $lastName = trim($parts[2]);
                $company = trim($parts[3]);
            } elseif (count($parts) === 3) {
                $company = trim($parts[2]);
            }

            $contact = Contact::create([
                'user_id' => $user->id,
                'assigned_to' => !$user->isAdmin() ? $user->id : null,
                'email' => $normalizedEmail,
                'first_name' => $firstName ?: null,
                'last_name' => $lastName ?: null,
                'company' => $company ?: null,
                'phone' => $phone ?: null,
                'timezone' => Contact::inferTimezone(null, [], null, $phone),
                'validation_status' => 'valid',
            ]);

            if ($list) {
                $list->contacts()->attach($contact->id);
                $this->autoEnrollContact($list, $contact);
            }

            $stats['imported']++;
        }

        return $stats;
    }

    protected function autoEnrollContact(ContactList $list, Contact $contact): void
    {
        if (!$contact->hasRealEmail()) {
            return;
        }

        $campaigns = Campaign::where('auto_enroll_list_id', $list->id)
            ->where('status', 'running')
            ->get();

        foreach ($campaigns as $campaign) {
            CampaignRecipient::firstOrCreate(
                ['campaign_id' => $campaign->id, 'contact_id' => $contact->id],
                ['status' => 'queued', 'current_step_number' => 1]
            );
        }
    }

    protected function getValueByMapping(array $row, array $headerMap, string|int $mapping, array $aliases = []): ?string
    {
        if (is_numeric($mapping)) {
            $val = $row[(int) $mapping] ?? null;
            return $val !== null ? trim($val) : null;
        }

        $mappedKey = strtolower(trim($mapping));
        if (isset($headerMap[$mappedKey])) {
            $index = $headerMap[$mappedKey];
            $val = $row[$index] ?? null;
            return $val !== null ? trim($val) : null;
        }

        // Try aliases
        foreach ($aliases as $alias) {
            $aliasKey = strtolower(trim($alias));
            if (isset($headerMap[$aliasKey])) {
                $index = $headerMap[$aliasKey];
                $val = $row[$index] ?? null;
                return $val !== null ? trim($val) : null;
            }
        }

        return null;
    }
}
