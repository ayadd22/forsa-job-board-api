<?php

namespace App\Services\Files;

use App\Contracts\FileScannerInterface;
use App\Models\Application;
use App\Models\Attachment;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Illuminate\Support\Str;

class FileUploadService
{
    public function __construct(
        private FileScannerInterface $scanner
    ) {}

    public function upload(
        UploadedFile $file,
        Application $application,
        User $uploader
    ): Attachment {
        if ($file->getSize() > 5 * 1024 * 1024) {
            throw ValidationException::withMessages([
                'cv' => ['The CV file must not exceed 5 MB.'],
            ]);
        }

        if (
            strtolower($file->getClientOriginalExtension()) !== 'pdf' ||
            $file->getMimeType() !== 'application/pdf' ||
            ! str_starts_with(
                file_get_contents($file->getRealPath()),
                '%PDF-'
            )
        ) {
            throw ValidationException::withMessages([
                'cv' => ['Only valid PDF files are allowed.'],
            ]);
        }

        if (! $this->scanner->scan($file)) {
            throw ValidationException::withMessages([
                'cv' => ['The uploaded file failed the security scan.'],
            ]);
        }

        $filename = Str::uuid()->toString() . '.pdf';

        $path = $file->storeAs(
            "cvs/{$application->id}",
            $filename,
            'private'
        );

        if (! $path) {
            throw new RuntimeException('Failed to store the CV file.');
        }

        return $application->attachments()->create([
            'uploaded_by' => $uploader->id,
            'collection' => 'cv',
            'disk' => 'private',
            'path' => $path,
            'original_name' => $file->getClientOriginalName(),
            'mime_type' => 'application/pdf',
            'size' => $file->getSize(),
        ]);
    }
}
