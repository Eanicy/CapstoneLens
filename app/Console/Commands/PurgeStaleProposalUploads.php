<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class PurgeStaleProposalUploads extends Command
{
    protected $signature = 'files:purge-stale-uploads
                            {--hours= : Age threshold in hours; defaults to CAPSTONELENS_STAGED_UPLOAD_RETENTION_HOURS.}
                            {--force : Delete eligible files. Without this flag the command is a dry run.}';

    protected $description = 'List or remove expired local similarity-upload staging files.';

    public function handle(): int
    {
        $hours = $this->option('hours');
        $hours = is_numeric($hours)
            ? max(0, (int) $hours)
            : (int) config('capstonelens.staged_upload_retention_hours', 24);
        $cutoff = now()->subHours($hours)->getTimestamp();
        $staging = Storage::disk('local');
        $files = collect($staging->files('similarity-uploads'))
            ->filter(fn (string $path): bool => $staging->lastModified($path) <= $cutoff)
            ->values();

        if ($files->isEmpty()) {
            $this->info('No expired similarity staging uploads were found.');

            return self::SUCCESS;
        }

        $this->table(['Eligible staging upload'], $files->map(fn (string $path): array => [$path])->all());

        if (! $this->option('force')) {
            $this->warn('Dry run only. Re-run with --force to delete these files.');

            return self::SUCCESS;
        }

        $staging->delete($files->all());
        $this->info("Deleted {$files->count()} expired similarity staging upload(s).");

        return self::SUCCESS;
    }
}
