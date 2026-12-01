<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Enum\UserTariffStatusEnum;
use App\Services\Tariff;
use App\Traits\ModelTableName;
use Carbon\Carbon;
use Illuminate\Auth\Passwords\CanResetPassword;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Propaganistas\LaravelPhone\Casts\E164PhoneNumberCast;
use Propaganistas\LaravelPhone\Casts\RawPhoneNumberCast;

class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, Notifiable;
    use ModelTableName;
    use CanResetPassword;

    protected const FREE_CONTACTS = 3;

    /** Сколько дней действует тест-драйв с момента первого входа в систему. */
    public const TRIAL_DAYS = 3;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'email',
        'phone',
        'password',
        'user_role_id',
        'tubus_id',
        'company_inn',
        'company_title',
        'free_contacts',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'first_login_at' => 'datetime',
            'password' => 'hashed',
            'phone' => RawPhoneNumberCast::class.':RU',
        ];
    }

    public function userRole(): BelongsTo
    {
        return $this->belongsTo(UserRole::class);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    /**
     * @param $permission
     * @return bool
     */
    public function hasPermission(string $permission)
    {
        // https://laravel.demiart.ru/guide-to-roles-and-permissions/
        return true;
    }

    public function getFirstActiveTariff(): ?UserTariff
    {
        return $this->hasMany(UserTariff::class)
            ->where('status', UserTariffStatusEnum::Active)
            ->orderBy('date_start', 'ASC')
            ->first();
    }

    public function hasActivePaidTariff(): bool
    {
        return !is_null($this->getFirstActiveTariff());
    }

    /**
     * Активна ли подписка по служебному тарифу «Компания».
     */
    public function hasCompanyTariff(): bool
    {
        return $this->hasMany(UserTariff::class)
            ->where('status', UserTariffStatusEnum::Active)
            ->whereHas('paymentTariff', function ($tariffQuery) {
                $tariffQuery->where('code', PaymentTariff::CODE_COMPANY);
            })
            ->exists();
    }

    /**
     * Временно раздел «Проектирование» доступен только по тарифу «Компания».
     */
    public function canAccessSpecialistsCatalog(): bool
    {
        return $this->hasCompanyTariff();
    }

    /**
     * Дата и время окончания тест-драйва (первый вход + TRIAL_DAYS).
     * Возвращает null, если пользователь ещё ни разу не входил в систему —
     * в этом случае тест-драйв ещё не начался и не может считаться истёкшим.
     */
    public function getTrialEndsAt(): ?Carbon
    {
        if (is_null($this->first_login_at)) {
            return null;
        }

        return $this->first_login_at->copy()->addDays(self::TRIAL_DAYS);
    }

    public function isTrialExpired(): bool
    {
        $endsAt = $this->getTrialEndsAt();

        if (is_null($endsAt)) {
            return false;
        }

        return Carbon::now()->gte($endsAt);
    }

    public function isTrialActive(): bool
    {
        return !$this->isTrialExpired();
    }

    /**
     * Сколько дней тест-драйва осталось (для отображения в интерфейсе).
     */
    public function getTrialDaysLeft(): int
    {
        $endsAt = $this->getTrialEndsAt();

        if (is_null($endsAt)) {
            return self::TRIAL_DAYS;
        }

        $today = Carbon::today();
        $end = $endsAt->copy()->startOfDay();

        return $end >= $today ? $today->diffInDays($end) : 0;
    }

    public function getLeftContacts(): array
    {
        $contacts = $this->hasMany(UserTariff::class)
            ->selectRaw('SUM(count_contacts_left) as count_contacts_left, SUM(count_contacts) as count_contacts, MAX(date_end) as date_end')
            ->where('status', UserTariffStatusEnum::Active)
            ->first();

        if (!is_null($contacts) AND !is_null($contacts->count_contacts_left)) {
            /**$daysDiff = ceil($contacts->date_end->diffInDays(Carbon::now())); // Разница будет в минусе
            *$daysDiff = $daysDiff < 0 ? abs($daysDiff) : 0;
            */
            /* правка для правильного вычисления оставшихся дней тарифа АГ */
             
            $today = Carbon::today();
            $end = $contacts->date_end->copy()->startOfDay();

            $daysDiff = $end >= $today ? $today->diffInDays($end) : 0;

            
            
            return [
                'count_contacts_left' => $contacts->count_contacts_left,
                'count_contacts' => $contacts->count_contacts,
                'days_left' => $daysDiff,
            ];
        } else {
            $trialExpired = $this->isTrialExpired();

            return [
                'count_contacts_left' => $trialExpired ? 0 : $this->free_contacts,
                'count_contacts' => self::FREE_CONTACTS,
                'days_left' => $trialExpired ? 0 : $this->getTrialDaysLeft(),
            ];
        }
    }

    public function checkAccessToContact(ApiPostUser $postUser)
    {
        $tariffService = new Tariff();
        return $tariffService->checkContactAccess($postUser);
    }

    public function checkOpenContact(ApiPostUser $postUser): bool
    {
        $tariffService = new Tariff();
        return $tariffService->checkOpenContact($postUser);
    }
}
