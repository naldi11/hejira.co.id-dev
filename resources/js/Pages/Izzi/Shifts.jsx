import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import IzziLayout from '@/Layouts/IzziLayout';
import Icon from '@/Components/Icon';
import Modal from '@/Components/Modal';
import EmptyState from '@/Components/EmptyState';
import { Navigation, input, Errors, money, Paging } from './Common';
import { formatDateTime as time } from '@/lib/format';
import { endOfMonth, todayWib, weekRangeWib } from '@/lib/date';

const control =
    'rounded-lg border border-gray-200 bg-white px-3 py-2 text-sm text-gray-800 outline-none focus:border-brand-500 dark:border-gray-700 dark:bg-gray-800 dark:text-white';

function Stat({ label, value, tone = 'text-gray-800 dark:text-white/90', hint }) {
    return (
        <div className="rounded-2xl border border-gray-200 bg-white p-4 shadow-theme-xs dark:border-gray-800 dark:bg-white/[0.03]">
            <span className="text-xs font-medium text-gray-500 dark:text-gray-400">{label}</span>
            <strong className={`mt-1 block text-lg font-bold ${tone}`}>{value}</strong>
            {hint && <span className="text-[11px] text-gray-400">{hint}</span>}
        </div>
    );
}

const route = window.route;

