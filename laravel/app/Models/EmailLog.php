<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EmailLog extends Model
{
    protected $table = 'email_logs';

    protected $guarded = [];       // all columns may be filled; input is always checked in the controllers

    public $timestamps = false;    // created_at is set by the database
}
