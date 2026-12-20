<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Subscriber extends Model
{
    use HasFactory;
    public $table = 'subscriber';

    // Without this, Subscriber::create() in HomeController::newslettersubscribe threw a MassAssignmentException
    protected $fillable = ['name', 'email', 'ContactNo', 'status'];
}
