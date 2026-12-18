<?php

use App\Enums\FormKind;
use App\Enums\UserRole;
use App\Models\Church;
use App\Models\ChurchStorageSetting;
use App\Models\Classroom;
use App\Models\Form;
use App\Models\Media;
use App\Models\User;
use App\Support\ChurchStorageManager;
use Illuminate\Validation\ValidationException;

test('public storage quota blocks uploads above 2GB unless custom storage is configured', function () {
    config()->set('media.public_storage_quota_bytes', 2 * 1024 * 1024 * 1024);

    $church = Church::factory()->create();
    $user = User::factory()->create(['role' => UserRole::MEDIA]);
    $church->assignMember($user);

    Media::query()->create([
        'church_id' => $church->id,
        'uploader_id' => $user->id,
        'title' => 'Large Archive',
        'original_filename' => 'archive.mp4',
        'file_path' => 'church/test/archive.mp4',
        'mimetype' => 'video/mp4',
        'size' => (2 * 1024 * 1024 * 1024) - 1024,
        'gallery' => false,
    ]);

    $manager = app(ChurchStorageManager::class);

    expect(fn () => $manager->ensureWithinPublicQuota($church, 2048))
        ->toThrow(ValidationException::class);

    // Enabling custom storage removes the 2GB public quota restriction
    ChurchStorageSetting::query()->create([
        'church_id' => $church->id,
        'enabled' => true,
        'driver' => 's3',
        'config' => ['bucket' => 'church-bucket', 'region' => 'us-east-1'],
    ]);

    $manager->ensureWithinPublicQuota($church, 50 * 1024 * 1024);
    expect($manager->quotaSummary($church)['is_custom_storage'])->toBeTrue();
});

test('classroom quiz forms are separated from standard forms and auto-graded on submission', function () {
    $church = Church::factory()->create();
    $leader = User::factory()->create(['role' => UserRole::LEADER]);
    $student = User::factory()->create(['role' => UserRole::MEMBER]);
    $church->assignMember($leader);
    $church->assignMember($student);

    $classroom = Classroom::factory()->create(['church_id' => $church->id]);

    $standardForm = Form::query()->create([
        'church_id' => $church->id,
        'title' => 'Inscrição Retiro',
        'kind' => FormKind::FORM,
        'schema' => [
            'fields' => [
                ['id' => 'f1', 'name' => 'full_name', 'label' => 'Nome', 'type' => 'text', 'required' => true],
            ],
        ],
    ]);

    $quizResponse = $this->actingAs($leader)->postJson('/api/forms', [
        'title' => 'Prova Módulo 1',
        'kind' => FormKind::QUIZ->value,
        'passing_score' => 70,
        'show_correct_answers' => true,
        'classroom_id' => $classroom->id,
        'schema' => [
            'fields' => [
                [
                    'id' => 'q1',
                    'name' => 'q1',
                    'label' => 'Quantos evangelhos existem?',
                    'type' => 'radio',
                    'required' => true,
                    'options' => ['3', '4', '5'],
                    'correct_answer' => '4',
                    'points' => 2,
                ],
                [
                    'id' => 'q2',
                    'name' => 'q2',
                    'label' => 'Primeiro livro da Bíblia?',
                    'type' => 'text',
                    'required' => true,
                    'correct_answer' => 'Gênesis',
                    'points' => 2,
                ],
            ],
        ],
    ]);

    $quizResponse->assertCreated()->assertJsonPath('kind', FormKind::QUIZ->value);
    $quiz = Form::query()->where('kind', FormKind::QUIZ->value)->firstOrFail();

    $this->actingAs($leader)->getJson('/api/forms?kind=quiz')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $quiz->id);

    $this->actingAs($leader)->getJson('/api/forms?kind=form')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $standardForm->id);

    $submitResponse = $this->actingAs($student)->postJson("/api/forms/{$quiz->id}/responses", [
        'answers' => [
            'q1' => '4',
            'q2' => 'gênesis',
        ],
    ]);

    $submitResponse->assertCreated()
        ->assertJsonPath('data.score', 4)
        ->assertJsonPath('data.max_score', 4)
        ->assertJsonPath('data.percentage', 100)
        ->assertJsonPath('data.passed', true);
});

test('terminology config excludes catholic-specific terms', function () {
    $hqOptions = (array) config('terminology.units.headquarters.options');
    $branchOptions = (array) config('terminology.units.branch.options');
    $leaderOptions = (array) config('terminology.roles.church_leader.options');

    expect($hqOptions)->not->toContain('parish')
        ->and($branchOptions)->not->toContain('parish')
        ->and($leaderOptions)->not->toContain('priest');
});
