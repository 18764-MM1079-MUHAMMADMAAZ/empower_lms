<?php

namespace App\Modules\Notifications\Services;

use App\Models\User;
use App\Modules\Companies\Enums\Portal;
use App\Modules\Companies\Services\CompanyContext;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Facades\Route;

/** A person's own notifications. Everything goes through the user, so nobody reaches another person's. */
class NotificationInbox
{
    public function __construct(private readonly CompanyContext $context) {}

    public function of(User $user, ?Portal $portal = null): MorphMany
    {
        return $user->notifications()->when($portal !== null, fn ($query) => $query->where('data->portal', $portal->value));
    }

    /**
     * Marks it as read and gives the address of its page. A page of another practice opens in that
     * practice, if the person still belongs to it. The page itself checks what they may see.
     */
    public function open(User $user, string $id): string
    {
        $notification = $user->notifications()->findOrFail($id);
        $notification->markAsRead();
        ['route' => $route, 'parameters' => $parameters, 'company_id' => $companyId] = $notification->data;

        if (! Route::has($route)) {
            return route('notifications');
        }

        if ($companyId !== null && $this->context->current()?->id !== $companyId) {
            if ($this->context->availableTo($user)->whereKey($companyId)->doesntExist()) {
                return route('companies.choose');
            }

            $this->context->switchTo($user, $companyId);
        }

        return route($route, $parameters);
    }

    public function readAll(User $user, ?Portal $portal = null): void
    {
        $this->of($user, $portal)->whereNull('read_at')->update(['read_at' => now()]);
    }
}
