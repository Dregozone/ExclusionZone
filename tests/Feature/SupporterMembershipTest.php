<?php

use App\Actions\Game\CalculateWorkDuration;
use App\Actions\Game\FightEnemy;
use App\Livewire\Admin\ChangeUserRole;
use App\Livewire\Settings\DeleteUserForm;
use App\Livewire\Settings\Supporter;
use App\Models\CityAction;
use App\Models\Enemy;
use App\Models\PremiumCosmetic;
use App\Models\Role;
use App\Models\SupporterPayment;
use App\Models\User;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Stripe\ApiRequestor;
use Stripe\HttpClient\ClientInterface;

/**
 * Stands in for Stripe's API: records each request and answers with a canned response, or an error.
 */
function fakeStripe(int $status = 200): object
{
    $client = new class($status) implements ClientInterface
    {
        /** @var list<array{method: string, path: string, params: array<string, mixed>}> */
        public array $requests = [];

        public function __construct(private int $status) {}

        public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null)
        {
            $path = parse_url($absUrl, PHP_URL_PATH);
            $this->requests[] = ['method' => $method, 'path' => $path, 'params' => $params];

            $body = $this->status === 200
                ? match (true) {
                    str_starts_with($path, '/v1/customers') => ['id' => 'cus_new', 'object' => 'customer'],
                    str_starts_with($path, '/v1/checkout') => ['id' => 'cs_new', 'object' => 'checkout.session', 'url' => 'https://checkout.stripe.com/pay/cs_new'],
                    str_starts_with($path, '/v1/billing_portal') => ['id' => 'bps_1', 'object' => 'billing_portal.session', 'url' => 'https://billing.stripe.com/session/1'],
                    default => ['id' => basename($path), 'object' => 'subscription', 'status' => $method === 'delete' ? 'canceled' : 'active', 'items' => ['object' => 'list', 'data' => [['id' => 'si_1', 'object' => 'subscription_item', 'current_period_end' => now()->addMonth()->getTimestamp()]]]],
                }
            : ['error' => ['message' => 'Stripe is down', 'type' => 'api_error']];

            return [json_encode($body), $this->status, []];
        }

        /**
         * @return array<string, mixed>|null
         */
        public function sent(string $path): ?array
        {
            return collect($this->requests)->last(fn (array $request): bool => $request['path'] === $path)['params'] ?? null;
        }
    };
    ApiRequestor::setHttpClient($client);

    return $client;
}

afterEach(fn () => ApiRequestor::setHttpClient(null));

/**
 * Post a webhook signed the way Stripe signs them.
 *
 * @param  array<string, mixed>  $object
 */
function stripeSends(string $type, array $object, ?string $secret = 'whsec_test'): TestResponse
{
    $body = json_encode(['id' => 'evt_1', 'object' => 'event', 'type' => $type, 'data' => ['object' => $object]]);
    $time = time();

    return test()->call('POST', '/stripe/webhook', server: [
        'HTTP_STRIPE_SIGNATURE' => "t={$time},v1=".hash_hmac('sha256', "{$time}.{$body}", $secret),
        'CONTENT_TYPE' => 'application/json',
    ], content: $body);
}

function stripeCustomer(array $attributes = []): User
{
    $user = User::factory()->create();
    $user->forceFill(['stripe_id' => 'cus_1', ...$attributes])->save();

    return $user;
}

function paidInvoice(string $id, DateTimeInterface $from, DateTimeInterface $until): array
{
    return [
        'id' => $id,
        'customer' => 'cus_1',
        'amount_paid' => 300,
        'currency' => 'gbp',
        'parent' => ['subscription_details' => ['subscription' => 'sub_1', 'metadata' => ['type' => 'supporter', 'plan' => 'monthly']]],
        'lines' => ['data' => [['period' => ['start' => $from->getTimestamp(), 'end' => $until->getTimestamp()]]]],
    ];
}

