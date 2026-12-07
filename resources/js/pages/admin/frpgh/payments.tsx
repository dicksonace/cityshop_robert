import { Link, router } from '@inertiajs/react';

import { Card, Chip, Empty, Filters, FrpghShell, ghs, Meta, Pager, when } from '@/components/admin/frpgh-ui';

type Tx = {
    id: number;
    user_id: number;
    user_name: string;
    user_email: string;
    direction: 'credit' | 'debit';
    source: string;
    amount_ghs: string;
    balance_before: string | null;
    balance_after: string | null;
    reference: string;
    provider_reference: string | null;
    status: string;
    description: string | null;
    created_at: string;
};

const sourceLabel: Record<string, string> = {
    junipay: 'Junipay MoMo',
    paystack: 'Paystack',
    flutterwave: 'Flutterwave',
    manual: 'Manual MoMo',
    order: 'Order',
    refund: 'Refund',
    admin: 'Admin adjust',
};

export default function FrpghPayments({
    rows,
    meta,
    filters,
    error,
}: {
    rows: Tx[];
    meta: Meta;
    filters: Record<string, string>;
    error: string | null;
}) {
    const setSource = (source: string) =>
        router.get(route('admin.frpgh.payments'), { ...filters, source: source || undefined, page: undefined }, { preserveState: true });

    return (
        <FrpghShell
            title="Payments & ledger"
            active="frpgh-payments"
            subtitle="Every wallet movement on FRPGH. Online deposits are only credited after the gateway confirms them."
            error={error}
        >
            <div className="flex flex-wrap items-center gap-2">
                <select
                    value={filters.source ?? ''}
                    onChange={(e) => setSource(e.target.value)}
                    className="rounded-xl border border-gray-200 px-3 py-1.5 text-sm"
                >
                    <option value="">All sources</option>
                    {Object.entries(sourceLabel).map(([k, v]) => (
                        <option key={k} value={k}>
                            {v}
                        </option>
                    ))}
                </select>
                {filters.user_id ? (
                    <button
                        onClick={() => router.get(route('admin.frpgh.payments'), { ...filters, user_id: undefined })}
                        className="rounded-full bg-sky-50 px-3 py-1 text-xs font-bold text-sky-700"
                    >
                        Customer #{filters.user_id} ✕
                    </button>
                ) : null}
                <div className="flex-1">
                    <Filters
                        routeName="admin.frpgh.payments"
                        filters={filters}
                        placeholder="Reference, provider ref, email…"
                        statuses={[
                            { value: '', label: 'All' },
                            { value: 'completed', label: 'Completed' },
                            { value: 'pending', label: 'Pending' },
                            { value: 'failed', label: 'Failed' },
                        ]}
                    />
                </div>
            </div>
            <Card className="overflow-hidden">
                {rows.length === 0 ? (
                    <Empty text="No transactions match." />
                ) : (
                    <div className="overflow-x-auto">
                        <table className="min-w-full text-sm">
                            <thead className="bg-gray-50 text-left text-xs tracking-wide text-gray-500 uppercase">
                                <tr>
                                    <th className="px-4 py-2.5">Movement</th>
                                    <th className="px-4 py-2.5">Customer</th>
                                    <th className="px-4 py-2.5 text-right">Amount</th>
                                    <th className="px-4 py-2.5 text-right">Balance after</th>
                                    <th className="px-4 py-2.5">Status</th>
                                    <th className="px-4 py-2.5">When</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-gray-50">
                                {rows.map((t) => {
                                    const online = ['junipay', 'paystack', 'flutterwave'].includes(t.source);
                                    return (
                                        <tr key={t.id}>
                                            <td className="px-4 py-3">
                                                <p className="font-semibold text-gray-900">{sourceLabel[t.source] ?? t.source}</p>
                                                <p className="text-xs text-gray-500">{t.reference}</p>
                                                {t.provider_reference ? (
                                                    <p className="text-xs text-gray-400">Provider: {t.provider_reference}</p>
                                                ) : null}
                                            </td>
                                            <td className="px-4 py-3">
                                                <Link href={route('admin.frpgh.users.show', t.user_id)} className="text-sky-700">
                                                    {t.user_name}
                                                </Link>
                                                <p className="text-xs text-gray-500">{t.user_email}</p>
                                            </td>
                                            <td
                                                className={`px-4 py-3 text-right font-bold ${t.direction === 'credit' ? 'text-emerald-600' : 'text-gray-900'}`}
                                            >
                                                {t.direction === 'credit' ? '+' : '−'}
                                                {ghs(t.amount_ghs)}
                                            </td>
                                            <td className="px-4 py-3 text-right text-gray-600">
                                                {t.balance_after !== null ? ghs(t.balance_after) : '—'}
                                            </td>
                                            <td className="px-4 py-3">
                                                <div className="flex items-center gap-2">
                                                    <Chip value={t.status} />
                                                    {online && t.status === 'pending' ? (
                                                        <button
                                                            onClick={() =>
                                                                router.post(route('admin.frpgh.payments.recheck', t.id), {}, { preserveScroll: true })
                                                            }
                                                            className="text-xs font-bold text-sky-600"
                                                        >
                                                            Re-check
                                                        </button>
                                                    ) : null}
                                                </div>
                                            </td>
                                            <td className="px-4 py-3 text-gray-500">{when(t.created_at)}</td>
                                        </tr>
                                    );
                                })}
                            </tbody>
                        </table>
                    </div>
                )}
                <Pager meta={meta} routeName="admin.frpgh.payments" filters={filters} />
            </Card>
        </FrpghShell>
    );
}
