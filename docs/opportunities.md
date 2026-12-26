# Opportunity Identification

An investigation of Exclusion Zone as it stands (late November 2026, after #113), to find the highest
value work to do next. It covers what the game is for, how it could succeed or fail, how it looks to
different kinds of player, and a ranked backlog of implementation paths. Every item has an ID
(`OPP-xx`) so it can be picked up as its own issue and pull request.

---

## 1. What the project is

**Exclusion Zone is a browser-based, text-first, persistent multiplayer survival RPG** in the
style of Syrnia/RuneScape-era idle-action games, set ten years after a nuclear war. A survivor
stands in one of 23 real-world cities, starts a timed work loop (scavenge, fish, hunt, cook, craft,
fight, study), and comes back to collect XP, loot and scrip. Around that loop sit survival needs
(hunger, fatigue, health, radiation, weather), travel between cities, trouble on arrival, quests,
a bazaar economy, player-to-player trading, a global radio channel and a public Survivor's Manual.
Premium is promised as cosmetic-only.

### What it promises the player (the success criteria)

| # | Promise | Where it lives today |
|---|---|---|
| S1 | A loop I can start in seconds and come back to later, with progress made while I was away | Work loops (`AdvanceWorkLoop`, `work:advance-loops` every minute, 8-hour cap) |
| S2 | Long-term character growth that feels earned | 13 skills, linear `level × 100` XP curve, gear, quests |
| S3 | A world worth exploring, where place matters | 23 cities, per-city actions, weather, trouble, radiation, bazaar stock, travel routes |
| S4 | Meaningful risk and decisions | Survival needs, death with pack loss and recovery, fight odds, trouble choices |
| S5 | Other people in the world | Radio (channel 7), face-to-face trading at trade posts, high scores |
| S6 | Fair play: no pay-to-win | Cosmetic-only premium in the spec |
| S7 | Low friction: runs in a browser, on a phone, no install | Livewire + Flux, mobile layouts, public manual |

### What would make it fail

| # | Failure mode | Why it is a real risk here |
|---|---|---|
| F1 | **New players bounce in the first session.** | Lots of systems (needs, PDA tabs, gear, scrip, quests) arrive at once; no guided first ten minutes; the landing page still says "Twelve places left standing" while there are 23. |
| F2 | **Players don't come back.** | Nothing reaches them when they are away: no email, push or PWA notification when a loop ends, a survivor dies or a trade is offered. The 8-hour cap ends loops silently. |
| F3 | **The world feels empty.** | Multiplayer is one global radio channel and same-city trading. With a small population, the chance two people are in the same city at the same time is low, so trading rarely happens. No groups, factions, or shared goals. |
| F4 | **Progression flattens or runs out.** | Linear XP curve, 5 enemies, 4 trouble types, 25 quests. Veteran/expert tiers from the spec (25-49, 50+) have little content behind them. |
| F5 | **The economy breaks.** | Scrip enters from bazaar sales and leaves only through bazaar purchases (trouble buy-ins and death take items, not scrip). Without more sinks or any tracking, inflation or a single dominant money-making action is likely. |
| F6 | **No way to pay the bills.** | Premium cosmetics exist in the database, but there is no way to buy premium, and equipped cosmetics change nothing visible. The project has no revenue path. |
| F7 | **Toxicity or abuse drives people away.** | Radio has no rate limit and no message removal; the `moderate_chat_messages` task is seeded but unused; the mute endpoint has no UI. |
| F8 | **Unfinished hooks undermine trust.** | The city menu still offers "Scout combat contracts — Preview PvE and PvP danger hooks for the next pass", which answers with a placeholder message. |
| F9 | **The team can't see what's working.** | The daily stats API reports sign-ups, logins and 7/30-day active counts only: no retention cohorts, funnel, or per-action/economy data to steer balance. |
| F10 | **Operational fragility.** | Game progress depends on the scheduler running every minute and Reverb for realtime. If either stops, loops stall and chat freezes with no alert. |

---

## 2. Viewpoints and personas

Each persona is a real slice of the target audience (or just outside it). For each: what success
looks like to them, and where they would fall off today.

| Persona | Wants | Succeeds when… | Falls off today because… | Addressed by |
|---|---|---|---|---|
| **The Returning Syrnia/RuneScape veteran** (core) | Deep skilling, efficient routes, numbers | Clear XP rates, long goals, rare drops, high-score rivalry | Linear curve with thin late content; high scores are per-skill only; little to chase past mid levels | OPP-10, 11, 12, 13, 20 |
| **The Commuter / idle player** (core, mobile) | Two-minute check-ins, progress while away | Starts an 8-hour loop at breakfast, is told when it's done | No notifications, no PWA, loop cap ends silently | OPP-05, 06, 07, 08 |
| **The Curious Newcomer** (acquisition) | To understand quickly whether it's fun | A guided first quest, first level-up in 2 minutes, first trade explained | Dropped into a dense dashboard; landing copy is stale | OPP-01, 02, 03, 04 |
| **The Social Player / roleplayer** | Company, a story, a crew | Talks to people nearby, joins a group, works towards something shared | One global channel; no city/local chat, groups, or profiles | OPP-15, 16, 17, 18, 19 |
| **The Trader / economist** | Markets to read and play | Lists items, buys while the other party is offline, sees price history | Trading needs both players in the same city at the same time | OPP-14, 21, 22 |
| **The Competitor / PvP-curious** | To test themselves against people | Opt-in duels, territory, seasonal ladders | No PvP; the combat hook is a placeholder | OPP-12, 20, 23 |
| **The Supporter** (revenue) | To pay for something they enjoy without feeling they cheated | Buys premium, sees their cosmetics on screen and in chat | Can't buy premium; cosmetics have no visible effect | OPP-24, 25, 26 |
| **The Moderator / admin** (operator) | To keep the space healthy and tune the game | Removes a message from the radio, sees economy and retention numbers | No moderation UI, no rate limits, limited metrics | OPP-27, 28, 29, 30, 31 |
| **The Accessibility-dependent player** (wider) | To play with a screen reader, keyboard or low vision | A text game should be the most accessible kind | No audit done; heavy icon/colour use in PDA and meters | OPP-32 |

---

## 3. What the code review turned up

Concrete gaps found while reading the code. These feed the backlog below.

1. **Premium can't be bought, and does nothing visible.** `premium_cosmetics` and
   `user_cosmetic_loadouts` exist and `EquipPremiumCosmetic` saves a loadout, but nothing in the
   layouts, radio or high scores reads the loadout. Premium is granted only by an admin role change.
2. **Chat moderation is half-built.** `moderate_chat_messages` is in the role/task matrix but is not
   used anywhere. `ModerationController::store` (mutes) has no form in any view. `SendRadioMessage`
   has no rate limit.
3. **Placeholder content on the main screen.** The "Scout combat contracts" hook in
   `BuildCityMenuData` returns "Contracted fights are wired in as the next gameplay layer."
4. **Stale copy.** The landing page says "Twelve places left standing"; the README says "6
   countries and 12 cities". The database has 23 cities.
5. **No player-facing notifications.** The only mail is to the admin (`NewUserSignedUp`,
   `NewUserSignUpBurst`). There is no web manifest or service worker.
6. **Trading is synchronous and co-located** (`EnsurePlayersCanTrade`): both players must be in the
   same trade-post city.
7. **Content depth is shallow at the top.** 81 city actions, 68 items, 25 quests, but only 5 enemies
   and 4 trouble types. The spec's Construction skill has no buildings to construct.
8. **The XP curve is linear** (`UserSkill::xpForNextLevel()` = `level × 100`), so the time to level
   grows slowly and late levels don't feel like milestones.
9. **Metrics are acquisition-only** (`DailyStatsController`).
10. **Open questions from the spec are still open** (spec §11): PvP policy, premium as role vs
    subscription, dynamic weather/trouble, realtime scope.

---

## 4. Backlog of implementation paths

**Value**: how much it moves the success criteria / failure modes (H/M/L).
**Size**: S ≈ one small PR, M ≈ one solid PR, L ≈ several PRs or a design decision first.
**Tier**: suggested build order. Tier 1 is the cheapest route to more players staying.

### Tier 1 — Keep the players you get (do first)

| ID | Opportunity | Value | Size | Fixes |
|---|---|---|---|---|
| OPP-01 | **Guided first session.** A short scripted "first day" quest chain on sign-up: start a loop, collect, eat, equip, sell at the bazaar, travel once. PDA tabs light up one at a time instead of all at once. | H | M | F1 |
| OPP-02 | **Fast first win.** Make the first level-up and first loot drop land within ~2 minutes (shorter first cycle, guaranteed starter drop), with a celebratory toast. | H | S | F1 |
| OPP-03 | **Fix stale and placeholder copy.** Landing "Twelve places" → live city count; README world numbers; remove or replace the "Scout combat contracts" hook until combat contracts exist. | M | S | F1, F8 |
| OPP-04 | **Landing page that sells the loop.** Short animated example of a loop finishing, screenshots, live "survivors online / cities" counter, link to the manual's getting-started guide. | M | S | F1 |
| OPP-05 | **"Your work is done" notifications.** Opt-in email (and later web push) when a loop hits its 8-hour cap, a survivor dies, a trade is offered, or recovery ends. Per-type toggles in settings. | H | M | F2 |
| OPP-06 | **Installable PWA.** Web manifest, icons, service worker for offline shell, and web push channel for OPP-05. Makes the commuter loop feel native on phones. | H | M | F2, S7 |
| OPP-07 | **Daily / weekly contracts.** Three rotating contracts per day ("Catch 20 fish in Gdansk"), with a streak bonus. A reason to log in every day that uses existing actions. | H | M | F2, F4 |
| OPP-08 | **Queue the next loop.** Let players queue a second action (or a travel + action) to start when the first ends or hits its cap, extending offline play without raising the cap. (Builds on the existing multi-leg travel queue, `user_works.queued_city_ids`.) | M | M | F2, S1 |
| OPP-09 | **Retention metrics.** Add D1/D7/D30 cohort retention, onboarding funnel steps, loops started/finished per day and top actions to the daily stats API. Measure before tuning. | H | S | F9 |

### Tier 2 — Give them something to chase

| ID | Opportunity | Value | Size | Fixes |
|---|---|---|---|---|
| OPP-10 | **Rework the XP curve.** Move from linear to a gentle exponential curve with tier milestones (10/25/50) that unlock titles and actions, matching the spec's novice → expert tiers. Include a migration that keeps players' levels. | H | M | F4, S2 |
| OPP-11 | **Late-game content pass.** More enemies (5 → 15+), more trouble types (4 → 10+), and veteran/expert actions in each city's speciality (e.g. Pripyat reactor core, Tokyo secure sectors). Mostly data via the existing admin screens and seed migrations. | H | M | F4 |
| OPP-12 | **Combat contracts (PvE bosses).** Replace the placeholder hook with timed boss contracts per city, rare loot tables and a kill board. | H | L | F4, F8 |
| OPP-13 | **Achievements & titles.** Milestones across skills, travel (visit every city), survival (survive a storm at critical health) and economy, shown on the profile and next to the name in radio. | M | M | F4, S2 |
| OPP-14 | **Crafting chains with trade value.** Multi-step recipes that need items from different continents, so travel and trading have a purpose (e.g. Manaus herbs + Tokyo electronics → advanced medkit). | M | M | F3, F4, F5 |

### Tier 3 — Make the world feel inhabited

| ID | Opportunity | Value | Size | Fixes |
|---|---|---|---|---|
| OPP-15 | **City (local) radio channels.** A channel per city alongside the global channel 7, and a "who's here" list on the city menu. | H | M | F3, S5 |
| OPP-16 | **Public survivor profiles.** Name, cosmetic nameplate, skills summary, achievements, current city (opt-out), join date. Link from radio, trades and high scores. | M | S | F3, S5 |
| OPP-17 | **Crews (small groups).** Up to ~10 survivors, a private channel, shared stash, and crew contracts. | H | L | F3 |
| OPP-18 | **World events.** Server-wide timed events (radiation storm over Europe, supply drop in Detroit) that boost certain actions or spawn bosses; announced on the radio. Builds on `RollCityWeather`. | H | M | F3, F4 |
| OPP-19 | **Community goals.** Everyone contributes materials to rebuild something in a city (a clinic in Kyiv unlocks a healing action there). Gives the Construction skill a purpose. | M | L | F3, F4 |
| OPP-20 | **Richer high scores.** Total level, weekly gains, per-city leaderboards, and seasonal ladders that reset cosmetically. | M | S | F4 |

### Tier 4 — A healthy economy

| ID | Opportunity | Value | Size | Fixes |
|---|---|---|---|---|
| OPP-21 | **Asynchronous market listings.** List items at a trade post for a price; anyone at any trade post can buy (with a delivery fee or travel requirement). Fixes the "both online in the same city" problem. | H | L | F3, F5 |
| OPP-22 | **Scrip sinks and economy telemetry.** Gear repair/degradation, travel fares on long routes, listing fees; plus a daily report of scrip created vs destroyed and top earning actions. | H | M | F5, F9 |
| OPP-23 | **Opt-in PvP.** Decide the PvP policy first (spec §11.2). Suggested: opt-in duels at trade posts, no item loss, ranked ladder. Later: lawless zones (Pripyat) with real risk. | M | L | S5 |

### Tier 5 — Sustain the project

| ID | Opportunity | Value | Size | Fixes |
|---|---|---|---|---|
| OPP-24 | **Make cosmetics visible.** Render the equipped UI theme across the app, the nameplate/flair in radio, profiles and high scores, and the outfit on the city menu. Without this, premium has nothing to sell. | H | S | F6 |
| OPP-25 | **Premium purchase flow.** *Built (#140, #159).* Decide role vs subscription (spec §11.1; recommendation: an entitlement layered over the base role, so moderators can also be premium). Add a payment provider (needs dependency approval) and a supporter page. | H | L | F6 |
| OPP-26 | **More cosmetic inventory.** *Built (#140, #159).* Seasonal outfits, radio emotes, PDA skins, cosmetic loadout slots (spec §9). Only worth doing after OPP-24 and OPP-25. | M | M | F6 |

### Tier 6 — Safety, operations and quality

| ID | Opportunity | Value | Size | Fixes |
|---|---|---|---|---|
| OPP-27 | **Finish chat moderation.** Use the `moderate_chat_messages` task: moderators can hide a radio message and mute a survivor from the radio itself; muted survivors see why and until when; audit log. | H | S | F7 |
| OPP-28 | **Radio rate limiting and filtering.** Per-user send limit, duplicate-message guard, configurable word filter, link stripping for new accounts. | H | S | F7 |
| OPP-29 | **Player reports.** Report a message or survivor from the radio/profile into the existing admin feedback inbox. | M | S | F7 |
| OPP-30 | **Scheduler and Reverb health checks.** Record the last `work:advance-loops` run and alert the admin (in the heartbeat email/daily stats) if it is late; show a "radio reconnecting" state when Echo drops. | M | S | F10 |
| OPP-31 | **Balance dashboard for admins.** XP/hour and scrip/hour per action, death causes, most-used routes. Turns the admin content screens into a tuning tool. | M | M | F5, F9 |
| OPP-32 | **Accessibility pass.** Screen reader labels on PDA icons and meters, keyboard navigation for tabs, colour-independent status, reduced-motion setting. A text game can lead here. | M | M | S7 |
| OPP-33 | **City menu performance budget.** `BuildCityMenuData` (674 lines) feeds an 890-line dashboard and an 817-line PDA. Profile query count and payload, lazy-load PDA tabs. Keeps mobile check-ins fast. | M | M | S7 |
| OPP-34 | **Bring the docs up to date.** `docs/spec.md`, `docs/implementation-steps.md` and the README describe the original 12-city MVP. Record the decisions on spec §11 as they are made. | L | S | — |

---

## 5. Suggested first wave

If only a handful of PRs go out next, these give the most return for the effort, in this order:

1. **OPP-03** Fix stale and placeholder copy (S): cheap, removes visible rough edges.
2. **OPP-09** Retention metrics (S): every later change can be measured.
3. **OPP-27 + OPP-28** Chat moderation and rate limiting (S + S): protect the community before
   growing it.
4. **OPP-01 + OPP-02** Guided first session and fast first win (M + S): the biggest lever on
   new-player drop-off.
5. **OPP-05** Notifications when work is done (M): the biggest lever on players coming back.
6. **OPP-07** Daily contracts (M): a daily habit built from content that already exists.
7. **OPP-24** Make cosmetics visible (S): makes premium real before any payment work.

## 6. Decisions only the owner can make

These block some items above and are worth settling first:

- **PvP policy** (OPP-23): decided, opt-in duels at trade posts with no item loss.
- **Premium model** (OPP-25): role, or entitlement on top of the role? Which payment provider? (A
  new dependency needs approval.)
- **Notification channels** (OPP-05/06): email only to start, or email plus web push?
- **Economy direction** (OPP-21/22): player-driven market with fees, or keep trading face-to-face
  as a deliberate design choice?
- **Seasons** (OPP-20): are seasonal resets wanted (cosmetic only), or is progress permanent?

## 7. Issues raised from this report

One issue per group, each written so an agent can pick it up and open a PR. Listed in suggested
build order. #139 and #140 wait on the owner decisions in section 6.

| Issue | Opportunities |
|---|---|
| #116 | OPP-03, OPP-34: stale copy, placeholder hook, docs |
| #117 | OPP-09, OPP-30: retention metrics, scheduler health |
| #118 | OPP-27, OPP-28, OPP-29: radio moderation, rate limits, reports |
| #119 | OPP-01, OPP-02: guided first session, fast first win |
| #120 | OPP-05: email notifications |
| #121 | OPP-07: daily contracts |
| #122 | OPP-24: visible cosmetics |
| #123 | OPP-04: landing page |
| #124 | OPP-08: queue the next action |
| #125 | OPP-10: XP curve and tier milestones |
| #126 | OPP-11: late-game content pass |
| #127 | OPP-13: achievements and titles |
| #128 | OPP-16, OPP-20: profiles, richer high scores |
| #129 | OPP-15: city radio channels, who's here |
| #130 | OPP-18: world events |
| #131 | OPP-14: cross-continent crafting chains |
| #132 | OPP-22, OPP-31: scrip sinks, economy telemetry, balance dashboard |
| #133 | OPP-21: asynchronous market listings |
| #134 | OPP-12: combat contracts (PvE bosses) |
| #135 | OPP-06: installable PWA, web push |
| #136 | OPP-17 (OPP-19 later): crews |
| #137 | OPP-32: accessibility pass |
| #138 | OPP-33: city menu performance |
| #139 | OPP-23: PvP (decided: opt-in duels) |
| #140 | OPP-25, OPP-26: premium purchase, more cosmetics (blocked on decisions) |
