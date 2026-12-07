import { router, useForm } from '@inertiajs/react';
import { ReactNode, useState } from 'react';

import { Card, FrpghShell } from '@/components/admin/frpgh-ui';

type Settings = Record<string, string>;

function Toggle({ label, hint, checked, onChange }: { label: string; hint?: string; checked: boolean; onChange: (v: boolean) => void }) {
    return (
        <label className="flex cursor-pointer items-start justify-between gap-4 py-2">
            <span>
                <span className="block text-sm font-semibold text-gray-900">{label}</span>
                {hint ? <span className="block text-xs text-gray-500">{hint}</span> : null}
            </span>
            <button
                type="button"
                role="switch"
                aria-checked={checked}
                onClick={() => onChange(!checked)}
                className={`relative mt-0.5 h-6 w-11 shrink-0 rounded-full transition ${checked ? 'bg-emerald-500' : 'bg-gray-300'}`}
            >
                <span className={`absolute top-0.5 h-5 w-5 rounded-full bg-white shadow transition ${checked ? 'left-[22px]' : 'left-0.5'}`} />
            </button>
        </label>
    );
}

function Field({ label, children, hint }: { label: string; children: ReactNode; hint?: string }) {
    return (
        <label className="block">
            <span className="text-xs font-bold tracking-wide text-gray-500 uppercase">{label}</span>
            <div className="mt-1">{children}</div>
            {hint ? <span className="mt-1 block text-xs text-gray-400">{hint}</span> : null}
        </label>
    );
}

const input = 'w-full rounded-xl border border-gray-200 px-3 py-2 text-sm';

