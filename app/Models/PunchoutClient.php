<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PunchoutClient extends Model
{
    protected $table = 'punchout_clients';

    protected $fillable = [
        'name',
        'credential_domain',
        'identity',
        'shared_secret',
        'user_agent',
        'status',
    ];

    protected $hidden = ['shared_secret'];

    public function sessions()
    {
        return $this->hasMany(PunchoutSession::class, 'punchout_client_id');
    }
}
