<?php

namespace App\Providers;

use App\Models\Manuscript;
use App\Models\Proposal;
use App\Models\ProposalAssessment;
use App\Models\ProposalDocument;
use App\Models\ProposalPitch;
use App\Models\SimilarityReport;
use App\Models\User;
use App\Policies\ManuscriptPolicy;
use App\Policies\ProposalAssessmentPolicy;
use App\Policies\ProposalDocumentPolicy;
use App\Policies\ProposalPitchPolicy;
use App\Policies\ProposalPolicy;
use App\Policies\SimilarityReportPolicy;
use App\Policies\UserPolicy;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        RateLimiter::for('viewer-pages', function (Request $request): Limit {
            $manuscript = $request->route('manuscript');
            $manuscriptId = $manuscript instanceof Manuscript ? $manuscript->id : 'unknown';

            return Limit::perMinute((int) config('capstonelens.viewer_page_rate_limit', 120))
                ->by(($request->user()?->id ?? $request->ip()).'|'.$manuscriptId);
        });

        Gate::policy(Manuscript::class, ManuscriptPolicy::class);
        Gate::policy(Proposal::class, ProposalPolicy::class);
        Gate::policy(ProposalAssessment::class, ProposalAssessmentPolicy::class);
        Gate::policy(ProposalDocument::class, ProposalDocumentPolicy::class);
        Gate::policy(ProposalPitch::class, ProposalPitchPolicy::class);
        Gate::policy(SimilarityReport::class, SimilarityReportPolicy::class);
        Gate::policy(User::class, UserPolicy::class);
    }
}
