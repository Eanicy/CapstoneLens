<?php

namespace App\Policies;

use App\Models\ProposalDocument;
use App\Models\User;

class ProposalDocumentPolicy
{
    public function view(User $user, ProposalDocument $document): bool
    {
        return $user->hasPermission('user.manage')
            || $document->proposal->owner_id === $user->id
            || $document->proposal->reviewAssignments()->where('reviewer_id', $user->id)->exists();
    }
}
