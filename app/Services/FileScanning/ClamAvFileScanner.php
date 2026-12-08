<?php

namespace App\Services\FileScanning;

use App\Contracts\FileScannerInterface;
use Illuminate\Http\UploadedFile;
use RuntimeException;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

class ClamAvFileScanner implements FileScannerInterface
{
    public function scan(UploadedFile $file): bool
    {
        $binary = (new ExecutableFinder())->find('clamscan');

        if (! $binary) {
            throw new RuntimeException(
                'ClamAV scanner is not installed or not available in PATH.'
            );
        }

        $process = new Process([
            $binary,
            '--no-summary',
            $file->getRealPath(),
        ]);

        $process->setTimeout(30);
        $process->run();

        if ($process->getExitCode() === 0) {
            return true;
        }

        if ($process->getExitCode() === 1) {
            return false;
        }

        throw new RuntimeException(
            'ClamAV scanning failed: ' . $process->getErrorOutput()
        );
    }
}
