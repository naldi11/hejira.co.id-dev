import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import IzziLayout from '@/Layouts/IzziLayout';
import Icon from '@/Components/Icon';
import EmptyState from '@/Components/EmptyState';
import { Paging, money, status } from './Common';
import { todayWib } from '@/lib/date';
import { formatDate } from '@/lib/format';

const route = window.route;
const control =
    'rounded-lg border border-gray-200 bg-white px-3 py-2 text-sm text-gray-800 outline-none focus:border-brand-500 dark:border-gray-700 dark:bg-gray-800 dark:text-white';
const th = 'px-4 py-3';
const num = (n) => new Intl.NumberFormat('id-ID').format(Number(n || 0));

const TABS = [
    ['detail', 'Rincian Penjualan', 'list_alt'],
    ['cashier', 'Rekap per Kasir', 'badge'],
    ['menu', 'Rekap per Menu', 'restaurant_menu'],
    ['daily', 'Rekap Harian', 'calendar_month'],
];

function Stat({ label, value, tone = 'gray', hint }) {
    const tones = {
        gray: 'border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]',
        orange: 'border-orange-200 bg-orange-50/50 dark:border-orange-500/20 dark:bg-orange-500/10',
        emerald: 'border-emerald-200 bg-emerald-50/50 dark:border-emerald-500/20 dark:bg-emerald-500/10',
    };
    return (
        <div className={`rounded-2xl border p-4 shadow-theme-xs ${tones[tone]}`}>
            <span className="text-xs font-medium text-gray-500 dark:text-gray-400">{label}</span>
            <strong className="mt-1 block text-xl font-bold text-gray-800 dark:text-white/90">{value}</strong>
            {hint && <span className="text-[11px] text-gray-400">{hint}</span>}
        </div>
    );
}

function TypeBadge({ type, menuTypes }) {
    return (
        <span
            className={`inline-flex rounded-md px-2 py-0.5 text-[11px] font-semibold ${
                type === 'berat'
                    ? 'bg-orange-100 text-orange-700 dark:bg-orange-500/15 dark:text-orange-300'
                    : 'bg-sky-100 text-sky-700 dark:bg-sky-500/15 dark:text-sky-300'
            }`}
        >
            {menuTypes[type] || type}
        </span>
    );
}

