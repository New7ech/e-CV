<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ClientExperience extends Model
{
    protected $fillable = ['poste', 'entreprise', 'periode', 'description', 'position'];

    public function client()
    {
        return $this->belongsTo(Client::class);
    }
}
