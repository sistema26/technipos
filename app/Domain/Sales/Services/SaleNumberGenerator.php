<?php

namespace App\Domain\Sales\Services;

use App\Models\Branch;
use App\Models\Business;
use App\Models\Sale;

final class SaleNumberGenerator
{
    /**
     * Generate a unique sequential sale number such as VTA-001-000007 inside an active transaction.
     */
    public function generate(Business $business, Branch $branch): string
    {
        $branchSegment = $this->extractBranchSegment($branch);
        $prefix = "VTA-{$branchSegment}-";

        $lastNumber = Sale::query()
            ->where('business_id', $business->id)
            ->where('sale_number', 'like', $prefix.'%')
            ->orderByDesc('sale_number')
            ->lockForUpdate()
            ->value('sale_number');

        $nextSequence = 1;
        if (is_string($lastNumber) && str_starts_with($lastNumber, $prefix)) {
            $suffix = substr($lastNumber, strlen($prefix));
            if (ctype_digit($suffix)) {
                $nextSequence = ((int) $suffix) + 1;
            }
        }

        while (true) {
            $candidate = $prefix.str_pad((string) $nextSequence, 6, '0', STR_PAD_LEFT);
            $exists = Sale::query()
                ->where('business_id', $business->id)
                ->where('sale_number', $candidate)
                ->exists();

            if (! $exists) {
                return $candidate;
            }

            $nextSequence++;
        }
    }

    private function extractBranchSegment(Branch $branch): string
    {
        $code = trim((string) ($branch->code ?? ''));
        if ($code !== '' && preg_match('/(\d+)$/', $code, $matches) === 1) {
            return str_pad($matches[1], 3, '0', STR_PAD_LEFT);
        }

        return str_pad((string) $branch->id, 3, '0', STR_PAD_LEFT);
    }
}
