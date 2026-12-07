import type { RequestPayload } from '@inertiajs/core';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { ReactNode, useState } from 'react';

import AdminLayout from '@/layouts/admin-layout';
import { AdminNavKey } from '@/lib/admin-nav';
import { SharedData } from '@/types';

export type Meta = { total: number; page: number; per_page: number; last_page: number } | null;

export const ghs = (v: number | string | null | undefined) =>
    'GH₵ ' + Number(v ?? 0).toLocaleString('en-GH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

export const when = (v?: string | null) => {
    if (!v) return '—';
    const d = new Date(v.replace(' ', 'T'));
    return isNaN(d.getTime()) ? v : d.toLocaleString('en-GB', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });
};

const tabs: { key: AdminNavKey; label: string; route: string }[] = [
    { key: 'frpgh', label: 'Overview', route: 'admin.frpgh.index' },
    { key: 'frpgh-orders', label: 'Orders', route: 'admin.frpgh.orders' },
    { key: 'frpgh-funding', label: 'MoMo funding', route: 'admin.frpgh.funding' },
    { key: 'frpgh-users', label: 'Customers', route: 'admin.frpgh.users' },
    { key: 'frpgh-payments', label: 'Payments', route: 'admin.frpgh.payments' },
    { key: 'frpgh-catalog', label: 'Services', route: 'admin.frpgh.catalog' },
    { key: 'frpgh-settings', label: 'Settings', route: 'admin.frpgh.settings' },
];

export function FrpghShell({
    title,
    active,
    subtitle,
    actions,
    error,
    children,
}: {
    title: string;
    active: AdminNavKey;
    subtitle?: string;
    actions?: ReactNode;
    error?: string | null;
    children: ReactNode;
}) {
    const { flash } = usePage<SharedData>().props;

    return (
        <AdminLayout title={`FRPGH · ${title}`} active={active}>
            <Head title={`FRPGH · ${title}`} />
            <div className="mx-auto max-w-6xl space-y-5">
                <div className="flex flex-wrap items-end justify-between gap-3">
                    <div>
                        <p className="text-xs font-bold tracking-widest text-sky-600 uppercase">frpgh.net</p>
                        <h1 className="text-xl font-bold text-gray-900">{title}</h1>
                        {subtitle ? <p className="text-sm text-gray-500">{subtitle}</p> : null}
                    </div>
                    {actions}
                </div>

                <nav className="-mx-1 flex gap-1 overflow-x-auto pb-1">
                    {tabs.map((t) => (
                        <Link
                            key={t.key}
                            href={route(t.route)}
                            className={`rounded-lg px-3 py-1.5 text-sm font-semibold whitespace-nowrap ${
                                active === t.key ? 'bg-slate-900 text-white' : 'text-slate-600 hover:bg-slate-100'
                            }`}
                        >
                            {t.label}
                        </Link>
                    ))}
                </nav>

                {(flash?.success || flash?.error) && (
                    <div
                        className={`rounded-xl border px-3 py-2 text-sm ${
                            flash.success ? 'border-emerald-200 bg-emerald-50 text-emerald-800' : 'border-red-200 bg-red-50 text-red-800'
                        }`}
                    >
                        {flash.success ?? flash.error}
                    </div>
                )}
                {error ? (
                    <div className="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
                        <b>Can’t reach FRPGH.</b> {error}
                    </div>
                ) : null}

                {children}
            </div>
        </AdminLayout>
    );
}

const chipTone: Record<string, string> = {
    pending: 'bg-amber-50 text-amber-700 ring-amber-200',
    processing: 'bg-sky-50 text-sky-700 ring-sky-200',
    completed: 'bg-emerald-50 text-emerald-700 ring-emerald-200',
    approved: 'bg-emerald-50 text-emerald-700 ring-emerald-200',
    active: 'bg-emerald-50 text-emerald-700 ring-emerald-200',
    failed: 'bg-red-50 text-red-700 ring-red-200',
    rejected: 'bg-red-50 text-red-700 ring-red-200',
    cancelled: 'bg-gray-100 text-gray-600 ring-gray-200',
    blocked: 'bg-red-50 text-red-700 ring-red-200',
};

