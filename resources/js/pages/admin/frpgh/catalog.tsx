import { router } from '@inertiajs/react';
import { useMemo, useState } from 'react';

import { Card, Empty, FrpghShell, ghs, when } from '@/components/admin/frpgh-ui';

type Service = {
    id: number;
    name: string;
    service_type: string;
    group_name: string | null;
    price_ghs: number;
    eta_label: string;
    image_url: string | null;
    active: boolean;
    show_on_frpgh: boolean;
};

export default function FrpghCatalog({
    services,
    counts,
    last_sync,
    sync_enabled,
    filters,
    types,
}: {
    services: Service[];
    counts: { total: number; shown: number };
    last_sync: { ok: boolean; message: string; at: string } | null;
    sync_enabled: boolean;
    filters: { type: string | null; q: string | null };
    types: { value: string; label: string }[];
}) {
    const [selected, setSelected] = useState<number[]>([]);
    const [q, setQ] = useState(filters.q ?? '');
    const allIds = useMemo(() => services.map((s) => s.id), [services]);
    const allSelected = selected.length > 0 && selected.length === allIds.length;

    const setVisibility = (ids: number[], show: boolean) =>
        router.post(route('admin.frpgh.catalog.visibility'), { ids, show }, { preserveScroll: true, onSuccess: () => setSelected([]) });

    const go = (patch: Record<string, string | null>) =>
        router.get(route('admin.frpgh.catalog'), { ...filters, ...patch }, { preserveState: true, preserveScroll: true });

    const grouped = useMemo(() => {
        const map = new Map<string, Service[]>();
        services.forEach((s) => {
            const key = `${s.service_type.toUpperCase()} · ${s.group_name ?? 'No group'}`;
            map.set(key, [...(map.get(key) ?? []), s]);
        });
        return [...map.entries()];
    }, [services]);

    return (
        <FrpghShell
            title="Services on FRPGH"
            active="frpgh-catalog"
            subtitle="Choose which GSM services customers can order on frpgh.net. Prices are the same as CityUnlock."
            actions={
                <button
                    onClick={() => router.post(route('admin.frpgh.catalog.sync'), {}, { preserveScroll: true })}
                    disabled={!sync_enabled}
                    className="rounded-xl bg-slate-900 px-4 py-2 text-sm font-bold text-white disabled:opacity-40"
                >
                    Sync now
                </button>
            }
        >
            <Card className="flex flex-wrap items-center justify-between gap-3 p-4">
                <p className="text-sm text-gray-700">
                    <b className="text-2xl text-gray-900">{counts.shown}</b> of {counts.total} services live on FRPGH
                </p>
                <p className={`text-xs ${last_sync && !last_sync.ok ? 'text-red-600' : 'text-gray-500'}`}>
                    {!sync_enabled
                        ? 'Sync is not configured: set FRPGH_SYNC_URL and FRPGH_SYNC_SECRET.'
                        : last_sync
                          ? `Last sync ${when(last_sync.at)} — ${last_sync.ok ? 'OK' : last_sync.message}`
                          : 'Changes sync automatically.'}
                </p>
            </Card>

            <div className="flex flex-wrap items-center gap-2">
                {[{ value: '', label: 'All types' }, ...types].map((t) => (
                    <button
                        key={t.value}
                        onClick={() => go({ type: t.value || null })}
                        className={`rounded-full px-3 py-1 text-xs font-bold ${(filters.type ?? '') === t.value ? 'bg-sky-600 text-white' : 'bg-white text-gray-600 ring-1 ring-gray-200'}`}
                    >
                        {t.label}
                    </button>
                ))}
                <form
                    className="ml-auto flex gap-2"
                    onSubmit={(e) => {
                        e.preventDefault();
                        go({ q: q || null });
                    }}
                >
                    <input
                        value={q}
                        onChange={(e) => setQ(e.target.value)}
                        placeholder="Search services…"
                        className="w-56 rounded-xl border border-gray-200 px-3 py-1.5 text-sm"
                    />
                    <button className="rounded-xl bg-slate-900 px-3 py-1.5 text-sm font-bold text-white">Search</button>
                </form>
            </div>

            {selected.length > 0 ? (
                <div className="sticky top-2 z-10 flex flex-wrap items-center gap-3 rounded-2xl bg-slate-900 px-4 py-3 text-sm text-white shadow-lg">
                    <span className="font-bold">{selected.length} selected</span>
                    <button onClick={() => setVisibility(selected, true)} className="rounded-lg bg-emerald-500 px-3 py-1.5 font-bold">
                        Show on FRPGH
                    </button>
                    <button onClick={() => setVisibility(selected, false)} className="rounded-lg bg-white/10 px-3 py-1.5 font-bold">
                        Hide from FRPGH
                    </button>
                    <button onClick={() => setSelected([])} className="ml-auto text-white/70">
                        Clear
                    </button>
                </div>
            ) : null}

            <Card className="overflow-hidden">
                {services.length === 0 ? (
                    <Empty text="No GSM services found." />
                ) : (
                    <>
                        <label className="flex items-center gap-3 border-b border-gray-100 bg-gray-50 px-4 py-2.5 text-xs font-bold tracking-wide text-gray-500 uppercase">
                            <input type="checkbox" checked={allSelected} onChange={() => setSelected(allSelected ? [] : allIds)} />
                            Select all shown
                        </label>
                        {grouped.map(([group, items]) => (
                            <div key={group}>
                                <p className="bg-gray-50/60 px-4 py-1.5 text-[11px] font-bold tracking-widest text-gray-400 uppercase">{group}</p>
                                <ul className="divide-y divide-gray-50">
                                    {items.map((s) => (
                                        <li key={s.id} className="flex items-center gap-3 px-4 py-2.5">
                                            <input
                                                type="checkbox"
                                                checked={selected.includes(s.id)}
                                                onChange={() =>
                                                    setSelected((cur) => (cur.includes(s.id) ? cur.filter((x) => x !== s.id) : [...cur, s.id]))
                                                }
                                            />
                                            {s.image_url ? (
                                                <img src={s.image_url} alt="" className="h-9 w-9 rounded-lg object-cover" />
                                            ) : (
                                                <span className="h-9 w-9 rounded-lg bg-slate-200" />
                                            )}
                                            <div className="min-w-0 flex-1">
                                                <p className="truncate text-sm font-semibold text-gray-900">{s.name}</p>
                                                <p className="text-xs text-gray-500">
                                                    {ghs(s.price_ghs)} · {s.eta_label}
                                                    {!s.active ? (
                                                        <span className="ml-1 font-bold text-amber-600">· disabled in CityUnlock</span>
                                                    ) : null}
                                                </p>
                                            </div>
                                            <button
                                                role="switch"
                                                aria-checked={s.show_on_frpgh}
                                                onClick={() => setVisibility([s.id], !s.show_on_frpgh)}
                                                title={s.show_on_frpgh ? 'Showing on FRPGH' : 'Hidden from FRPGH'}
                                                className={`relative h-6 w-11 shrink-0 rounded-full transition ${s.show_on_frpgh ? 'bg-emerald-500' : 'bg-gray-300'}`}
                                            >
                                                <span
                                                    className={`absolute top-0.5 h-5 w-5 rounded-full bg-white shadow transition ${s.show_on_frpgh ? 'left-[22px]' : 'left-0.5'}`}
                                                />
                                            </button>
                                        </li>
                                    ))}
                                </ul>
                            </div>
                        ))}
                    </>
                )}
            </Card>
        </FrpghShell>
    );
}
