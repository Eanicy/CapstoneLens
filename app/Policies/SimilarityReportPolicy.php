<?php

namespace App\Policies;

use App\Models\SimilarityReport;
use App\Models\User;

class SimilarityReportPolicy
{
    public function view(User $user, SimilarityReport $report): bool
    {
        return $user->hasPermission('user.manage')
            || $report->proposal->owner_id === $user->id
            || $report->proposal->reviewAssignments()->where('reviewer_id', $user->id)->exists();
    }

    public function export(User $user, SimilarityReport $report): bool
    {
        return $this->view($user, $report);
    }
}
