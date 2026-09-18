<?php

namespace App\Services;

use Illuminate\Support\Facades\Process;
use RuntimeException;
use Symfony\Component\Process\ExecutableFinder;

class PitchProcessor
{
    public function duration(string $path): ?int
    {
        $ffmpeg = $this->ffmpegBinary();
        if ($ffmpeg === null) {
            return null;
        }

        $result = Process::timeout(30)->run([$ffmpeg, '-hide_banner', '-i', $path]);
        $output = $result->errorOutput().'\n'.$result->output();
        if (preg_match('/Duration:\s+(\d+):(\d+):(\d+(?:\.\d+)?)/', $output, $matches) !== 1) {
            return null;
        }

        return (int) ceil(((int) $matches[1] * 3600) + ((int) $matches[2] * 60) + (float) $matches[3]);
    }

    public function transcribe(string $path): ?array
    {
        if (! config('services.pitch.transcription_enabled')) {
            return null;
        }

        $python = config('services.similarity.python', 'python');
        $environment = getenv();
        $environment = is_array($environment) ? $environment : [];
        $environment['PITCH_MODEL'] = config('services.pitch.model');
        $environment['FFMPEG_BINARY'] = $this->ffmpegBinary() ?? '';

        $result = Process::path(base_path())
            ->timeout((int) config('services.pitch.timeout', 600))
            ->env($environment)
            ->run([$python, base_path('scripts/pitch.py'), $path]);

        if ($result->failed()) {
            report(new RuntimeException(trim($result->errorOutput() ?: $result->output())));

            return null;
        }

        $transcript = json_decode($result->output(), true);

        return is_array($transcript) ? $transcript : null;
    }

    private function ffmpegBinary(): ?string
    {
        $configured = config('services.pitch.ffmpeg');
        if (is_string($configured) && $configured !== '' && is_file($configured)) {
            return $configured;
        }

        $pathBinary = (new ExecutableFinder)->find('ffmpeg');

        return is_string($pathBinary) ? $pathBinary : null;
    }
}