export default function Shifts(props) {
    const cashier = usePage().props.auth.user.roles.includes('kasir_izzi');
    const [openModal, setOpenModal] = useState(false);
    const [closeModal, setCloseModal] = useState(false);

    const open = useForm({ starting_cash: '' });
    const close = useForm({ actual_cash: '', note: '', expenses: [] });
    const [filter, setFilter] = useState({
        search: props.filters?.search || '',
        date_from: props.filters?.date_from || '',
        date_to: props.filters?.date_to || '',
        cashier_id: props.filters?.cashier_id || '',
        per_page: props.filters?.per_page || '20',
    });
    const params = (extra = {}) =>
        Object.fromEntries(
            Object.entries({ ...filter, branch_id: props.branch?.id, ...extra }).filter(([, v]) => v !== '' && v !== null && v !== undefined),
        );
    const apply = (extra = {}) => router.get(route('izzi.shifts'), params(extra), { preserveState: true });
    const quick = (from, to) => {
        setFilter({ ...filter, date_from: from, date_to: to });
        apply({ date_from: from, date_to: to });
    };
    const today = todayWib();
    const [weekStart, weekEnd] = weekRangeWib();
    const summary = props.summary || {};

    // Cash paid out of the drawer during the shift is no longer in it.
    const expenseTotal = close.data.expenses.reduce((n, e) => n + (Number(e.amount) || 0), 0);
    const setExpense = (index, key, value) =>
        close.setData('expenses', close.data.expenses.map((e, i) => (i === index ? { ...e, [key]: value } : e)));
    const expected = Number(props.active?.starting_cash || 0) + Number(props.cash_sales || 0) - expenseTotal;
    const hasActual = close.data.actual_cash !== '';
    const liveDiff = hasActual ? Number(close.data.actual_cash) - expected : 0;

    return (
        <IzziLayout pageTitle="Laporan Laci Kasir Izzi">
            <Head title="Laci Kasir Izzi" />

            <div className="space-y-6">
                {/* Header */}
                <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h2 className="text-xl font-bold text-gray-800 dark:text-white/90">Laci Kasir (Shift Kerja)</h2>
                        <p className="text-sm text-gray-500 dark:text-gray-400">
                            Kelola buka-tutup shift dan rekapitulasi uang tunai laci kasir
                        </p>
                    </div>
                    <Navigation {...props} />
                </div>

                {/* Shift Controller Banner (Only for Kasir) */}
                {cashier && (
                    <div className="rounded-2xl border border-brand-200/80 bg-brand-50/50 p-6 dark:border-brand-950/40 dark:bg-brand-950/10">
                        {props.active ? (
                            <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                                <div className="space-y-1">
                                    <div className="flex items-center gap-2">
                                        <span className="h-2.5 w-2.5 animate-pulse rounded-full bg-emerald-500" />
                                        <h3 className="font-bold text-gray-800 dark:text-brand-100">
                                            Laci Kasir Sedang Terbuka (Shift #{props.active.id})
                                        </h3>
                                    </div>
                                    <p className="text-sm text-gray-600 dark:text-gray-400">
                                        Dibuka sejak:{' '}
                                        <span className="font-semibold text-gray-800 dark:text-white">
                                            {time(props.active.opened_at)}
                                        </span>
                                    </p>
                                    <div className="mt-2 flex flex-wrap gap-6 pt-1 text-sm">
                                        <div>
                                            <span className="text-gray-500">Modal Awal: </span>
                                            <strong className="text-gray-900 dark:text-white">
                                                {money(props.active.starting_cash)}
                                            </strong>
                                        </div>
                                        <div>
                                            <span className="text-gray-500">Penjualan Tunai Bersih: </span>
                                            <strong className="text-emerald-600 dark:text-emerald-400">
                                                + {money(props.cash_sales)}
                                            </strong>
                                        </div>
                                        <div>
                                            <span className="text-gray-500">Perkiraan Uang di Laci: </span>
                                            <strong className="text-brand-600 dark:text-brand-400">
                                                {money(expected)}
                                            </strong>
                                        </div>
                                    </div>
                                    {props.payment_breakdown?.length > 0 && (
                                        <div className="mt-3 flex flex-wrap gap-2">
                                            {props.payment_breakdown.map((p) => (
                                                <span
                                                    key={p.method}
                                                    className="rounded-lg border border-gray-200 bg-white px-3 py-1.5 text-xs dark:border-gray-700 dark:bg-gray-800"
                                                >
                                                    <strong className="text-gray-700 dark:text-gray-200">{p.label}</strong>
                                                    <span className="text-gray-500">
                                                        {' '}
                                                        • {p.transactions} trx • {money(p.total)}
                                                    </span>
                                                </span>
                                            ))}
                                        </div>
                                    )}
                                    <p className="mt-1 text-[11px] text-gray-500">
                                        Hanya penjualan Tunai yang masuk ke uang laci. Transfer, QRIS, dan pesanan online dicatat terpisah.
                                    </p>
                                </div>

                                <div className="flex flex-wrap items-center gap-2.5">
                                    <Link
                                        href={route('izzi.shifts.show', { shift: props.active.id, branch_id: props.branch.id })}
                                        className="inline-flex items-center gap-2 rounded-xl border border-gray-200 bg-white px-4 py-2.5 text-sm font-semibold text-gray-700 shadow-xs hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-200"
                                    >
                                        <Icon name="receipt_long" className="text-[18px] text-blue-500" />
                                        <span>Detail Shift</span>
                                    </Link>
                                    <Link
                                        href={route('izzi.pos')}
                                        className="inline-flex items-center gap-2 rounded-xl border border-gray-200 bg-white px-4 py-2.5 text-sm font-semibold text-gray-700 shadow-xs hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-200"
                                    >
                                        <Icon name="point_of_sale" className="text-[18px] text-brand-500" />
                                        <span>Ke Kasir POS</span>
                                    </Link>
                                    <button
                                        type="button"
                                        onClick={() => {
                                            close.setData('actual_cash', String(expected));
                                            setCloseModal(true);
                                        }}
                                        className="inline-flex items-center gap-2 rounded-xl bg-rose-600 px-5 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-rose-700"
                                    >
                                        <Icon name="lock" className="text-[18px]" />
                                        <span>Tutup Laci (Akhiri Shift)</span>
                                    </button>
                                </div>
                            </div>
                        ) : (
                            <div className="flex flex-col gap-6 md:flex-row md:items-center md:justify-between">
                                <div className="flex gap-4">
                                    <div className="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-rose-500 text-white shadow-md shadow-rose-500/20">
                                        <Icon name="lock" className="text-[24px]" />
                                    </div>
                                    <div className="space-y-1">
                                        <h3 className="text-lg font-bold text-rose-800 dark:text-rose-200">
                                            Akses POS Terkunci — Laci Kasir Belum Dibuka
                                        </h3>
                                        <p className="max-w-2xl text-sm text-rose-700/90 dark:text-rose-300">
                                            Anda wajib memulai shift kerja dengan menginput uang modal awal terlebih dahulu sebelum mencatat transaksi di Kasir POS.
                                        </p>
                                    </div>
                                </div>
                                <div className="shrink-0">
                                    <button
                                        type="button"
                                        onClick={() => setOpenModal(true)}
                                        className="flex w-full items-center justify-center gap-2 rounded-xl bg-brand-500 px-6 py-3 text-sm font-bold text-white shadow-lg shadow-brand-500/20 transition hover:bg-brand-600 md:w-auto"
                                    >
                                        <Icon name="vpn_key" className="text-[18px]" />
                                        <span>Buka Laci & Mulai Shift Kerja</span>
                                    </button>
                                </div>
                            </div>
                        )}
                    </div>
                )}

                {/* Table Card */}
                <div className="overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-theme-xs dark:border-gray-800 dark:bg-white/[0.03]">
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            apply({ page: undefined });
                        }}
                        className="space-y-3 border-b border-gray-200 bg-gray-50/50 p-4 dark:border-gray-800 dark:bg-white/[0.01]"
                    >
                        <div className="flex flex-wrap items-center gap-2">
                            <input
                                type="search"
                                aria-label="Cari"
                                maxLength={100}
                                placeholder="Cari nama kasir atau catatan laci…"
                                value={filter.search}
                                onChange={(e) => setFilter({ ...filter, search: e.target.value })}
                                className={`${control} min-w-[220px] flex-1`}
                            />
                            <input
                                type="date"
                                aria-label="Tanggal mulai"
                                value={filter.date_from}
                                onChange={(e) => setFilter({ ...filter, date_from: e.target.value })}
                                className={control}
                            />
                            <span className="text-xs text-gray-400">s/d</span>
                            <input
                                type="date"
                                aria-label="Tanggal akhir"
                                value={filter.date_to}
                                onChange={(e) => setFilter({ ...filter, date_to: e.target.value })}
                                className={control}
                            />
                            {props.cashiers?.length > 0 && (
                                <select
                                    aria-label="Kasir"
                                    value={filter.cashier_id}
                                    onChange={(e) => setFilter({ ...filter, cashier_id: e.target.value })}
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
                                aria-label="Jumlah per halaman"
                                value={filter.per_page}
                                onChange={(e) => setFilter({ ...filter, per_page: e.target.value })}
                                className={control}
                            >
                                <option value="20">20 baris</option>
                                <option value="50">50 baris</option>
                                <option value="100">100 baris</option>
                                <option value="all">Semua</option>
                            </select>
                            <button type="submit" className="rounded-lg bg-brand-500 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-600">
                                Terapkan
                            </button>
                            <Link
                                href={route('izzi.shifts', props.branch ? { branch_id: props.branch.id } : {})}
                                className="rounded-lg bg-red-50 px-3.5 py-2 text-sm font-medium text-red-600 hover:bg-red-100 dark:bg-red-500/10 dark:text-red-400"
                            >
                                Reset
                            </Link>
                        </div>
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <div className="flex flex-wrap gap-1.5 text-xs">
                                <span className="py-1 text-gray-400">Periode cepat:</span>
                                {[
                                    ['Hari ini', today, today],
                                    ['Minggu ini', weekStart, weekEnd],
                                    ['Bulan ini', `${today.slice(0, 8)}01`, endOfMonth(today)],
                                ].map(([label, from, to]) => (
                                    <button
                                        key={label}
                                        type="button"
                                        onClick={() => quick(from, to)}
                                        className="rounded-md bg-gray-100 px-2.5 py-1 font-semibold text-gray-600 hover:bg-gray-200 dark:bg-gray-800 dark:text-gray-300"
                                    >
                                        {label}
                                    </button>
                                ))}
                            </div>
                            <div className="flex gap-2">
                                {['xlsx', 'csv'].map((format) => (
                                    <a
                                        key={format}
                                        href={route('izzi.shifts.export', params({ format, per_page: undefined }))}
                                        className="inline-flex items-center gap-1.5 rounded-lg border border-gray-200 bg-white px-3 py-1.5 text-xs font-semibold text-gray-700 hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-200"
                                    >
                                        <Icon name="download" className="text-[16px]" />
                                        {format === 'xlsx' ? 'Ekspor Excel' : 'Ekspor CSV'}
                                    </a>
                                ))}
                            </div>
                        </div>
                    </form>

                    <div className="grid grid-cols-2 gap-3 border-b border-gray-200 p-4 lg:grid-cols-6 dark:border-gray-800">
                        <Stat label="Jumlah shift" value={summary.shifts ?? 0} hint={`${summary.transactions ?? 0} transaksi`} />
                        <Stat label="Omset bersih" value={money(summary.net_total)} tone="text-emerald-700 dark:text-emerald-300" hint={`Diskon ${money(summary.discount)}`} />
                        <Stat label="Tunai" value={money(summary.cash)} />
                        <Stat label="Non tunai" value={money(summary.non_cash)} hint="Transfer, QRIS, online" />
                        <Stat label="Pengeluaran laci" value={money(summary.expenses)} />
                        <Stat
                            label="Total selisih"
                            value={`${Number(summary.discrepancy) > 0 ? '+' : ''}${money(summary.discrepancy)}`}
                            tone={Number(summary.discrepancy) < 0 ? 'text-rose-600' : Number(summary.discrepancy) > 0 ? 'text-blue-600' : 'text-emerald-600'}
                            hint="Shift yang sudah ditutup"
                        />
                    </div>

                    <div className="custom-scrollbar overflow-x-auto">
                        <table className="w-full text-left text-sm">
                            <thead className="border-b border-gray-200 bg-gray-50 text-[10px] font-bold uppercase tracking-wider text-gray-500 dark:border-gray-800 dark:bg-white/[0.02] dark:text-gray-400">
                                <tr>
                                    <th className="px-3 py-3">Shift & Kasir</th>
                                    <th className="px-3 py-3">Buka / Tutup</th>
                                    <th className="px-3 py-3 text-center">Status</th>
                                    <th className="px-3 py-3 text-right">Omset Bersih</th>
                                    <th className="px-3 py-3 text-right">Tunai / Non Tunai</th>
                                    <th className="px-3 py-3 text-right">Modal / Pengeluaran</th>
                                    <th className="px-3 py-3 text-right">Perkiraan Laci</th>
                                    <th className="px-3 py-3 text-right">Uang Fisik</th>
                                    <th className="px-3 py-3 text-right">Selisih</th>
                                    <th className="px-3 py-3 text-right">Aksi</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-gray-100 dark:divide-gray-800">
                                {!props.shifts.data.length ? (
                                    <EmptyState
                                        colSpan={10}
                                        icon="account_balance_wallet"
                                        message="Belum ada riwayat shift laci kasir."
                                    />
                                ) : (
                                    props.shifts.data.map((s) => {
                                        const isClosed = s.status === 'closed';
                                        const selisih = Number(s.discrepancy || 0);
                                        const hasDiscrepancy = isClosed && selisih !== 0;

                                        return (
                                            <tr
                                                key={s.id}
                                                className={`hover:bg-gray-50/60 dark:hover:bg-white/[0.01] ${
                                                    hasDiscrepancy ? 'bg-rose-50/40 dark:bg-rose-500/5' : ''
                                                }`}
                                            >
                                                <td className="whitespace-nowrap px-3 py-3">
                                                    <p className="font-semibold text-gray-800 dark:text-white">
                                                        {s.cashier || `Kasir #${s.user_id}`}
                                                    </p>
                                                    <p className="font-mono text-xs text-gray-400">Shift #{s.id}</p>
                                                </td>
                                                <td className="whitespace-nowrap px-3 py-3 text-xs text-gray-500">
                                                    {time(s.opened_at)}
                                                    <span className="block text-gray-400">{isClosed && s.closed_at ? time(s.closed_at) : '—'}</span>
                                                </td>
                                                <td className="px-3 py-3 text-center">
                                                    <span
                                                        className={`inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold ${
                                                            isClosed
                                                                ? 'bg-gray-100 text-gray-700 dark:bg-gray-800 dark:text-gray-400'
                                                                : 'bg-emerald-100 text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-400'
                                                        }`}
                                                    >
                                                        {isClosed ? 'Selesai' : 'Aktif'}
                                                    </span>
                                                </td>
                                                <td className="whitespace-nowrap px-3 py-3 text-right tabular-nums">
                                                    <strong className="text-gray-900 dark:text-white">{money(s.net_total)}</strong>
                                                    <span className="block text-[11px] text-gray-400">{s.transactions} transaksi</span>
                                                </td>
                                                <td className="whitespace-nowrap px-3 py-3 text-right text-xs tabular-nums">
                                                    <span className="block text-gray-800 dark:text-gray-200">{money(s.cash)}</span>
                                                    <span className="block text-gray-400">{money(s.non_cash)}</span>
                                                </td>
                                                <td className="whitespace-nowrap px-3 py-3 text-right text-xs tabular-nums">
                                                    <span className="block text-gray-800 dark:text-gray-200">{money(s.starting_cash)}</span>
                                                    <span className="block text-rose-500">−{money(s.expenses)}</span>
                                                </td>
                                                <td className="whitespace-nowrap px-3 py-3 text-right font-medium tabular-nums">
                                                    {money(s.expected_cash)}
                                                    {!isClosed && <span className="block text-[11px] font-normal text-gray-400">sementara</span>}
                                                </td>
                                                <td className="whitespace-nowrap px-3 py-3 text-right font-bold tabular-nums">
                                                    {isClosed ? money(s.actual_cash) : '—'}
                                                </td>
                                                <td className="whitespace-nowrap px-3 py-3 text-right font-bold tabular-nums">
                                                    {isClosed ? (
                                                        <span
                                                            className={
                                                                selisih < 0
                                                                    ? 'text-rose-600 dark:text-rose-400'
                                                                    : selisih > 0
                                                                      ? 'text-blue-600 dark:text-blue-400'
                                                                      : 'text-emerald-600 dark:text-emerald-400'
                                                            }
                                                        >
                                                            {selisih > 0 ? '+' : ''}
                                                            {money(selisih)}
                                                        </span>
                                                    ) : (
                                                        '—'
                                                    )}
                                                </td>
                                                <td className="whitespace-nowrap px-3 py-3 text-right">
                                                    <div className="inline-flex gap-1.5">
                                                        <Link
                                                            href={route('izzi.shifts.show', { shift: s.id, branch_id: props.branch.id })}
                                                            className="inline-flex items-center gap-1 rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-xs font-semibold text-gray-700 hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-200"
                                                        >
                                                            <Icon name="visibility" className="text-[15px]" />
                                                            Detail
                                                        </Link>
                                                        <a
                                                            target="_blank"
                                                            rel="noopener"
                                                            href={route('izzi.shifts.print', { shift: s.id, branch_id: props.branch.id })}
                                                            className="inline-flex items-center gap-1 rounded-lg bg-brand-500 px-2.5 py-1.5 text-xs font-semibold text-white hover:bg-brand-600"
                                                        >
                                                            <Icon name="print" className="text-[15px]" />
                                                            Cetak
                                                        </a>
                                                    </div>
                                                    {s.note && <p className="mt-1 max-w-[180px] truncate text-[11px] text-gray-400" title={s.note}>{s.note}</p>}
                                                </td>
                                            </tr>
                                        );
                                    })
                                )}
                            </tbody>
                        </table>
                    </div>

                    <Paging rows={props.shifts} />
                </div>
            </div>

            {/* Modal Buka Laci */}
            <Modal show={openModal} onClose={() => setOpenModal(false)} maxWidth="md">
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        open.post(route('izzi.shifts.open'), {
                            onSuccess: () => {
                                setOpenModal(false);
                                open.reset();
                            },
                        });
                    }}
                    className="p-6"
                >
                    <h3 className="text-lg font-bold text-gray-900 dark:text-white">Buka Laci Kasir Baru</h3>
                    <p className="mt-1 text-xs text-gray-500">
                        Masukkan jumlah uang tunai modal awal yang ada di dalam laci sebelum mulai berjualan.
                    </p>

                    <div className="mt-4 space-y-4">
                        <Errors errors={open.errors} />
                        <label className="block text-sm font-medium text-gray-700 dark:text-gray-300">
                            Modal Uang Tunai Awal (Rp)
                            <input
                                required
                                type="number"
                                min="0"
                                max="1000000000"
                                step="1"
                                placeholder="Contoh: 100000 (isi 0 jika tanpa modal)"
                                className={`${input} mt-1.5 font-bold`}
                                value={open.data.starting_cash}
                                onChange={(e) => open.setData('starting_cash', e.target.value)}
                            />
                        </label>
                    </div>

                    <div className="mt-6 flex justify-end gap-2.5 border-t border-gray-100 pt-4 dark:border-gray-800">
                        <button
                            type="button"
                            onClick={() => setOpenModal(false)}
                            className="rounded-xl border border-gray-200 px-4 py-2 text-sm font-semibold text-gray-600 dark:border-gray-700 dark:text-gray-300"
                        >
                            Batal
                        </button>
                        <button
                            type="submit"
                            disabled={open.processing}
                            className="rounded-xl bg-brand-500 px-5 py-2 text-sm font-bold text-white hover:bg-brand-600 disabled:opacity-40"
                        >
                            {open.processing ? 'Membuka…' : 'Buka Laci Sekarang'}
                        </button>
                    </div>
                </form>
            </Modal>

            {/* Modal Tutup Laci */}
            <Modal show={closeModal} onClose={() => setCloseModal(false)} maxWidth="md">
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        close.transform((d) => ({
                            ...d,
                            expenses: d.expenses.map((x) => ({ description: x.description, amount: Number(x.amount) })),
                        }));
                        close.post(route('izzi.shifts.close'), {
                            onSuccess: () => {
                                setCloseModal(false);
                                close.reset();
                            },
                        });
                    }}
                    className="p-6"
                >
                    <h3 className="text-lg font-bold text-gray-900 dark:text-white">Tutup Laci Kasir (Akhiri Shift)</h3>
                    <p className="mt-1 text-xs text-gray-500">
                        Hitung fisik uang tunai di laci dan cocokkan dengan perkiraan sistem.
                    </p>

                    <div className="my-4 grid grid-cols-2 gap-3 rounded-xl bg-gray-50 p-3.5 text-xs dark:bg-gray-800">
                        <div>
                            <span className="text-gray-500">Modal + Tunai − Pengeluaran</span>
                            <strong className="mt-0.5 block text-base font-bold text-gray-900 dark:text-white">
                                {money(expected)}
                            </strong>
                        </div>
                        <div>
                            <span className="text-gray-500">Selisih Hitung</span>
                            <strong
                                className={`mt-0.5 block text-base font-bold ${
                                    liveDiff < 0
                                        ? 'text-rose-600'
                                        : liveDiff > 0
                                          ? 'text-blue-600'
                                          : 'text-emerald-600'
                                }`}
                            >
                                {hasActual ? `${liveDiff > 0 ? '+' : ''}${money(liveDiff)}` : '—'}
                            </strong>
                        </div>
                    </div>

                    <div className="space-y-4">
                        <Errors errors={close.errors} />
                        <div className="rounded-xl border border-gray-200 p-3 dark:border-gray-700">
                            <div className="flex items-center justify-between">
                                <span className="text-sm font-medium text-gray-700 dark:text-gray-300">
                                    Pengeluaran dari laci {expenseTotal > 0 && <span className="text-rose-600">({money(expenseTotal)})</span>}
                                </span>
                                <button
                                    type="button"
                                    disabled={close.data.expenses.length >= 20}
                                    onClick={() => close.setData('expenses', [...close.data.expenses, { description: '', amount: '' }])}
                                    className="inline-flex items-center gap-1 rounded-lg bg-gray-100 px-2.5 py-1 text-xs font-semibold text-gray-700 hover:bg-gray-200 disabled:opacity-40 dark:bg-gray-800 dark:text-gray-200"
                                >
                                    <Icon name="add" className="text-[15px]" />
                                    Tambah
                                </button>
                            </div>
                            {close.data.expenses.length === 0 ? (
                                <p className="mt-1 text-xs text-gray-400">Contoh: beli es batu, parkir, gas. Kosongkan bila tidak ada.</p>
                            ) : (
                                <div className="mt-2 space-y-2">
                                    {close.data.expenses.map((e, i) => (
                                        <div key={i} className="flex gap-2">
                                            <input
                                                required
                                                maxLength={200}
                                                aria-label={`Keterangan pengeluaran ${i + 1}`}
                                                placeholder="Keterangan"
                                                className={`${input} flex-1 !p-2 text-sm`}
                                                value={e.description}
                                                onChange={(ev) => setExpense(i, 'description', ev.target.value)}
                                            />
                                            <input
                                                required
                                                type="number"
                                                min="1"
                                                step="1"
                                                aria-label={`Nominal pengeluaran ${i + 1}`}
                                                placeholder="Rp"
                                                className={`${input} w-28 !p-2 text-sm`}
                                                value={e.amount}
                                                onChange={(ev) => setExpense(i, 'amount', ev.target.value)}
                                            />
                                            <button
                                                type="button"
                                                aria-label="Hapus pengeluaran"
                                                onClick={() => close.setData('expenses', close.data.expenses.filter((_, j) => j !== i))}
                                                className="rounded-lg px-2 text-gray-400 hover:bg-rose-50 hover:text-rose-600"
                                            >
                                                <Icon name="close" className="text-[16px]" />
                                            </button>
                                        </div>
                                    ))}
                                </div>
                            )}
                        </div>

                        <label className="block text-sm font-medium text-gray-700 dark:text-gray-300">
                            Uang Tunai Fisik di Laci (Rp)
                            <input
                                required
                                type="number"
                                min="0"
                                max="1000000000000"
                                step="1"
                                className={`${input} mt-1.5 font-bold`}
                                value={close.data.actual_cash}
                                onChange={(e) => close.setData('actual_cash', e.target.value)}
                            />
                        </label>

                        <label className="block text-sm font-medium text-gray-700 dark:text-gray-300">
                            Catatan Penutupan (Opsional)
                            <textarea
                                maxLength="1000"
                                rows={2}
                                placeholder="Catatan jika ada selisih uang tunai…"
                                className={`${input} mt-1.5`}
                                value={close.data.note}
                                onChange={(e) => close.setData('note', e.target.value)}
                            />
                        </label>
                    </div>

                    <div className="mt-6 flex justify-end gap-2.5 border-t border-gray-100 pt-4 dark:border-gray-800">
                        <button
                            type="button"
                            onClick={() => setCloseModal(false)}
                            className="rounded-xl border border-gray-200 px-4 py-2 text-sm font-semibold text-gray-600 dark:border-gray-700 dark:text-gray-300"
                        >
                            Batal
                        </button>
                        <button
                            type="submit"
                            disabled={close.processing}
                            className="rounded-xl bg-rose-600 px-5 py-2 text-sm font-bold text-white hover:bg-rose-700 disabled:opacity-40"
                        >
                            {close.processing ? 'Menutup…' : 'Tutup Laci & Simpan'}
                        </button>
                    </div>
                </form>
            </Modal>
        </IzziLayout>
    );
}
