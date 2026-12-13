import type { ReactNode } from 'react';

interface GuestLayoutProps {
    children: ReactNode;
    title?: string;
}

/**
 * Centered shell for unauthenticated pages (login today).
 */
export default function GuestLayout({ children, title }: GuestLayoutProps) {
    return (
        <div className="flex min-h-screen flex-col items-center justify-center px-4 py-12">
            <div className="w-full max-w-md">
                <div className="mb-8 text-center">
                    <h1 className="text-2xl font-semibold tracking-tight text-slate-900">Bexis</h1>
                    {title ? <p className="mt-2 text-sm text-slate-500">{title}</p> : null}
                </div>

                <div className="rounded-lg border border-slate-200 bg-white p-6 shadow-sm">
                    {children}
                </div>
            </div>
        </div>
    );
}
