<?php

namespace App\Livewire\Settings;

use App\Actions\Supporter\EndSupporterBilling;
use App\Concerns\PasswordValidationRules;
use App\Concerns\ThrottlesPasswordChecks;
use App\Livewire\Actions\Logout;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;
use Stripe\Exception\ApiErrorException;

class DeleteUserForm extends Component
{
    use PasswordValidationRules, ThrottlesPasswordChecks;

    public string $password = '';

    /**
     * Delete the currently authenticated user.
     */
    public function deleteUser(Logout $logout, EndSupporterBilling $endSupporterBilling): void
    {
        $this->ensurePasswordNotCheckedTooOften('password');

        $this->validate([
            'password' => $this->currentPasswordRules(),
        ]);

        $this->clearPasswordChecks();

        // The account must not go while Stripe would keep charging for it.
        try {
            $endSupporterBilling->immediately(Auth::user());
        } catch (ApiErrorException $exception) {
            report($exception);
            $this->addError('password', __('We could not cancel your supporter membership, so your account was not deleted. Try again in a few minutes.'));

            return;
        }

        tap(Auth::user(), $logout(...))->delete();

        $this->redirect('/', navigate: true);
    }
}
