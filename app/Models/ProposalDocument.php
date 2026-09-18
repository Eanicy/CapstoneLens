<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProposalDocument extends Model
{
    protected $fillable = [
        'proposal_id', 'submission_batch', 'is_primary', 'disk', 'path',
        'original_filename', 'mime_type', 'file_size',
    ];

    protected function casts(): array
    {
        return [
            'is_primary' => 'boolean',
        ];
    }

    public function proposal()
    {
        return $this->belongsTo(Proposal::class);
    }
}
