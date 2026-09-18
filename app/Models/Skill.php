<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Skill extends Model
{
    protected $fillable = ['name'];

    public function teamMembers()
    {
        return $this->belongsToMany(TeamMember::class);
    }
}
