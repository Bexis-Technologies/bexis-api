import { Head, usePage } from '@inertiajs/react';
import AppLayout from '../../Layouts/AppLayout';
import type { SharedProps } from '../../types';

export default function CandidateDashboard() {
    const { auth, flash } = usePage<SharedProps>().props;
    const user = auth.user;

    if (!user) {
        return null;
    }

    return (
        <AppLayout user={user}>
            <Head title="Candidate Dashboard" />

            <div className="space-y-6">
                <div>
                    <h1 className="text-2xl font-semibold tracking-tight">Candidate Dashboard</h1>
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
                        Candidate Workspace
                    </h2>
                    <p className="mt-2 text-sm text-slate-600">
                        Your candidate portal is ready. Profile, applications, assessments, and
                        evidence workspaces will connect here.
                    </p>
                </section>
            </div>
        </AppLayout>
    );
}
