<?php

use App\Actions\Recruiting\HandleCodes;
use App\Actions\Recruiting\ManageRecruits;
use App\Livewire\Admin\ManageDiscountCodes;
use App\Livewire\Settings\Recruit;
use App\Livewire\Settings\Supporter;
use App\Models\DiscountCode;
use App\Models\DiscountCodeClaim;
use App\Models\Quest;
use App\Models\Referral;
use App\Models\ReferralReward;
use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Notification;
use Laravel\Cashier\Events\WebhookReceived;
use Livewire\Livewire;
use Stripe\ApiRequestor;
use Stripe\HttpClient\ClientInterface;

/**
 * Stands in for Stripe's API: records each request, and answers with these charges and new objects.
 *
 * @param  list<array<string, mixed>>  $charges
 */
function stripeWithCharges(array $charges = []): object
{
    $client = new class($charges) implements ClientInterface
    {
        /** @var list<array{path: string, params: array<string, mixed>}> */
        public array $requests = [];

        public bool $isDown = false;

        public function __construct(private array $charges) {}

        public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null)
        {
            $path = parse_url($absUrl, PHP_URL_PATH);
            $this->requests[] = ['path' => $path, 'params' => $params];

            if ($this->isDown) {
                return [json_encode(['error' => ['message' => 'Stripe is down', 'type' => 'api_error']]), 500, []];
            }

            $body = match (true) {
                $path === '/v1/charges' => ['object' => 'list', 'data' => $this->charges],
                $path === '/v1/coupons' => ['object' => 'coupon', 'id' => 'coupon_'.count($this->requests)],
                str_starts_with($path, '/v1/checkout') => ['id' => 'cs_new', 'object' => 'checkout.session', 'url' => 'https://checkout.stripe.com/pay/cs_new'],
                str_ends_with($path, '/balance_transactions') => ['id' => 'cbtxn_1', 'object' => 'customer_balance_transaction', 'customer' => explode('/', $path)[3]],
                default => ['id' => 'cus_new', 'object' => 'customer'],
            };

            return [json_encode($body), 200, []];
        }

        /**
         * @return list<array<string, mixed>>
         */
        public function sent(string $path): array
        {
            return collect($this->requests)->where('path', $path)->pluck('params')->values()->all();
        }
    };
    ApiRequestor::setHttpClient($client);

    return $client;
}

function charge(array $attributes = []): array
{
    return ['id' => 'ch_1', 'object' => 'charge', 'paid' => true, 'amount' => 300, 'amount_refunded' => 0, 'disputed' => false, 'created' => now()->getTimestamp(), ...$attributes];
}

function recruitOf(User $recruiter, array $attributes = []): User
{
    $recruit = User::factory()->create($attributes);
    $recruit->forceFill(['stripe_id' => 'cus_'.$recruit->id])->save();
    app(ManageRecruits::class)->record($recruit, $recruiter);

    return $recruit;
}

function finishFirstDay(User $user): void
{
    $quest = Quest::query()->where('name', config('onboarding.quest_name'))->sole();
    $user->userQuests()->updateOrCreate(['quest_id' => $quest->id], ['status' => 'completed', 'current_step_index' => 0]);
}

function paySupport(User $user, int $amount = 300): void
{
    $user->supporterPayments()->create(['plan' => 'monthly', 'stripe_reference' => fake()->uuid(), 'amount' => $amount, 'currency' => 'gbp']);
}

function supportMonthly(User $user, ?DateTimeInterface $endsAt = null): void
{
    $user->subscriptions()->create(['type' => 'supporter', 'stripe_id' => 'sub_'.$user->id, 'stripe_status' => 'active', 'stripe_price' => 'price_1', 'quantity' => 1, 'ends_at' => $endsAt]);
}

/**
 * @return list<string>
 */
function recruitingLooks(User $user): array
{
    return $user->cosmetics()->whereNotNull('recruiting_reward')->orderBy('premium_cosmetics.id')->pluck('name')->all();
}

function signUpWith(array $input = []): User
{
    test()->post(route('register.store'), ['name' => 'New Friend', 'email' => 'friend@example.com', 'password' => 'password', 'password_confirmation' => 'password', ...$input])
        ->assertSessionHasNoErrors();

    return User::query()->where('email', 'friend@example.com')->sole();
}

