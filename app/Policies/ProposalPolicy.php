<?php

namespace App\Policies;

use App\Models\Proposal;
use App\Models\User;

class ProposalPolicy
{
    public function before(User $user): ?bool
    {
        return $user->hasPermission('user.manage') ? true : null;
    }

    public function viewAny(User $user): bool
    {
        return $user->hasPermission('proposal.view-own') || $user->hasPermission('proposal.view-assigned');
    }

    public function view(User $user, Proposal $proposal): bool
    {
        return $proposal->owner_id === $user->id
            || $proposal->reviewAssignments()->where('reviewer_id', $user->id)->exists();
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('proposal.create');
    }

    public function update(User $user, Proposal $proposal): bool
    {
        return $proposal->owner_id === $user->id && $proposal->status === Proposal::STATUS_DRAFT;
    }

    public function submit(User $user, Proposal $proposal): bool
    {
        return $proposal->owner_id === $user->id && in_array($proposal->status, [
            Proposal::STATUS_DRAFT,
            Proposal::STATUS_REVISION_REQUESTED,
        ], true);
    }
}
