<?php

namespace App\Services\Izzi;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Izzi price tiers per order channel (Dine-In, GoFood, ...) and cashier
 * incentive for "menu berat". Integer rupiah math only, no rounding step
 * besides the nearest whole rupiah.
 */
class Pricing
{
    public const PAYMENT_METHODS = [
        'debit_card' => 'Debit Card', 'credit_card' => 'Kartu Kredit', 'qris' => 'QRIS',
        'transfer' => 'Transfer', 'platform' => 'Saldo Platform',
    ];

    public const MENU_TYPES = ['berat' => 'Menu Berat', 'snack' => 'Snack / Cemilan'];

    public function channels(bool $activeOnly = true): Collection
    {
        return DB::table('izzi_price_channels')->when($activeOnly, fn ($q) => $q->where('is_active', true))->orderBy('sort')->orderBy('id')->get();
    }

    public function channel(string $code): ?object
    {
        return DB::table('izzi_price_channels')->where('code', $code)->first();
    }

    public static function apply(int $base, int $basisPoints, int $fixed): int
    {
        $scaled = $base * (10000 + $basisPoints);
        return intdiv($scaled + 5000, 10000) + $fixed;
    }

    /** Manual menu overrides keyed by menu id, then channel code. */
    public function overrides(iterable $menuIds): Collection
    {
        $ids = collect($menuIds)->values();
        if ($ids->isEmpty()) return collect();
        return DB::table('izzi_menu_channel_prices')->whereIn('menu_id', $ids)->get()->groupBy('menu_id')
            ->map(fn ($rows) => $rows->pluck('price', 'channel_code')->map(fn ($p) => (int) $p));
    }

    public function price(object $menu, object $channel, ?Collection $overrides = null): int
    {
        $override = ($overrides ?? $this->overrides([$menu->id]))->get($menu->id)?->get($channel->code);
        if ($override !== null) return (int) $override;
        return self::apply((int) $menu->price, (int) $channel->markup_basis_points, (int) $channel->markup_fixed);
    }

    /** Prices for every given channel: ['dine_in' => 20000, 'gofood' => 25000, ...]. */
    public function prices(object $menu, Collection $channels, ?Collection $overrides = null): array
    {
        $overrides ??= $this->overrides([$menu->id]);
        return $channels->mapWithKeys(fn ($c) => [$c->code => $this->price($menu, $c, $overrides)])->all();
    }

    public function setting(string $key, ?string $default = null): ?string
    {
        return DB::table('izzi_settings')->where('key', $key)->value('value') ?? $default;
    }

    public function incentiveDefault(): int
    {
        return (int) $this->setting('incentive_default', '500');
    }

    public function incentiveFor(object $menu, ?int $default = null): int
    {
        if (($menu->menu_type ?? 'snack') !== 'berat') return 0;
        return $menu->incentive_amount !== null ? (int) $menu->incentive_amount : ($default ?? $this->incentiveDefault());
    }

    public static function methodLabel(?string $method): string
    {
        return self::PAYMENT_METHODS[$method] ?? 'Non Tunai';
    }
}