afterEach(fn () => ApiRequestor::setHttpClient(null));

test('signing up through a link records the recruiter, gives the first emote and asks to confirm the address', function () {
    Notification::fake();
    $recruiter = User::factory()->create();

    $this->get(app(ManageRecruits::class)->linkFor($recruiter))->assertRedirect(route('register'));
    $this->get(route('register'))->assertSee('A survivor sent you')->assertSee($recruiter->referral_code);
    $recruit = signUpWith(['code' => $recruiter->referral_code]);

    expect(Referral::query()->sole())->referrer_id->toBe($recruiter->id)->referred_user_id->toBe($recruit->id)
        ->and(recruitingLooks($recruit))->toBe(['Fresh Boots']);
    Notification::assertSentTo($recruit, VerifyEmail::class);
    $this->get(route('dashboard'))->assertOk();
});

test('a wrong code stops the sign-up, and an emptied box forgets the link', function () {
    $this->post(route('register.store'), ['name' => 'New Friend', 'email' => 'friend@example.com', 'password' => 'password', 'password_confirmation' => 'password', 'code' => 'nope'])
        ->assertSessionHasErrors('code');
    expect(User::query()->where('email', 'friend@example.com')->exists())->toBeFalse();

    session()->put(HandleCodes::RECRUIT_SESSION_KEY, 'something');
    signUpWith(['code' => '']);
    expect(Referral::query()->exists())->toBeFalse();
});

test('a code entered later counts only for a new survivor whose recruiter joined first', function (Closure $makeRecruit, bool $counts) {
    $recruiter = User::factory()->create();
    app(ManageRecruits::class)->linkFor($recruiter);
    $recruit = $makeRecruit();

    Livewire::actingAs($recruit)->test('pages::supporters')->set('code', strtoupper($recruiter->referral_code))->call('applyCode')
        ->{$counts ? 'assertHasNoErrors' : 'assertHasErrors'}('code');

    expect(Referral::query()->where('referrer_id', $recruiter->id)->exists())->toBe($counts);
})->with([
    'new survivor' => [fn (): User => User::factory()->create(), true],
    'signed up long ago' => [fn (): User => User::factory()->create(['created_at' => now()->subDays(31)]), false],
    'joined before the recruiter' => [fn (): User => User::query()->oldest('id')->first(), false],
    'has a recruiter' => [fn (): User => recruitOf(User::factory()->create()), false],
    'has paid' => [fn (): User => tap(User::factory()->create(), paySupport(...)), false],
]);

test('recruits who finish their first day unlock looks at 1, 3, 5 and 10', function () {
    $recruiter = User::factory()->create();
    $unconfirmed = recruitOf($recruiter, ['email_verified_at' => null]);
    finishFirstDay($unconfirmed);
    recruitOf($recruiter);

    $this->artisan('referrals:reward')->assertSuccessful();
    expect(recruitingLooks($recruiter))->toBe([]);

    $unconfirmed->forceFill(['email_verified_at' => now()])->save();
    $this->artisan('referrals:reward');
    $this->artisan('referrals:reward');
    expect(recruitingLooks($recruiter))->toBe(['Recruiter Whistle'])
        ->and(recruitingLooks($unconfirmed))->toBe(['Fresh Boots', 'Vouched For'])
        ->and(ReferralReward::query()->count())->toBe(1);

    foreach (range(1, 9) as $i) {
        finishFirstDay(recruitOf($recruiter));
    }
    $this->artisan('referrals:reward');
    expect(recruitingLooks($recruiter))->toBe(['Recruiter Whistle', 'Pathfinder', 'Convoy PDA', 'Convoy Leader Jacket'])
        ->and($recruiter->fresh()->hasPremiumEntitlement())->toBeFalse();
});

