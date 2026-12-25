<?php

namespace App\Livewire\Settings;

use App\Actions\Game\TurnDownDuel;
use App\Concerns\ProfileValidationRules;
use Flux\Flux;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Profile settings')]
class Profile extends Component
{
    use ProfileValidationRules;

    /**
     * How many verification emails one survivor can ask for per minute, the same as Fortify's own route allows.
     */
    public const VERIFICATION_EMAILS_PER_MINUTE = 6;

    public string $name = '';

    public string $email = '';

    public bool $showCityOnProfile = false;

    public bool $acceptsDuels = true;

    public string $displayTitle = '';

    /**
     * Mount the component.
     */
    public function mount(): void
    {
        $this->name = Auth::user()->name;
        $this->email = Auth::user()->email;
        $this->displayTitle = Auth::user()->display_title ?? '';
        $this->showCityOnProfile = (bool) Auth::user()->show_city_on_profile;
        $this->acceptsDuels = (bool) Auth::user()->accepts_duels;
    }

    /**
     * Titles the survivor has earned from skill tier milestones.
     *
     * @return list<string>
     */
    #[Computed]
    public function earnedTitles(): array
    {
        return Auth::user()->earnedTitles();
    }

    /**
     * Show one earned title beside the survivor's name, or none.
     */
    public function updateDisplayTitle(): void
    {
        $this->validate([
            'displayTitle' => ['nullable', 'string', Rule::in($this->earnedTitles)],
        ]);

        Auth::user()->forceFill(['display_title' => $this->displayTitle === '' ? null : $this->displayTitle])->save();

        Flux::toast(variant: 'success', text: __('Title updated.'));
    }

    /**
     * Whether other survivors can see which city this survivor is in, on their profile. Off by default.
     */
    public function updatedShowCityOnProfile(bool $value): void
    {
        Auth::user()->forceFill(['show_city_on_profile' => $value])->save();

        Flux::toast(variant: 'success', text: $value ? __('Your city now shows on your profile.') : __('Your city is hidden from your profile.'));
    }

    /**
     * Whether other survivors can challenge this survivor to a duel. Turning it off declines any request waiting.
     */
    public function updatedAcceptsDuels(bool $value): void
    {
        Auth::user()->forceFill(['accepts_duels' => $value])->save();

        if (! $value) {
            app(TurnDownDuel::class)->all(Auth::user());
        }

        Flux::toast(variant: 'success', text: $value ? __('Other survivors can challenge you to duels.') : __('You will not receive duel requests.'));
    }

    /**
     * Update the profile information for the currently authenticated user.
     */
    public function updateProfileInformation(): void
    {
        $user = Auth::user();

        $validated = $this->validate($this->profileRules($user->id));

        $user->fill($validated);

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        $user->save();

        Flux::toast(variant: 'success', text: __('Profile updated.'));
    }

    /**
     * Send an email verification notification to the current user.
     */
    public function resendVerificationNotification(): void
    {
        $user = Auth::user();

        if ($user->hasVerifiedEmail()) {
            $this->redirectIntended(default: route('dashboard', absolute: false));

            return;
        }

        if (RateLimiter::hit('verification-emails:'.$user->id) > self::VERIFICATION_EMAILS_PER_MINUTE) {
            Flux::toast(variant: 'danger', text: __('You have asked for a lot of emails. Try again in a minute.'));

            return;
        }

        $user->sendEmailVerificationNotification();

        Flux::toast(text: __('A new verification link has been sent to your email address.'));
    }

    #[Computed]
    public function hasUnverifiedEmail(): bool
    {
        return Auth::user() instanceof MustVerifyEmail && ! Auth::user()->hasVerifiedEmail();
    }

    #[Computed]
    public function showDeleteUser(): bool
    {
        return ! Auth::user() instanceof MustVerifyEmail
            || (Auth::user() instanceof MustVerifyEmail && Auth::user()->hasVerifiedEmail());
    }
}
