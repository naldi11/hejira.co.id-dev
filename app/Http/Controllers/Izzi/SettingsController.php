<?php

namespace App\Http\Controllers\Izzi;

use App\Http\Controllers\Controller;
use App\Services\ActivityLogService;
use App\Services\Izzi\{Access, Pricing};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/** Izzi-only price tiers per order channel and the default "menu berat" incentive. */
class SettingsController extends Controller
{
    public function __construct(private Access $access, private Pricing $pricing, private ActivityLogService $logger) {}

    public function edit(Request $request)
    {
        $canEdit = !$request->user()->hasRole('owner') && $request->user()->hasAnyRole(['admin_izzi', 'super_admin']);
        $history = DB::table('master_activity_logs')->whereIn('module', ['izzi_settings', 'izzi_recipe'])->orderByDesc('id')->limit(15)->get(['id', 'description', 'created_at', 'user_name'])
            ->map(fn ($l) => [...(array) $l, 'time' => \Carbon\Carbon::parse($l->created_at)->timezone('Asia/Jakarta')->format('d/m/Y H:i').' WIB']);
        return Inertia::render('Izzi/Settings', [
            'canEdit' => $canEdit,
            'incentiveDefault' => $this->pricing->incentiveDefault(),
            'receiptTitle' => $this->pricing->setting('receipt_title', 'IZZI KEBAB CAFE'),
            'receiptFooter' => $this->pricing->setting('receipt_footer', 'TERIMA KASIH'),
            // Only platforms are priced separately; cash, transfer and QRIS always use the menu price.
            'channels' => $this->pricing->channels(false)->where('is_platform', true)->map(fn ($c) => ['id' => $c->id, 'code' => $c->code, 'name' => $c->name,
                'markup_percent' => rtrim(rtrim(number_format($c->markup_basis_points / 100, 2, '.', ''), '0'), '.'), 'markup_fixed' => (int) $c->markup_fixed,
                'is_platform' => (bool) $c->is_platform, 'is_active' => (bool) $c->is_active])->values(),
            'heavyMenus' => DB::table('izzi_menus')->where('menu_type', 'berat')->count(),
            'history' => $history,
        ]);
    }

    public function update(Request $request)
    {
        $this->access->manage($request->user());
        $data = $request->validate([
            'incentive_default' => 'required|integer|min:0|max:100000000',
            'receipt_title' => 'required|string|min:2|max:60', 'receipt_footer' => 'required|string|min:2|max:120',
            'channels' => 'present|array|max:30',
            'channels.*.id' => 'nullable|integer',
            'channels.*.name' => 'required|string|min:2|max:60',
            'channels.*.markup_percent' => ['required', 'numeric', 'min:0', 'max:500', 'regex:/^\d+(\.\d{1,2})?$/'],
            'channels.*.markup_fixed' => 'required|integer|min:0|max:100000000',
            'channels.*.is_active' => 'required|boolean',
        ], ['channels.*.markup_percent.regex' => 'Persentase maksimal dua angka di belakang titik.']);

        DB::transaction(function () use ($data, $request) {
            $before = ['incentive_default' => $this->pricing->incentiveDefault(), 'channels' => DB::table('izzi_price_channels')->lockForUpdate()->get()->map(fn ($c) => (array) $c)->all()];
            $before += ['receipt_title' => $this->pricing->setting('receipt_title'), 'receipt_footer' => $this->pricing->setting('receipt_footer')];
            foreach (['incentive_default' => (string) $data['incentive_default'], 'receipt_title' => trim($data['receipt_title']), 'receipt_footer' => trim($data['receipt_footer'])] as $key => $value)
                DB::table('izzi_settings')->updateOrInsert(['key' => $key], ['value' => $value, 'updated_by' => $request->user()->id, 'updated_at' => now()]);
            $sort = 0;
            foreach ($data['channels'] as $channel) {
                $row = ['name' => trim($channel['name']), 'markup_basis_points' => (int) round(((float) $channel['markup_percent']) * 100),
                    'markup_fixed' => (int) $channel['markup_fixed'], 'is_active' => $channel['is_active'],
                    'sort' => 10 + ++$sort, 'updated_by' => $request->user()->id, 'updated_at' => now()];
                if (!empty($channel['id'])) {
                    if (!DB::table('izzi_price_channels')->where('id', $channel['id'])->where('is_platform', true)->update($row) && !DB::table('izzi_price_channels')->where('id', $channel['id'])->where('is_platform', true)->exists())
                        throw ValidationException::withMessages(['channels' => 'Jenis pesanan tidak ditemukan. Muat ulang halaman.']);
                    continue;
                }
                $code = Str::limit(Str::slug($row['name'], '_'), 24, '') ?: 'channel';
                // Codes double as payment codes, so they must not collide with cash/transfer/qris either.
                for ($base = $code, $i = 2; DB::table('izzi_price_channels')->where('code', $code)->exists() || array_key_exists($code, Pricing::BASE_PAYMENTS + Pricing::LEGACY_METHODS); $i++) $code = $base.'_'.$i;
                DB::table('izzi_price_channels')->insert($row + ['code' => $code, 'is_platform' => true, 'created_at' => now()]);
            }
            $after = ['incentive_default' => (int) $data['incentive_default'], 'receipt_title' => trim($data['receipt_title']), 'receipt_footer' => trim($data['receipt_footer']), 'channels' => DB::table('izzi_price_channels')->get()->map(fn ($c) => (array) $c)->all()];
            $this->logger->log('update', 'izzi_settings', 'Pengaturan harga & insentif Izzi · insentif menu berat Rp'.number_format($data['incentive_default'], 0, ',', '.').'/porsi', null, $before, $after);
        });
        return back()->with('success', 'Pengaturan tersimpan. Berlaku untuk penjualan berikutnya; transaksi lama tidak berubah.');
    }
}