test('a recruit who pays and stays earns an outfit, a free month and a nameplate', function () {
    $this->freezeTime();
    $recruiter = User::factory()->create();
    $recruit = recruitOf($recruiter);
    supportMonthly($recruit);
    paySupport($recruit);
    stripeWithCharges([charge()]);

    $this->travel(13)->days();
    $this->artisan('referrals:reward');
    expect(recruitingLooks($recruiter))->toBe([]);

    $this->travel(1)->days();
    $this->artisan('referrals:reward');
    $recruiter->refresh();
    expect(recruitingLooks($recruiter))->toBe(['Quartermaster Greatcoat'])
        ->and($recruiter->premium_until->isSameDay(now()->addMonthNoOverflow()))->toBeTrue()
        ->and($recruiter->monthsOfSupport())->toBe(1)
        ->and($recruiter->cosmetics()->where('name', 'Wasteland Ranger Set')->exists())->toBeTrue();
    Livewire::actingAs($recruiter)->test(Supporter::class)->assertSee('for recruiting a supporter')->assertDontSee('Renews automatically');

    $this->travel(76)->days();
    $this->artisan('referrals:reward');
    expect(recruitingLooks($recruiter))->toBe(['Quartermaster Greatcoat', 'Northern Lights Nameplate'])
        ->and($recruiter->fresh()->free_support_months)->toBe(1);
});

test('a refunded payment, or a recruit who stopped, earns nothing', function (array $charge, array $expected) {
    $recruiter = User::factory()->create();
    paySupport(recruitOf($recruiter));
    stripeWithCharges([charge($charge)]);

    $this->travel(91)->days();
    $this->artisan('referrals:reward');

    expect(recruitingLooks($recruiter))->toBe($expected);
})->with([
    'refunded' => [['amount_refunded' => 300], []],
    'stopped before 90 days' => [[], ['Quartermaster Greatcoat']],
]);

test('a paying recruiter gets the month off their next bill, tried again if Stripe fails', function () {
    $recruiter = User::factory()->create();
    $recruiter->forceFill(['stripe_id' => 'cus_recruiter'])->save();
    supportMonthly($recruiter);
    paySupport(recruitOf($recruiter));
    $stripe = stripeWithCharges([charge()]);
    $this->travel(14)->days();

    $stripe->isDown = true;
    $this->artisan('referrals:reward')->assertSuccessful();
    expect(ReferralReward::query()->exists())->toBeFalse();

    $stripe->isDown = false;
    $stripe->requests = [];
    $this->artisan('referrals:reward');
    $this->artisan('referrals:reward');

    expect($stripe->sent('/v1/customers/cus_recruiter/balance_transactions'))->toHaveCount(1)
        ->sequence(fn ($request) => $request->amount->toBe(-300))
        ->and($recruiter->fresh()->premium_until)->toBeNull();
});

test('a free month waits for a cancelled membership, and a lifetime supporter only gets the look', function () {
    $cancelled = User::factory()->create();
    supportMonthly($cancelled, now()->addDays(20));
    $lifetime = User::factory()->create();
    $lifetime->forceFill(['lifetime_supporter_at' => now()])->save();
    paySupport(recruitOf($cancelled));
    paySupport(recruitOf($lifetime));
    stripeWithCharges([charge()]);

    $this->travel(14)->days();
    $this->artisan('referrals:reward');
    expect(recruitingLooks($cancelled))->toBe([])
        ->and(recruitingLooks($lifetime))->toBe(['Quartermaster Greatcoat'])
        ->and($lifetime->fresh()->premium_until)->toBeNull();

    $this->travel(7)->days();
    $this->artisan('referrals:reward');
    expect(recruitingLooks($cancelled))->toBe(['Quartermaster Greatcoat'])
        ->and($cancelled->fresh()->free_support_months)->toBe(1);
});

test('supporting the Zone never gives the looks only recruiting does', function () {
    $supporter = User::factory()->create();
    $supporter->forceFill(['lifetime_supporter_at' => now(), 'premium_active' => true])->save();

    $this->artisan('supporters:grant-rewards');

    expect($supporter->cosmetics()->exists())->toBeTrue()
        ->and(recruitingLooks($supporter))->toBe([]);
    $this->get(route('supporters'))->assertDontSee('Fresh Boots');
});

test('the recruit page shows the link, the counts and what is unlocked', function () {
    $recruiter = User::factory()->create();
    finishFirstDay(recruitOf($recruiter));
    $this->artisan('referrals:reward');

    $this->actingAs($recruiter)->get(route('recruit.edit'))->assertOk();
    Livewire::test(Recruit::class)
        ->assertSee('/r/'.$recruiter->fresh()->referral_code)
        ->assertSeeInOrder(['Recruiter Whistle', 'Recruit 1 survivor', 'Yours', 'Pathfinder', 'Recruit 3 survivors', 'Locked']);
});

