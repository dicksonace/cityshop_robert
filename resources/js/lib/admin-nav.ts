import { Globe, LayoutDashboard, MessageSquare, Package, ShoppingCart, Smartphone, Store, Users, Wallet } from 'lucide-react';

import { PanelNavGroup } from '@/lib/panel-nav-types';

export type AdminNavKey =
    | 'dashboard'
    | 'stores'
    | 'sellers'
    | 'invites'
    | 'buyers'
    | 'products'
    | 'categories'
    | 'orders'
    | 'orders-unprocessed'
    | 'orders-awaiting-direct'
    | 'orders-confirm-delivery'
    | 'orders-cancellations'
    | 'withdrawals'
    | 'withdrawal-fees'
    | 'paystack-fees'
    | 'sms'
    | 'wallet-funding'
    | 'rmb-conversions'
    | 'rmb-reconciliation'
    | 'rmb-rate-history'
    | 'transactions'
    | 'korapay-payments'
    | 'manual-funding-settings'
    | 'manual-top-ups'
    | 'pending-funds'
    | 'china-transfers'
    | 'china-transfer-settings'
    | 'gsm-tools'
    | 'gsm-tools-imei'
    | 'gsm-tools-server'
    | 'gsm-tools-remote'
    | 'gsm-tools-file'
    | 'gsm-tools-credit'
    | 'sell-rmb'
    | 'sell-rmb-settings'
    | 'disputes'
    | 'messages'
    | 'chats'
    | 'seller-reports'
    | 'content-reports'
    | 'announcements'
    | 'buyer-announcements'
    | 'frpgh'
    | 'frpgh-users'
    | 'frpgh-funding'
    | 'frpgh-orders'
    | 'frpgh-payments'
    | 'frpgh-catalog'
    | 'frpgh-settings';

const sectionMap: Record<AdminNavKey, string> = {
    dashboard: 'dashboard',
    stores: 'marketplace',
    sellers: 'marketplace',
    invites: 'marketplace',
    buyers: 'users',
    products: 'catalog',
    categories: 'catalog',
    orders: 'orders',
    'orders-unprocessed': 'orders',
    'orders-awaiting-direct': 'orders',
    'orders-confirm-delivery': 'orders',
    'orders-cancellations': 'orders',
    withdrawals: 'finance',
    'withdrawal-fees': 'finance',
    'paystack-fees': 'finance',
    sms: 'support',
    'wallet-funding': 'finance',
    'rmb-conversions': 'finance',
    'rmb-reconciliation': 'finance',
    'rmb-rate-history': 'finance',
    transactions: 'finance',
    'korapay-payments': 'finance',
    'manual-funding-settings': 'finance',
    'manual-top-ups': 'finance',
    'pending-funds': 'finance',
    'china-transfers': 'finance',
    'china-transfer-settings': 'finance',
    'gsm-tools': 'gsm',
    'gsm-tools-imei': 'gsm',
    'gsm-tools-server': 'gsm',
    'gsm-tools-remote': 'gsm',
    'gsm-tools-file': 'gsm',
    'gsm-tools-credit': 'gsm',
    'sell-rmb': 'finance',
    'sell-rmb-settings': 'finance',
    disputes: 'support',
    messages: 'support',
    chats: 'support',
    'seller-reports': 'support',
    'content-reports': 'support',
    announcements: 'support',
    'buyer-announcements': 'support',
    frpgh: 'frpgh',
    'frpgh-users': 'frpgh',
    'frpgh-funding': 'frpgh',
    'frpgh-orders': 'frpgh',
    'frpgh-payments': 'frpgh',
    'frpgh-catalog': 'frpgh',
    'frpgh-settings': 'frpgh',
};

export function adminNavSection(active: AdminNavKey): string {
    return sectionMap[active];
}

