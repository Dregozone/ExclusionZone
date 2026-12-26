<?php

namespace App\Livewire\Admin;

use App\Actions\Supporter\ManageDiscountCodes as ManageDiscountCodesAction;
use App\Models\DiscountCode;
use App\Models\User;
use App\SupporterPlan;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;
use Throwable;

/**
 * Admins make and stop discount codes for supporter memberships.
 */
#[Title('Discount Codes')]
class ManageDiscountCodes extends Component
{
    public string $code = '';

    public string $note = '';

    public ?string $percentOff = null;

    /**
     * How many months the discount lasts, empty for as long as they support.
     */
    public ?string $months = null;

    /** @var list<string> */
    public array $plans = ['monthly', 'yearly', 'lifetime'];

    public ?string $maxUses = null;

    public ?string $expiresOn = null;

    public function boot(): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);
    }

    /**
     * @return Collection<int, DiscountCode>
     */
    #[Computed]
    public function discountCodes(): Collection
    {
        return DiscountCode::query()
            ->withCount(['claims', 'claims as payments_count' => fn ($query) => $query->whereNotNull('paid_at')])
            ->latest('id')
            ->get();
    }

    public function create(ManageDiscountCodesAction $manageDiscountCodes): void
    {
        $this->code = Str::upper(trim($this->code));

        $this->validate([
            'code' => ['required', 'string', 'alpha_dash:ascii', 'min:4', 'max:32', 'unique:discount_codes,code', function (string $attribute, string $value, Closure $fail): void {
                if (User::query()->where('referral_code', Str::lower($value))->exists()) {
                    $fail('This is already a survivor\'s recruit code.');
                }
            }],
            'note' => ['nullable', 'string', 'max:255'],
            // 100% isn't offered: a complimentary membership does that without a card
            'percentOff' => ['required', 'numeric', 'decimal:0,2', 'min:1', 'max:99'],
            'months' => ['nullable', 'integer', 'min:1', 'max:120'],
            'plans' => ['required', 'array'],
            'plans.*' => [Rule::enum(SupporterPlan::class)],
            'maxUses' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'expiresOn' => ['nullable', 'date', 'after_or_equal:today'],
        ], ['plans.required' => 'Pick at least one plan.']);

        try {
            $manageDiscountCodes->create(
                code: $this->code,
                note: $this->note ?: null,
                percentOff: (float) $this->percentOff,
                months: filled($this->months) ? (int) $this->months : null,
                plans: array_map(SupporterPlan::from(...), array_values($this->plans)),
                maxUses: filled($this->maxUses) ? (int) $this->maxUses : null,
                expiresAt: filled($this->expiresOn) ? CarbonImmutable::parse($this->expiresOn, 'Europe/London')->endOfDay()->utc() : null,
            );
        } catch (Throwable $exception) {
            report($exception);
            $this->addError('code', 'Stripe didn\'t accept the discount, so the code wasn\'t made: '.$exception->getMessage());

            return;
        }

        $this->reset();
    }

    public function stop(DiscountCode $discountCode): void
    {
        $discountCode->update(['stopped_at' => now()]);
    }

    public function restart(DiscountCode $discountCode): void
    {
        $discountCode->update(['stopped_at' => null]);
    }
}
