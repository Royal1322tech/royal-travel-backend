<?php

namespace App\Services\Bookings;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class SupportTicketAttachment
{
    public const RULES = 'nullable|file|max:5120|mimetypes:image/jpeg,image/png,image/webp,application/pdf';

    private const EXTENSIONS = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'application/pdf' => 'pdf',
    ];

    public static function readUpload(UploadedFile $file): array
    {
        $bytes = $file->get();
        $mime = $file->getMimeType();
        $valid = false;
        if (is_string($bytes) && isset(self::EXTENSIONS[$mime])) {
            if ($mime === 'application/pdf') {
                $valid = self::hasPdfStructure($bytes);
            } else {
                $image = @getimagesizefromstring($bytes);
                $valid = ($image['mime'] ?? null) === $mime && $image[0] > 0 && $image[1] > 0;
            }
        }
        if (! $valid) {
            throw ValidationException::withMessages(['attachment' => 'Upload a valid JPEG, PNG, WebP or PDF file.']);
        }

        return [$bytes, ['mime_type' => $mime, 'size_bytes' => strlen($bytes), 'filename' => 'ticket-attachment.'.self::EXTENSIONS[$mime]]];
    }

    private static function hasPdfStructure(string $bytes): bool
    {
        if (! preg_match('/\A%PDF-\d\.\d[\r\n]/', $bytes)
            || ! preg_match('/startxref\s+(\d+)\s+%%EOF\s*\z/', $bytes, $xref)) {
            return false;
        }

        // PDFs can use a classic cross-reference table or a cross-reference stream object.
        return preg_match('/\A(?:xref\b|\d+\s+\d+\s+obj\b)/', substr($bytes, (int) $xref[1], 64)) === 1;
    }

    public static function path(string $id, array $metadata): string
    {
        return 'support-tickets/'.$id.'.'.self::EXTENSIONS[$metadata['mime_type']];
    }

    public static function response(object $ticket, bool $download): StreamedResponse
    {
        abort_unless($ticket->attachment, 404);
        $metadata = json_decode($ticket->attachment, true, flags: JSON_THROW_ON_ERROR);
        $disk = Storage::disk('local');
        $path = self::path($ticket->id, $metadata);
        abort_unless($disk->exists($path), 404);

        return $disk->response($path, $metadata['filename'], [
            'Content-Type' => $metadata['mime_type'],
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ], $download || $metadata['mime_type'] === 'application/pdf' ? 'attachment' : 'inline');
    }
}