function paidLifetimeSession(array $attributes = []): array
{
    return [
        'id' => 'cs_1',
        'customer' => 'cus_1',
        'metadata' => ['type' => 'supporter', 'plan' => 'lifetime'],
        'payment_status' => 'paid',
        'payment_intent' => 'pi_1',
        'amount_total' => 7500,
        'currency' => 'gbp',
        ...$attributes,
    ];
}

function ownsLook(User $user, string $name): bool
{
    return $user->cosmetics()->where('name', $name)->exists();
}

function runningSubscription(User $user, string $stripeId = 'sub_1'): void
{
    $user->subscriptions()->create(['type' => 'supporter', 'stripe_id' => $stripeId, 'stripe_status' => 'active', 'stripe_price' => 'price_1', 'quantity' => 1]);
}

test('anyone can read the plans, what they cost and what they unlock', function () {
    $this->get(route('supporters'))
        ->assertOk()
        ->assertSeeInOrder(['Monthly', '£3.00', 'a month', 'Yearly', '£30.00', 'a year', 'Lifetime', '£75.00', 'once'])
        ->assertSee('Log in to support')
        ->assertSee('Starter kit')
        ->assertSee('Geiger Tap')
        ->assertSee('Lifetime supporters');
});

test('nobody can pay until both Stripe secrets are set', function (string $missing) {
    config([$missing => null]);
    $stripe = fakeStripe();

    $this->actingAs(User::factory()->create())->get(route('supporters'))->assertSee('Opening soon');
    $this->from(route('supporters'))->post(route('supporters.checkout', 'monthly'))
        ->assertRedirect(route('supporters'))
        ->assertSessionHas('toast.text', 'Supporter memberships are not open yet.');

    expect($stripe->requests)->toBe([]);
})->with(['cashier.secret', 'cashier.webhook.secret']);

test('a guest is asked to sign in before paying', function () {
    $this->post(route('supporters.checkout', 'monthly'))->assertRedirect(route('login'));
});

test('choosing a plan sends the survivor to Stripe with its price', function (string $plan, string $mode, int $amount, ?string $interval) {
    $stripe = fakeStripe();
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('supporters.checkout', $plan))->assertRedirect('https://checkout.stripe.com/pay/cs_new');

    $session = $stripe->sent('/v1/checkout/sessions');
    expect($session)
        ->mode->toBe($mode)
        ->customer->toBe('cus_new')
        ->and($session['line_items'][0]['price_data'])->unit_amount->toBe($amount)->currency->toBe('gbp')
        ->and($session['line_items'][0]['price_data']['recurring']['interval'] ?? null)->toBe($interval)
        ->and(($mode === 'payment' ? $session : $session['subscription_data'])['metadata'])->toMatchArray(['type' => 'supporter', 'plan' => $plan])
        ->and($user->fresh()->hasPremiumEntitlement())->toBeFalse();
})->with([
    'monthly' => ['monthly', 'subscription', 300, 'month'],
    'yearly' => ['yearly', 'subscription', 3000, 'year'],
    'lifetime' => ['lifetime', 'payment', 7500, null],
]);

test('a member cannot start a second membership but can go lifetime, and a lifetime supporter pays nothing more', function () {
    $stripe = fakeStripe();
    $member = User::factory()->create();
    runningSubscription($member);

    $this->actingAs($member)->post(route('supporters.checkout', 'yearly'))->assertSessionHas('toast.variant', 'danger');
    expect($stripe->requests)->toBe([]);
    $this->post(route('supporters.checkout', 'lifetime'))->assertRedirect('https://checkout.stripe.com/pay/cs_new');

    $lifetime = User::factory()->create();
    $lifetime->forceFill(['lifetime_supporter_at' => now()])->save();
    $this->actingAs($lifetime)->post(route('supporters.checkout', 'lifetime'))->assertSessionHas('toast.variant', 'danger');
});

test('an outage at Stripe is explained instead of failing', function () {
    fakeStripe(500);

    $this->actingAs(User::factory()->create())->post(route('supporters.checkout', 'monthly'))
        ->assertRedirect()
        ->assertSessionHas('toast.text', fn (string $text): bool => str_contains($text, 'You have not been charged'));
});

