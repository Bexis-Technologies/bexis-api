import { Head, usePage } from '@inertiajs/react';
import AppLayout from '../Layouts/AppLayout';
import type { CompanySummary, SharedProps } from '../types';

interface DashboardProps extends SharedProps {
    company: CompanySummary | null;
}

/**
 * Placeholder only. It verifies that Inertia, the shared auth props and the
 * session guard all work. Feature teams replace this page with real content.
 */
export default function Dashboard() {
    const { auth, flash, company } = usePage<DashboardProps>().props;
    const user = auth.user;

    if (!user) {
        return null;
    }

    return (
        <AppLayout user={user}>
            <Head title="Dashboard" />

            <div className="space-y-6">
                <div>
                    <h1 className="text-2xl font-semibold tracking-tight">Dashboard</h1>
                    <p className="mt-1 text-sm text-slate-600">
                        Signed in as {user.email}
                        {user.email_verified ? ' (verified)' : ' (email not verified)'}.
                    </p>
                </div>

                {flash.success ? (
                    <div className="rounded-md bg-emerald-50 px-3 py-2 text-sm text-emerald-700">
                        {flash.success}
                    </div>
                ) : null}

                <section className="rounded-lg border border-slate-200 bg-white p-6 shadow-sm">
                    <h2 className="text-sm font-semibold uppercase tracking-wide text-slate-500">
                        Company
                    </h2>

                    {company ? (
                        <dl className="mt-4 space-y-2 text-sm">
                            <div className="flex justify-between gap-4">
                                <dt className="text-slate-500">Name</dt>
                                <dd className="font-medium">{company.name}</dd>
                            </div>
                            <div className="flex justify-between gap-4">
                                <dt className="text-slate-500">Status</dt>
                                <dd className="font-medium">{company.status_label}</dd>
                            </div>
                            <div className="flex justify-between gap-4">
                                <dt className="text-slate-500">Verified</dt>
                                <dd className="font-medium">
                                    {company.is_verified ? 'Yes' : 'Pending review'}
                                </dd>
                            </div>
                        </dl>
                    ) : (
                        <p className="mt-2 text-sm text-slate-600">
                            This account is not attached to a company.
                        </p>
                    )}
                </section>

                <p className="text-xs text-slate-400">
                    Placeholder dashboard: replace this page when product work starts.
                </p>
            </div>
        </AppLayout>
    );
}
