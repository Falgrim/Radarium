<?php

namespace App\Services;

use App\Models\ApiPostUser;
use App\Models\Payment;
use App\Models\User;
use App\Models\UserOpenContact;
use App\Models\UserTariff;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class Tariff
{
    protected ?User $user;

    public function __construct() {
        $this->user = Auth::check() ? Auth::user() : null;
    }

    public function checkContactAccess(?ApiPostUser $postUser = null): bool
    {
        if (is_null($this->user)) {
            return false;
        }

        if ($this->user->hasCompanyTariff()) {
            return true;
        }

        if ($this->checkOpenContact($postUser) OR $this->user->getLeftContacts()['count_contacts_left'] > 0) {
            return true;
        }

        if ($this->canUseFreeContacts()) {
            return true;
        }

        return false;
    }

    /**
     * Пользователю доступны бесплатные (тест-драйв) контакты только пока
     * тест-драйв не истёк по времени (3 дня с первого входа) — даже если
     * счётчик free_contacts ещё не обнулился.
     */
    protected function canUseFreeContacts(): bool
    {
        return (bool) $this->user->free_contacts AND !$this->user->isTrialExpired();
    }

    /**
     * Проверка может ли пользователь открыть контакт (ранее открывал или позволяет тариф)
     *
     * @param ApiPostUser|null $postUser
     * @return bool
     */
    public function checkOpenContact(?ApiPostUser $postUser = null): bool
    {
        if (is_null($this->user)) {
            return false;
        }

        if (!is_null($postUser) AND $this->getOpenContactLog($this->user, $postUser)) {
            return true;
        }

        if ($this->checkAccessToOpen()) {
            return true;
        }

        return false;
    }

    public function getOpenContactLog(User $user, ApiPostUser $postUser): ?UserOpenContact
    {
        return UserOpenContact::where('user_id', $user->id)->where('api_post_user_id', $postUser->id)->first();
    }

    public function addOpenContactLog(?User $user, ApiPostUser $postUser)
    {
        if (is_null($user)) {
            return false;
        }

        $userTariff = $user->getFirstActiveTariff();

        if (is_null($userTariff)) {
            return $this->freeContactsMinus($postUser);
        }

        UserOpenContact::firstOrCreate([
            'user_id' => $user->id,
            'api_post_user_id' => $postUser->id,
            'user_tariff_id' => $userTariff->id,
        ]);
    }

    protected function freeContactsMinus(ApiPostUser $postUser)
    {
        if (!$this->canUseFreeContacts()) {
            return false;
        }

        $check = UserOpenContact::firstOrCreate([
            'user_id' => $this->user->id,
            'api_post_user_id' => $postUser->id,
            'user_tariff_id' => 0,
        ]);

        if ($check->wasRecentlyCreated) {
            $this->user->free_contacts = $this->user->free_contacts-1;
            $this->user->save();
        }

        return true;
    }

    public static function getInvoiceID(Payment $payment): string
    {
        return $payment->id.config('payment.order_id_extra');
    }

    public function getAllContactsByUser(User $user): array
    {
        $contacts = UserOpenContact::where('user_id', $user->id)->get();

        $resultIds = [];
        foreach ($contacts as $contact) {
            $resultIds[$contact->api_post_user_id] = $contact->api_post_user_id;
        }

        return $resultIds;
    }

    /**
     * Проверка только на возможность открыть контакт, если по тарифу остались контакты
     *
     * @return bool
     */
    public function checkAccessToOpen(): bool
    {
        if (is_null($this->user)) {
            return false;
        }

        if ($this->user->hasCompanyTariff()) {
            return true;
        }

        if ($this->user->getLeftContacts()['count_contacts_left'] > 0) {
            return true;
        }

        if ($this->canUseFreeContacts()) {
            return true;
        }

        return false;
    }
}