test('a paid month activates the membership and hands over the starter kit once', function () {
    $user = stripeCustomer();
    $invoice = paidInvoice('in_1', now(), now()->addMonth());

    stripeSends('invoice.paid', $invoice)->assertOk();
    stripeSends('invoice.paid', $invoice)->assertOk();

    $user->refresh();
    expect($user->hasPremiumEntitlement())->toBeTrue()
        ->and($user->premium_until->isSameDay(now()->addMonth()->addDays(3)))->toBeTrue()
        ->and($user->monthsOfSupport())->toBe(1)
        ->and(ownsLook($user, 'Wasteland Ranger Set'))->toBeTrue()
        ->and(ownsLook($user, 'Cherenkov Glow'))->toBeFalse()
        ->and(ownsLook($user, 'Founder Seal'))->toBeFalse();

    stripeSends('invoice.paid', paidInvoice('in_2', now()->addMonth(), now()->addMonths(2)))->assertOk();
    expect(ownsLook($user, 'Cherenkov Glow'))->toBeTrue()
        ->and($user->fresh()->monthsOfSupport())->toBe(2);
});

test('a paid year unlocks the whole monthly track but not the lifetime pieces', function () {
    $user = stripeCustomer();

    stripeSends('invoice.paid', paidInvoice('in_1', now(), now()->addYear()))->assertOk();

    expect(SupporterPayment::query()->sole()->plan->value)->toBe('yearly')
        ->and(ownsLook($user, 'Gold Dosimeter PDA'))->toBeTrue()
        ->and(ownsLook($user, 'Founder Seal'))->toBeFalse();
});

test('a lifetime payment never runs out and stops a running membership from renewing', function () {
    $stripe = fakeStripe();
    $user = stripeCustomer();
    runningSubscription($user);

    stripeSends('checkout.session.completed', paidLifetimeSession())->assertOk();

    $this->travel(30)->years();
    expect($user->fresh()->hasPremiumEntitlement())->toBeTrue()
        ->and(ownsLook($user, 'Founder Seal'))->toBeTrue()
        ->and(ownsLook($user, 'Reactor Core Nameplate'))->toBeTrue()
        ->and($stripe->sent('/v1/subscriptions/sub_1'))->toMatchArray(['cancel_at_period_end' => true]);
});

test('a lifetime checkout that is not paid yet unlocks nothing until it is', function () {
    $user = stripeCustomer();

    stripeSends('checkout.session.completed', paidLifetimeSession(['payment_status' => 'unpaid']))->assertOk();
    expect($user->fresh()->hasPremiumEntitlement())->toBeFalse();

    stripeSends('checkout.session.async_payment_succeeded', paidLifetimeSession())->assertOk();
    expect($user->fresh()->hasPremiumEntitlement())->toBeTrue();
});

test('a message not signed by Stripe is refused', function () {
    $user = stripeCustomer();

    stripeSends('checkout.session.completed', paidLifetimeSession(), secret: 'whsec_wrong')->assertForbidden();

    expect($user->fresh()->hasPremiumEntitlement())->toBeFalse();
});

test('payments for something else on the same Stripe account are ignored', function () {
    $user = stripeCustomer();

    stripeSends('checkout.session.completed', paidLifetimeSession(['metadata' => ['type' => 'mug']]))->assertOk();
    stripeSends('invoice.paid', ['parent' => null, ...array_diff_key(paidInvoice('in_1', now(), now()->addMonth()), ['parent' => 0])])->assertOk();

    expect($user->fresh()->hasPremiumEntitlement())->toBeFalse()
        ->and(SupporterPayment::query()->exists())->toBeFalse();
});

