<?php

namespace App\Http\Controllers;

use App\Models\Manuscript;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class ManuscriptController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorize('viewAny', Manuscript::class);

        $search = $request->string('search')->trim()->toString();
        $keyword = $request->string('keyword')->trim()->toString();
        $year = $request->integer('year') ?: null;

        $manuscripts = Manuscript::query()
            ->where('workflow_status', Manuscript::STATUS_PUBLISHED)
            ->when($search !== '', fn ($query) => $this->applySearch($query, $search))
            ->when($keyword !== '', fn ($query) => $this->applyKeywordFilter($query, $keyword))
            ->when($year !== null, fn ($query) => $query->where('published_year', $year))
            ->latest('imported_at')
            ->latest()
            ->paginate(12)
            ->withQueryString();

        $publicationYears = Manuscript::query()
            ->where('workflow_status', Manuscript::STATUS_PUBLISHED)
            ->whereNotNull('published_year')
            ->distinct()
            ->orderByDesc('published_year')
            ->pluck('published_year');

        return view('repository.index', [
            'manuscripts' => $manuscripts,
            'search' => $search,
            'keyword' => $keyword,
            'year' => $year,
            'publicationYears' => $publicationYears,
        ]);
    }

    private function applySearch($query, string $search): void
    {
        $needle = '%'.mb_strtolower($search).'%';

        $query->where(function ($query) use ($needle): void {
            $query->whereRaw('LOWER(title) LIKE ?', [$needle])
                ->orWhereRaw('LOWER(COALESCE(authors, \'\')) LIKE ?', [$needle])
                ->orWhereRaw('LOWER(COALESCE(abstract, \'\')) LIKE ?', [$needle])
                ->orWhereRaw('LOWER(COALESCE(keywords, \'\')) LIKE ?', [$needle])
                ->orWhereRaw('LOWER(source_filename) LIKE ?', [$needle])
                ->orWhereRaw('LOWER(COALESCE(arxiv_id, \'\')) LIKE ?', [$needle]);
        });
    }

    private function applyKeywordFilter($query, string $keyword): void
    {
        $query->whereRaw('LOWER(COALESCE(keywords, \'\')) LIKE ?', ['%'.mb_strtolower($keyword).'%']);
    }

    public function show(Manuscript $manuscript): View
    {
        $this->authorize('view', $manuscript);

        return view('repository.show', [
            'manuscript' => $manuscript,
        ]);
    }
}
