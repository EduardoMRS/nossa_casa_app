<?php

use App\Enums\UserRole;
use App\Models\Church;
use App\Models\Classroom;
use App\Models\Event;
use App\Models\EventUser;
use App\Models\FaceProfile;
use App\Models\KidsCheckin;
use App\Models\KidsChild;
use App\Models\KidsGuardian;
use App\Models\User;

test('tutor can register a child with encrypted face descriptor and identify before check-in', function () {
    $church = Church::factory()->create();
    $tutor = User::factory()->create(['role' => UserRole::LEADER]);
    $church->assignMember($tutor);

    $descriptor = array_fill(0, 32, 0.25);

    $createResponse = $this->actingAs($tutor)->postJson('/api/kids-checkin/children', [
        'church_id' => $church->id,
        'name' => 'Lucas Silva',
        'allergies' => 'Amendoim',
        'guardian' => [
            'name' => 'Maria Silva',
            'phone' => '5511999999999',
            'relationship' => 'Mother',
        ],
        'descriptor' => $descriptor,
        'consent_given' => true,
    ]);

    $createResponse->assertCreated()->assertJsonPath('name', 'Lucas Silva');

    $child = KidsChild::query()->firstOrFail();
    $guardian = KidsGuardian::query()->firstOrFail();
    $profile = FaceProfile::query()->where('subject_id', $child->id)->firstOrFail();

    expect($profile->getRawOriginal('descriptor'))->not->toContain('0.25')
        ->and($profile->descriptor)->toHaveCount(32);

    $identifyResponse = $this->actingAs($tutor)->postJson('/api/kids-checkin/identify', [
        'church_id' => $church->id,
        'descriptor' => array_fill(0, 32, 0.26),
        'subject_type' => FaceProfile::SUBJECT_CHILD,
    ]);

    $identifyResponse->assertOk()
        ->assertJsonPath('requires_tutor_confirmation', true)
        ->assertJsonPath('matches.0.subject_id', $child->id)
        ->assertJsonPath('matches.0.display_name', 'Lucas Silva');

    $checkinResponse = $this->actingAs($tutor)->postJson('/api/kids-checkin/check-in', [
        'church_id' => $church->id,
        'kids_child_id' => $child->id,
        'checkin_guardian_id' => $guardian->id,
        'expected_pickup_guardian_id' => $guardian->id,
        'room_name' => 'Berçário',
        'checkin_method' => 'face',
    ]);

    $checkinResponse->assertCreated()
        ->assertJsonPath('expected_pickup_guardian_id', $guardian->id);
});

test('kids checkout verifies authorized pickup guardian face descriptor', function () {
    $church = Church::factory()->create();
    $tutor = User::factory()->create(['role' => UserRole::LEADER]);
    $church->assignMember($tutor);

    $child = KidsChild::query()->create(['church_id' => $church->id, 'name' => 'Ana']);
    $guardian = KidsGuardian::query()->create(['church_id' => $church->id, 'name' => 'Carlos']);
    $child->guardians()->attach($guardian->id, ['is_authorized_pickup' => true]);

    FaceProfile::query()->create([
        'church_id' => $church->id,
        'subject_type' => FaceProfile::SUBJECT_GUARDIAN,
        'subject_id' => $guardian->id,
        'display_name' => $guardian->name,
        'descriptor' => array_fill(0, 32, 0.4),
        'consent_given_at' => now(),
    ]);

    $checkin = KidsCheckin::query()->create([
        'church_id' => $church->id,
        'kids_child_id' => $child->id,
        'expected_pickup_guardian_id' => $guardian->id,
        'checked_in_by_id' => $tutor->id,
        'pickup_code' => 'ABC123',
        'checked_in_at' => now(),
    ]);

    // Wrong face fails
    $this->actingAs($tutor)->postJson("/api/kids-checkin/{$checkin->id}/check-out", [
        'church_id' => $church->id,
        'guardian_descriptor' => array_fill(0, 32, 0.9),
    ])->assertUnprocessable()->assertJsonValidationErrors('guardian_descriptor');

    // Matching guardian face succeeds
    $this->actingAs($tutor)->postJson("/api/kids-checkin/{$checkin->id}/check-out", [
        'church_id' => $church->id,
        'guardian_descriptor' => array_fill(0, 32, 0.41),
    ])->assertOk()->assertJsonPath('checkin.checkout_method', 'face');

    expect($checkin->refresh()->checked_out_at)->not->toBeNull();
});

test('optional facial check-in works on events and classrooms when enabled', function () {
    $church = Church::factory()->create();
    $leader = User::factory()->create(['role' => UserRole::LEADER]);
    $member = User::factory()->create(['role' => UserRole::MEMBER]);
    $church->assignMember($leader);
    $church->assignMember($member);

    $event = Event::factory()->create([
        'church_id' => $church->id,
        'facial_checkin_enabled' => true,
    ]);
    EventUser::query()->create([
        'event_id' => $event->id,
        'user_id' => $member->id,
    ]);

    $classroom = Classroom::factory()->create([
        'church_id' => $church->id,
        'facial_checkin_enabled' => false,
    ]);

    $this->actingAs($leader)->postJson("/api/events/{$event->id}/facial-checkin", [
        'church_id' => $church->id,
        'user_id' => $member->id,
    ])->assertOk();

    $this->actingAs($leader)->postJson("/api/classrooms/{$classroom->id}/facial-checkin", [
        'church_id' => $church->id,
        'user_id' => $member->id,
    ])->assertUnprocessable()->assertJsonValidationErrors('classroom');
});
