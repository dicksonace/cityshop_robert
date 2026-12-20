import { Link, router } from '@inertiajs/react';
import { useState } from 'react';

import { Card, Empty, FrpghShell, ghs } from '@/components/admin/frpgh-ui';

type TableStats = { accounts: number; with_balance: number; total_ghs: number };
type Top = { table: string; old_id: number; email: string; currency: string; balance: number; ghs: number; merge: boolean };
type Preview = {
    legacy_users: number;
    usd_rate: number;
    by_table: Record<string, TableStats>;
    active: number;
    blocked: number;
    with_balance: number;
    total_ghs: number;
    would_create: number;
    would_merge: number;
    already_moved: number;
    invalid_email: number;
    unknown_currency_balance: number;
    with_username: number;
    top_balances: Top[];
};

const tableLabel: Record<string, string> = { users: 'Old main site', frp_users: 'Old FRP section' };

export default function FrpghLegacy({ preview, error }: { preview: Preview | null; error: string | null }) {
    const [busy, setBusy] = useState(false);
    const left = preview ? preview.would_create + preview.would_merge : 0;

    const run = () => {
        if (!preview) return;
        const ok = confirm(
            `Move ${left} old account(s) into frpgh.com and credit ${ghs(preview.total_ghs)} in balances?\n\n` +
                'Accounts with the same email are merged. Already moved accounts are skipped, so this is safe to run again.',
        );
        if (!ok) return;
        router.post(
            route('admin.frpgh.legacy.import'),
            { confirm: 'MOVE-OLD-USERS' },
            { onStart: () => setBusy(true), onFinish: () => setBusy(false) },
        );
    };

    return (
        <FrpghShell
            title="Old FRPGH users"
            active="frpgh-users"
            subtitle="Customers and balances from the old frpgh.com database. Nothing changes until you press Move."
            error={error}
            actions={
                <Link
                    href={route('admin.frpgh.users')}
                    className="rounded-xl bg-white px-3 py-1.5 text-sm font-bold text-slate-700 ring-1 ring-slate-200"
                >
                    Back to customers
                </Link>
            }
        >
            {!preview ? (
                <Empty text="Could not read the old database." />
            ) : (
                <>
                    <div className="grid gap-3 sm:grid-cols-4">
                        {[
                            ['Old accounts', preview.legacy_users],
                            ['Still to move', left],
                            ['Already moved', preview.already_moved],
                            ['Balances to credit', ghs(preview.total_ghs)],
                        ].map(([k, v]) => (
                            <Card key={String(k)} className="p-4">
                                <p className="text-xs font-semibold text-gray-500">{k}</p>
                                <p className="mt-1 text-lg font-bold text-gray-900">{v}</p>
                            </Card>
                        ))}
                    </div>

                    <Card className="space-y-3 p-4">
                        <div className="grid gap-2 text-sm sm:grid-cols-2">
                            {Object.entries(preview.by_table).map(([t, s]) => (
                                <div key={t} className="rounded-xl bg-slate-50 p-3">
                                    <p className="font-bold text-gray-900">{tableLabel[t] ?? t}</p>
                                    <p className="text-gray-600">
                                        {s.accounts} accounts · {s.with_balance} with balance · {ghs(s.total_ghs)}
                                    </p>
                                </div>
                            ))}
                        </div>
                        <ul className="list-disc space-y-1 pl-5 text-sm text-gray-600">
                            <li>
                                New accounts: <b>{preview.would_create}</b>. Merged into an existing account (same email):{' '}
                                <b>{preview.would_merge}</b>.
                            </li>
                            <li>
                                Active: {preview.active}. Blocked: {preview.blocked}. With a username: {preview.with_username}.
                            </li>
                            {preview.invalid_email > 0 && <li>Skipped, no valid email: {preview.invalid_email}.</li>}
                            {preview.unknown_currency_balance > 0 && <li>Skipped, unknown currency: {preview.unknown_currency_balance}.</li>}
                            <li>
                                Old customers keep their password and can sign in with email, phone or username. USD balances use rate{' '}
                                {preview.usd_rate}.
                            </li>
                        </ul>
                        <button
                            disabled={busy || left === 0}
                            onClick={run}
                            className="rounded-xl bg-slate-900 px-4 py-2 text-sm font-bold text-white disabled:opacity-50"
                        >
                            {busy ? 'Moving…' : left === 0 ? 'Everything is moved' : `Move ${left} old users`}
                        </button>
                    </Card>

                    {preview.top_balances.length > 0 && (
                        <Card className="overflow-x-auto">
                            <p className="px-4 pt-4 text-sm font-bold text-gray-900">Biggest balances still to move</p>
                            <table className="mt-2 w-full text-sm">
                                <tbody>
                                    {preview.top_balances.map((t) => (
                                        <tr key={`${t.table}-${t.old_id}`} className="border-t border-gray-100">
                                            <td className="px-4 py-2 text-gray-800">{t.email}</td>
                                            <td className="px-4 py-2 text-gray-500">{tableLabel[t.table] ?? t.table}</td>
                                            <td className="px-4 py-2 text-gray-500">{t.merge ? 'merge' : 'new'}</td>
                                            <td className="px-4 py-2 text-right font-semibold text-gray-900">{ghs(t.ghs)}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </Card>
                    )}
                </>
            )}
        </FrpghShell>
    );
}
