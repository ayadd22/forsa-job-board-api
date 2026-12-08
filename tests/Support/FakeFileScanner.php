<?php

namespace Tests\Support;

use App\Contracts\FileScannerInterface;
use Illuminate\Http\UploadedFile;

class FakeFileScanner implements FileScannerInterface
{
    public function __construct(
        private bool $scanResult = true
    ) {}

    public function scan(UploadedFile $file): bool
    {
        return $this->scanResult;
    }
}
