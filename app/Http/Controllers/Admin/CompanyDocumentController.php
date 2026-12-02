<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Models\Company;
use App\Modules\Identity\Services\RegistrationDocuments;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

final class CompanyDocumentController extends Controller
{
    public function __invoke(Request $request, Company $company, string $document, RegistrationDocuments $documents): StreamedResponse
    {
        $file = $documents->query($company->id)->where('document.id', $document)->first();
        abort_unless($file && $documents->available($file, $company->id), 404, 'File unavailable.');

        try {
            $stream = Storage::disk('local')->readStream($file->path);
        } catch (Throwable) {
            $stream = null;
        }
        abort_unless(is_resource($stream), 404, 'File unavailable.');

        $safeTypes = [...RegistrationDocuments::IMAGE_TYPES, 'application/pdf'];
        $type = in_array($file->mime_type, $safeTypes, true) ? $file->mime_type : 'application/octet-stream';
        $name = preg_replace('~[\x00-\x1F\x7F/\\\\]~u', '_', $file->original_name) ?: 'document';
        $disposition = $request->boolean('download') || $type === 'application/octet-stream' ? 'attachment' : 'inline';

        return response()->stream(static function () use ($stream): void {
            try {
                fpassthru($stream);
            } finally {
                fclose($stream);
            }
        }, 200, [
            'Content-Type' => $type,
            'Content-Disposition' => HeaderUtils::makeDisposition($disposition, $name, 'document'),
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "sandbox; default-src 'none'",
        ]);
    }
}
