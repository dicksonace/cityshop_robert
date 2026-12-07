import { Link } from '@inertiajs/react';

import { Card, Chip, Empty, FrpghShell, ghs, when } from '@/components/admin/frpgh-ui';

type Stats = {
    users_total?: number;
    users_today?: number;
    wallet_liability_ghs?: number;
    funding_pending?: number;
    orders_pending?: number;
    orders_processing?: number;
    orders_today?: number;
    sales_today_ghs?: number;
    deposits_today_ghs?: number;
    services_live?: number;
    last_gsm_sync?: string | null;
    payment_methods?: Record<string, boolean>;
};

type Row = Record<string, string | number | null>;

export default function FrpghOverview({
    connected,
    error,
    stats,
    pendingOrders,
    pendingFunding,
    catalog,
}: {
    connected: boolean;
    error: string | null;
    stats: Stats;
    pendingOrders: Row[];
    pendingFunding: Row[];
    catalog: { counts: { total: number; shown: number }; last_sync: { ok: boolean; message: string; at: string } | null; sync_enabled: boolean };
}) {
    const tiles = [
        {
            label: 'Orders to handle',
            value: (stats.orders_pending ?? 0) + (stats.orders_processing ?? 0),
            hint: `${stats.orders_pending ?? 0} new · ${stats.orders_processing ?? 0} processing`,
            href: route('admin.frpgh.orders'),
        },
        { label: 'MoMo requests', value: stats.funding_pending ?? 0, hint: 'awaiting approval', href: route('admin.frpgh.funding') },
        { label: 'Sales today', value: ghs(stats.sales_today_ghs), hint: `${stats.orders_today ?? 0} orders`, href: route('admin.frpgh.orders') },
        { label: 'Deposits today', value: ghs(stats.deposits_today_ghs), hint: 'all payment methods', href: route('admin.frpgh.payments') },
        { label: 'Customers', value: stats.users_total ?? 0, hint: `+${stats.users_today ?? 0} today`, href: route('admin.frpgh.users') },
        { label: 'Wallet balances held', value: ghs(stats.wallet_liability_ghs), hint: 'owed to customers', href: route('admin.frpgh.payments') },
    ];
    const methodNames: Record<string, string> = { junipay: 'Junipay MoMo', paystack: 'Paystack', flutterwave: 'Flutterwave', manual: 'Manual MoMo' };

    return (
        <FrpghShell title="Overview" active="frpgh" subtitle="Customers, wallets and orders on frpgh.net, managed from here." error={error}>
            {connected ? (
                <>
                    <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                        {tiles.map((t) => (
                            <Link
                                key={t.label}
                                href={t.href}
                                className="rounded-2xl border border-gray-100 bg-white p-4 shadow-sm hover:border-sky-200"
                            >
                                <p className="text-xs font-bold tracking-wide text-gray-400 uppercase">{t.label}</p>
                                <p className="mt-1 text-2xl font-bold text-gray-900">{t.value}</p>
                                <p className="text-xs text-gray-500">{t.hint}</p>
                            </Link>
                        ))}
                    </div>

                    <div className="grid gap-4 lg:grid-cols-2">
                        <Card>
                            <div className="flex items-center justify-between border-b border-gray-100 px-4 py-3">
                                <h2 className="font-bold text-gray-900">New orders</h2>
                                <Link href={route('admin.frpgh.orders', { status: 'pending' })} className="text-sm font-bold text-sky-600">
                                    View all →
                                </Link>
                            </div>
                            {pendingOrders.length === 0 ? (
                                <Empty text="No new orders." />
                            ) : (
                                <ul className="divide-y divide-gray-50">
                                    {pendingOrders.map((o) => (
                                        <li key={o.id as number}>
                                            <Link
                                                href={route('admin.frpgh.orders.show', o.id as number)}
                                                className="flex items-center justify-between gap-3 px-4 py-3 hover:bg-gray-50"
                                            >
                                                <div className="min-w-0">
                                                    <p className="truncate text-sm font-semibold text-gray-900">{o.service_name}</p>
                                                    <p className="text-xs text-gray-500">
                                                        {o.reference} · {o.user_name} · {when(o.created_at as string)}
                                                    </p>
                                                </div>
                                                <span className="text-sm font-bold">{ghs(o.total_ghs)}</span>
                                            </Link>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </Card>

                        <Card>
                            <div className="flex items-center justify-between border-b border-gray-100 px-4 py-3">
                                <h2 className="font-bold text-gray-900">MoMo funding requests</h2>
                                <Link href={route('admin.frpgh.funding')} className="text-sm font-bold text-sky-600">
                                    Review →
                                </Link>
                            </div>
                            {pendingFunding.length === 0 ? (
                                <Empty text="Nothing waiting for approval." />
                            ) : (
                                <ul className="divide-y divide-gray-50">
                                    {pendingFunding.map((f) => (
                                        <li key={f.id as number} className="flex items-center justify-between gap-3 px-4 py-3">
                                            <div className="min-w-0">
                                                <p className="truncate text-sm font-semibold text-gray-900">{f.user_name}</p>
                                                <p className="text-xs text-gray-500">
                                                    Txn {f.reference} · {when(f.created_at as string)}
                                                    {f.has_proof ? (
                                                        <>
                                                            {' · '}
                                                            <a
                                                                href={route('admin.frpgh.funding.proof', f.id as number)}
                                                                target="_blank"
                                                                rel="noreferrer"
                                                                className="font-bold text-sky-600"
                                                            >
                                                                Screenshot
                                                            </a>
                                                        </>
                                                    ) : null}
                                                </p>
                                            </div>
                                            <span className="text-sm font-bold">{ghs(f.amount_ghs)}</span>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </Card>
                    </div>
                </>
            ) : null}

            <div className="grid gap-4 lg:grid-cols-2">
                <Card className="p-4">
                    <div className="flex items-center justify-between">
                        <h2 className="font-bold text-gray-900">Services on FRPGH</h2>
                        <Link href={route('admin.frpgh.catalog')} className="text-sm font-bold text-sky-600">
                            Choose services →
                        </Link>
                    </div>
                    <p className="mt-2 text-3xl font-bold text-gray-900">
                        {catalog.counts.shown}
                        <span className="text-base font-semibold text-gray-400"> / {catalog.counts.total} GSM services</span>
                    </p>
                    <p className="mt-1 text-xs text-gray-500">
                        {catalog.sync_enabled
                            ? catalog.last_sync
                                ? `Last sync ${when(catalog.last_sync.at)} · ${catalog.last_sync.ok ? 'OK' : 'failed: ' + catalog.last_sync.message}`
                                : 'Not synced yet.'
                            : 'Sync is not configured (FRPGH_SYNC_URL / FRPGH_SYNC_SECRET).'}
                    </p>
                </Card>
                <Card className="p-4">
                    <div className="flex items-center justify-between">
                        <h2 className="font-bold text-gray-900">Payment methods customers see</h2>
                        <Link href={route('admin.frpgh.settings')} className="text-sm font-bold text-sky-600">
                            Settings →
                        </Link>
                    </div>
                    <div className="mt-3 flex flex-wrap gap-2">
                        {Object.entries(stats.payment_methods ?? {}).map(([k, on]) => (
                            <span
                                key={k}
                                className={`rounded-full px-3 py-1 text-xs font-bold ${on ? 'bg-emerald-50 text-emerald-700' : 'bg-gray-100 text-gray-400 line-through'}`}
                            >
                                {methodNames[k] ?? k}
                            </span>
                        ))}
                        {!connected ? <Chip value="unknown" /> : null}
                    </div>
                </Card>
            </div>
        </FrpghShell>
    );
}
