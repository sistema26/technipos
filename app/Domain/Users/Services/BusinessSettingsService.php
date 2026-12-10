<?php

namespace App\Domain\Users\Services;

use App\Models\Business;
use App\Models\User;
use App\Support\AuditLogger;
use App\Support\Money;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class BusinessSettingsService
{
    /**
     * Update business identity, currency, tax, inventory policy, operational settings, and optional logo.
     *
     * @param  array<string, mixed>  $data
     */
    public function updateBusiness(
        Business $business,
        array $data,
        ?UploadedFile $logo,
        User $actor
    ): Business {
        return DB::transaction(function () use ($business, $data, $logo, $actor): Business {
            $oldSnapshot = $this->snapshot($business);

            $currentSettings = is_array($business->settings) ? $business->settings : [];
            $incomingSettings = is_array($data['settings'] ?? null) ? $data['settings'] : [];
            $mergedSettings = array_merge($currentSettings, $incomingSettings);

            $logoPath = $business->logo_path;

            if (! empty($data['remove_logo']) && $logoPath !== null) {
                $this->deleteLogoIfExists($logoPath);
                $logoPath = null;
            }

            if ($logo !== null) {
                if ($logoPath !== null) {
                    $this->deleteLogoIfExists($logoPath);
                }

                $stored = Storage::disk('public')->putFile('logos', $logo);
                if (is_string($stored) && $stored !== '') {
                    $logoPath = $stored;
                }
            }

            $business->fill([
                'name' => trim((string) $data['name']),
                'legal_name' => $this->nullableTrim($data['legal_name'] ?? null),
                'tax_id' => $this->nullableTrim($data['tax_id'] ?? null),
                'currency_code' => strtoupper(trim((string) $data['currency_code'])),
                'currency_symbol' => trim((string) $data['currency_symbol']),
                'secondary_currency_code' => $this->nullableUpper($data['secondary_currency_code'] ?? null),
                'exchange_rate' => Money::normalize((string) $data['exchange_rate'], 4),
                'tax_rate' => Money::normalize((string) ($data['tax_rate'] ?? '0'), 2),
                'allow_negative_stock' => (bool) ($data['allow_negative_stock'] ?? false),
                'logo_path' => $logoPath,
                'settings' => $mergedSettings,
            ]);

            $business->save();

            $newSnapshot = $this->snapshot($business);

            AuditLogger::record(
                action: 'business.updated',
                subject: $business,
                old: $oldSnapshot,
                new: $newSnapshot,
                user: $actor,
            );

            return $business->refresh();
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(Business $business): array
    {
        return [
            'name' => $business->name,
            'legal_name' => $business->legal_name,
            'tax_id' => $business->tax_id,
            'currency_code' => $business->currency_code,
            'currency_symbol' => $business->currency_symbol,
            'secondary_currency_code' => $business->secondary_currency_code,
            'exchange_rate' => (string) $business->exchange_rate,
            'tax_rate' => (string) $business->tax_rate,
            'allow_negative_stock' => (bool) $business->allow_negative_stock,
            'logo_path' => $business->logo_path,
            'settings' => $business->settings ?? [],
        ];
    }

    private function deleteLogoIfExists(string $logoPath): void
    {
        $normalized = ltrim(str_replace('/storage/', '', $logoPath), '/');
        if ($normalized !== '' && Storage::disk('public')->exists($normalized)) {
            Storage::disk('public')->delete($normalized);
        }
    }

    private function nullableTrim(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }

    private function nullableUpper(mixed $value): ?string
    {
        $trimmed = $this->nullableTrim($value);

        return $trimmed === null ? null : strtoupper($trimmed);
    }
}
