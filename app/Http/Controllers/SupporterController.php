<?php

namespace App\Http\Controllers;

use App\Actions\Supporter\StartSupporterCheckout;
use App\SupporterPlan;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Stripe\Exception\ApiErrorException;

/**
 * Hands the survivor over to Stripe, to pay or to manage a membership. Stripe sends them back afterwards.
 */
class SupporterController extends Controller
{
    public function checkout(Request $request, SupporterPlan $plan, StartSupporterCheckout $startSupporterCheckout): RedirectResponse
    {
        try {
            return $startSupporterCheckout($request->user(), $plan)->redirect();
        } catch (AuthorizationException $exception) {
            return back()->with('toast', $this->dangerToast($exception->getMessage()));
        } catch (ApiErrorException $exception) {
            return $this->paymentsUnavailable($exception);
        }
    }

    /**
     * Stripe's billing portal: change plan or card, see invoices, or cancel.
     */
    public function portal(Request $request): RedirectResponse
    {
        if (! $request->user()->hasStripeId() || ! StartSupporterCheckout::isOpen()) {
            return to_route('supporters');
        }

        try {
            return $request->user()->redirectToBillingPortal(route('supporter.edit'));
        } catch (ApiErrorException $exception) {
            return $this->paymentsUnavailable($exception);
        }
    }

    private function paymentsUnavailable(ApiErrorException $exception): RedirectResponse
    {
        report($exception);

        return back()->with('toast', $this->dangerToast('We could not reach the payment provider. You have not been charged. Try again in a few minutes.'));
    }

    /**
     * @return array{heading: string, text: string, variant: string}
     */
    private function dangerToast(string $message): array
    {
        return [
            'heading' => 'Payment not started',
            'text' => $message,
            'variant' => 'danger',
        ];
    }
}
