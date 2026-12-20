import { Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import type { User } from '../types';

interface AppLayoutProps {
    user: User;
    children: ReactNode;
}

/**
 * Authenticated application shell.
 *
 * Keep this deliberately thin: navigation and product chrome belong to the
 * feature teams. It only establishes the session-aware header and content
 * container.
 */
export default function AppLayout({ user, children }: AppLayoutProps) {
    return (
        <div className="min-h-screen bg-slate-50">
            <header className="border-b border-slate-200 bg-white">
                <div className="mx-auto flex max-w-5xl items-center justify-between px-4 py-3">
                    <Link href="/dashboard" className="text-lg font-semibold tracking-tight">
                        Bexis
                    </Link>

                    <div className="flex items-center gap-4 text-sm">
                        <span className="text-slate-600">{user.name ?? user.email}</span>
                        <Link
                            href="/logout"
                            method="post"
                            as="button"
                            className="rounded-md border border-slate-300 px-3 py-1.5 font-medium text-slate-700 hover:bg-slate-100"
                        >
                            Log out
                        </Link>
                    </div>
                </div>
            </header>

            <main className="mx-auto max-w-5xl px-4 py-8">{children}</main>
        </div>
    );
}
