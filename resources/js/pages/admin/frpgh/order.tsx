import { Link, router, useForm } from '@inertiajs/react';

import { Card, Chip, FrpghShell, ghs, postWithPrompt, when } from '@/components/admin/frpgh-ui';

type Order = {
    id: number;
    reference: string;
    user_id: number;
    user_name: string;
    user_email: string;
    user_phone: string | null;
    service_name: string;
    service_cityunlock_id: number;
    quantity: number;
    unit_price_ghs: string;
    total_ghs: string;
    status: string;
    admin_result_note: string | null;
    failure_reason: string | null;
    refunded: number;
    handled_by: string | null;
    created_at: string;
    processing_at: string | null;
    completed_at: string | null;
    fields: Record<string, { label: string; value: string }>;
};

export default function FrpghOrder({ order, error }: { order: Order | null; error: string | null }) {
    const form = useForm({ result: '' });

    if (!order) {
        return (
            <FrpghShell title="Order" active="frpgh-orders" error={error ?? 'Order not found.'}>
                <span />
            </FrpghShell>
        );
    }

    const open = order.status === 'pending' || order.status === 'processing';
    const url = (action: string) => route('admin.frpgh.orders.action', { id: order.id, action });

    return (
        <FrpghShell
            title={order.reference}
            active="frpgh-orders"
            subtitle={order.service_name}
            error={error}
            actions={
                <Link href={route('admin.frpgh.orders')} className="text-sm font-bold text-sky-600">
                    ← All orders
                </Link>
            }
        >
            <div className="grid gap-4 lg:grid-cols-[1.4fr_1fr]">
                <div className="space-y-4">
                    <Card className="p-5">
                        <div className="flex items-center justify-between">
                            <h2 className="font-bold text-gray-900">Details sent by customer</h2>
                            <Chip value={order.status} />
                        </div>
                        <dl className="mt-4 divide-y divide-gray-50">
                            {Object.entries(order.fields).length === 0 ? <p className="text-sm text-gray-500">No fields.</p> : null}
                            {Object.entries(order.fields).map(([name, f]) => (
                                <div key={name} className="flex items-start justify-between gap-4 py-2.5">
                                    <dt className="text-sm text-gray-500">{f.label || name}</dt>
                                    <dd className="flex items-center gap-2 text-right font-mono text-sm font-semibold text-gray-900">
                                        <span className="break-all">{f.value || '—'}</span>
                                        {f.value ? (
                                            <button
                                                type="button"
                                                onClick={() => navigator.clipboard?.writeText(f.value)}
                                                className="text-xs font-bold text-sky-600"
                                            >
                                                Copy
                                            </button>
                                        ) : null}
                                    </dd>
                                </div>
                            ))}
                        </dl>
                    </Card>

                    {open ? (
                        <Card className="p-5">
                            <h2 className="font-bold text-gray-900">Complete order</h2>
                            <p className="text-sm text-gray-500">The result is shown to the customer and sent by SMS (if SMS is on).</p>
                            <form
                                className="mt-3 space-y-3"
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    form.post(url('complete'), { preserveScroll: true });
                                }}
                            >
                                <textarea
                                    value={form.data.result}
                                    onChange={(e) => form.setData('result', e.target.value)}
                                    rows={4}
                                    required
                                    placeholder="Unlock code, result or instructions…"
                                    className="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm"
                                />
                                <div className="flex flex-wrap gap-2">
                                    <button
                                        disabled={form.processing}
                                        className="rounded-xl bg-emerald-600 px-4 py-2 text-sm font-bold text-white disabled:opacity-50"
                                    >
                                        Mark completed
                                    </button>
                                    {order.status === 'pending' ? (
                                        <button
                                            type="button"
                                            onClick={() => router.post(url('processing'), {}, { preserveScroll: true })}
                                            className="rounded-xl bg-sky-600 px-4 py-2 text-sm font-bold text-white"
                                        >
                                            Start processing
                                        </button>
                                    ) : null}
                                    <button
                                        type="button"
                                        onClick={() =>
                                            postWithPrompt(
                                                url('reject'),
                                                'reason',
                                                `Reason for the customer? ${ghs(order.total_ghs)} will be refunded to their FRPGH wallet.`,
                                            )
                                        }
                                        className="rounded-xl bg-white px-4 py-2 text-sm font-bold text-red-600 ring-1 ring-red-200"
                                    >
                                        Reject & refund
                                    </button>
                                </div>
                            </form>
                        </Card>
                    ) : (
                        <Card className="p-5">
                            <h2 className="font-bold text-gray-900">{order.status === 'completed' ? 'Result sent' : 'Reason'}</h2>
                            <p className="mt-2 text-sm whitespace-pre-wrap text-gray-800">{order.admin_result_note || order.failure_reason || '—'}</p>
                            {order.refunded ? <p className="mt-2 text-xs font-bold text-emerald-700">Refunded to wallet</p> : null}
                        </Card>
                    )}
                </div>

                <div className="space-y-4">
                    <Card className="p-5">
                        <h2 className="font-bold text-gray-900">Customer</h2>
                        <Link href={route('admin.frpgh.users.show', order.user_id)} className="mt-2 block font-semibold text-sky-700">
                            {order.user_name}
                        </Link>
                        <p className="text-sm text-gray-500">{order.user_email}</p>
                        <p className="text-sm text-gray-500">{order.user_phone ?? 'No phone'}</p>
                    </Card>
                    <Card className="p-5 text-sm">
                        <h2 className="font-bold text-gray-900">Order</h2>
                        <dl className="mt-2 space-y-1.5">
                            {[
                                ['Quantity', order.quantity],
                                ['Unit price', ghs(order.unit_price_ghs)],
                                ['Total paid', ghs(order.total_ghs)],
                                ['Placed', when(order.created_at)],
                                ['Processing', when(order.processing_at)],
                                ['Closed', when(order.completed_at)],
                                ['Handled by', order.handled_by ?? '—'],
                            ].map(([k, v]) => (
                                <div key={k as string} className="flex justify-between gap-3">
                                    <dt className="text-gray-500">{k}</dt>
                                    <dd className="text-right font-semibold text-gray-900">{v}</dd>
                                </div>
                            ))}
                        </dl>
                    </Card>
                </div>
            </div>
        </FrpghShell>
    );
}
