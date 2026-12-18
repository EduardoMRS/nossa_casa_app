<?php

namespace App\Models;

use App\Enums\FormKind;
use App\Traits\HasTranslations;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Form extends Model
{
    use HasTranslations, HasUlids;

    protected $fillable = [
        'title',
        'description',
        'schema',
        'church_id',
        'kind',
        'passing_score',
        'show_correct_answers',
        'classroom_id',
    ];

    protected $attributes = [
        'kind' => FormKind::FORM->value,
        'show_correct_answers' => true,
    ];

    protected $casts = [
        'schema' => 'array',
        'kind' => FormKind::class,
        'passing_score' => 'integer',
        'show_correct_answers' => 'boolean',
    ];

    protected $appends = [
        'translations',
    ];

    protected $table = 'forms';

    public function events()
    {
        return $this->morphedByMany(Event::class, 'formable', 'form_relations');
    }

    public function posts()
    {
        return $this->morphedByMany(Post::class, 'formable', 'form_relations');
    }

    public function responses()
    {
        return $this->hasMany(FormResponse::class);
    }

    public function categories()
    {
        return $this->morphToMany(Category::class, 'categorizable');
    }

    public function getCategoryAttribute()
    {
        return implode(', ', $this->categories()->pluck('name')->toArray());
    }

    /** @return BelongsTo<Classroom, $this> */
    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class);
    }

    public function isQuiz(): bool
    {
        return $this->kind === FormKind::QUIZ || $this->kind === FormKind::QUIZ->value;
    }

    /**
     * @param  Builder<Form>  $query
     * @return Builder<Form>
     */
    public function scopeStandardForms(Builder $query): Builder
    {
        return $query->where('kind', FormKind::FORM->value);
    }

    /**
     * @param  Builder<Form>  $query
     * @return Builder<Form>
     */
    public function scopeQuizzes(Builder $query): Builder
    {
        return $query->where('kind', FormKind::QUIZ->value);
    }
}
