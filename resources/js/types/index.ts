import type { PageProps } from '@inertiajs/core';

export interface User {
    id: number;
    name: string | null;
    email: string;
    company_id: number | null;
    email_verified: boolean;
    roles: string[];
    permissions: string[];
}

export interface CompanySummary {
    name: string;
    status: string;
    status_label: string;
    is_verified: boolean;
}

/**
 * Props shared by HandleInertiaRequests on every Inertia response.
 */
export interface SharedProps extends PageProps {
    auth: {
        user: User | null;
    };
    flash: {
        success: string | null;
        error: string | null;
    };
}