export function Chip({ value }: { value: string }) {
    return (
        <span
            className={`inline-flex rounded-full px-2 py-0.5 text-[11px] font-bold capitalize ring-1 ${chipTone[value] ?? 'bg-gray-100 text-gray-600 ring-gray-200'}`}
        >
            {value}
        </span>
    );
}

export function Card({ children, className = '' }: { children: ReactNode; className?: string }) {
    return <div className={`rounded-2xl border border-gray-100 bg-white shadow-sm ${className}`}>{children}</div>;
}

export function Empty({ text }: { text: string }) {
    return <p className="px-4 py-10 text-center text-sm text-gray-500">{text}</p>;
}

/** Filter bar: search box + optional status pills; keeps other filters. */
export function Filters({
    routeName,
    filters,
    statuses,
    statusKey = 'status',
    placeholder = 'Search…',
}: {
    routeName: string;
    filters: Record<string, string | undefined>;
    statuses?: { value: string; label: string }[];
    statusKey?: string;
    placeholder?: string;
}) {
    const [q, setQ] = useState(filters.q ?? '');
    const go = (patch: Record<string, string | undefined>) =>
        router.get(route(routeName), { ...filters, page: undefined, ...patch }, { preserveState: true, preserveScroll: true });

    return (
        <div className="flex flex-wrap items-center gap-2">
            {statuses ? (
                <div className="flex flex-wrap gap-1">
                    {statuses.map((s) => (
                        <button
                            key={s.value}
                            type="button"
                            onClick={() => go({ [statusKey]: s.value || undefined })}
                            className={`rounded-full px-3 py-1 text-xs font-bold ${
                                (filters[statusKey] ?? '') === s.value
                                    ? 'bg-sky-600 text-white'
                                    : 'bg-white text-gray-600 ring-1 ring-gray-200 hover:bg-gray-50'
                            }`}
                        >
                            {s.label}
                        </button>
                    ))}
                </div>
            ) : null}
            <form
                className="ml-auto flex gap-2"
                onSubmit={(e) => {
                    e.preventDefault();
                    go({ q: q || undefined });
                }}
            >
                <input
                    value={q}
                    onChange={(e) => setQ(e.target.value)}
                    placeholder={placeholder}
                    className="w-56 rounded-xl border border-gray-200 px-3 py-1.5 text-sm"
                />
                <button className="rounded-xl bg-slate-900 px-3 py-1.5 text-sm font-bold text-white">Search</button>
            </form>
        </div>
    );
}

export function Pager({ meta, routeName, filters }: { meta: Meta; routeName: string; filters: Record<string, unknown> }) {
    if (!meta || meta.last_page <= 1) return null;
    const go = (page: number) => router.get(route(routeName), { ...filters, page }, { preserveState: true });

    return (
        <div className="flex items-center justify-between px-4 py-3 text-sm text-gray-500">
            <span>
                Page {meta.page} of {meta.last_page} · {meta.total} total
            </span>
            <div className="flex gap-2">
                <button
                    disabled={meta.page <= 1}
                    onClick={() => go(meta.page - 1)}
                    className="rounded-lg px-3 py-1 font-bold ring-1 ring-gray-200 disabled:opacity-40"
                >
                    ← Prev
                </button>
                <button
                    disabled={meta.page >= meta.last_page}
                    onClick={() => go(meta.page + 1)}
                    className="rounded-lg px-3 py-1 font-bold ring-1 ring-gray-200 disabled:opacity-40"
                >
                    Next →
                </button>
            </div>
        </div>
    );
}

/** Prompt for text, then POST. Returns nothing; flash shows the outcome. */
export function postWithPrompt(url: string, field: string, question: string, extra: Record<string, string | number> = {}, required = true) {
    const value = window.prompt(question);
    if (value === null) return;
    if (required && !value.trim()) return;
    router.post(url, { ...extra, [field]: value.trim() } as RequestPayload, { preserveScroll: true });
}
