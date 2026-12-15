<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ClientSkill extends Model
{
    protected $fillable = ['nom', 'niveau', 'position'];

    public function client()
    {
        return $this->belongsTo(Client::class);
    }
}
