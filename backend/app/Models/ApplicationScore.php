<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ApplicationScore extends Model
{
    protected $fillable = ['job_application_id', 'job_criterion_id', 'evaluator_id', 'score', 'comment'];
}
