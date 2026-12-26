# ExclusionZone

ExclusionZone is a text-based post-nuclear multiplayer RPG prototype built with Laravel 13, Livewire 4, Flux UI, Tailwind CSS, and Alpine.js. Survivors pick timed work in their city, come back to skill XP and loot, keep themselves fed and rested, and travel, fight, trade and talk their way across a world of 23 cities in 15 countries.

## Introduction

The game started from the MVP in `docs/spec.md` and has grown well past it (see the "Current state" note at the top of the spec).

What's in the game now:

- **World:** 23 cities in 15 countries, linked by timed travel routes (multi-leg journeys can be queued), each with its own actions, biome, weather and trouble. A public world map shows it all.
- **Work loops:** pick a city action and it repeats on a timer for up to 8 hours, paying out skill XP and loot each cycle, even while you're offline (`work:advance-loops` runs every minute).
- **Survival needs:** hunger, fatigue and health slow your timers; food, rest, medicine and radiation all matter.
- **Combat:** PvE fights against enemies, with weapons, armour, accuracy and defence, and a death and recovery flow.
- **Trouble:** danger waiting at the edge of some cities: fight, buy your way in, or run.
- **Gear and the pack:** equip wearables and weapons; some actions need gear or items.
- **Quests:** story quests and recurring jobs from field contacts, including multi-step ones.
- **Bazaar:** sell loot for scrip and buy supplies at each city's market.
- **Trading:** swap items with other survivors at trade posts.
- **Radio:** channel 7 chat across the Zone, with a history page.
- **Brain Scorcher and the library:** odd ways to turn items and time into progress.
- **Survivor's Manual:** guides, skills, locations, items, quests, an XP calculator and an FAQ.
- **Feedback and ideas:** players report bugs and vote on ideas; admins triage them.
- **Roles and staff tools:** `admin`, `moderator`, `premium`, `user` and `guest` roles, admin editors for the world, items, enemies, skills and quests, role changes with an audit log, and moderator mutes.
- **Supporters:** monthly, yearly or lifetime membership through Stripe, on top of any role. Cosmetics only: outfits, themes, flair, PDA skins, radio emotes and saved looks. Nobody buys strength. Set `STRIPE_KEY`, `STRIPE_SECRET` and `STRIPE_WEBHOOK_SECRET` to open it; the supporter page says "Opening soon" until then.

## Recruiting and discount codes

**In short:** every survivor has a link. A friend who joins through it, and the survivor who sent them, get looks nobody can buy. Discount codes go in the same box and take money off a membership instead.

| The recruit… | The recruit gets | The recruiter gets |
|---|---|---|
| signs up with a link or code | Fresh Boots radio emote | |
| confirms their email and finishes the first-day quests | Vouched For flair | a look at 1, 3, 5 and 10 recruits |
| becomes a supporter | | Quartermaster Greatcoat, and a free month each time, once 14 days have passed without a refund |
| is still a supporter 90 days later | | Northern Lights Nameplate |

- **Changing the rules:** the waiting times and limits are in `config/recruiting.php`. Each look is a row of `premium_cosmetics`, and its `recruiting_reward` says what earns it. A new look also needs its colours in `resources/css/app.css`.
- **How rewards are given:** `php artisan referrals:reward` runs daily, checks every recruit and gives what's been earned and not given yet. If Stripe fails, it tries again the next day.
- **What a free month does:** a paying supporter gets a month's price off their next bill, a lifetime supporter needs nothing, and anyone else becomes a supporter for a month.
- **Discount codes:** made at `/admin/discount-codes`, which creates a coupon in Stripe for each plan. Codes can be shared as links: `/r/CODE`. The Stripe key needs to write coupons, checkout sessions and customer balances, and read charges.

| Example | Percent off | Months | Plans | Other |
|---|---|---|---|---|
| Family | 50 | empty (for as long as they support) | all | a "most uses" limit |
| Friends | 25 | 12 | all | |
| Black Friday, a year for £20 | 33.33 | 12 | yearly | a last day |
| Black Friday, lifetime for £55 | 26.67 | empty | lifetime | a last day |

For completely free access, give a complimentary membership at `/admin/change-user-role` instead.

## Prerequisites

- PHP 8.3+
- Composer 2+
- Node.js 20+ and npm
- SQLite (default local setup)

## Installation

1. Clone the repository.
2. Install dependencies and bootstrap the app:

```bash
composer setup
```

`composer setup` runs:

- `composer install`
- `.env` creation from `.env.example` (if missing)
- `php artisan key:generate`
- `php artisan migrate --force`
- `npm install`
- `npm run build`

If you prefer manual setup:

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate
npm install
npm run build
```

## Usage

### Run the app locally

```bash
composer run dev
```

This starts Laravel, queue worker, and Vite concurrently.

### Playing

1. Open the home page and register or log in.
2. Enter the **City Menu**, pick an action and start a work loop.
3. Come back to collect XP and loot; eat, rest and equip what you find.
4. Sell at the bazaar, trade with other survivors, chat on the radio and take on quests.
5. Travel to connected cities for harder work, better loot and more trouble.
6. Use the moderation and admin tools when signed in with the right role.

The Survivor's Manual (`/manual`) explains every system in game terms.

## Testing and Validation

Run lint + test suite:

```bash
composer test
```

Run formatting checks only:

```bash
composer lint:check
```

Build frontend assets:

```bash
npm run build
```

## Bug / Issue Reporting

Please report bugs and feature requests using GitHub Issues:

- https://github.com/Dregozone/ExclusionZone/issues

When reporting, include:

- Steps to reproduce
- Expected vs actual behavior
- Environment details (PHP/Node versions, OS)
- Relevant logs or screenshots

## Documentation

Project planning and implementation documents:

- `docs/spec.md`: the original specification, with a note on what's built
- `docs/implementation-steps.md`: the original MVP build plan
- `docs/testPlan.md`: the test plan and coverage matrix
- `docs/opportunities.md`: the ranked backlog of what to build next

## License

MIT (as declared in `composer.json`).
