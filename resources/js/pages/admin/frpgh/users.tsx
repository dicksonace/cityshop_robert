import { Link } from '@inertiajs/react';

import { Card, Chip, Empty, Filters, FrpghShell, ghs, Meta, Pager, when } from '@/components/admin/frpgh-ui';

type User = {
    id: number;
    name: string;
    email: string;
    phone: string | null;
    balance_ghs: string;
    status: string;
    created_at: string;
    last_login_at: string | null;
};

export default function FrpghUsers({
    rows,
    meta,
    filters,
    error,
}: {
    rows: User[];
    meta: Meta;
    filters: Record<string, string>;
    error: string | null;
}) {
    return (
        <FrpghShell
            title="Customers"
            active="frpgh-users"
            subtitle="FRPGH accounts are separate from CityUnlock accounts."
            error={error}
            actions={
                <Link
                    href={route('admin.frpgh.legacy')}
                    className="rounded-xl bg-white px-3 py-1.5 text-sm font-bold text-slate-700 ring-1 ring-slate-200"
                >
                    Old FRPGH users
                </Link>
            }
        >
            <Filters
                routeName="admin.frpgh.users"
                filters={filters}
                placeholder="Name, email or phone…"
                statuses={[
                    { value: '', label: 'All' },
                    { value: 'active', label: 'Active' },
                    { value: 'blocked', label: 'Blocked' },
                ]}
            />
            <Card className="overflow-hidden">
                {rows.length === 0 ? (
                    <Empty text="No customers found." />
                ) : (
                    <div className="overflow-x-auto">
                        <table className="min-w-full text-sm">
                            <thead className="bg-gray-50 text-left text-xs tracking-wide text-gray-500 uppercase">
                                <tr>
                                    <th className="px-4 py-2.5">Customer</th>
                                    <th className="px-4 py-2.5">Phone</th>
                                    <th className="px-4 py-2.5">Balance</th>
                                    <th className="px-4 py-2.5">Status</th>
                                    <th className="px-4 py-2.5">Joined</th>
                                    <th className="px-4 py-2.5">Last login</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-gray-50">
                                {rows.map((u) => (
                                    <tr key={u.id} className="hover:bg-gray-50">
                                        <td className="px-4 py-3">
                                            <Link
                                                href={route('admin.frpgh.users.show', u.id)}
                                                className="font-semibold text-gray-900 hover:text-sky-700"
                                            >
                                                {u.name}
                                            </Link>
                                            <p className="text-xs text-gray-500">{u.email}</p>
                                        </td>
                                        <td className="px-4 py-3 text-gray-600">{u.phone ?? '—'}</td>
                                        <td className="px-4 py-3 font-semibold">{ghs(u.balance_ghs)}</td>
                                        <td className="px-4 py-3">
                                            <Chip value={u.status} />
                                        </td>
                                        <td className="px-4 py-3 text-gray-500">{when(u.created_at)}</td>
                                        <td className="px-4 py-3 text-gray-500">{when(u.last_login_at)}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
                <Pager meta={meta} routeName="admin.frpgh.users" filters={filters} />
            </Card>
        </FrpghShell>
    );
}
