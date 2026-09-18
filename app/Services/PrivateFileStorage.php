<?php

namespace App\Services;

use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class PrivateFileStorage
{
    public function disk(): string
    {
        return (string) config('capstonelens.private_disk', 'local');
    }

    /**
     * @return array{disk: string, path: string}
     */
    public function store(UploadedFile $file, string $directory): array
    {
        $disk = $this->disk();
        $path = $file->store($directory, $disk);

        if (! is_string($path)) {
            throw new RuntimeException('The uploaded file could not be stored.');
        }

        return compact('disk', 'path');
    }

    /**
     * Move a short-lived local staging upload to the configured private disk.
     */
    public function moveFromStaging(string $path, string $destination): string
    {
        $targetDisk = $this->disk();
        $staging = Storage::disk('local');

        if ($targetDisk === 'local') {
            $staging->move($path, $destination);

            return $destination;
        }

        $stream = $staging->readStream($path);
        if (! is_resource($stream)) {
            throw new RuntimeException('The staged upload could not be read.');
        }

        try {
            if (! Storage::disk($targetDisk)->writeStream($destination, $stream)) {
                throw new RuntimeException('The staged upload could not be moved to private storage.');
            }
        } finally {
            fclose($stream);
        }

        $staging->delete($path);

        return $destination;
    }

    /**
     * Provide an absolute temporary local path for processors such as Poppler,
     * FFmpeg, and the local Python similarity runner. Remote copies are
     * deleted immediately after the callback returns or throws.
     *
     * @template T
     *
     * @param  Closure(string): T  $callback
     * @return T
     */
    public function withLocalPath(string $disk, string $path, Closure $callback): mixed
    {
        if ($this->isLocalDisk($disk)) {
            return $callback(Storage::disk($disk)->path($path));
        }

        $temporaryPath = 'processing/'.Str::uuid().'/'.basename($path);
        $source = Storage::disk($disk)->readStream($path);
        if (! is_resource($source)) {
            throw new RuntimeException('The private file could not be read for local processing.');
        }

        try {
            if (! Storage::disk('local')->writeStream($temporaryPath, $source)) {
                throw new RuntimeException('The private file could not be prepared for local processing.');
            }
        } finally {
            fclose($source);
        }

        try {
            return $callback(Storage::disk('local')->path($temporaryPath));
        } finally {
            Storage::disk('local')->delete($temporaryPath);
        }
    }

    public function isLocalDisk(string $disk): bool
    {
        return config("filesystems.disks.{$disk}.driver") === 'local';
    }
}
