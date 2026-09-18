<?php

namespace App\Http\Controllers;

use App\Models\Proposal;
use App\Models\ProposalDocument;
use App\Models\ProposalPitch;
use App\Services\PrivateFileStorage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

class ProposalFileController extends Controller
{
    public function document(Request $request, Proposal $proposal, ProposalDocument $document): Response
    {
        abort_unless($document->proposal_id === $proposal->id, 404);
        $this->authorize('view', $document);

        return $this->privateFile($document->disk, $document->path, $document->mime_type);
    }

    public function pitch(Request $request, Proposal $proposal, ProposalPitch $pitch): Response
    {
        abort_unless($pitch->proposal_id === $proposal->id, 404);
        $this->authorize('view', $pitch);

        return $this->privateFile($pitch->disk, $pitch->path, $pitch->mime_type);
    }

    private function privateFile(string $disk, string $path, string $mimeType): Response
    {
        abort_unless(Storage::disk($disk)->exists($path), 404);

        if (app(PrivateFileStorage::class)->isLocalDisk($disk)) {
            $response = response()->file(Storage::disk($disk)->path($path), $this->headers($mimeType));
        } else {
            $response = response()->stream(function () use ($disk, $path): void {
                $stream = Storage::disk($disk)->readStream($path);
                if (! is_resource($stream)) {
                    return;
                }

                try {
                    fpassthru($stream);
                } finally {
                    fclose($stream);
                }
            }, 200, $this->headers($mimeType));
        }
        $response->setPrivate();
        $response->setMaxAge(0);
        $response->headers->addCacheControlDirective('no-store');

        return $response;
    }

    /** @return array<string, string> */
    private function headers(string $mimeType): array
    {
        return [
            'Content-Type' => $mimeType,
            'Content-Disposition' => 'inline',
            'X-Content-Type-Options' => 'nosniff',
        ];
    }
}
