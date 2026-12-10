<?php

namespace App;

/**
 * Where a scrip change in the ledger came from. Transfers move scrip between survivors; every other
 * source creates scrip (positive amounts) or destroys it (negative amounts, the sinks).
 */
enum ScripSource: string
{
    case BazaarSale = 'bazaar_sale';
    case BazaarPurchase = 'bazaar_purchase';
    case ContractReward = 'contract_reward';
    case ContractStreak = 'contract_streak';
    case FirstDayReward = 'first_day_reward';
    case GearRepair = 'gear_repair';
    case MarketListingFee = 'market_listing_fee';
    case MarketDeliveryFee = 'market_delivery_fee';
    case MarketPurchase = 'market_purchase';
    case MarketProceeds = 'market_proceeds';
    case AdminAdjustment = 'admin_adjustment';
    case StartingScrip = 'starting_scrip';
    case SupplyDrop = 'supply_drop';
    case OpeningBalance = 'opening_balance';

    public function label(): string
    {
        return match ($this) {
            self::BazaarSale => 'Bazaar sales',
            self::BazaarPurchase => 'Bazaar purchases',
            self::ContractReward => 'Contract rewards',
            self::ContractStreak => 'Contract streak bonuses',
            self::FirstDayReward => 'First day rewards',
            self::GearRepair => 'Gear repairs',
            self::MarketListingFee => 'Market listing fees',
            self::MarketDeliveryFee => 'Market delivery fees',
            self::MarketPurchase => 'Market purchases',
            self::MarketProceeds => 'Market proceeds',
            self::AdminAdjustment => 'Admin adjustments',
            self::StartingScrip => 'Starting scrip',
            self::SupplyDrop => 'Supply drops',
            self::OpeningBalance => 'Opening balances',
        };
    }

    /**
     * Scrip that only changes hands between survivors, so it is neither created nor destroyed.
     */
    public function isTransfer(): bool
    {
        return in_array($this, [self::MarketPurchase, self::MarketProceeds], true);
    }

    /**
     * Whether the change counts as scrip created or destroyed on the balance dashboard: not transfers,
     * and not the opening balances written when the ledger started.
     *
     * @return list<string>
     */
    public static function flowValues(): array
    {
        return collect(self::cases())
            ->reject(fn (self $source): bool => $source->isTransfer() || $source === self::OpeningBalance)
            ->map(fn (self $source): string => $source->value)
            ->values()
            ->all();
    }
}