export function adminNavGroups(active: AdminNavKey): PanelNavGroup[] {
    const section = adminNavSection(active);

    return [
        {
            key: 'dashboard',
            label: 'Dashboard',
            icon: LayoutDashboard,
            defaultOpen: true,
            items: [{ key: 'overview', label: 'Overview', href: route('admin.dashboard') }],
        },
        {
            key: 'marketplace',
            label: 'Marketplace',
            icon: Store,
            defaultOpen: section === 'marketplace',
            items: [
                { key: 'stores', label: 'Store Oversight', href: route('admin.stores.index') },
                { key: 'sellers-all', label: 'All Sellers', href: route('admin.sellers.index', { status: 'all' }) },
                {
                    key: 'sellers-pending',
                    label: 'Pending Approval',
                    href: route('admin.sellers.index', { status: 'pending' }),
                    badgeKey: 'pending_sellers',
                    defaultOnPath: true,
                },
                { key: 'sellers-approved', label: 'Verified Sellers', href: route('admin.sellers.index', { status: 'approved' }) },
                { key: 'sellers-rejected', label: 'Rejected', href: route('admin.sellers.index', { status: 'rejected' }) },
                { key: 'invites', label: 'Registration Invites', href: route('admin.seller-invites.index') },
            ],
        },
        {
            key: 'users',
            label: 'Buyers',
            icon: Users,
            defaultOpen: section === 'users',
            items: [{ key: 'buyers', label: 'All Buyers', href: route('admin.buyers.index') }],
        },
        {
            key: 'catalog',
            label: 'Products',
            icon: Package,
            defaultOpen: section === 'catalog',
            items: [
                { key: 'products-all', label: 'All Products', href: route('admin.products.index', { status: 'all' }) },
                { key: 'products-approved', label: 'Live Products', href: route('admin.products.index', { status: 'approved' }) },
                { key: 'products-rejected', label: 'Rejected', href: route('admin.products.index', { status: 'rejected' }) },
                { key: 'categories', label: 'Categories', href: route('admin.categories.index'), defaultOnPath: true },
            ],
        },
        {
            key: 'orders',
            label: 'Orders',
            icon: ShoppingCart,
            defaultOpen: section === 'orders',
            items: [
                { key: 'orders-all', label: 'All Orders', href: route('admin.orders.index') },
                {
                    key: 'orders-unprocessed',
                    label: 'Unprocessed',
                    href: route('admin.orders.unprocessed'),
                    badgeKey: 'stale_unprocessed_orders',
                    defaultOnPath: true,
                },
                {
                    key: 'orders-awaiting-direct',
                    label: 'Awaiting direct payment',
                    href: route('admin.orders.awaiting-direct'),
                    badgeKey: 'awaiting_direct_payments',
                    defaultOnPath: true,
                },
                {
                    key: 'orders-confirm-delivery',
                    label: 'Confirm delivery',
                    href: route('admin.orders.confirm-delivery'),
                    badgeKey: 'awaiting_buyer_confirmation',
                    defaultOnPath: true,
                },
                {
                    key: 'orders-cancellations',
                    label: 'Seller cancellations',
                    href: route('admin.orders.cancellations'),
                },
            ],
        },
        {
            key: 'gsm',
            label: 'GSM Tools',
            icon: Smartphone,
            defaultOpen: section === 'gsm',
            items: [
                { key: 'gsm-tools-imei', label: 'IMEI Service', href: route('admin.gsm-tools.services', { type: 'imei' }) },
                { key: 'gsm-tools-server', label: 'Server Service', href: route('admin.gsm-tools.services', { type: 'server' }) },
                { key: 'gsm-tools-remote', label: 'Remote Service', href: route('admin.gsm-tools.services', { type: 'remote' }) },
                { key: 'gsm-tools-file', label: 'File Service', href: route('admin.gsm-tools.services', { type: 'file' }) },
                {
                    key: 'gsm-tools',
                    label: 'All GSM orders',
                    href: route('admin.gsm-tools.index'),
                    badgeKey: 'pending_gsm_tools',
                    defaultOnPath: true,
                },
            ],
        },
        {
            key: 'frpgh',
            label: 'FRPGH',
            icon: Globe,
            defaultOpen: section === 'frpgh',
            items: [
                { key: 'frpgh', label: 'Overview', href: route('admin.frpgh.index') },
                { key: 'frpgh-orders', label: 'Orders', href: route('admin.frpgh.orders'), badgeKey: 'frpgh_pending_orders' },
                { key: 'frpgh-funding', label: 'MoMo funding', href: route('admin.frpgh.funding'), badgeKey: 'frpgh_pending_funding' },
                { key: 'frpgh-users', label: 'Customers', href: route('admin.frpgh.users') },
                { key: 'frpgh-payments', label: 'Payments & ledger', href: route('admin.frpgh.payments') },
                { key: 'frpgh-catalog', label: 'Services on FRPGH', href: route('admin.frpgh.catalog') },
                { key: 'frpgh-settings', label: 'Payments & SMS settings', href: route('admin.frpgh.settings') },
            ],
        },
        {
            key: 'finance',
            label: 'Finance',
            icon: Wallet,
            defaultOpen: section === 'finance',
            items: [
                {
                    key: 'withdrawals-pending',
                    label: 'Withdrawal Requests',
                    href: route('admin.withdrawals.index', { status: 'pending' }),
                    badgeKey: 'pending_withdrawals',
                    defaultOnPath: true,
                },
                {
                    key: 'withdrawals-sellers',
                    label: 'Seller Payouts',
                    href: route('admin.withdrawals.index', { status: 'pending', role: 'seller' }),
                    badgeKey: 'pending_seller_withdrawals',
                },
                {
                    key: 'withdrawals-buyers',
                    label: 'Buyer Withdrawals',
                    href: route('admin.withdrawals.index', { status: 'pending', role: 'buyer' }),
                },
                { key: 'withdrawals-all', label: 'All Withdrawals', href: route('admin.withdrawals.index', { status: 'all' }) },
                { key: 'withdrawal-fees', label: 'Withdrawal Fees', href: route('admin.withdrawal-fees.settings') },
                { key: 'paystack-fees', label: 'Paystack / Flutterwave / Korapay', href: route('admin.paystack-fees.settings') },
                {
                    key: 'manual-top-ups',
                    label: 'Manual Top-ups',
                    href: route('admin.manual-top-ups.index'),
                    badgeKey: 'pending_manual_top_ups',
                    defaultOnPath: true,
                },
                {
                    key: 'pending-funds',
                    label: 'Pending Funds',
                    href: route('admin.pending-funds.index'),
                    badgeKey: 'pending_fund_releases',
                    defaultOnPath: true,
                },
                {
                    key: 'china-transfers',
                    label: 'China Transfer',
                    href: route('admin.china-transfers.index'),
                    badgeKey: 'pending_china_transfers',
                    defaultOnPath: true,
                },
                { key: 'china-transfer-settings', label: 'China Transfer Settings', href: route('admin.china-transfer.settings') },
                { key: 'rmb-conversions', label: 'RMB Conversions', href: route('admin.rmb-ops.conversions') },
                { key: 'rmb-reconciliation', label: 'RMB Reconciliation', href: route('admin.rmb-ops.reconciliation') },
                { key: 'rmb-rate-history', label: 'RMB Rate History', href: route('admin.rmb-ops.rate-history') },
                { key: 'sell-rmb', label: 'Sell RMB', href: route('admin.sell-rmb.index'), badgeKey: 'pending_sell_rmb', defaultOnPath: true },
                { key: 'sell-rmb-settings', label: 'Sell RMB Settings', href: route('admin.sell-rmb.settings') },
                { key: 'transactions', label: 'Transactions', href: route('admin.transactions.index'), defaultOnPath: true },
                { key: 'korapay-payments', label: 'Korapay Payments', href: route('admin.korapay-payments.index') },
                { key: 'manual-funding-settings', label: 'Receive Accounts', href: route('admin.manual-funding.settings') },
                { key: 'wallet-funding', label: 'Add Funds to Wallet', href: route('admin.wallet-funding.index'), defaultOnPath: true },
            ],
        },
        {
            key: 'support',
            label: 'Support',
            icon: MessageSquare,
            defaultOpen: section === 'support',
            items: [
                {
                    key: 'disputes-open',
                    label: 'Refund requests',
                    href: route('admin.disputes.index', { status: 'open' }),
                    badgeKey: 'open_disputes',
                    defaultOnPath: true,
                },
                { key: 'disputes-all', label: 'All refund requests', href: route('admin.disputes.index', { status: 'all' }) },
                { key: 'chats', label: 'Chat', href: route('admin.chats.index') },
                { key: 'announcements', label: 'Message Sellers', href: route('admin.announcements.index') },
                { key: 'buyer-announcements', label: 'Message Buyers', href: route('admin.buyer-announcements.index') },
                { key: 'seller-reports', label: 'Seller Reports', href: route('admin.seller-reports.index'), badgeKey: 'open_seller_reports' },
                { key: 'content-reports', label: 'Content Reports', href: route('admin.content-reports.index') },
                { key: 'messages', label: 'Contact Messages', href: route('admin.contact-messages.index'), badgeKey: 'unread_messages' },
                { key: 'sms', label: 'SMS platforms', href: route('admin.sms.settings') },
            ],
        },
    ];
}
