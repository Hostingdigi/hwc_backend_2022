<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PunchoutOrder extends Model
{
    use HasFactory;
    protected $fillable = ['punchout_id','product_id','variant','quantity','amount','status'];
}
