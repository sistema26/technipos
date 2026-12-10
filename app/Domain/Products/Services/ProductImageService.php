<?php

namespace App\Domain\Products\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class ProductImageService
{
    public function upload(UploadedFile $file, int $businessId): string
    {
        $extension = strtolower($file->getClientOriginalExtension() ?: $file->guessExtension() ?: 'jpg');
        $relativePath = "products/{$businessId}/".Str::uuid()->toString().".{$extension}";

        $supabaseUrl = rtrim((string) env('SUPABASE_URL', ''), '/');
        $serviceKey = (string) env('SUPABASE_SERVICE_ROLE_KEY', '');
        $bucket = (string) env('SUPABASE_STORAGE_BUCKET', '');

        if ($supabaseUrl !== '' && $serviceKey !== '' && $bucket !== '') {
            try {
                $endpoint = "{$supabaseUrl}/storage/v1/object/{$bucket}/{$relativePath}";
                $response = Http::timeout(10)
                    ->withHeaders([
                        'Authorization' => "Bearer {$serviceKey}",
                        'apikey' => $serviceKey,
                        'x-upsert' => 'true',
                    ])
                    ->withBody($file->get(), $file->getMimeType() ?: 'application/octet-stream')
                    ->post($endpoint);

                if ($response->successful()) {
                    return "{$supabaseUrl}/storage/v1/object/public/{$bucket}/{$relativePath}";
                }
            } catch (Throwable) {
                // Fall back to local public disk if Supabase Storage is unreachable.
            }
        }

        Storage::disk('public')->putFileAs(
            "products/{$businessId}",
            $file,
            basename($relativePath)
        );

        return $relativePath;
    }

    public function resolveUrl(?string $imagePath): ?string
    {
        if ($imagePath === null || trim($imagePath) === '') {
            return null;
        }

        if (str_starts_with($imagePath, 'http://') || str_starts_with($imagePath, 'https://')) {
            return $imagePath;
        }

        if (str_starts_with($imagePath, '/storage/')) {
            return $imagePath;
        }

        return '/storage/'.ltrim($imagePath, '/');
    }

    public function delete(?string $imagePath): void
    {
        if ($imagePath === null || trim($imagePath) === '') {
            return;
        }

        if (str_starts_with($imagePath, 'http://') || str_starts_with($imagePath, 'https://')) {
            return;
        }

        $normalized = ltrim(Str::after($imagePath, '/storage/'), '/');
        if ($normalized !== '' && Storage::disk('public')->exists($normalized)) {
            Storage::disk('public')->delete($normalized);
        }
    }
}
