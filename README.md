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
