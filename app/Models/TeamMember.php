<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TeamMember extends Model
{
    protected $fillable = ['proposal_id', 'name', 'role'];

    public function proposal()
    {
        return $this->belongsTo(Proposal::class);
    }

    public function skills()
    {
        return $this->belongsToMany(Skill::class);
    }
}