export default function FrpghSettings({
    settings = {},
    secrets_set = {},
    methods_live = {},
    webhooks = {},
    encryption_ready = true,
    error,
}: {
    settings?: Settings;
    secrets_set?: Record<string, boolean>;
    methods_live?: Record<string, boolean>;
    webhooks?: Record<string, string>;
    encryption_ready?: boolean;
    error: string | null;
}) {
    const on = (k: string, d = '0') => (settings[k] ?? d) === '1';
    const form = useForm<Record<string, string | boolean>>({
        manual_enabled: on('manual_enabled', '1'),
        momo_number: settings.momo_number ?? '',
        momo_name: settings.momo_name ?? '',
        junipay_enabled: on('junipay_enabled'),
        junipay_sandbox: on('junipay_sandbox'),
        junipay_client_id: settings.junipay_client_id ?? '',
        junipay_private_key: '',
        paystack_enabled: on('paystack_enabled'),
        paystack_public_key: settings.paystack_public_key ?? '',
        paystack_secret_key: '',
        flutterwave_enabled: on('flutterwave_enabled'),
        flutterwave_public_key: settings.flutterwave_public_key ?? '',
        flutterwave_secret_key: '',
        flutterwave_secret_hash: '',
        deposit_min_ghs: settings.deposit_min_ghs || '5',
        deposit_max_ghs: settings.deposit_max_ghs || '5000',
        sms_provider: settings.sms_provider || 'off',
        sms_sender: settings.sms_sender || 'FRPGH',
        sms_on_deposit: on('sms_on_deposit', '1'),
        sms_on_order_update: on('sms_on_order_update', '1'),
        admin_alert_phones: settings.admin_alert_phones ?? '',
        sms_admin_on_order: on('sms_admin_on_order', '1'),
        sms_admin_on_funding: on('sms_admin_on_funding', '1'),
        formula_dc_test_mode: on('formula_dc_test_mode'),
        formula_dc_api_key: '',
        txtconnect_api_key: '',
        txtconnect_base_url: settings.txtconnect_base_url || 'https://api.txtconnect.net/dev/api',
    });
    const [testPhone, setTestPhone] = useState('');

    const set = (k: string) => (e: React.ChangeEvent<HTMLInputElement | HTMLTextAreaElement | HTMLSelectElement>) => form.setData(k, e.target.value);
    const secret = (k: string, label: string, textarea = false) => (
        <Field label={label} hint={secrets_set[k] ? 'Saved ✓ — leave blank to keep the current value.' : 'Not set.'}>
            {textarea ? (
                <textarea
                    rows={3}
                    value={form.data[k] as string}
                    onChange={set(k)}
                    className={`${input} font-mono text-xs`}
                    placeholder={secrets_set[k] ? '••••••••' : ''}
                    autoComplete="off"
                />
            ) : (
                <input
                    type="password"
                    value={form.data[k] as string}
                    onChange={set(k)}
                    className={input}
                    placeholder={secrets_set[k] ? '••••••••' : ''}
                    autoComplete="new-password"
                />
            )}
        </Field>
    );
    const live = (k: string) =>
        methods_live[k] ? (
            <span className="rounded-full bg-emerald-50 px-2 py-0.5 text-[11px] font-bold text-emerald-700">Live for customers</span>
        ) : (
            <span className="rounded-full bg-gray-100 px-2 py-0.5 text-[11px] font-bold text-gray-500">Off</span>
        );

    const save = (e: React.FormEvent) => {
        e.preventDefault();
        form.post(route('admin.frpgh.settings.update'), {
            preserveScroll: true,
            onSuccess: () =>
                form.setData((d) => ({
                    ...d,
                    junipay_private_key: '',
                    paystack_secret_key: '',
                    flutterwave_secret_key: '',
                    flutterwave_secret_hash: '',
                    formula_dc_api_key: '',
                    txtconnect_api_key: '',
                })),
        });
    };

    return (
        <FrpghShell
            title="Payments & SMS settings"
            active="frpgh-settings"
            subtitle="Choose which top-up methods FRPGH customers see. Secrets are stored encrypted on frpgh.com and never shown again."
            error={error}
            actions={
                <button
                    type="button"
                    onClick={() => {
                        if (
                            confirm("Copy CityUnlock's Junipay, Paystack, Flutterwave and SMS keys to FRPGH? Existing FRPGH keys will be replaced.")
                        ) {
                            router.post(route('admin.frpgh.settings.import'), {}, { preserveScroll: true });
                        }
                    }}
                    className="rounded-xl bg-white px-4 py-2 text-sm font-bold text-slate-900 ring-1 ring-gray-200 hover:bg-gray-50"
                >
                    Use CityUnlock keys
                </button>
            }
        >
            {!encryption_ready ? (
                <div className="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
                    FRP_ENCRYPTION_KEY is not set on frpgh.com, so secret keys cannot be saved yet.
                </div>
            ) : null}

            <form onSubmit={save} className="grid gap-4 lg:grid-cols-2">
                <Card className="space-y-3 p-5">
                    <div className="flex items-center justify-between">
                        <h2 className="font-bold text-gray-900">Junipay — MoMo prompt</h2>
                        {live('junipay')}
                    </div>
                    <Toggle
                        label="Show to customers"
                        hint="Customer enters their number and approves on their phone."
                        checked={!!form.data.junipay_enabled}
                        onChange={(v) => form.setData('junipay_enabled', v)}
                    />
                    <Toggle label="Sandbox mode" checked={!!form.data.junipay_sandbox} onChange={(v) => form.setData('junipay_sandbox', v)} />
                    <Field label="Client ID">
                        <input value={form.data.junipay_client_id as string} onChange={set('junipay_client_id')} className={input} />
                    </Field>
                    {secret('junipay_private_key', 'RSA private key', true)}
                    <button
                        type="button"
                        onClick={() => router.post(route('admin.frpgh.settings.test', 'junipay'), {}, { preserveScroll: true })}
                        className="text-sm font-bold text-sky-600"
                    >
                        Test connection
                    </button>
                </Card>

                <Card className="space-y-3 p-5">
                    <div className="flex items-center justify-between">
                        <h2 className="font-bold text-gray-900">Paystack</h2>
                        {live('paystack')}
                    </div>
                    <Toggle
                        label="Show to customers"
                        hint="MoMo or card via Paystack checkout."
                        checked={!!form.data.paystack_enabled}
                        onChange={(v) => form.setData('paystack_enabled', v)}
                    />
                    <Field label="Public key">
                        <input value={form.data.paystack_public_key as string} onChange={set('paystack_public_key')} className={input} />
                    </Field>
                    {secret('paystack_secret_key', 'Secret key')}
                    <p className="text-xs text-gray-400">Webhook (optional — payments are also verified on return): {webhooks.paystack}</p>
                </Card>

                <Card className="space-y-3 p-5">
                    <div className="flex items-center justify-between">
                        <h2 className="font-bold text-gray-900">Flutterwave</h2>
                        {live('flutterwave')}
                    </div>
                    <Toggle
                        label="Show to customers"
                        hint="MoMo or card via Flutterwave checkout."
                        checked={!!form.data.flutterwave_enabled}
                        onChange={(v) => form.setData('flutterwave_enabled', v)}
                    />
                    <Field label="Public key">
                        <input value={form.data.flutterwave_public_key as string} onChange={set('flutterwave_public_key')} className={input} />
                    </Field>
                    {secret('flutterwave_secret_key', 'Secret key')}
                    {secret('flutterwave_secret_hash', 'Webhook secret hash')}
                    <p className="text-xs text-gray-400">Webhook (optional): {webhooks.flutterwave}</p>
                </Card>

                <Card className="space-y-3 p-5">
                    <div className="flex items-center justify-between">
                        <h2 className="font-bold text-gray-900">Manual MoMo</h2>
                        {live('manual')}
                    </div>
                    <Toggle
                        label="Show to customers"
                        hint="Customer sends MoMo and submits the transaction ID; you approve under MoMo funding."
                        checked={!!form.data.manual_enabled}
                        onChange={(v) => form.setData('manual_enabled', v)}
                    />
                    <div className="grid gap-3 sm:grid-cols-2">
                        <Field label="MoMo number">
                            <input value={form.data.momo_number as string} onChange={set('momo_number')} className={input} />
                        </Field>
                        <Field label="Account name">
                            <input value={form.data.momo_name as string} onChange={set('momo_name')} className={input} />
                        </Field>
                    </div>
                    <div className="grid gap-3 border-t border-gray-100 pt-3 sm:grid-cols-2">
                        <Field label="Online top-up min (GH₵)">
                            <input
                                type="number"
                                min="1"
                                value={form.data.deposit_min_ghs as string}
                                onChange={set('deposit_min_ghs')}
                                className={input}
                            />
                        </Field>
                        <Field label="Online top-up max (GH₵)">
                            <input
                                type="number"
                                min="1"
                                value={form.data.deposit_max_ghs as string}
                                onChange={set('deposit_max_ghs')}
                                className={input}
                            />
                        </Field>
                    </div>
                </Card>

                <Card className="space-y-3 p-5 lg:col-span-2">
                    <h2 className="font-bold text-gray-900">SMS</h2>
                    <div className="grid gap-3 sm:grid-cols-3">
                        <Field label="Provider">
                            <select value={form.data.sms_provider as string} onChange={set('sms_provider')} className={input}>
                                <option value="off">Off</option>
                                <option value="formula_dc">Formula DC</option>
                                <option value="txtconnect">TxtConnect</option>
                            </select>
                        </Field>
                        <Field label="Sender ID" hint="Must be approved by the provider (max 11 characters).">
                            <input maxLength={11} value={form.data.sms_sender as string} onChange={set('sms_sender')} className={input} />
                        </Field>
                        <div>
                            <Toggle
                                label="SMS on wallet credit"
                                checked={!!form.data.sms_on_deposit}
                                onChange={(v) => form.setData('sms_on_deposit', v)}
                            />
                            <Toggle
                                label="SMS on order updates"
                                checked={!!form.data.sms_on_order_update}
                                onChange={(v) => form.setData('sms_on_order_update', v)}
                            />
                        </div>
                    </div>
                    <div className="grid gap-3 sm:grid-cols-3">
                        {secret('formula_dc_api_key', 'Formula DC API key')}
                        {secret('txtconnect_api_key', 'TxtConnect API key')}
                        <Field label="TxtConnect base URL">
                            <input value={form.data.txtconnect_base_url as string} onChange={set('txtconnect_base_url')} className={input} />
                        </Field>
                    </div>
                    <Toggle
                        label="Formula DC test mode"
                        hint="On = messages are not really delivered."
                        checked={!!form.data.formula_dc_test_mode}
                        onChange={(v) => form.setData('formula_dc_test_mode', v)}
                    />
                    <div className="grid gap-3 border-t border-gray-100 pt-3 sm:grid-cols-3">
                        <div className="sm:col-span-2">
                            <Field
                                label="Admin alert numbers"
                                hint="Up to 5 numbers, separated by commas. They get an SMS for every new order and MoMo top-up request."
                            >
                                <input
                                    value={form.data.admin_alert_phones as string}
                                    onChange={set('admin_alert_phones')}
                                    placeholder="0591456140, 0241234567"
                                    className={input}
                                />
                            </Field>
                        </div>
                        <div>
                            <Toggle
                                label="Alert on new orders"
                                checked={!!form.data.sms_admin_on_order}
                                onChange={(v) => form.setData('sms_admin_on_order', v)}
                            />
                            <Toggle
                                label="Alert on MoMo top-up requests"
                                checked={!!form.data.sms_admin_on_funding}
                                onChange={(v) => form.setData('sms_admin_on_funding', v)}
                            />
                        </div>
                    </div>
                    <div className="flex flex-wrap items-end gap-2 border-t border-gray-100 pt-3">
                        <Field label="Send a test SMS to">
                            <input value={testPhone} onChange={(e) => setTestPhone(e.target.value)} placeholder="024 123 4567" className={input} />
                        </Field>
                        <button
                            type="button"
                            disabled={!testPhone}
                            onClick={() => router.post(route('admin.frpgh.settings.test', 'sms'), { phone: testPhone }, { preserveScroll: true })}
                            className="rounded-xl bg-white px-4 py-2 text-sm font-bold text-slate-900 ring-1 ring-gray-200 disabled:opacity-40"
                        >
                            Send test
                        </button>
                        <span className="text-xs text-gray-400">Save first if you changed the provider or key.</span>
                    </div>
                </Card>

                <div className="sticky bottom-3 flex items-center justify-end gap-3 lg:col-span-2">
                    {Object.values(form.errors).length ? <p className="text-sm text-red-600">{Object.values(form.errors)[0]}</p> : null}
                    <button
                        disabled={form.processing}
                        className="rounded-xl bg-sky-600 px-6 py-2.5 text-sm font-bold text-white shadow-lg disabled:opacity-50"
                    >
                        Save settings
                    </button>
                </div>
            </form>
        </FrpghShell>
    );
}
