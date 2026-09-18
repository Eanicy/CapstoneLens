<?php

namespace App\Http\Controllers;

use App\Models\Manuscript;
use App\Services\AuditLogger;
use App\Support\PdfPageRenderer;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

class ManuscriptViewerController extends Controller
{
    public function show(Request $request, Manuscript $manuscript, PdfPageRenderer $renderer, AuditLogger $audit): View
    {
        $this->authorize('view', $manuscript);

        $pageCount = $renderer->pageCount($manuscript);
        $page = max(1, $request->integer('page', 1));

        if ($pageCount !== null) {
            $page = min($page, $pageCount);
        }

        $audit->record($request, 'manuscript.viewer_opened', $manuscript, [
            'page_count' => $pageCount,
        ]);

        return view('repository.viewer', [
            'manuscript' => $manuscript,
            'page' => $page,
            'pageCount' => $pageCount,
            'backUrl' => ! $manuscript->isPublished() && $request->user()?->hasPermission('manuscript.finalize')
                ? route('repository.intake.show', $manuscript)
                : route('repository.show', $manuscript),
            'backLabel' => ! $manuscript->isPublished() && $request->user()?->hasPermission('manuscript.finalize')
                ? 'Back to intake review'
                : 'Back to details',
            'pageUrl' => fn (int $viewerPage): string => $this->signedPageUrl($request, $manuscript, $viewerPage),
        ]);
    }

    public function page(Request $request, Manuscript $manuscript, int $page, PdfPageRenderer $renderer): Response
    {
        $this->authorize('view', $manuscript);
        abort_unless((string) $request->query('viewer') === (string) $request->user()?->getAuthIdentifier(), 403);
        abort_unless(hash_equals($this->sessionBinding($request), (string) $request->query('session')), 403);

        abort_if($page < 1, 404);

        try {
            $pagePath = $renderer->render($manuscript, $page);
        } catch (RuntimeException) {
            abort(404);
        }

        $response = response($this->watermarkedPage($pagePath, $this->watermark($request)), 200, [
            'Content-Type' => 'image/svg+xml; charset=UTF-8',
            'Content-Disposition' => 'inline; filename="manuscript-page-preview.svg"',
            'Pragma' => 'no-cache',
            'Expires' => '0',
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'SAMEORIGIN',
            'Content-Security-Policy' => "default-src 'none'; base-uri 'none'; form-action 'none'; frame-ancestors 'self'; img-src data:; style-src 'unsafe-inline'",
        ]);
        $response->setPrivate();
        $response->setMaxAge(0);
        $response->headers->addCacheControlDirective('no-store');
        $response->headers->addCacheControlDirective('no-cache');
        $response->headers->addCacheControlDirective('must-revalidate');

        return $response;
    }

    private function signedPageUrl(Request $request, Manuscript $manuscript, int $page): string
    {
        return URL::temporarySignedRoute(
            'repository.viewer.page',
            now()->addMinutes((int) config('capstonelens.viewer_signed_url_minutes', 10)),
            [
                'manuscript' => $manuscript,
                'page' => $page,
                'viewer' => $request->user()?->getAuthIdentifier(),
                'session' => $this->sessionBinding($request),
            ],
        );
    }

    private function sessionBinding(Request $request): string
    {
        $binding = $request->session()->get('manuscript_viewer_binding');

        if (! is_string($binding) || $binding === '') {
            $binding = Str::random(40);
            $request->session()->put('manuscript_viewer_binding', $binding);
        }

        return hash_hmac('sha256', $binding, (string) config('app.key'));
    }

    private function watermark(Request $request): string
    {
        $user = $request->user();

        return trim(implode(' · ', array_filter([
            $user?->name,
            $user?->email,
            now()->format('Y-m-d H:i:s T'),
        ])));
    }

    private function watermarkedPage(string $pagePath, string $watermark): string
    {
        $imagePath = Storage::disk('local')->path($pagePath);
        $dimensions = File::exists($imagePath) ? getimagesize($imagePath) : false;
        $width = is_array($dimensions) ? $dimensions[0] : 1440;
        $height = is_array($dimensions) ? $dimensions[1] : 1865;
        $image = base64_encode(File::get($imagePath));
        $label = htmlspecialchars($watermark, ENT_QUOTES | ENT_XML1, 'UTF-8');
        $positions = [
            [$width * 0.12, $height * 0.28],
            [$width * 0.12, $height * 0.54],
            [$width * 0.12, $height * 0.80],
        ];
        $labels = collect($positions)
            ->map(fn (array $position): string => sprintf(
                '<text x="%.0f" y="%.0f">%s</text>',
                $position[0],
                $position[1],
                $label,
            ))
            ->implode('');

        return <<<SVG
            <svg xmlns="http://www.w3.org/2000/svg" width="{$width}" height="{$height}" viewBox="0 0 {$width} {$height}" role="img" aria-label="Watermarked manuscript page preview">
                <image width="{$width}" height="{$height}" href="data:image/png;base64,{$image}" />
                <g transform="rotate(-28 {$width} {$height})" fill="#ffffff" fill-opacity="0.54" stroke="#111827" stroke-opacity="0.42" stroke-width="2" font-family="Arial, sans-serif" font-size="24" font-weight="700">{$labels}</g>
            </svg>
            SVG;
    }
}
