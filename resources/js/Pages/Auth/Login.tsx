import { Head, Link, useForm, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';
import InputError from '../../Components/InputError';
import PrimaryButton from '../../Components/PrimaryButton';
import GuestLayout from '../../Layouts/GuestLayout';
import type { SharedProps } from '../../types';

interface LoginForm {
    email: string;
    password: string;
    remember: boolean;
}

interface LoginProps extends SharedProps {
    status?: string | null;
}

export default function Login({ status }: LoginProps) {
    const { flash } = usePage<LoginProps>().props;
    const { data, setData, post, processing, errors, reset } = useForm<LoginForm>({
        email: '',
        password: '',
        remember: false,
    });

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        post('/login', {
            onFinish: () => reset('password'),
        });
    }

    return (
        <GuestLayout title="Sign in to your account">
            <Head title="Sign in" />

            {status ? (
                <div className="mb-4 rounded-md bg-emerald-50 px-3 py-2 text-sm text-emerald-700">
                    {status}
                </div>
            ) : null}

            {flash.error ? (
                <div className="mb-4 rounded-md bg-red-50 px-3 py-2 text-sm text-red-700">
                    {flash.error}
                </div>
            ) : null}

            <form onSubmit={submit} className="space-y-4">
                <div>
                    <label htmlFor="email" className="block text-sm font-medium text-slate-700">
                        Email
                    </label>
                    <input
                        id="email"
                        type="email"
                        name="email"
                        value={data.email}
                        autoComplete="username"
                        autoFocus
                        onChange={(event) => setData('email', event.target.value)}
                        className="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 shadow-sm focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500"
                    />
                    <InputError message={errors.email} />
                </div>

                <div>
                    <label
                        htmlFor="password"
                        className="block text-sm font-medium text-slate-700"
                    >
                        Password
                    </label>
                    <input
                        id="password"
                        type="password"
                        name="password"
                        value={data.password}
                        autoComplete="current-password"
                        onChange={(event) => setData('password', event.target.value)}
                        className="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 shadow-sm focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500"
                    />
                    <InputError message={errors.password} />
                </div>

                <label className="flex items-center gap-2 text-sm text-slate-600">
                    <input
                        type="checkbox"
                        name="remember"
                        checked={data.remember}
                        onChange={(event) => setData('remember', event.target.checked)}
                        className="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500"
                    />
                    Remember me
                </label>

                <PrimaryButton disabled={processing}>
                    {processing ? 'Signing in…' : 'Sign in'}
                </PrimaryButton>
            </form>

            <p className="mt-4 text-center text-sm text-slate-600">
                New to Bexis?{' '}
                <Link href="/register" className="font-medium text-indigo-600 hover:text-indigo-500">
                    Create an account
                </Link>
            </p>
        </GuestLayout>
    );
}
