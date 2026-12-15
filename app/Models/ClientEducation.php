<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ClientEducation extends Model
{
    protected $table = 'client_educations';

    protected $fillable = ['diplome', 'etablissement', 'dates', 'position'];

    public function client()
    {
        return $this->belongsTo(Client::class);
    }
}
