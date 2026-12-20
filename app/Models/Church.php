<?php

namespace App\Models;

use App\Enums\ChurchStatus;
use App\Enums\UserRole;
use App\Observers\ChurchObserver;
use App\Traits\HasTranslations;
use Database\Factories\ChurchFactory;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[ObservedBy(ChurchObserver::class)]
class Church extends Model
{
    /** @use HasFactory<ChurchFactory> */
    use HasFactory, HasTranslations, HasUlids;

    protected $table = 'churches';

    protected $fillable = [
        'name',
        'slug',
        'domain',
        'community_id',
        'status',
        'found_date',
    ];

    protected $casts = [
        'status' => ChurchStatus::class,
        'found_date' => 'date',
    ];

    protected $appends = [
        'translations',
    ];

    public function address()
    {
        return $this->morphMany(Address::class, 'addressable');
    }

    /** @return BelongsToMany<User, $this> */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class)
            ->withPivot('role')
            ->withTimestamps();
    }

    public function assignMember(User $user): void
    {
        $this->members()->syncWithoutDetaching([
            $user->id => ['role' => $user->role?->value ?? UserRole::GUEST->value],
        ]);
        $user->profile()->updateOrCreate(
            ['user_id' => $user->id],
            ['church_id' => $this->id]
        );
    }

    public function categories()
    {
        return $this->hasMany(Category::class);
    }

    public function assignCategory(Category $category): void
    {
        $this->categories()->updateOrCreate(
            ['categorizable_id' => $this->id, 'categorizable_type' => self::class, 'category_id' => $category->id],
            ['categorizable_id' => $this->id, 'categorizable_type' => self::class, 'category_id' => $category->id]
        );
    }

    public function posts()
    {
        return $this->hasMany(Post::class);
    }

    public function classrooms()
    {
        return $this->hasMany(Classroom::class);
    }

    public function events()
    {
        return $this->hasMany(Event::class);
    }

    public function forms()
    {
        return $this->hasMany(Form::class);
    }

    public function media()
    {
        return $this->hasMany(Media::class);
    }

    public function liveStreams()
    {
        return $this->hasMany(LiveStream::class);
    }

    public function liveRestreamTargets()
    {
        return $this->hasMany(LiveRestreamTarget::class);
    }

    public function socialAccounts()
    {
        return $this->hasMany(SocialAccount::class);
    }

    public function comments()
    {
        return $this->morphMany(Comment::class, 'commentable');
    }

    /** @return HasOne<Setting, $this> */
    public function settings(): HasOne
    {
        return $this->hasOne(Setting::class);
    }

    /** @return HasOne<ChurchMailSetting, $this> */
    public function mailSetting(): HasOne
    {
        return $this->hasOne(ChurchMailSetting::class);
    }

    /** @return HasOne<ChurchStorageSetting, $this> */
    public function storageSetting(): HasOne
    {
        return $this->hasOne(ChurchStorageSetting::class);
    }

    /** @return HasMany<ChurchStorageBackup, $this> */
    public function storageBackups(): HasMany
    {
        return $this->hasMany(ChurchStorageBackup::class);
    }

    /** @return HasOne<Network, $this> */
    public function parentNetwork(): HasOne
    {
        return $this->hasOne(Network::class, 'child_church_id');
    }

    /** @return BelongsToMany<Church, $this> */
    public function parentChurches(): BelongsToMany
    {
        return $this->belongsToMany(Church::class, 'networks', 'child_church_id', 'parent_church_id');
    }

    /** @return BelongsToMany<Church, $this> */
    public function childrenChurches(): BelongsToMany
    {
        return $this->belongsToMany(Church::class, 'networks', 'parent_church_id', 'child_church_id');
    }

    /** @return HasMany<ChurchNetworkRequest, $this> */
    public function requestedNetworkLinks(): HasMany
    {
        return $this->hasMany(ChurchNetworkRequest::class, 'requesting_church_id');
    }

    /** @return HasMany<ChurchNetworkRequest, $this> */
    public function incomingParentRequests(): HasMany
    {
        return $this->hasMany(ChurchNetworkRequest::class, 'parent_church_id');
    }

    /** @return HasMany<ChurchNetworkRequest, $this> */
    public function incomingChildRequests(): HasMany
    {
        return $this->hasMany(ChurchNetworkRequest::class, 'child_church_id');
    }

    /** @return BelongsTo<Community, $this> */
    public function community(): BelongsTo
    {
        return $this->belongsTo(Community::class);
    }

    public function registrationRequests()
    {
        return $this->hasMany(ChurchRegistrationRequest::class, 'approved_church_id');
    }

    public function library()
    {
        return $this->hasMany(Library::class);
    }

    /** @return HasOne<TreasurySetting, $this> */
    public function treasurySetting(): HasOne
    {
        return $this->hasOne(TreasurySetting::class);
    }

    /** @return HasMany<Contribution, $this> */
    public function contributions(): HasMany
    {
        return $this->hasMany(Contribution::class);
    }

    /** @return HasMany<ChurchPaymentGateway, $this> */
    public function paymentGateways(): HasMany
    {
        return $this->hasMany(ChurchPaymentGateway::class);
    }

    /** @return HasMany<PaymentTransaction, $this> */
    public function paymentTransactions(): HasMany
    {
        return $this->hasMany(PaymentTransaction::class);
    }

    /** @return HasMany<Coupon, $this> */
    public function coupons(): HasMany
    {
        return $this->hasMany(Coupon::class);
    }

    /** @return HasMany<StoreProduct, $this> */
    public function storeProducts(): HasMany
    {
        return $this->hasMany(StoreProduct::class);
    }

    /** @return HasMany<StoreOrder, $this> */
    public function storeOrders(): HasMany
    {
        return $this->hasMany(StoreOrder::class);
    }

    public function getRtmpUrlAttribute(): ?string
    {
        $configuredUrl = rtrim((string) config('media.mediamtx.public_rtmp_url'), '/');

        if (! $this->domain) {
            return $configuredUrl !== '' ? $configuredUrl : null;
        }

        $rtmpPort = parse_url($configuredUrl, PHP_URL_PORT);

        return "rtmp://{$this->domain}".($rtmpPort ? ":{$rtmpPort}" : '');
    }
}
