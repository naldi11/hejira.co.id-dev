import { Head, useForm } from '@inertiajs/react';
import IzziLayout from '@/Layouts/IzziLayout';
import Icon from '@/Components/Icon';
import { Errors, money } from './Common';

const route = window.route;
const field =
    'w-full rounded-lg border border-gray-200 bg-white px-3 py-2 text-sm text-gray-800 outline-none focus:border-brand-500 disabled:opacity-60 dark:border-gray-700 dark:bg-gray-800 dark:text-white';

// Same formula as App\Services\Izzi\Pricing::apply (whole rupiah, no other rounding).
const preview = (base, percent, fixed) =>
    Math.floor((base * (10000 + Math.round(Number(percent || 0) * 100)) + 5000) / 10000) + Number(fixed || 0);

export default function Settings({ canEdit, incentiveDefault, receiptTitle, receiptFooter, channels, heavyMenus, history = [] }) {
    const form = useForm({
        incentive_default: incentiveDefault,
        receipt_title: receiptTitle,
        receipt_footer: receiptFooter,
        channels,
    });

    const setChannel = (index, key, value) =>
        form.setData(
            'channels',
            form.data.channels.map((c, i) => (i === index ? { ...c, [key]: value } : c)),
        );

    const addChannel = () =>
        form.setData('channels', [
            ...form.data.channels,
            { id: null, code: '', name: '', markup_percent: '0', markup_fixed: 0, is_platform: true, is_active: true },
        ]);

    const submit = (e) => {
        e.preventDefault();
        form.transform((d) => ({
            ...d,
            incentive_default: Number(d.incentive_default || 0),
            channels: d.channels.map((c) => ({ ...c, markup_fixed: Number(c.markup_fixed || 0), markup_percent: String(c.markup_percent || 0) })),
        }));
        form.put(route('izzi.settings.update'), { preserveScroll: true });
    };

    return (
        <IzziLayout pageTitle="Pengaturan Harga & Insentif Izzi">
            <Head title="Pengaturan Harga & Insentif" />

            <form onSubmit={submit} className="space-y-6">
                <div>
                    <h2 className="text-xl font-bold tracking-tight text-gray-800 dark:text-white/90">
                        Pengaturan Harga & Insentif
                    </h2>
                    <p className="text-sm text-gray-500 dark:text-gray-400">
                        Perubahan berlaku untuk penjualan berikutnya. Transaksi lama tetap memakai harga dan insentif saat
                        transaksi dibuat.
                    </p>
                </div>

                <Errors errors={form.errors} />

                {/* Insentif */}
                <div className="rounded-2xl border border-orange-200 bg-white p-6 shadow-theme-xs dark:border-orange-500/20 dark:bg-white/[0.03]">
                    <h3 className="flex items-center gap-2 font-semibold text-gray-800 dark:text-white">
                        <Icon name="volunteer_activism" className="text-[20px] text-orange-500" />
                        Insentif Menu Berat
                    </h3>
                    <p className="mt-1 text-xs text-gray-500">
                        Dicatat per porsi untuk kasir yang menjual. Porsi yang dibatalkan tidak dihitung. Saat ini ada{' '}
                        <strong>{heavyMenus}</strong> menu berat. Menu yang punya nilai khusus tidak memakai default ini.
                    </p>
                    <label className="mt-4 block max-w-xs text-sm font-medium text-gray-700 dark:text-gray-300">
                        Insentif default per porsi (Rp)
                        <input
                            type="number"
                            min="0"
                            step="1"
                            required
                            disabled={!canEdit}
                            className={`${field} mt-1.5 text-lg font-bold`}
                            value={form.data.incentive_default}
                            onChange={(e) => form.setData('incentive_default', e.target.value)}
                        />
                    </label>
                </div>

                {/* Harga bertingkat */}
                <div className="overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-theme-xs dark:border-gray-800 dark:bg-white/[0.03]">
                    <div className="flex flex-wrap items-center justify-between gap-3 border-b border-gray-200 px-6 py-4 dark:border-gray-800">
                        <div>
                            <h3 className="flex items-center gap-2 font-semibold text-gray-800 dark:text-white">
                                <Icon name="sell" className="text-[20px] text-brand-500" />
                                Harga Bertingkat per Jenis Pesanan
                            </h3>
                            <p className="text-xs text-gray-500">
                                Harga = harga jual menu + persentase + tambahan nominal. Tanpa pembulatan (hanya ke rupiah
                                utuh). Contoh dihitung dari harga Rp15.000.
                            </p>
                        </div>
                        {canEdit && (
                            <button
                                type="button"
                                onClick={addChannel}
                                className="inline-flex items-center gap-1 rounded-lg border border-gray-200 px-3 py-1.5 text-xs font-semibold text-gray-700 hover:bg-gray-50 dark:border-gray-700 dark:text-gray-300"
                            >
                                <Icon name="add" className="text-[16px]" />
                                Tambah Jenis Pesanan
                            </button>
                        )}
                    </div>
                    <div className="custom-scrollbar overflow-x-auto">
                        <table className="w-full text-left text-sm">
                            <thead className="border-b border-gray-200 bg-gray-50 text-[10px] font-bold uppercase tracking-wider text-gray-500 dark:border-gray-800 dark:bg-white/[0.02] dark:text-gray-400">
                                <tr>
                                    <th className="px-4 py-3">Nama</th>
                                    <th className="px-4 py-3">Tambah (%)</th>
                                    <th className="px-4 py-3">Tambah (Rp)</th>
                                    <th className="px-4 py-3 text-center">Online/Platform</th>
                                    <th className="px-4 py-3 text-center">Aktif</th>
                                    <th className="px-4 py-3 text-right">Contoh Rp15.000</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-gray-100 dark:divide-gray-800">
                                {form.data.channels.map((c, i) => (
                                    <tr key={c.id ?? `new-${i}`}>
                                        <td className="px-4 py-3">
                                            <input
                                                required
                                                maxLength={60}
                                                disabled={!canEdit}
                                                aria-label="Nama jenis pesanan"
                                                className={field}
                                                value={c.name}
                                                onChange={(e) => setChannel(i, 'name', e.target.value)}
                                            />
                                        </td>
                                        <td className="px-4 py-3">
                                            <input
                                                type="number"
                                                min="0"
                                                max="500"
                                                step="0.01"
                                                required
                                                disabled={!canEdit}
                                                aria-label={`Persentase ${c.name}`}
                                                className={`${field} w-28`}
                                                value={c.markup_percent}
                                                onChange={(e) => setChannel(i, 'markup_percent', e.target.value)}
                                            />
                                        </td>
                                        <td className="px-4 py-3">
                                            <input
                                                type="number"
                                                min="0"
                                                step="1"
                                                required
                                                disabled={!canEdit}
                                                aria-label={`Tambahan nominal ${c.name}`}
                                                className={`${field} w-32`}
                                                value={c.markup_fixed}
                                                onChange={(e) => setChannel(i, 'markup_fixed', e.target.value)}
                                            />
                                        </td>
                                        <td className="px-4 py-3 text-center">
                                            <input
                                                type="checkbox"
                                                disabled={!canEdit}
                                                aria-label={`${c.name} pesanan online`}
                                                checked={c.is_platform}
                                                onChange={(e) => setChannel(i, 'is_platform', e.target.checked)}
                                                className="h-4 w-4 rounded border-gray-300 text-brand-500"
                                            />
                                        </td>
                                        <td className="px-4 py-3 text-center">
                                            <input
                                                type="checkbox"
                                                disabled={!canEdit}
                                                aria-label={`${c.name} aktif`}
                                                checked={c.is_active}
                                                onChange={(e) => setChannel(i, 'is_active', e.target.checked)}
                                                className="h-4 w-4 rounded border-gray-300 text-brand-500"
                                            />
                                        </td>
                                        <td className="whitespace-nowrap px-4 py-3 text-right font-bold tabular-nums text-gray-800 dark:text-white">
                                            {money(preview(15000, c.markup_percent, c.markup_fixed))}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                    <p className="border-t border-gray-100 px-6 py-3 text-xs text-gray-500 dark:border-gray-800">
                        Jenis pesanan tidak dapat dihapus agar riwayat transaksi tetap terbaca. Nonaktifkan bila tidak
                        dipakai. Harga khusus per menu dapat diisi di halaman Edit Menu.
                    </p>
                </div>

                {/* Struk */}
                <div className="rounded-2xl border border-gray-200 bg-white p-6 shadow-theme-xs dark:border-gray-800 dark:bg-white/[0.03]">
                    <h3 className="flex items-center gap-2 font-semibold text-gray-800 dark:text-white">
                        <Icon name="receipt_long" className="text-[20px] text-blue-500" />
                        Kepala & Penutup Struk
                    </h3>
                    <p className="mt-1 text-xs text-gray-500">
                        Alamat dan telepon struk diambil dari data cabang (Master Cabang).
                    </p>
                    <div className="mt-4 grid gap-4 sm:grid-cols-2">
                        <label className="text-sm font-medium text-gray-700 dark:text-gray-300">
                            Nama toko di struk
                            <input
                                required
                                maxLength={60}
                                disabled={!canEdit}
                                className={`${field} mt-1.5`}
                                value={form.data.receipt_title}
                                onChange={(e) => form.setData('receipt_title', e.target.value)}
                            />
                        </label>
                        <label className="text-sm font-medium text-gray-700 dark:text-gray-300">
                            Tulisan penutup
                            <input
                                required
                                maxLength={120}
                                disabled={!canEdit}
                                className={`${field} mt-1.5`}
                                value={form.data.receipt_footer}
                                onChange={(e) => form.setData('receipt_footer', e.target.value)}
                            />
                        </label>
                    </div>
                </div>

                {canEdit && (
                    <div className="flex justify-end">
                        <button
                            type="submit"
                            disabled={form.processing}
                            className="inline-flex items-center gap-2 rounded-xl bg-brand-500 px-6 py-2.5 text-sm font-bold text-white shadow-sm hover:bg-brand-600 disabled:opacity-50"
                        >
                            <Icon name="save" className="text-[18px]" />
                            {form.processing ? 'Menyimpan…' : 'Simpan Pengaturan'}
                        </button>
                    </div>
                )}

                {history.length > 0 && (
                    <div className="rounded-2xl border border-gray-200 bg-white p-6 shadow-theme-xs dark:border-gray-800 dark:bg-white/[0.03]">
                        <h3 className="font-semibold text-gray-800 dark:text-white">Riwayat Perubahan Harga, Menu & Insentif</h3>
                        <ul className="mt-3 divide-y divide-gray-100 text-sm dark:divide-gray-800">
                            {history.map((h) => (
                                <li key={h.id} className="flex flex-wrap justify-between gap-2 py-2">
                                    <span className="text-gray-700 dark:text-gray-300">{h.description}</span>
                                    <span className="text-xs text-gray-400">
                                        {h.user_name} • {h.time}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    </div>
                )}
            </form>
        </IzziLayout>
    );
}
