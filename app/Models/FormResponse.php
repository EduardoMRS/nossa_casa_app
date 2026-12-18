<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

class FormResponse extends Model
{
    use HasUlids;

    protected $fillable = [
        'form_id',
        'user_id',
        'answers',
        'score',
        'max_score',
        'percentage',
        'passed',
        'grading_details',
    ];

    protected $casts = [
        'answers' => 'array',
        'score' => 'float',
        'max_score' => 'float',
        'percentage' => 'float',
        'passed' => 'boolean',
        'grading_details' => 'array',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function form()
    {
        return $this->belongsTo(Form::class);
    }
}
