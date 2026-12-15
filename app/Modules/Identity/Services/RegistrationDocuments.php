<?php

namespace App\Modules\Identity\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

final class RegistrationDocuments
{
    private const TYPES = [
        'company_logo' => 'Company Logo',
        'contact_id' => 'ID Document',
        'commercial_registration' => 'Commercial Registration',
        'tourism_license' => 'Tourism Licence',
        'tax_certificate' => 'Tax Certificate',
    ];

    private const FIELDS = [
        'company_logo' => 'company_logo',
        'contact_id_document' => 'contact_id',
        'commercial_registration' => 'commercial_registration',
        'tourism_license' => 'tourism_license',
        'tax_certificate' => 'tax_certificate',
    ];

    public const IMAGE_TYPES = ['image/jpeg', 'image/png', 'image/webp'];

    public static function rules(
    bool $withDocuments,
    bool $agency,
    bool $isPersonalAccount = false
): array {
    $documentsRequired = $withDocuments && !$isPersonalAccount;

    $required = $documentsRequired ? 'required' : 'nullable';

    $formats = 'mimetypes:application/pdf,image/jpeg,image/png';

    return [
        'company_logo' => [
            $required,
            'file',
            'mimetypes:image/jpeg,image/png,image/webp',
            'max:2048',
        ],

        'contact_id_document' => [
            $required,
            'file',
            $formats,
            'max:5120',
        ],

        'commercial_registration' => [
            $required,
            'file',
            $formats,
            'max:10240',
        ],

        'tourism_license' => [
            Rule::requiredIf($documentsRequired && $agency),
            Rule::prohibitedIf(!$agency && !$isPersonalAccount),
            'nullable',
            'file',
            $formats,
            'max:10240',
        ],

        'tax_certificate' => [
            $required,
            'file',
            $formats,
            'max:10240',
        ],
    ];
}

   public function missingFields(
    string $companyId,
    bool $agency,
    bool $isPersonalAccount = false
): array {
    if ($isPersonalAccount) {
        return [];
    }

    $availableTypes = $this->query($companyId)
        ->get()
        ->filter(fn ($file) => $this->available($file, $companyId))
        ->pluck('document_type')
        ->all();

    $missing = [];

    foreach (self::FIELDS as $field => $type) {
        if (
            ($agency || $type !== 'tourism_license')
            && !in_array($type, $availableTypes, true)
        ) {
            $missing[$field] = self::TYPES[$type];
        }
    }

    return $missing;
}

    /** Called inside the registration transaction. Keep attempted paths for rollback. */
    public function store(string $companyId, int $userId, array $data, array &$paths): void
    {
        $directory = "companies/{$companyId}/documents";
        foreach (self::FIELDS as $field => $type) {
            $file = $data[$field] ?? null;
            if ($file === null) {
                continue;
            }

            $id = (string) Str::uuid();
            $path = "{$directory}/{$id}";
            $paths[] = $path;

            try {
                $saved = Storage::disk('local')->putFileAs($directory, $file, $id, 'private');
            } catch (Throwable) {
                $saved = false;
            }
            if ($saved === false) {
                throw ValidationException::withMessages([$field => 'The file could not be saved. Please try again.']);
            }

            DB::table('rt_files')->insert([
                'id' => $id,
                'company_id' => $companyId,
                'uploaded_by' => $userId,
                'disk' => 'local',
                'path' => $path,
                'original_name' => Str::limit($file->getClientOriginalName(), 255, ''),
                'mime_type' => $file->getMimeType(),
                'byte_size' => $file->getSize(),
                'visibility' => 'private',
            ]);
            DB::table('rt_company_documents')->insert([
                'company_id' => $companyId,
                'file_id' => $id,
                'document_type' => $type,
            ]);
        }
    }

    public function discard(array $paths): void
    {
        foreach ($paths as $path) {
            try {
                $deleted = Storage::disk('local')->delete($path);
            } catch (Throwable) {
                $deleted = false;
            }
            if (!$deleted) {
                logger()->warning('Registration document rollback could not delete a file.');
            }
        }
    }

    public function query(string $companyId)
    {
        return DB::table('rt_company_documents as document')
            ->join('rt_files as file', 'file.id', '=', 'document.file_id')
            ->where('document.company_id', $companyId)
            ->select('document.id', 'document.document_type', 'file.company_id', 'file.disk',
                'file.path', 'file.original_name', 'file.mime_type', 'file.visibility');
    }

    public function forCompany(string $companyId): array
    {
        $order = array_flip(array_keys(self::TYPES));

        return $this->query($companyId)->orderBy('document.created_at')->orderBy('document.id')
            ->get()->sortBy(fn ($file) => $order[$file->document_type] ?? count($order))
            ->values()->map(fn ($file) => [
                'id' => $file->id,
                'label' => self::TYPES[$file->document_type] ?? 'Registration Document',
                'name' => $file->original_name,
                'available' => $this->available($file, $companyId),
                'image' => in_array($file->mime_type, self::IMAGE_TYPES, true),
                'pdf' => $file->mime_type === 'application/pdf',
            ])->all();
    }

    public function available(object $file, string $companyId): bool
    {
        if ($file->disk !== 'local' || $file->visibility !== 'private'
            || ($file->company_id !== null && $file->company_id !== $companyId)
            || !preg_match('~^companies/' . preg_quote($companyId, '~') . '/documents/[A-Za-z0-9._-]+$~D', $file->path)
            || in_array(basename($file->path), ['.', '..'], true)) {
            return false;
        }

        try {
            return Storage::disk('local')->fileExists($file->path);
        } catch (Throwable) {
            return false;
        }
    }
}