export default function MenuSalesReport(props) {
    const { filters, summary, channels = {}, menuTypes = {}, paymentLabels = {}, isCashier } = props;
    const payLabel = (method, type) => (method ? paymentLabels[method] || method : type === 'cash' ? 'Tunai' : 'Non Tunai');
    const [form, setForm] = useState({
        search: filters.search || '',
        date_from: filters.date_from || '',
        date_to: filters.date_to || '',
        cashier_id: filters.cashier_id || '',
        menu_id: filters.menu_id || '',
        menu_type: filters.menu_type || '',
        order_type: filters.order_type || '',
        payment: filters.payment || '',
        branch_id: filters.branch_id || '',
        per_page: filters.per_page || '20',
    });
    const params = (extra = {}) => {
        const all = { ...form, tab: filters.tab, ...extra };
        return Object.fromEntries(Object.entries(all).filter(([, v]) => v !== '' && v !== null && v !== undefined));
    };
    const apply = (extra = {}) => router.get(route('izzi.reports.menu-sales'), params(extra), { preserveState: true });
    const quick = (from, to) => {
        setForm({ ...form, date_from: from, date_to: to });
        router.get(route('izzi.reports.menu-sales'), params({ date_from: from, date_to: to }));
    };
    const today = todayWib();
    const monthStart = `${today.slice(0, 8)}01`;

    return (
        <IzziLayout pageTitle="Laporan Penjualan Menu & Insentif">
            <Head title="Laporan Menu & Insentif" />

            <div className="space-y-6">
                <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                    <div>
                        <h2 className="text-xl font-bold tracking-tight text-gray-800 dark:text-white/90">
                            Laporan Penjualan Menu & Insentif — {props.allBranches ? 'Semua Cabang' : props.branch?.name}
                        </h2>
                        <p className="text-sm text-gray-500 dark:text-gray-400">
                            Berapa yang terjual, kapan, dan oleh siapa. Insentif menu berat dihitung per porsi bersih
                            (setelah pembatalan) sesuai nilai saat transaksi dibuat.
                            {isCashier ? ' Anda hanya melihat penjualan Anda sendiri.' : ''}
                        </p>
                    </div>
                    <div className="flex gap-2">
                        {['xlsx', 'csv'].map((format) => (
                            <a
                                key={format}
                                href={route('izzi.reports.menu-sales.export', params({ format }))}
                                className="inline-flex items-center gap-1.5 rounded-lg border border-gray-200 bg-white px-3.5 py-2 text-sm font-semibold text-gray-700 shadow-theme-xs hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-200"
                            >
                                <Icon name="download" className="text-[18px]" />
                                {format === 'xlsx' ? 'Ekspor Excel' : 'Ekspor CSV'}
                            </a>
                        ))}
                    </div>
                </div>

                {/* Filters */}
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        apply({ page: undefined });
                    }}
                    className="space-y-3 rounded-2xl border border-gray-200 bg-white p-4 shadow-theme-xs dark:border-gray-800 dark:bg-white/[0.03]"
                >
                    <div className="flex flex-wrap items-center gap-2">
                        <div className="relative min-w-[220px] flex-1">
                            <Icon name="search" className="absolute left-3 top-1/2 -translate-y-1/2 text-[18px] text-gray-400" />
                            <input
                                type="search"
                                aria-label="Cari"
                                maxLength={100}
                                placeholder="Cari no. struk, menu, kasir, pelanggan…"
                                value={form.search}
                                onChange={(e) => setForm({ ...form, search: e.target.value })}
                                className={`${control} w-full pl-9`}
                            />
                        </div>
                        <input
                            type="date"
                            aria-label="Tanggal mulai"
                            value={form.date_from}
                            onChange={(e) => setForm({ ...form, date_from: e.target.value })}
                            className={control}
                        />
                        <span className="text-xs text-gray-400">s/d</span>
                        <input
                            type="date"
                            aria-label="Tanggal akhir"
                            value={form.date_to}
                            onChange={(e) => setForm({ ...form, date_to: e.target.value })}
                            className={control}
                        />
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        {props.branches?.length > 0 && (
                            <select
                                aria-label="Cabang"
                                value={form.branch_id}
                                onChange={(e) => setForm({ ...form, branch_id: e.target.value })}
                                className={control}
                            >
                                <option value="all">Semua cabang</option>
                                {props.branches.map((b) => (
                                    <option key={b.id} value={b.id}>
                                        {b.name}
                                        {!b.is_active ? ' (Nonaktif)' : ''}
                                    </option>
                                ))}
                            </select>
                        )}
                        {!isCashier && (
                            <select
                                aria-label="Kasir"
                                value={form.cashier_id}
                                onChange={(e) => setForm({ ...form, cashier_id: e.target.value })}
                                className={control}
                            >
                                <option value="">Semua kasir</option>
                                {props.cashiers.map((c) => (
                                    <option key={c.id} value={c.id}>
                                        {c.name}
                                    </option>
                                ))}
                            </select>
                        )}
                        <select
                            aria-label="Jenis menu"
                            value={form.menu_type}
                            onChange={(e) => setForm({ ...form, menu_type: e.target.value })}
                            className={control}
                        >
                            <option value="">Semua jenis menu</option>
                            {Object.entries(menuTypes).map(([v, l]) => (
                                <option key={v} value={v}>
                                    {l}
                                </option>
                            ))}
                        </select>
                        <select
                            aria-label="Menu"
                            value={form.menu_id}
                            onChange={(e) => setForm({ ...form, menu_id: e.target.value })}
                            className={`${control} max-w-[220px]`}
                        >
                            <option value="">Semua menu</option>
                            {props.menus.map((m) => (
                                <option key={m.id} value={m.id}>
                                    {m.name}
                                </option>
                            ))}
                        </select>
                        <select
                            aria-label="Jenis pesanan"
                            value={form.order_type}
                            onChange={(e) => setForm({ ...form, order_type: e.target.value })}
                            className={control}
                        >
                            <option value="">Semua harga (normal & platform)</option>
                            {Object.entries(channels).map(([v, l]) => (
                                <option key={v} value={v}>
                                    {l}
                                </option>
                            ))}
                        </select>
                        <select
                            aria-label="Pembayaran"
                            value={form.payment}
                            onChange={(e) => setForm({ ...form, payment: e.target.value })}
                            className={control}
                        >
                            <option value="">Semua pembayaran</option>
                            {Object.entries(paymentLabels).map(([v, l]) => (
                                <option key={v} value={v}>
                                    {l}
                                </option>
                            ))}
                        </select>
                        <button type="submit" className="rounded-lg bg-brand-500 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-600">
                            Terapkan
                        </button>
                        <Link
                            href={route('izzi.reports.menu-sales')}
                            className="rounded-lg bg-red-50 px-3.5 py-2 text-sm font-medium text-red-600 hover:bg-red-100 dark:bg-red-500/10 dark:text-red-400"
                        >
                            Reset
                        </Link>
                    </div>
                    <div className="flex flex-wrap gap-1.5 text-xs">
                        <span className="py-1 text-gray-400">Cepat:</span>
                        <button type="button" onClick={() => quick(today, today)} className="rounded-md bg-gray-100 px-2.5 py-1 font-semibold text-gray-600 dark:bg-gray-800 dark:text-gray-300">
                            Hari ini
                        </button>
                        <button type="button" onClick={() => quick(monthStart, today)} className="rounded-md bg-gray-100 px-2.5 py-1 font-semibold text-gray-600 dark:bg-gray-800 dark:text-gray-300">
                            Bulan ini
                        </button>
                    </div>
                </form>

                {/* Summary */}
                <div className="grid grid-cols-2 gap-3 lg:grid-cols-5">
                    <Stat label="Transaksi" value={num(summary.transactions)} />
                    <Stat
                        label="Porsi bersih"
                        value={num(summary.net_quantity)}
                        hint={`${num(summary.quantity)} terjual • ${num(summary.cancelled_quantity)} batal`}
                    />
                    <Stat
                        label="Porsi menu berat"
                        value={num(summary.heavy_quantity)}
                        tone="orange"
                        hint={`Snack: ${num(summary.snack_quantity)} porsi`}
                    />
                    <Stat label="Total insentif" value={money(summary.incentive)} tone="orange" hint="Hanya pencatatan" />
                    <Stat label="Omzet menu" value={money(summary.revenue)} tone="emerald" hint="Sebelum diskon struk" />
                </div>
                {summary.payments?.length > 0 && (
                    <div className="flex flex-wrap gap-2 text-xs">
                        {summary.payments.map((p) => (
                            <span key={p.method} className="rounded-lg border border-emerald-200 bg-emerald-50/50 px-3 py-1.5 dark:border-emerald-500/20 dark:bg-emerald-500/10">
                                <strong className="text-gray-700 dark:text-gray-200">{payLabel(p.method, null)}</strong>
                                <span className="text-gray-500">
                                    {' '}
                                    • {num(p.transactions)} trx • {money(p.revenue)}
                                </span>
                            </span>
                        ))}
                    </div>
                )}
                {summary.channels?.length > 0 && (
                    <div className="flex flex-wrap gap-2 text-xs">
                        {summary.channels.map((c) => (
                            <span key={c.order_type} className="rounded-lg border border-gray-200 bg-white px-3 py-1.5 dark:border-gray-800 dark:bg-white/[0.03]">
                                <strong className="text-gray-700 dark:text-gray-200">{channels[c.order_type] || c.order_type}</strong>
                                <span className="text-gray-500">
                                    {' '}
                                    • {num(c.net_quantity)} porsi • {money(c.revenue)}
                                </span>
                            </span>
                        ))}
                    </div>
                )}

                {/* Tabs */}
                <div className="overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-theme-xs dark:border-gray-800 dark:bg-white/[0.03]">
                    <div className="flex flex-wrap gap-1 border-b border-gray-200 bg-gray-50/50 p-2 dark:border-gray-800 dark:bg-white/[0.01]">
                        {TABS.map(([key, label, icon]) => (
                            <button
                                key={key}
                                type="button"
                                onClick={() => router.get(route('izzi.reports.menu-sales'), { ...params(), tab: key, page: undefined })}
                                className={`inline-flex items-center gap-1.5 rounded-lg px-3 py-2 text-sm font-semibold transition ${
                                    filters.tab === key
                                        ? 'bg-white text-brand-600 shadow-theme-xs dark:bg-gray-800 dark:text-brand-400'
                                        : 'text-gray-500 hover:text-gray-700 dark:text-gray-400'
                                }`}
                            >
                                <Icon name={icon} className="text-[18px]" />
                                {label}
                            </button>
                        ))}
                    </div>

                    <div className="custom-scrollbar overflow-x-auto">
                        {filters.tab === 'detail' && props.rows && (
                            <>
                                <table className="w-full text-left text-sm">
                                    <thead className="border-b border-gray-200 bg-gray-50 text-[10px] font-bold uppercase tracking-wider text-gray-500 dark:border-gray-800 dark:bg-white/[0.02] dark:text-gray-400">
                                        <tr>
                                            <th className={th}>Waktu</th>
                                            <th className={th}>No. Struk</th>
                                            <th className={th}>Kasir</th>
                                            <th className={th}>Menu</th>
                                            <th className={th}>Pembayaran</th>
                                            <th className={`${th} text-right`}>Qty</th>
                                            <th className={`${th} text-right`}>Harga</th>
                                            <th className={`${th} text-right`}>Omzet</th>
                                            <th className={`${th} text-right`}>Insentif</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-gray-100 dark:divide-gray-800">
                                        {props.rows.data.length === 0 ? (
                                            <EmptyState colSpan={9} icon="receipt_long" message="Tidak ada penjualan untuk filter ini." />
                                        ) : (
                                            props.rows.data.map((r) => (
                                                <tr key={r.id} className="hover:bg-gray-50/60 dark:hover:bg-white/[0.01]">
                                                    <td className="whitespace-nowrap px-4 py-3 text-xs text-gray-500">{r.time}</td>
                                                    <td className="whitespace-nowrap px-4 py-3">
                                                        <Link
                                                            href={route('izzi.sales.show', { sale: r.sale_id, branch_id: r.branch_id })}
                                                            className="font-mono text-xs font-bold text-brand-600 hover:underline dark:text-brand-400"
                                                        >
                                                            {r.number}
                                                        </Link>
                                                        {r.status !== 'completed' && (
                                                            <span className="block text-[11px] text-amber-600">{status[r.status]}</span>
                                                        )}
                                                        {props.allBranches && <span className="block text-[11px] text-gray-400">{r.branch_name}</span>}
                                                    </td>
                                                    <td className="px-4 py-3 text-xs text-gray-700 dark:text-gray-300">{r.actor_name}</td>
                                                    <td className="px-4 py-3">
                                                        <p className="font-semibold text-gray-800 dark:text-white">{r.menu_name}</p>
                                                        <TypeBadge type={r.menu_type} menuTypes={menuTypes} />
                                                    </td>
                                                    <td className="px-4 py-3 text-xs text-gray-600 dark:text-gray-400">
                                                        {payLabel(r.payment_method, r.payment_type)}
                                                        <span className="block text-gray-400">Harga {channels[r.order_type] || r.order_type}</span>
                                                        {r.table_number ? <span className="block text-gray-400">Meja {r.table_number}</span> : null}
                                                    </td>
                                                    <td className="whitespace-nowrap px-4 py-3 text-right tabular-nums">
                                                        <strong>{num(r.net_quantity)}</strong>
                                                        {r.cancelled_quantity > 0 && (
                                                            <span className="block text-[11px] text-rose-500">
                                                                {r.quantity} − {r.cancelled_quantity} batal
                                                            </span>
                                                        )}
                                                    </td>
                                                    <td className="whitespace-nowrap px-4 py-3 text-right tabular-nums">{money(r.price)}</td>
                                                    <td className="whitespace-nowrap px-4 py-3 text-right font-semibold tabular-nums">{money(r.revenue)}</td>
                                                    <td className="whitespace-nowrap px-4 py-3 text-right tabular-nums">
                                                        {r.incentive_per_unit > 0 ? (
                                                            <>
                                                                <strong className="text-orange-700 dark:text-orange-300">{money(r.incentive)}</strong>
                                                                <span className="block text-[11px] text-gray-400">{money(r.incentive_per_unit)}/porsi</span>
                                                            </>
                                                        ) : (
                                                            <span className="text-gray-300">—</span>
                                                        )}
                                                    </td>
                                                </tr>
                                            ))
                                        )}
                                    </tbody>
                                </table>
                                <Paging rows={props.rows} />
                            </>
                        )}

                        {filters.tab === 'cashier' && (
                            <table className="w-full text-left text-sm">
                                <thead className="border-b border-gray-200 bg-gray-50 text-[10px] font-bold uppercase tracking-wider text-gray-500 dark:border-gray-800 dark:bg-white/[0.02] dark:text-gray-400">
                                    <tr>
                                        <th className={th}>Kasir</th>
                                        <th className={`${th} text-right`}>Transaksi</th>
                                        <th className={`${th} text-right`}>Porsi Bersih</th>
                                        <th className={`${th} text-right`}>Porsi Menu Berat</th>
                                        <th className={`${th} text-right`}>Omzet Menu</th>
                                        <th className={`${th} text-right`}>Total Insentif</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-gray-100 dark:divide-gray-800">
                                    {props.cashierRows.length === 0 ? (
                                        <EmptyState colSpan={6} icon="badge" message="Tidak ada data kasir untuk filter ini." />
                                    ) : (
                                        props.cashierRows.map((r) => (
                                            <tr key={r.id}>
                                                <td className="px-4 py-3 font-semibold text-gray-800 dark:text-white">{r.name}</td>
                                                <td className="px-4 py-3 text-right tabular-nums">{num(r.transactions)}</td>
                                                <td className="px-4 py-3 text-right tabular-nums">{num(r.net_quantity)}</td>
                                                <td className="px-4 py-3 text-right tabular-nums">{num(r.heavy_quantity)}</td>
                                                <td className="px-4 py-3 text-right tabular-nums">{money(r.revenue)}</td>
                                                <td className="px-4 py-3 text-right font-bold tabular-nums text-orange-700 dark:text-orange-300">
                                                    {money(r.incentive)}
                                                </td>
                                            </tr>
                                        ))
                                    )}
                                </tbody>
                            </table>
                        )}

                        {filters.tab === 'menu' && (
                            <table className="w-full text-left text-sm">
                                <thead className="border-b border-gray-200 bg-gray-50 text-[10px] font-bold uppercase tracking-wider text-gray-500 dark:border-gray-800 dark:bg-white/[0.02] dark:text-gray-400">
                                    <tr>
                                        <th className={th}>Menu</th>
                                        <th className={th}>Jenis</th>
                                        <th className={`${th} text-right`}>Terjual</th>
                                        <th className={`${th} text-right`}>Batal</th>
                                        <th className={`${th} text-right`}>Bersih</th>
                                        <th className={`${th} text-right`}>Omzet Menu</th>
                                        <th className={`${th} text-right`}>Total Insentif</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-gray-100 dark:divide-gray-800">
                                    {props.menuRows.length === 0 ? (
                                        <EmptyState colSpan={7} icon="restaurant_menu" message="Tidak ada menu terjual untuk filter ini." />
                                    ) : (
                                        props.menuRows.map((r) => (
                                            <tr key={r.id}>
                                                <td className="px-4 py-3">
                                                    <p className="font-semibold text-gray-800 dark:text-white">{r.name}</p>
                                                    <p className="font-mono text-[11px] text-gray-400">{r.code}</p>
                                                </td>
                                                <td className="px-4 py-3">
                                                    <TypeBadge type={r.menu_type} menuTypes={menuTypes} />
                                                </td>
                                                <td className="px-4 py-3 text-right tabular-nums">{num(r.quantity)}</td>
                                                <td className="px-4 py-3 text-right tabular-nums text-rose-500">{num(r.cancelled_quantity)}</td>
                                                <td className="px-4 py-3 text-right font-bold tabular-nums">{num(r.net_quantity)}</td>
                                                <td className="px-4 py-3 text-right tabular-nums">{money(r.revenue)}</td>
                                                <td className="px-4 py-3 text-right tabular-nums text-orange-700 dark:text-orange-300">{money(r.incentive)}</td>
                                            </tr>
                                        ))
                                    )}
                                </tbody>
                            </table>
                        )}

                        {filters.tab === 'daily' && (
                            <table className="w-full text-left text-sm">
                                <thead className="border-b border-gray-200 bg-gray-50 text-[10px] font-bold uppercase tracking-wider text-gray-500 dark:border-gray-800 dark:bg-white/[0.02] dark:text-gray-400">
                                    <tr>
                                        <th className={th}>Tanggal</th>
                                        <th className={`${th} text-right`}>Transaksi</th>
                                        <th className={`${th} text-right`}>Porsi Bersih</th>
                                        <th className={`${th} text-right`}>Porsi Menu Berat</th>
                                        <th className={`${th} text-right`}>Omzet Menu</th>
                                        <th className={`${th} text-right`}>Total Insentif</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-gray-100 dark:divide-gray-800">
                                    {props.dailyRows.length === 0 ? (
                                        <EmptyState colSpan={6} icon="calendar_month" message="Tidak ada penjualan untuk filter ini." />
                                    ) : (
                                        props.dailyRows.map((r) => (
                                            <tr key={r.date}>
                                                <td className="px-4 py-3 font-semibold text-gray-800 dark:text-white">
                                                    {formatDate(r.date)}
                                                </td>
                                                <td className="px-4 py-3 text-right tabular-nums">{num(r.transactions)}</td>
                                                <td className="px-4 py-3 text-right tabular-nums">{num(r.net_quantity)}</td>
                                                <td className="px-4 py-3 text-right tabular-nums">{num(r.heavy_quantity)}</td>
                                                <td className="px-4 py-3 text-right tabular-nums">{money(r.revenue)}</td>
                                                <td className="px-4 py-3 text-right font-bold tabular-nums text-orange-700 dark:text-orange-300">{money(r.incentive)}</td>
                                            </tr>
                                        ))
                                    )}
                                </tbody>
                            </table>
                        )}
                    </div>
                </div>
            </div>
        </IzziLayout>
    );
}
