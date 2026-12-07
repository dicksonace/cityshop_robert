import { Link } from '@inertiajs/react';

import { Card, Chip, Empty, Filters, FrpghShell, ghs, Meta, Pager, when } from '@/components/admin/frpgh-ui';

type Order = {
    id: number;
    reference: string;
    service_name: string;
    quantity: number;
    total_ghs: string;
    status: string;
    created_at: string;
    user_name: string;
    user_email: string;
};

export default function FrpghOrders({
    rows,
    meta,
    filters,
    error,
}: {
    rows: Order[];
    meta: Meta;
    filters: Record<string, string>;
    error: string | null;
}) {
    return (
        <FrpghShell title="Orders" active="frpgh-orders" subtitle="Process, complete or refund GSM orders placed on frpgh.net." error={error}>
            <Filters
                routeName="admin.frpgh.orders"
                filters={filters}
                placeholder="Reference, service, email, IMEI…"
                statuses={[
                    { value: '', label: 'All' },
                    { value: 'pending', label: 'New' },
                    { value: 'processing', label: 'Processing' },
                    { value: 'completed', label: 'Completed' },
                    { value: 'failed', label: 'Failed' },
                    { value: 'cancelled', label: 'Cancelled' },
                ]}
            />
            <Card className="overflow-hidden">
                {rows.length === 0 ? (
                    <Empty text="No orders match." />
                ) : (
                    <div className="overflow-x-auto">
                        <table className="min-w-full text-sm">
                            <thead className="bg-gray-50 text-left text-xs tracking-wide text-gray-500 uppercase">
                                <tr>
                                    <th className="px-4 py-2.5">Order</th>
                                    <th className="px-4 py-2.5">Customer</th>
                                    <th className="px-4 py-2.5">Total</th>
                                    <th className="px-4 py-2.5">Status</th>
                                    <th className="px-4 py-2.5">Placed</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-gray-50">
                                {rows.map((o) => (
                                    <tr key={o.id} className="hover:bg-gray-50">
                                        <td className="px-4 py-3">
                                            <Link
                                                href={route('admin.frpgh.orders.show', o.id)}
                                                className="font-semibold text-gray-900 hover:text-sky-700"
                                            >
                                                {o.service_name}
                                                {o.quantity > 1 ? ` ×${o.quantity}` : ''}
                                            </Link>
                                            <p className="text-xs text-gray-500">{o.reference}</p>
                                        </td>
                                        <td className="px-4 py-3">
                                            <p>{o.user_name}</p>
                                            <p className="text-xs text-gray-500">{o.user_email}</p>
                                        </td>
                                        <td className="px-4 py-3 font-semibold">{ghs(o.total_ghs)}</td>
                                        <td className="px-4 py-3">
                                            <Chip value={o.status} />
                                        </td>
                                        <td className="px-4 py-3 text-gray-500">{when(o.created_at)}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
                <Pager meta={meta} routeName="admin.frpgh.orders" filters={filters} />
            </Card>
        </FrpghShell>
    );
}
