<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProposalPitch extends Model
{
    protected $fillable = [
        'proposal_id', 'disk', 'path', 'original_filename', 'mime_type', 'file_size',
        'duration_seconds', 'detected_language', 'transcript', 'english_transcript',
    ];

    public function proposal()
    {
        return $this->belongsTo(Proposal::class);
    }
}
