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
    /** Payments offered at the till; active platform channels (GoFood, ...) are appended. */
    public const BASE_PAYMENTS = ['cash' => 'Tunai', 'transfer' => 'Transfer', 'qris' => 'QRIS'];

    /** Methods no longer offered, kept so older sales keep their label. */
    public const LEGACY_METHODS = ['debit_card' => 'Debit Card', 'credit_card' => 'Kartu Kredit', 'platform' => 'Saldo Platform'];

    /** The normal-price channel used for cash, transfer and QRIS sales. */
    public const NORMAL_CHANNEL = 'dine_in';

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

    /** ['cash' => 'Tunai', 'transfer' => 'Transfer', 'qris' => 'QRIS', 'gofood' => 'GoFood', ...] */
    public function paymentMethods(): array
    {
        return self::BASE_PAYMENTS + $this->channels()->where('is_platform', true)->pluck('name', 'code')->all();
    }

    /** Platform payments use that platform's price; every other payment uses the normal price. */
    public function channelForPayment(string $method): ?object
    {
        $platform = DB::table('izzi_price_channels')->where('code', $method)->where('is_platform', true)->where('is_active', true)->first();
        return $platform ?? $this->channel(self::NORMAL_CHANNEL);
    }

    /** Every label a stored sale can carry, including retired methods and inactive platforms. */
    public function methodLabels(): array
    {
        return self::BASE_PAYMENTS + $this->channels(false)->where('is_platform', true)->pluck('name', 'code')->all() + self::LEGACY_METHODS;
    }

    /** Label for a stored sale; sales saved before methods were recorded only know cash vs non-cash. */
    public function labelFor(?string $method, ?string $type, ?array $labels = null): string
    {
        if ($method === null) return $type === 'cash' ? 'Tunai' : 'Non Tunai';
        return ($labels ?? $this->methodLabels())[$method] ?? $method;
    }
}
