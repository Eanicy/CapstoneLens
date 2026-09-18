<?php

namespace App\Policies;

use App\Models\ProposalAssessment;
use App\Models\User;

class ProposalAssessmentPolicy
{
    public function view(User $user, ProposalAssessment $assessment): bool
    {
        return $user->hasPermission('user.manage')
            || $assessment->proposal->owner_id === $user->id
            || $assessment->proposal->reviewAssignments()->where('reviewer_id', $user->id)->exists();
    }
}
