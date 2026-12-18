<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Models\Classroom;
use App\Models\ClassroomPresence;
use App\Models\Event;
use App\Models\EventUser;
use App\Models\FaceProfile;
use App\Models\KidsCheckin;
use App\Models\KidsChild;
use App\Models\KidsGuardian;
use App\Models\User;
use App\Services\Checkin\FaceMatcher;
use App\Support\ChurchDomainContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class KidsCheckinController extends Controller
{
    public function __construct(
        private readonly ChurchDomainContext $domainContext,
        private readonly FaceMatcher $matcher,
    ) {}

    public function index(Request $request): Response
    {
        $churchId = $this->resolveChurchId($request);

        $children = KidsChild::query()
            ->where('church_id', $churchId)
            ->where('is_active', true)
            ->with(['guardians:id,name,phone,relationship', 'faceProfile:id,subject_id'])
            ->orderBy('name')
            ->get()
            ->map(fn (KidsChild $child): array => [
                'id' => $child->id,
                'name' => $child->name,
                'allergies' => $child->allergies,
                'has_face' => $child->faceProfile !== null,
                'guardians' => $child->guardians->map(fn (KidsGuardian $g): array => [
                    'id' => $g->id,
                    'name' => $g->name,
                    'relationship' => $g->relationship,
                ])->all(),
            ]);

        $guardians = KidsGuardian::query()
            ->where('church_id', $churchId)
            ->with('faceProfile:id,subject_id')
            ->orderBy('name')
            ->get()
            ->map(fn (KidsGuardian $g): array => [
                'id' => $g->id,
                'name' => $g->name,
                'phone' => $g->phone,
                'relationship' => $g->relationship,
                'has_face' => $g->faceProfile !== null,
            ]);

        $activeCheckins = KidsCheckin::query()
            ->where('church_id', $churchId)
            ->whereNull('checked_out_at')
            ->with(['child:id,name,allergies', 'expectedPickupGuardian:id,name,relationship'])
            ->latest('checked_in_at')
            ->get()
            ->map(fn (KidsCheckin $checkin): array => [
                'id' => $checkin->id,
                'child_id' => $checkin->kids_child_id,
                'child_name' => $checkin->child?->name ?? '',
                'allergies' => $checkin->child?->allergies,
                'room_name' => $checkin->room_name,
                'pickup_code' => $checkin->pickup_code,
                'checkin_method' => $checkin->checkin_method,
                'expected_pickup_guardian_id' => $checkin->expected_pickup_guardian_id,
                'expected_pickup_guardian_name' => $checkin->expectedPickupGuardian?->name,
                'checked_in_at' => $checkin->checked_in_at?->toIso8601String(),
            ]);

        return Inertia::render('Admin/KidsCheckin', [
            'churchId' => $churchId,
            'children' => $children,
            'guardians' => $guardians,
            'activeCheckins' => $activeCheckins,
        ]);
    }

    public function storeChild(Request $request): JsonResponse
    {
        $churchId = $this->resolveChurchId($request);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'birth_date' => ['nullable', 'date'],
            'allergies' => ['nullable', 'string', 'max:1000'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'guardian_ids' => ['sometimes', 'array'],
            'guardian_ids.*' => ['string', 'exists:kids_guardians,id'],
            'guardian' => ['sometimes', 'array'],
            'guardian.name' => ['required_with:guardian', 'string', 'max:255'],
            'guardian.phone' => ['nullable', 'string', 'max:40'],
            'guardian.relationship' => ['nullable', 'string', 'max:60'],
            'descriptor' => ['sometimes', 'array', 'min:16', 'max:1024'],
            'descriptor.*' => ['numeric'],
            'consent_given' => ['required_with:descriptor', 'accepted'],
        ]);

        $child = DB::transaction(function () use ($churchId, $validated): KidsChild {
            $child = KidsChild::query()->create([
                'church_id' => $churchId,
                'name' => $validated['name'],
                'birth_date' => $validated['birth_date'] ?? null,
                'allergies' => $validated['allergies'] ?? null,
                'notes' => $validated['notes'] ?? null,
            ]);

            $guardianIds = $validated['guardian_ids'] ?? [];

            if (! empty($validated['guardian']['name'])) {
                $guardian = KidsGuardian::query()->create([
                    'church_id' => $churchId,
                    'name' => $validated['guardian']['name'],
                    'phone' => $validated['guardian']['phone'] ?? null,
                    'relationship' => $validated['guardian']['relationship'] ?? null,
                ]);
                $guardianIds[] = $guardian->id;
            }

            if ($guardianIds !== []) {
                $validGuardianIds = KidsGuardian::query()
                    ->where('church_id', $churchId)
                    ->whereIn('id', $guardianIds)
                    ->pluck('id')
                    ->all();

                $child->guardians()->sync($validGuardianIds);
            }

            if (! empty($validated['descriptor'])) {
                FaceProfile::query()->updateOrCreate(
                    [
                        'subject_type' => FaceProfile::SUBJECT_CHILD,
                        'subject_id' => $child->id,
                    ],
                    [
                        'church_id' => $churchId,
                        'display_name' => $child->name,
                        'descriptor' => array_map('floatval', $validated['descriptor']),
                        'consent_given_at' => now(),
                        'is_active' => true,
                    ],
                );
            }

            return $child;
        });

        return response()->json($child->load('guardians'), 201);
    }

    public function storeFaceProfile(Request $request): JsonResponse
    {
        $churchId = $this->resolveChurchId($request);

        $validated = $request->validate([
            'subject_type' => ['required', Rule::in([
                FaceProfile::SUBJECT_CHILD,
                FaceProfile::SUBJECT_GUARDIAN,
                FaceProfile::SUBJECT_USER,
            ])],
            'subject_id' => ['required', 'string'],
            'descriptor' => ['required', 'array', 'min:16', 'max:1024'],
            'descriptor.*' => ['numeric'],
            'consent_given' => ['required', 'accepted'],
        ]);

        $displayName = match ($validated['subject_type']) {
            FaceProfile::SUBJECT_CHILD => KidsChild::query()->where('church_id', $churchId)->findOrFail($validated['subject_id'])->name,
            FaceProfile::SUBJECT_GUARDIAN => KidsGuardian::query()->where('church_id', $churchId)->findOrFail($validated['subject_id'])->name,
            FaceProfile::SUBJECT_USER => User::query()->findOrFail($validated['subject_id'])->name,
        };

        $profile = FaceProfile::query()->updateOrCreate(
            [
                'subject_type' => $validated['subject_type'],
                'subject_id' => $validated['subject_id'],
            ],
            [
                'church_id' => $churchId,
                'display_name' => $displayName,
                'descriptor' => array_map('floatval', $validated['descriptor']),
                'consent_given_at' => now(),
                'is_active' => true,
            ],
        );

        return response()->json([
            'id' => $profile->id,
            'subject_type' => $profile->subject_type,
            'subject_id' => $profile->subject_id,
            'display_name' => $profile->display_name,
        ], 201);
    }

    public function identify(Request $request): JsonResponse
    {
        $churchId = $this->resolveChurchId($request);

        $validated = $request->validate([
            'descriptor' => ['required', 'array', 'min:16', 'max:1024'],
            'descriptor.*' => ['numeric'],
            'subject_type' => ['nullable', Rule::in([
                FaceProfile::SUBJECT_CHILD,
                FaceProfile::SUBJECT_GUARDIAN,
                FaceProfile::SUBJECT_USER,
            ])],
        ]);

        $matches = $this->matcher->findBestMatches(
            churchId: $churchId,
            probeDescriptor: array_map('floatval', $validated['descriptor']),
            subjectType: $validated['subject_type'] ?? null,
        );

        return response()->json([
            'matches' => $matches,
            'requires_tutor_confirmation' => true,
        ]);
    }

    public function checkIn(Request $request): JsonResponse
    {
        $churchId = $this->resolveChurchId($request);

        $validated = $request->validate([
            'kids_child_id' => ['required', 'string', 'exists:kids_children,id'],
            'room_name' => ['nullable', 'string', 'max:120'],
            'checkin_guardian_id' => ['nullable', 'string', 'exists:kids_guardians,id'],
            'expected_pickup_guardian_id' => ['nullable', 'string', 'exists:kids_guardians,id'],
            'checkin_method' => ['sometimes', Rule::in(['face', 'manual'])],
        ]);

        $child = KidsChild::query()->where('church_id', $churchId)->findOrFail($validated['kids_child_id']);

        $alreadyActive = KidsCheckin::query()
            ->where('kids_child_id', $child->id)
            ->whereNull('checked_out_at')
            ->exists();

        if ($alreadyActive) {
            throw ValidationException::withMessages([
                'kids_child_id' => __('checkin.already_checked_in'),
            ]);
        }

        $checkin = KidsCheckin::query()->create([
            'church_id' => $churchId,
            'kids_child_id' => $child->id,
            'room_name' => $validated['room_name'] ?? null,
            'checkin_guardian_id' => $validated['checkin_guardian_id'] ?? null,
            'expected_pickup_guardian_id' => $validated['expected_pickup_guardian_id'] ?? ($validated['checkin_guardian_id'] ?? null),
            'checked_in_by_id' => $request->user()->id,
            'pickup_code' => Str::upper(Str::random(6)),
            'checkin_method' => $validated['checkin_method'] ?? 'manual',
            'checked_in_at' => now(),
        ]);

        return response()->json($checkin->load(['child', 'expectedPickupGuardian']), 201);
    }

    public function checkOut(Request $request, KidsCheckin $kidsCheckin): JsonResponse
    {
        $churchId = $this->resolveChurchId($request);
        abort_unless($kidsCheckin->church_id === $churchId, 403);

        if ($kidsCheckin->checked_out_at !== null) {
            throw ValidationException::withMessages([
                'kids_checkin' => __('checkin.kids_already_checked_out'),
            ]);
        }

        $validated = $request->validate([
            'pickup_guardian_id' => ['nullable', 'string', 'exists:kids_guardians,id'],
            'guardian_descriptor' => ['nullable', 'array', 'min:16', 'max:1024'],
            'guardian_descriptor.*' => ['numeric'],
        ]);

        $checkoutMethod = 'manual';
        $actualGuardianId = $validated['pickup_guardian_id'] ?? $kidsCheckin->expected_pickup_guardian_id;

        if (! empty($validated['guardian_descriptor'])) {
            $probe = array_map('floatval', $validated['guardian_descriptor']);
            $authorizedGuardianIds = $kidsCheckin->child
                ? $kidsCheckin->child->guardians()
                    ->wherePivot('is_authorized_pickup', true)
                    ->pluck('kids_guardians.id')
                    ->all()
                : [];

            if ($kidsCheckin->expected_pickup_guardian_id !== null) {
                $authorizedGuardianIds[] = $kidsCheckin->expected_pickup_guardian_id;
            }

            $authorizedGuardianIds = array_values(array_unique($authorizedGuardianIds));

            $matchedProfile = FaceProfile::query()
                ->where('church_id', $churchId)
                ->where('subject_type', FaceProfile::SUBJECT_GUARDIAN)
                ->whereIn('subject_id', $authorizedGuardianIds)
                ->where('is_active', true)
                ->get()
                ->first(fn (FaceProfile $profile): bool => $this->matcher->matchesProfile($profile, $probe));

            if (! $matchedProfile) {
                throw ValidationException::withMessages([
                    'guardian_descriptor' => __('checkin.kids_guardian_face_mismatch'),
                ]);
            }

            $actualGuardianId = $matchedProfile->subject_id;
            $checkoutMethod = 'face';
        }

        $kidsCheckin->update([
            'actual_pickup_guardian_id' => $actualGuardianId,
            'checked_out_by_id' => $request->user()->id,
            'checkout_method' => $checkoutMethod,
            'checked_out_at' => now(),
        ]);

        return response()->json([
            'message' => __('checkin.checkout_success'),
            'checkin' => $kidsCheckin->refresh(),
        ]);
    }

    public function facialCheckInEvent(Request $request, Event $event): JsonResponse
    {
        $churchId = $this->resolveChurchId($request);
        abort_unless($event->church_id === $churchId, 403);

        if (! $event->facial_checkin_enabled) {
            throw ValidationException::withMessages([
                'event' => __('checkin.facial_checkin_disabled'),
            ]);
        }

        $validated = $request->validate([
            'user_id' => ['required', 'string', 'exists:users,id'],
        ]);

        $registration = EventUser::query()
            ->where('event_id', $event->id)
            ->where('user_id', $validated['user_id'])
            ->first();

        if (! $registration) {
            throw ValidationException::withMessages([
                'user_id' => __('checkin.event_registration_required'),
            ]);
        }

        if (! $registration->checked_in) {
            $registration->update([
                'checked_in' => true,
                'checked_in_at' => now(),
            ]);
        }

        return response()->json(['message' => __('checkin.checkin_success')]);
    }

    public function facialCheckInClassroom(Request $request, Classroom $classroom): JsonResponse
    {
        $churchId = $this->resolveChurchId($request);
        abort_unless($classroom->church_id === $churchId, 403);

        if (! $classroom->facial_checkin_enabled) {
            throw ValidationException::withMessages([
                'classroom' => __('checkin.facial_checkin_disabled'),
            ]);
        }

        $validated = $request->validate([
            'user_id' => ['required', 'string', 'exists:users,id'],
        ]);

        $presence = ClassroomPresence::query()->create([
            'classroom_id' => $classroom->id,
            'user_id' => $validated['user_id'],
            'check_in' => now(),
        ]);

        return response()->json([
            'message' => __('checkin.checkin_success'),
            'presence' => $presence,
        ], 201);
    }

    private function resolveChurchId(Request $request): string
    {
        $user = $request->user();
        $managerRoles = [UserRole::LEADER, UserRole::MEDIA, UserRole::CHURCH_LEADER];
        $requestedChurchId = $request->string('church_id')->toString();

        $churchId = $requestedChurchId !== ''
            && $this->churchAccess()->canManageChurch($user, $requestedChurchId, $managerRoles)
            ? $requestedChurchId
            : ($this->domainContext->churchId() ?? $user?->church?->id);

        abort_unless(is_string($churchId) && $churchId !== '', 422, __('church.context_required'));
        abort_unless($this->churchAccess()->canManageChurch($user, $churchId, $managerRoles), 403);

        return $churchId;
    }
}
