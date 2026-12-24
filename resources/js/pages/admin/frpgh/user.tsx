import { Link, router, useForm } from '@inertiajs/react';

import { Card, Chip, Empty, FrpghShell, ghs, when } from '@/components/admin/frpgh-ui';

type User = {
    id: number;
    name: string;
    email: string;
    phone: string | null;
    balance_ghs: string;
    status: string;
    created_at: string;
    last_login_at: string | null;
    totp_enabled_at?: string | null;
    order_pin_set_at?: string | null;
};
type Tx = {
    id: number;
    direction: string;
    source: string;
    amount_ghs: string;
    balance_after: string | null;
    reference: string;
    status: string;
    description: string | null;
    created_at: string;
};
type LegacyItem = { kind: string; table: string; title: string; amount: string; currency: string; status: string; date: string; reply: string };
type Order = { id: number; reference: string; service_name: string; total_ghs: string; status: string; created_at: string };

export default function FrpghUser({
    user,
    totals,
    transactions = [],
    orders = [],
    legacy = null,
    error,
}: {
    user?: User;
    totals?: { orders: number; spent: string };
    transactions?: Tx[];
    orders?: Order[];
    legacy?: LegacyItem[] | null;
    error: string | null;
}) {
    const adjust = useForm({ direction: 'credit', amount: '', note: '' });

    if (!user) {
        return (
            <FrpghShell title="Customer" active="frpgh-users" error={error ?? 'Customer not found.'}>
                <span />
            </FrpghShell>
        );
    }

    const blocked = user.status === 'blocked';

    return (
        <FrpghShell
            title={user.name}
            active="frpgh-users"
            subtitle={`${user.email}${user.phone ? ' · ' + user.phone : ''}`}
            error={error}
            actions={
                <div className="flex flex-wrap items-center gap-3">
                    <Chip value={user.status} />
                    {user.totp_enabled_at ? (
                        <button
                            onClick={() => {
                                if (
                                    confirm(
                                        `Turn off Google Authenticator for ${user.name}?\n\nOnly do this if they lost their phone and you are sure it is really them. They can set it up again in Account.`,
                                    )
                                ) {
                                    router.post(route('admin.frpgh.users.2fa-off', user.id), {}, { preserveScroll: true });
                                }
                            }}
                            className="rounded-xl bg-white px-3 py-1.5 text-sm font-bold text-amber-700 ring-1 ring-amber-200"
                            title={`On since ${when(user.totp_enabled_at)}`}
                        >
                            Turn off Google Authenticator
                        </button>
                    ) : null}
                    {user.order_pin_set_at ? (
                        <button
                            onClick={() => {
                                if (
                                    confirm(
                                        `Reset the order PIN of ${user.name}?\n\nOnly when they can't get the SMS code and you are sure it is really them. They create a new PIN (with their password) on their next order.`,
                                    )
                                ) {
                                    router.post(route('admin.frpgh.users.pin-reset', user.id), {}, { preserveScroll: true });
                                }
                            }}
                            className="rounded-xl bg-white px-3 py-1.5 text-sm font-bold text-amber-700 ring-1 ring-amber-200"
                            title={`PIN set ${when(user.order_pin_set_at)}`}
                        >
                            Reset order PIN
                        </button>
                    ) : null}
                    <button
                        onClick={() => {
                            if (confirm(blocked ? 'Activate this customer?' : 'Block this customer? They will not be able to sign in.')) {
                                router.post(
                                    route('admin.frpgh.users.status', user.id),
                                    { status: blocked ? 'active' : 'blocked' },
                                    { preserveScroll: true },
                                );
                            }
                        }}
                        className={`rounded-xl px-3 py-1.5 text-sm font-bold ${blocked ? 'bg-emerald-600 text-white' : 'bg-white text-red-600 ring-1 ring-red-200'}`}
                    >
                        {blocked ? 'Activate' : 'Block'}
                    </button>
                    <button
                        onClick={() => {
                            const msg =
                                Number(user.balance_ghs) > 0
                                    ? `${user.name} still has ${ghs(user.balance_ghs)}. Debit the balance to 0 first, then delete.`
                                    : null;
                            if (msg) {
                                alert(msg);
                                return;
                            }
                            if (
                                confirm(
                                    `Delete ${user.name}'s account for good?\n\nTheir orders and wallet history are deleted too. This cannot be undone.`,
                                )
                            ) {
                                router.post(route('admin.frpgh.users.delete', user.id));
                            }
                        }}
                        className="rounded-xl bg-red-600 px-3 py-1.5 text-sm font-bold text-white"
                    >
                        Delete account
                    </button>
                </div>
            }
        >
            <div className="grid gap-3 sm:grid-cols-4">
                {[
                    ['Wallet balance', ghs(user.balance_ghs)],
                    ['Orders', totals?.orders ?? 0],
                    ['Spent', ghs(totals?.spent)],
                    ['Last login', when(user.last_login_at)],
                ].map(([k, v]) => (
                    <Card key={k as string} className="p-4">
                        <p className="text-xs font-bold tracking-wide text-gray-400 uppercase">{k}</p>
                        <p className="mt-1 text-xl font-bold text-gray-900">{v}</p>
                    </Card>
                ))}
            </div>

            <div className="grid gap-4 lg:grid-cols-[1fr_1.3fr]">
                <div className="space-y-4">
                    <Card className="p-5">
                        <h2 className="font-bold text-gray-900">Adjust balance</h2>
                        <p className="text-sm text-gray-500">Recorded in the ledger with your name and the note.</p>
                        <form
                            className="mt-3 space-y-3"
                            onSubmit={(e) => {
                                e.preventDefault();
                                if (
                                    !confirm(
                                        `${adjust.data.direction === 'credit' ? 'Credit' : 'Debit'} ${ghs(adjust.data.amount)} ${adjust.data.direction === 'credit' ? 'to' : 'from'} ${user.name}?`,
                                    )
                                )
                                    return;
                                adjust.post(route('admin.frpgh.users.adjust', user.id), { preserveScroll: true, onSuccess: () => adjust.reset() });
                            }}
                        >
                            <div className="flex gap-2">
                                {(['credit', 'debit'] as const).map((d) => (
                                    <button
                                        key={d}
                                        type="button"
                                        onClick={() => adjust.setData('direction', d)}
                                        className={`flex-1 rounded-xl px-3 py-2 text-sm font-bold capitalize ${adjust.data.direction === d ? 'bg-slate-900 text-white' : 'bg-gray-100 text-gray-600'}`}
                                    >
                                        {d}
                                    </button>
                                ))}
                            </div>
                            <input
                                type="number"
                                step="0.01"
                                min="0.01"
                                required
                                value={adjust.data.amount}
                                onChange={(e) => adjust.setData('amount', e.target.value)}
                                placeholder="Amount (GH₵)"
                                className="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm"
                            />
                            <input
                                required
                                maxLength={200}
                                value={adjust.data.note}
                                onChange={(e) => adjust.setData('note', e.target.value)}
                                placeholder="Reason (required)"
                                className="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm"
                            />
                            {Object.values(adjust.errors).map((m) => (
                                <p key={m} className="text-sm text-red-600">
                                    {m}
                                </p>
                            ))}
                            <button
                                disabled={adjust.processing}
                                className="w-full rounded-xl bg-sky-600 px-4 py-2 text-sm font-bold text-white disabled:opacity-50"
                            >
                                Save adjustment
                            </button>
                        </form>
                    </Card>

                    <Card className="overflow-hidden">
                        <h2 className="border-b border-gray-100 px-4 py-3 font-bold text-gray-900">Recent orders</h2>
                        {orders.length === 0 ? (
                            <Empty text="No orders yet." />
                        ) : (
                            <ul className="divide-y divide-gray-50">
                                {orders.map((o) => (
                                    <li key={o.id}>
                                        <Link
                                            href={route('admin.frpgh.orders.show', o.id)}
                                            className="flex items-center justify-between gap-3 px-4 py-2.5 hover:bg-gray-50"
                                        >
                                            <div className="min-w-0">
                                                <p className="truncate text-sm font-semibold">{o.service_name}</p>
                                                <p className="text-xs text-gray-500">
                                                    {o.reference} · {when(o.created_at)}
                                                </p>
                                            </div>
                                            <div className="text-right">
                                                <p className="text-sm font-bold">{ghs(o.total_ghs)}</p>
                                                <Chip value={o.status} />
                                            </div>
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Card>
                </div>

                <Card className="overflow-hidden">
                    <div className="flex items-center justify-between border-b border-gray-100 px-4 py-3">
                        <h2 className="font-bold text-gray-900">Wallet ledger</h2>
                        <Link href={route('admin.frpgh.payments', { user_id: user.id })} className="text-sm font-bold text-sky-600">
                            Full history →
                        </Link>
                    </div>
                    {transactions.length === 0 ? (
                        <Empty text="No wallet movements yet." />
                    ) : (
                        <ul className="divide-y divide-gray-50">
                            {transactions.map((t) => (
                                <li key={t.id} className="flex items-start justify-between gap-3 px-4 py-2.5">
                                    <div className="min-w-0">
                                        <p className="truncate text-sm font-medium">{t.description ?? t.source}</p>
                                        <p className="text-xs text-gray-500">
                                            {t.reference} · {when(t.created_at)}
                                        </p>
                                    </div>
                                    <div className="shrink-0 text-right">
                                        <p className={`text-sm font-bold ${t.direction === 'credit' ? 'text-emerald-600' : 'text-gray-900'}`}>
                                            {t.direction === 'credit' ? '+' : '−'}
                                            {ghs(t.amount_ghs)}
                                        </p>
                                        {t.status === 'completed' ? (
                                            <p className="text-xs text-gray-400">bal {ghs(t.balance_after)}</p>
                                        ) : (
                                            <Chip value={t.status} />
                                        )}
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}
                </Card>

                {legacy !== null && (
                    <Card className="overflow-hidden">
                        <div className="border-b border-gray-100 px-4 py-3">
                            <h2 className="font-bold text-gray-900">Old FRPGH history</h2>
                            <p className="text-xs text-gray-500">Read live from the old FRPGH database.</p>
                        </div>
                        {legacy.length === 0 ? (
                            <Empty text="No history on the old site." />
                        ) : (
                            <ul className="divide-y divide-gray-50">
                                {legacy.map((h, i) => (
                                    <li key={`${h.table}-${i}`} className="flex items-start justify-between gap-3 px-4 py-2.5">
                                        <div className="min-w-0">
                                            <p className="truncate text-sm font-medium">{h.title}</p>
                                            <p className="text-xs text-gray-500">
                                                {h.kind} · {h.date}
                                            </p>
                                            {h.reply ? <p className="mt-0.5 line-clamp-2 text-xs text-gray-400">{h.reply}</p> : null}
                                        </div>
                                        <div className="shrink-0 text-right">
                                            <p className="text-sm font-bold text-gray-900">
                                                {h.currency === 'USD' ? `$${Number(h.amount || 0).toFixed(2)}` : ghs(h.amount)}
                                            </p>
                                            <p className="text-xs text-gray-500">{h.status || '—'}</p>
                                        </div>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Card>
                )}
            </div>
        </FrpghShell>
    );
}
