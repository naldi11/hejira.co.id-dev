import { Head, Link } from '@inertiajs/react';
import { useState } from 'react';
import IzziLayout from '@/Layouts/IzziLayout';
import Icon from '@/Components/Icon';
import EmptyState from '@/Components/EmptyState';
import { Navigation, money, status } from './Common';

const route = window.route;
const th = 'px-4 py-3';

function Card({ label, value, tone = 'text-gray-800 dark:text-white/90', hint }) {
    return (
        <div className="rounded-2xl border border-gray-200 bg-white p-4 shadow-theme-xs dark:border-gray-800 dark:bg-white/[0.03]">
            <span className="text-xs font-medium text-gray-500 dark:text-gray-400">{label}</span>
            <strong className={`mt-1 block text-lg font-bold ${tone}`}>{value}</strong>
            {hint && <span className="text-[11px] text-gray-400">{hint}</span>}
        </div>
    );
}

export default function ShiftDetail(props) {
    const { report } = props;
    const s = report.shift;
    const closed = s.status !== 'open';
    const [tab, setTab] = useState('transactions');
    const diff = Number(s.discrepancy || 0);
    const tabs = [
        ['transactions', `Transaksi (${report.transactions.length})`, 'receipt_long'],
        ['menus', `Menu Terjual (${report.menus.length})`, 'restaurant_menu'],
        ['cancellations', `Pembatalan (${report.cancellations.length})`, 'cancel'],
        ['expenses', `Pengeluaran (${report.expenses.length})`, 'payments'],
    ];
    const head = 'border-b border-gray-200 bg-gray-50 text-[10px] font-bold uppercase tracking-wider text-gray-500 dark:border-gray-800 dark:bg-white/[0.02] dark:text-gray-400';

    return (
        <IzziLayout pageTitle={`Laporan Laci Shift #${s.id}`}>
            <Head title={`Laci Shift #${s.id}`} />

            <div className="space-y-6">
                <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                    <div>
                        <Link
                            href={route('izzi.shifts', { branch_id: props.branch.id })}
                            className="mb-1 inline-flex items-center gap-1 text-xs font-semibold text-brand-600 hover:underline dark:text-brand-400"
                        >
                            <Icon name="arrow_back" className="text-[15px]" />
                            Kembali ke Laci Kasir
                        </Link>
                        <h2 className="text-xl font-bold text-gray-800 dark:text-white/90">
                            Laporan Laci Shift #{s.id}{' '}
                            <span
                                className={`ml-1 rounded-full px-2.5 py-0.5 align-middle text-xs font-semibold ${
                                    closed ? 'bg-gray-100 text-gray-700 dark:bg-gray-800 dark:text-gray-300' : 'bg-emerald-100 text-emerald-700'
                                }`}
                            >
                                {closed ? 'Ditutup' : 'Aktif'}
                            </span>
                        </h2>
                        <p className="text-sm text-gray-500 dark:text-gray-400">
                            {s.branch} • Kasir <strong>{s.cashier}</strong> • Buka {s.opened} WIB
                            {closed ? ` • Tutup ${s.closed} WIB` : ''}
                        </p>
                    </div>
                    <a
                        target="_blank"
                        rel="noopener"
                        href={route('izzi.shifts.print', { shift: s.id, branch_id: props.branch.id })}
                        className="inline-flex items-center gap-1.5 rounded-xl bg-brand-500 px-4 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-brand-600"
                    >
                        <Icon name="print" className="text-[18px]" />
                        Cetak Laporan Laci (58mm)
                    </a>
                </div>

                <Navigation {...props} />

                <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                    <Card
                        label="Omset bersih"
                        value={money(s.net_total)}
                        tone="text-emerald-700 dark:text-emerald-300"
                        hint={`${s.transactions} transaksi • diskon ${money(s.discount)}${s.cancelled ? ` • batal ${money(s.cancelled)}` : ''}`}
                    />
                    <Card label="Tunai / Non tunai" value={money(s.cash)} hint={`Non tunai ${money(s.non_cash)}`} />
                    <Card
                        label={closed ? 'Perkiraan laci' : 'Perkiraan laci (sementara)'}
                        value={money(s.expected_cash)}
                        hint={`Modal ${money(s.starting_cash)} + tunai − pengeluaran ${money(s.expenses)}`}
                    />
                    <Card
                        label="Uang fisik / selisih"
                        value={closed ? money(s.actual_cash) : '—'}
                        tone={!closed ? undefined : diff < 0 ? 'text-rose-600' : diff > 0 ? 'text-blue-600' : 'text-emerald-600'}
                        hint={closed ? `Selisih ${diff > 0 ? '+' : ''}${money(diff)}` : 'Laci belum ditutup'}
                    />
                </div>

                {s.note && (
                    <div className="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800 dark:border-amber-500/20 dark:bg-amber-500/10 dark:text-amber-300">
                        <strong>Catatan penutupan:</strong> {s.note}
                    </div>
                )}

                <div className="grid gap-6 lg:grid-cols-3">
                    <div className="rounded-2xl border border-gray-200 bg-white p-5 shadow-theme-xs dark:border-gray-800 dark:bg-white/[0.03]">
                        <h3 className="mb-3 font-semibold text-gray-800 dark:text-white/90">Per Metode Pembayaran</h3>
                        <div className="divide-y divide-gray-100 text-sm dark:divide-gray-800">
                            {report.methods.map((m) => (
                                <div key={m.method} className="flex justify-between py-2">
                                    <span className="text-gray-600 dark:text-gray-300">
                                        {m.label} <span className="text-xs text-gray-400">({m.transactions} trx)</span>
                                    </span>
                                    <strong className="tabular-nums text-gray-900 dark:text-white">{money(m.total)}</strong>
                                </div>
                            ))}
                        </div>
                        {report.heavy_quantity > 0 && (
                            <div className="mt-4 rounded-xl bg-orange-50 p-3 text-sm dark:bg-orange-500/10">
                                <span className="text-orange-700 dark:text-orange-300">Insentif menu berat</span>
                                <strong className="block text-orange-800 dark:text-orange-200">
                                    {money(report.incentive)} <span className="text-xs font-normal">({report.heavy_quantity} porsi)</span>
                                </strong>
                            </div>
                        )}
                    </div>

                    <div className="overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-theme-xs lg:col-span-2 dark:border-gray-800 dark:bg-white/[0.03]">
                        <div className="flex flex-wrap gap-1 border-b border-gray-200 bg-gray-50/50 p-2 dark:border-gray-800 dark:bg-white/[0.01]">
                            {tabs.map(([key, label, icon]) => (
                                <button
                                    key={key}
                                    type="button"
                                    onClick={() => setTab(key)}
                                    className={`inline-flex items-center gap-1.5 rounded-lg px-3 py-2 text-sm font-semibold transition ${
                                        tab === key ? 'bg-white text-brand-600 shadow-theme-xs dark:bg-gray-800 dark:text-brand-400' : 'text-gray-500 hover:text-gray-700'
                                    }`}
                                >
                                    <Icon name={icon} className="text-[18px]" />
                                    {label}
                                </button>
                            ))}
                        </div>
                        <div className="custom-scrollbar max-h-[60vh] overflow-auto">
                            {tab === 'transactions' && (
                                <table className="w-full text-left text-sm">
                                    <thead className={head}>
                                        <tr>
                                            <th className={th}>No. Struk</th>
                                            <th className={th}>Waktu</th>
                                            <th className={th}>Pembayaran</th>
                                            <th className={`${th} text-right`}>Diskon</th>
                                            <th className={`${th} text-right`}>Bersih</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-gray-100 dark:divide-gray-800">
                                        {report.transactions.length === 0 ? (
                                            <EmptyState colSpan={5} icon="receipt_long" message="Belum ada transaksi di shift ini." />
                                        ) : (
                                            report.transactions.map((t) => (
                                                <tr key={t.id}>
                                                    <td className="px-4 py-2.5">
                                                        <Link
                                                            href={route('izzi.sales.show', { sale: t.id, branch_id: props.branch.id })}
                                                            className="font-mono text-xs font-bold text-brand-600 hover:underline dark:text-brand-400"
                                                        >
                                                            {t.number}
                                                        </Link>
                                                        {t.status !== 'completed' && <span className="block text-[11px] text-amber-600">{status[t.status]}</span>}
                                                    </td>
                                                    <td className="whitespace-nowrap px-4 py-2.5 text-xs text-gray-500">{t.time}</td>
                                                    <td className="px-4 py-2.5 text-xs">
                                                        <span className="font-semibold text-gray-700 dark:text-gray-300">{t.payment}</span>
                                                        {t.reference && <span className="block text-gray-400">{t.reference}</span>}
                                                    </td>
                                                    <td className="whitespace-nowrap px-4 py-2.5 text-right tabular-nums text-gray-500">{t.discount ? money(t.discount) : '—'}</td>
                                                    <td className="whitespace-nowrap px-4 py-2.5 text-right font-semibold tabular-nums">{money(t.net_total)}</td>
                                                </tr>
                                            ))
                                        )}
                                    </tbody>
                                </table>
                            )}
                            {tab === 'menus' && (
                                <table className="w-full text-left text-sm">
                                    <thead className={head}>
                                        <tr>
                                            <th className={th}>Menu</th>
                                            <th className={`${th} text-right`}>Terjual</th>
                                            <th className={`${th} text-right`}>Batal</th>
                                            <th className={`${th} text-right`}>Bersih</th>
                                            <th className={`${th} text-right`}>Omzet</th>
                                            <th className={`${th} text-right`}>Insentif</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-gray-100 dark:divide-gray-800">
                                        {report.menus.length === 0 ? (
                                            <EmptyState colSpan={6} icon="restaurant_menu" message="Belum ada menu terjual." />
                                        ) : (
                                            report.menus.map((m) => (
                                                <tr key={m.menu_id}>
                                                    <td className="px-4 py-2.5">
                                                        <span className="font-semibold text-gray-800 dark:text-white">{m.name}</span>
                                                        {m.menu_type === 'berat' && (
                                                            <span className="ml-1.5 rounded-md bg-orange-100 px-1.5 py-0.5 text-[10px] font-bold text-orange-700">Menu Berat</span>
                                                        )}
                                                    </td>
                                                    <td className="px-4 py-2.5 text-right tabular-nums">{m.quantity}</td>
                                                    <td className="px-4 py-2.5 text-right tabular-nums text-rose-500">{m.cancelled || '—'}</td>
                                                    <td className="px-4 py-2.5 text-right font-bold tabular-nums">{m.net_quantity}</td>
                                                    <td className="px-4 py-2.5 text-right tabular-nums">{money(m.revenue)}</td>
                                                    <td className="px-4 py-2.5 text-right tabular-nums text-orange-700 dark:text-orange-300">{m.incentive ? money(m.incentive) : '—'}</td>
                                                </tr>
                                            ))
                                        )}
                                    </tbody>
                                </table>
                            )}
                            {tab === 'cancellations' && (
                                <table className="w-full text-left text-sm">
                                    <thead className={head}>
                                        <tr>
                                            <th className={th}>Struk</th>
                                            <th className={th}>Menu & Alasan</th>
                                            <th className={th}>Oleh</th>
                                            <th className={`${th} text-right`}>Refund</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-gray-100 dark:divide-gray-800">
                                        {report.cancellations.length === 0 ? (
                                            <EmptyState colSpan={4} icon="cancel" message="Tidak ada pembatalan di shift ini." />
                                        ) : (
                                            report.cancellations.map((c) => (
                                                <tr key={c.id}>
                                                    <td className="whitespace-nowrap px-4 py-2.5 font-mono text-xs">{c.number}</td>
                                                    <td className="px-4 py-2.5 text-xs">
                                                        <span className="font-semibold text-gray-700 dark:text-gray-300">{c.items}</span>
                                                        <span className="block text-gray-400">{c.reason}</span>
                                                    </td>
                                                    <td className="whitespace-nowrap px-4 py-2.5 text-xs text-gray-500">
                                                        {c.actor}
                                                        <span className="block">{c.time}</span>
                                                    </td>
                                                    <td className="whitespace-nowrap px-4 py-2.5 text-right font-semibold tabular-nums text-rose-600">{money(c.refund)}</td>
                                                </tr>
                                            ))
                                        )}
                                    </tbody>
                                </table>
                            )}
                            {tab === 'expenses' && (
                                <table className="w-full text-left text-sm">
                                    <thead className={head}>
                                        <tr>
                                            <th className={th}>Keterangan</th>
                                            <th className={`${th} text-right`}>Nominal</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-gray-100 dark:divide-gray-800">
                                        {report.expenses.length === 0 ? (
                                            <EmptyState colSpan={2} icon="payments" message={closed ? 'Tidak ada pengeluaran laci.' : 'Pengeluaran dicatat saat laci ditutup.'} />
                                        ) : (
                                            [...report.expenses.map((e, i) => (
                                                <tr key={i}>
                                                    <td className="px-4 py-2.5 text-gray-700 dark:text-gray-300">{e.description}</td>
                                                    <td className="px-4 py-2.5 text-right tabular-nums">{money(e.amount)}</td>
                                                </tr>
                                            )),
                                            <tr key="total" className="bg-gray-50 font-bold dark:bg-white/[0.02]">
                                                <td className="px-4 py-2.5">Total</td>
                                                <td className="px-4 py-2.5 text-right tabular-nums">{money(s.expenses)}</td>
                                            </tr>]
                                        )}
                                    </tbody>
                                </table>
                            )}
                        </div>
                    </div>
                </div>
            </div>
        </IzziLayout>
    );
}