test('an admin makes a code, with a Stripe coupon that lasts as long on each plan', function () {
    $stripe = stripeWithCharges();

    Livewire::actingAs(User::factory()->admin()->create())->test(ManageDiscountCodes::class)
        ->set('code', 'friends25')
        ->set('percentOff', '25')
        ->set('months', '12')
        ->call('create')
        ->assertHasNoErrors()
        ->assertSee('25% off for 12 months');

    expect(DiscountCode::query()->sole())->code->toBe('FRIENDS25')->stripe_coupons->toBe(['monthly' => 'coupon_1', 'yearly' => 'coupon_2', 'lifetime' => 'coupon_3'])
        ->and(array_map(fn (array $coupon): array => [$coupon['duration'], $coupon['duration_in_months'] ?? null], $stripe->sent('/v1/coupons')))
        ->toBe([['repeating', 12], ['once', null], ['once', null]]);
});

test('no code is made when Stripe fails, and only admins can open the page', function () {
    stripeWithCharges()->isDown = true;

    Livewire::actingAs(User::factory()->admin()->create())->test(ManageDiscountCodes::class)
        ->set('code', 'FRIENDS25')->set('percentOff', '25')->call('create')
        ->assertHasErrors('code');
    expect(DiscountCode::query()->exists())->toBeFalse();

    $this->actingAs(User::factory()->create())->get(route('admin.discount-codes'))->assertForbidden();
});

test('a discount code shows its price and is sent to Stripe for the plans it covers', function () {
    $stripe = stripeWithCharges();
    $user = User::factory()->create();
    $code = DiscountCode::query()->create(['code' => 'BLACKFRIDAY', 'percent_off' => 33.33, 'months' => 12, 'stripe_coupons' => ['yearly' => 'coupon_y']]);

    $this->actingAs($user)->get('/r/blackfriday')->assertRedirect(route('supporters', ['code' => 'blackfriday']));
    Livewire::test('pages::supporters')->set('code', 'blackfriday')->call('applyCode')
        ->assertHasNoErrors()
        ->assertSee('33.33% off for 12 months (yearly only)')
        ->assertSee('£20.00')
        ->assertSee('£3.00');

    $this->post(route('supporters.checkout', 'yearly'))->assertRedirect('https://checkout.stripe.com/pay/cs_new');
    $this->post(route('supporters.checkout', 'monthly'));
    [$yearly, $monthly] = $stripe->sent('/v1/checkout/sessions');

    expect($yearly['discounts'])->toBe([['coupon' => 'coupon_y']])
        ->and($yearly['subscription_data']['metadata']['discount_code'])->toBe((string) $code->id)
        ->and($monthly)->not->toHaveKey('discounts')
        ->and($monthly['metadata'])->not->toHaveKey('discount_code');
});

test('a code is used up by paying with it, and refused once stopped, ended or used up', function (array $attributes) {
    $code = DiscountCode::query()->create(['code' => 'FAMILY50', 'percent_off' => 50, 'stripe_coupons' => ['monthly' => 'coupon_m'], ...$attributes]);
    $payer = User::factory()->create();
    $payer->forceFill(['stripe_id' => 'cus_1'])->save();
    DiscountCodeClaim::query()->create(['discount_code_id' => $code->id, 'user_id' => $payer->id]);

    event(new WebhookReceived(['type' => 'invoice.paid', 'data' => ['object' => [
        'id' => 'in_1', 'customer' => 'cus_1', 'amount_paid' => 150, 'currency' => 'gbp',
        'parent' => ['subscription_details' => ['metadata' => ['type' => 'supporter', 'plan' => 'monthly', 'discount_code' => (string) $code->id]]],
        'lines' => ['data' => [['period' => ['start' => now()->getTimestamp(), 'end' => now()->addMonth()->getTimestamp()]]]],
    ]]]));
    expect(DiscountCodeClaim::query()->sole()->paid_at)->not->toBeNull();

    Livewire::actingAs(User::factory()->create())->test('pages::supporters')->set('code', 'FAMILY50')->call('applyCode')->assertHasErrors('code');
})->with([
    'stopped' => [fn (): array => ['stopped_at' => now()]],
    'ended' => [fn (): array => ['expires_at' => now()->subMinute()]],
    'used up' => [['max_uses' => 1]],
]);
