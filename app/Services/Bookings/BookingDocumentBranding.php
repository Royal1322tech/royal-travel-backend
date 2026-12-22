<?php

namespace App\Services\Bookings;

use App\Modules\Identity\Services\RegistrationDocuments;
use Illuminate\Support\Facades\Storage;
use Throwable;

final class BookingDocumentBranding
{
    public function resolve(?string $bookingId): array
    {
        $company = BookingCompanyName::resolve($bookingId);
        $result = [
            'company_name' => $company['company_name'],
            'company_legal_name' => $company['company_legal_name'],
            'logo_data_uri' => null,
        ];
        if (!$company['company_id']) {
            return $result;
        }
        try {
            $documents = app(RegistrationDocuments::class);
            $file = $documents->query($company['company_id'])->where('document.document_type', 'company_logo')
                ->orderByDesc('document.created_at')->first();
            if (!$file || !$documents->available($file, $company['company_id'])) {
                return $result;
            }
            $disk = Storage::disk('local');
            if ($disk->size($file->path) > 2097152) {
                return $result;
            }
            $bytes = $disk->get($file->path);
            $info = @getimagesizefromstring($bytes);
            if (!$info || !in_array($info['mime'], ['image/png', 'image/jpeg', 'image/webp'], true)
                || $info[0] < 1 || $info[1] < 1 || $info[0] * $info[1] > 16000000) {
                return $result;
            }
            if ($info['mime'] !== 'image/jpeg' && !function_exists('imagecreatefrompng')) {
                return $result;
            }
            // Dompdf receives only validated raster bytes. Remote fetching and scripts are disabled.
            $result['logo_data_uri'] = 'data:' . $info['mime'] . ';base64,' . base64_encode($bytes);
        } catch (Throwable) {
            // Branding must never block a booking document or expose a storage path.
        }
        return $result;
    }
}