test('a lapsed member keeps and can wear what they received but gets nothing new', function () {
    $this->travelTo('2027-02-20 12:00:00');
    $user = stripeCustomer();
    stripeSends('invoice.paid', paidInvoice('in_1', now(), now()->addDays(5)))->assertOk();
    $this->travelTo('2027-03-02 12:00:00');

    $this->artisan('supporters:grant-rewards')->assertSuccessful();

    $user->refresh();
    expect($user->hasPremiumEntitlement())->toBeFalse()
        ->and(ownsLook($user, 'Midwinter Watch Coat'))->toBeTrue()
        ->and(ownsLook($user, 'Spring Thaw Poncho'))->toBeFalse();

    $coat = PremiumCosmetic::query()->where('name', 'Midwinter Watch Coat')->sole();
    $this->actingAs($user)->post(route('cosmetics.store'), ['premium_cosmetic_id' => $coat->id])->assertRedirect(route('dashboard'));
    expect($user->cosmeticLoadout()->value('outfit_skin_id'))->toBe($coat->id);
});

test('an active supporter receives a new season when it starts', function () {
    $this->travelTo('2027-02-20 12:00:00');
    $user = User::factory()->premium()->create();
    expect(ownsLook($user, 'Spring Thaw Poncho'))->toBeFalse();

    $this->travelTo('2027-03-01 05:00:00');
    $this->artisan('supporters:grant-rewards')->assertSuccessful();

    expect(ownsLook($user, 'Spring Thaw Poncho'))->toBeTrue();
});

test('cancelling at once ends the membership at once, and the rewards stay', function () {
    $user = stripeCustomer();
    stripeSends('invoice.paid', paidInvoice('in_1', now(), now()->addMonth()))->assertOk();
    $this->travel(1)->days();

    stripeSends('customer.subscription.deleted', ['id' => 'sub_1', 'customer' => 'cus_1', 'ended_at' => now()->getTimestamp(), 'metadata' => ['type' => 'supporter']])->assertOk();

    expect($user->fresh()->hasPremiumEntitlement())->toBeFalse()
        ->and(ownsLook($user, 'Wasteland Ranger Set'))->toBeTrue();
});

test('a refunded lifetime payment gives back what it unlocked', function () {
    $user = stripeCustomer();
    stripeSends('checkout.session.completed', paidLifetimeSession())->assertOk();
    $user->cosmeticLoadout()->update(['profile_flair_id' => PremiumCosmetic::query()->where('name', 'Founder Seal')->value('id')]);

    stripeSends('charge.refunded', ['id' => 'ch_1', 'customer' => 'cus_1', 'payment_intent' => 'pi_1', 'refunded' => false])->assertOk();
    expect($user->fresh()->hasPremiumEntitlement())->toBeTrue();

    stripeSends('charge.refunded', ['id' => 'ch_1', 'customer' => 'cus_1', 'payment_intent' => 'pi_1', 'refunded' => true])->assertOk();
    expect($user->fresh()->hasPremiumEntitlement())->toBeFalse()
        ->and($user->cosmetics()->exists())->toBeFalse()
        ->and($user->cosmeticLoadout()->value('profile_flair_id'))->toBeNull();
});

test('supporter settings show where the membership stands', function () {
    $user = stripeCustomer();
    Livewire::actingAs($user)->test(Supporter::class)->assertSee('You are not a supporter yet.');
    Livewire::actingAs($user)->withQueryParams(['checkout' => 'done'])->test(Supporter::class)->assertSee('Waiting for the payment to be confirmed');

    stripeSends('invoice.paid', paidInvoice('in_1', now(), now()->addMonth()))->assertOk();
    Livewire::actingAs($user->fresh())->test(Supporter::class)
        ->assertSee('Renews automatically')
        ->assertSee('Next reward at 2 months of support')
        ->assertSee('Cherenkov Glow');
});

test('a supporter manages payments in the Stripe portal', function () {
    fakeStripe();

    $this->actingAs(stripeCustomer())->post(route('supporter.portal'))->assertRedirect('https://billing.stripe.com/session/1');
});

test('deleting an account cancels its membership first, and waits if Stripe cannot be reached', function () {
    $user = stripeCustomer();
    runningSubscription($user);
    fakeStripe(500);
    Livewire::actingAs($user)->test(DeleteUserForm::class)->set('password', 'password')->call('deleteUser')->assertHasErrors('password');
    expect($user->fresh())->not->toBeNull();

    $stripe = fakeStripe();
    Livewire::actingAs($user)->test(DeleteUserForm::class)->set('password', 'password')->call('deleteUser')->assertHasNoErrors();
    expect(User::query()->find($user->id))->toBeNull()
        ->and(collect($stripe->requests)->contains(fn (array $request): bool => $request['method'] === 'delete' && $request['path'] === '/v1/subscriptions/sub_1'))->toBeTrue();
});

