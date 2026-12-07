import { Link, router } from '@inertiajs/react';

import { Card, Chip, Empty, Filters, FrpghShell, ghs, Meta, Pager, postWithPrompt, when } from '@/components/admin/frpgh-ui';

type Req = {
    id: number;
    user_id: number;
    user_name: string;
    user_email: string;
    user_phone: string | null;
    amount_ghs: string;
    reference: string;
    proof_note: string | null;
    has_proof?: boolean;
    status: string;
    admin_note: string | null;
    handled_by: string | null;
    created_at: string;
    processed_at: string | null;
};

export default function FrpghFunding({
    rows,
    meta,
    filters,
    error,
}: {
    rows: Req[];
    meta: Meta;
    filters: Record<string, string>;
    error: string | null;
}) {
    const act = (r: Req, action: 'approve' | 'reject') => route('admin.frpgh.funding.action', { id: r.id, action });

    const approve = (r: Req) => {
        const answer = window.prompt(
            `Confirm you received the MoMo payment.\n\nCustomer: ${r.user_name}\nTxn ID: ${r.reference}\n\nAmount to credit (GH₵):`,
            Number(r.amount_ghs).toFixed(2),
        );
        if (answer === null) return;
        const amount = Number(answer);
        if (!amount || amount <= 0) return;
        router.post(act(r, 'approve'), { amount }, { preserveScroll: true });
    };

    return (
        <FrpghShell
            title="MoMo funding"
            active="frpgh-funding"
            subtitle="Customers who sent MoMo manually. Check the screenshot and the transaction ID in your MoMo statement before approving."
            error={error}
        >
            <Filters
                routeName="admin.frpgh.funding"
                filters={filters}
                placeholder="Txn ID, name, email, phone…"
                statuses={[
                    { value: 'pending', label: 'Pending' },
                    { value: 'approved', label: 'Approved' },
                    { value: 'rejected', label: 'Rejected' },
                    { value: 'all', label: 'All' },
                ]}
            />
            <Card className="overflow-hidden">
                {rows.length === 0 ? (
                    <Empty text="No requests here." />
                ) : (
                    <ul className="divide-y divide-gray-50">
                        {rows.map((r) => (
                            <li key={r.id} className="flex flex-wrap items-center justify-between gap-4 px-4 py-4">
                                <div className="flex min-w-0 items-start gap-4">
                                    {r.has_proof ? (
                                        <a
                                            href={route('admin.frpgh.funding.proof', r.id)}
                                            target="_blank"
                                            rel="noreferrer"
                                            title="Open payment screenshot"
                                            className="group relative block h-24 w-20 shrink-0 overflow-hidden rounded-xl bg-gray-100 ring-1 ring-gray-200"
                                        >
                                            <img
                                                src={route('admin.frpgh.funding.proof', r.id)}
                                                alt="Payment screenshot"
                                                loading="lazy"
                                                className="h-full w-full object-cover transition group-hover:scale-105"
                                            />
                                            <span className="absolute inset-x-0 bottom-0 bg-black/55 py-0.5 text-center text-[10px] font-bold text-white">
                                                View proof
                                            </span>
                                        </a>
                                    ) : (
                                        <div className="grid h-24 w-20 shrink-0 place-items-center rounded-xl bg-gray-50 text-center text-[10px] font-semibold text-gray-400 ring-1 ring-gray-100">
                                            No
                                            <br />
                                            screenshot
                                        </div>
                                    )}
                                    <div className="min-w-0">
                                        <p className="text-lg font-bold text-gray-900">{ghs(r.amount_ghs)}</p>
                                        <p className="text-sm">
                                            <Link href={route('admin.frpgh.users.show', r.user_id)} className="font-semibold text-sky-700">
                                                {r.user_name}
                                            </Link>{' '}
                                            <span className="text-gray-500">· {r.user_phone ?? r.user_email}</span>
                                        </p>
                                        <p className="font-mono text-sm text-gray-800">
                                            Txn: {r.reference}
                                            <button
                                                type="button"
                                                onClick={() => navigator.clipboard?.writeText(r.reference)}
                                                className="ml-2 font-sans text-xs font-bold text-sky-600"
                                            >
                                                Copy
                                            </button>
                                        </p>
                                        {r.proof_note ? <p className="text-xs text-gray-500">Note: {r.proof_note}</p> : null}
                                        <p className="text-xs text-gray-400">
                                            {when(r.created_at)}
                                            {r.handled_by ? ` · by ${r.handled_by}` : ''}
                                            {r.admin_note ? ` · ${r.admin_note}` : ''}
                                        </p>
                                    </div>
                                </div>
                                {r.status === 'pending' ? (
                                    <div className="flex gap-2">
                                        <button
                                            onClick={() => approve(r)}
                                            className="rounded-xl bg-emerald-600 px-4 py-2 text-sm font-bold text-white"
                                        >
                                            Approve
                                        </button>
                                        <button
                                            onClick={() => postWithPrompt(act(r, 'reject'), 'note', 'Reason for rejecting (shown to the customer):')}
                                            className="rounded-xl bg-white px-4 py-2 text-sm font-bold text-red-600 ring-1 ring-red-200"
                                        >
                                            Reject
                                        </button>
                                    </div>
                                ) : (
                                    <Chip value={r.status} />
                                )}
                            </li>
                        ))}
                    </ul>
                )}
                <Pager meta={meta} routeName="admin.frpgh.funding" filters={filters} />
            </Card>
        </FrpghShell>
    );
}
