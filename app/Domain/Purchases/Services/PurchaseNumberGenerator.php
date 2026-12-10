<?php

namespace App\Domain\Purchases\Services;

use App\Models\Branch;
use App\Models\Purchase;

final class PurchaseNumberGenerator
{
    /**
     * Generate a unique sequential purchase number per business (e.g. CMP-001-000003).
     * Must be invoked inside an active DB transaction.
     */
    public function generate(int $businessId, int $branchId): string
    {
        $branch = Branch::query()
            ->whereKey($branchId)
            ->where('business_id', $businessId)
            ->first();

        $branchSegment = $this->resolveBranchSegment($branch, $branchId);
        $prefix = "CMP-{$branchSegment}-";

        $existingNumbers = Purchase::query()
            ->where('business_id', $businessId)
            ->where('purchase_number', 'like', $prefix.'%')
            ->lockForUpdate()
            ->pluck('purchase_number');

        $maxSequence = 0;
        foreach ($existingNumbers as $number) {
            $suffix = substr((string) $number, strlen($prefix));
            if (ctype_digit($suffix)) {
                $seq = (int) $suffix;
                if ($seq > $maxSequence) {
                    $maxSequence = $seq;
                }
            }
        }

        $next = $maxSequence + 1;
        do {
            $candidate = $prefix.str_pad((string) $next, 6, '0', STR_PAD_LEFT);
            $exists = Purchase::query()
                ->where('business_id', $businessId)
                ->where('purchase_number', $candidate)
                ->exists();
            if (! $exists) {
                return $candidate;
            }
            $next++;
        } while (true);
    }

    private function resolveBranchSegment(?Branch $branch, int $branchId): string
    {
        $code = $branch?->code;
        if (is_string($code) && preg_match('/(\d+)\s*$/', $code, $matches) === 1) {
            return str_pad($matches[1], 3, '0', STR_PAD_LEFT);
        }

        return str_pad((string) $branchId, 3, '0', STR_PAD_LEFT);
    }
}