test('an admin gives a moderator a complimentary membership without changing their role', function () {
    $moderator = User::factory()->asRole('moderator')->create();

    Livewire::actingAs(User::factory()->admin()->create())->test(ChangeUserRole::class)
        ->set('selectedUserId', $moderator->id)
        ->call('toggleComplimentaryMembership');

    $moderator->refresh();
    expect($moderator)->role_key->toBe('moderator')
        ->and($moderator->hasPremiumEntitlement())->toBeTrue()
        ->and(ownsLook($moderator, 'Gold Dosimeter PDA'))->toBeTrue()
        ->and(ownsLook($moderator, 'Founder Seal'))->toBeFalse();
});

test('premium can no longer be given as a role', function () {
    $admin = User::factory()->admin()->create();
    $target = User::factory()->create();

    $this->actingAs($admin)->post(route('admin.roles.update'), ['target_user_id' => $target->id, 'role_key' => 'premium'])->assertSessionHasErrors('role_key');
    expect($target->fresh()->role_key)->toBe('user');
});

test('survivors with the old premium role become users with a complimentary membership and their cosmetics', function () {
    $user = User::factory()->asRole('premium')->create();
    $user->cosmeticLoadout()->update(['ui_theme_id' => PremiumCosmetic::query()->where('name', 'Retro CRT Theme')->value('id')]);
    $lapsed = User::factory()->create();
    $lapsed->cosmeticLoadout()->update(['ui_theme_id' => PremiumCosmetic::query()->where('name', 'Retro CRT Theme')->value('id')]);
    $migration = require database_path('migrations/2026_12_25_100011_seed_supporter_cosmetics_and_move_premium_role.php');
    $migration->down();
    $migration->up();

    $user->refresh();
    expect($user)->role_id->toBe(Role::query()->where('key', 'user')->value('id'))
        ->and($user->hasPremiumEntitlement())->toBeTrue()
        ->and(ownsLook($user, 'Retro CRT Theme'))->toBeTrue()
        ->and($user->equippedCosmetic('uiTheme')?->name)->toBe('Retro CRT Theme')
        ->and($lapsed->cosmeticLoadout()->value('ui_theme_id'))->toBeNull();
});

test('nothing a supporter can own changes stats, timers or rewards', function () {
    $regular = User::factory()->create();
    $supporter = User::factory()->create();
    $supporter->forceFill(['lifetime_supporter_at' => now(), 'premium_active' => true])->save();
    $supporter->cosmetics()->attach(PremiumCosmetic::query()->pluck('id'), ['received_at' => now()]);

    foreach (PremiumCosmetic::LOADOUT_COLUMNS as $type => $column) {
        $supporter->cosmeticLoadout()->update([$column => PremiumCosmetic::query()->where('cosmetic_type', $type)->value('id')]);
    }

    $measure = function (User $user): array {
        $user = $user->fresh();

        return [
            'timers' => CityAction::query()->get()->map(fn (CityAction $action): int => app(CalculateWorkDuration::class)->forCityAction($user, $action))->all(),
            'odds' => Enemy::query()->get()->map(fn (Enemy $enemy): array => app(FightEnemy::class)->odds($user, $enemy))->all(),
            'bonuses' => array_map(fn (string $bonus): int => $user->equipmentBonusPercent($bonus), array_keys(config('equipment.caps'))),
            'stats' => $user->only(['health', 'hunger', 'fatigue', 'scrip']),
            'skills' => $user->skills->pluck('level', 'skill_id')->all(),
            'pack' => $user->inventoryItems()->count(),
        ];
    };

    expect($measure($supporter))->toEqual($measure($regular))
        ->and(PremiumCosmetic::query()->where('gameplay_bonus', '!=', 'none')->exists())->toBeFalse();
});
