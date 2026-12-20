import { Head, Link, useForm } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import InputError from '../../Components/InputError';
import PrimaryButton from '../../Components/PrimaryButton';
import GuestLayout from '../../Layouts/GuestLayout';
import type { SharedProps } from '../../types';

type AccountType = 'candidate' | 'employer';

interface CompanySizeOption {
    value: string;
    label: string;
}

interface RegisterProps extends SharedProps {
    accountType: AccountType;
    companySizes: CompanySizeOption[];
}

interface CandidateRegisterForm {
    name: string;
    email: string;
    password: string;
    password_confirmation: string;
}

interface EmployerRegisterForm {
    company_name: string;
    name: string;
    email: string;
    password: string;
    password_confirmation: string;
    industry: string;
    size: string;
    country: string;
    job_title: string;
}

export default function Register({ accountType: initialType, companySizes }: RegisterProps) {
    const [accountType, setAccountType] = useState<AccountType>(initialType);

    const candidateForm = useForm<CandidateRegisterForm>({
        name: '',
        email: '',
        password: '',
        password_confirmation: '',
    });

    const employerForm = useForm<EmployerRegisterForm>({
        company_name: '',
        name: '',
        email: '',
        password: '',
        password_confirmation: '',
        industry: '',
        size: companySizes[0]?.value ?? '1-10',
        country: '',
        job_title: '',
    });

    function submitCandidate(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        candidateForm.post('/register/candidate', {
            onFinish: () => candidateForm.reset('password', 'password_confirmation'),
        });
    }

    function submitEmployer(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        employerForm.post('/register/employer', {
            onFinish: () => employerForm.reset('password', 'password_confirmation'),
        });
    }

    const inputClassName =
        'mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 shadow-sm focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500';

    return (
        <GuestLayout title="Create your Bexis account">
            <Head title="Create account" />

            <div className="mb-6 grid grid-cols-2 gap-2 rounded-md bg-slate-100 p-1 text-sm">
                <button
                    type="button"
                    onClick={() => setAccountType('candidate')}
                    className={`rounded-md px-3 py-2 font-medium transition ${
                        accountType === 'candidate'
                            ? 'bg-white text-slate-900 shadow-sm'
                            : 'text-slate-600 hover:text-slate-900'
                    }`}
                >
                    Candidate
                </button>
                <button
                    type="button"
                    onClick={() => setAccountType('employer')}
                    className={`rounded-md px-3 py-2 font-medium transition ${
                        accountType === 'employer'
                            ? 'bg-white text-slate-900 shadow-sm'
                            : 'text-slate-600 hover:text-slate-900'
                    }`}
                >
                    Employer
                </button>
            </div>

            {accountType === 'candidate' ? (
                <form onSubmit={submitCandidate} className="space-y-4">
                    <div>
                        <label
                            htmlFor="candidate-name"
                            className="block text-sm font-medium text-slate-700"
                        >
                            Full name
                        </label>
                        <input
                            id="candidate-name"
                            type="text"
                            name="name"
                            value={candidateForm.data.name}
                            autoComplete="name"
                            autoFocus
                            onChange={(event) => candidateForm.setData('name', event.target.value)}
                            className={inputClassName}
                        />
                        <InputError message={candidateForm.errors.name} />
                    </div>

                    <div>
                        <label
                            htmlFor="candidate-email"
                            className="block text-sm font-medium text-slate-700"
                        >
                            Email
                        </label>
                        <input
                            id="candidate-email"
                            type="email"
                            name="email"
                            value={candidateForm.data.email}
                            autoComplete="email"
                            onChange={(event) => candidateForm.setData('email', event.target.value)}
                            className={inputClassName}
                        />
                        <InputError message={candidateForm.errors.email} />
                    </div>

                    <div>
                        <label
                            htmlFor="candidate-password"
                            className="block text-sm font-medium text-slate-700"
                        >
                            Password
                        </label>
                        <input
                            id="candidate-password"
                            type="password"
                            name="password"
                            value={candidateForm.data.password}
                            autoComplete="new-password"
                            onChange={(event) =>
                                candidateForm.setData('password', event.target.value)
                            }
                            className={inputClassName}
                        />
                        <InputError message={candidateForm.errors.password} />
                    </div>

                    <div>
                        <label
                            htmlFor="candidate-password-confirmation"
                            className="block text-sm font-medium text-slate-700"
                        >
                            Confirm password
                        </label>
                        <input
                            id="candidate-password-confirmation"
                            type="password"
                            name="password_confirmation"
                            value={candidateForm.data.password_confirmation}
                            autoComplete="new-password"
                            onChange={(event) =>
                                candidateForm.setData('password_confirmation', event.target.value)
                            }
                            className={inputClassName}
                        />
                    </div>

                    <PrimaryButton disabled={candidateForm.processing}>
                        {candidateForm.processing
                            ? 'Creating candidate account…'
                            : 'Create candidate account'}
                    </PrimaryButton>
                </form>
            ) : (
                <form onSubmit={submitEmployer} className="space-y-4">
                    <div>
                        <label
                            htmlFor="employer-company-name"
                            className="block text-sm font-medium text-slate-700"
                        >
                            Company name
                        </label>
                        <input
                            id="employer-company-name"
                            type="text"
                            name="company_name"
                            value={employerForm.data.company_name}
                            autoFocus
                            onChange={(event) =>
                                employerForm.setData('company_name', event.target.value)
                            }
                            className={inputClassName}
                        />
                        <InputError message={employerForm.errors.company_name} />
                    </div>

                    <div>
                        <label
                            htmlFor="employer-name"
                            className="block text-sm font-medium text-slate-700"
                        >
                            Your full name
                        </label>
                        <input
                            id="employer-name"
                            type="text"
                            name="name"
                            value={employerForm.data.name}
                            autoComplete="name"
                            onChange={(event) => employerForm.setData('name', event.target.value)}
                            className={inputClassName}
                        />
                        <InputError message={employerForm.errors.name} />
                    </div>

                    <div>
                        <label
                            htmlFor="employer-email"
                            className="block text-sm font-medium text-slate-700"
                        >
                            Work email
                        </label>
                        <input
                            id="employer-email"
                            type="email"
                            name="email"
                            value={employerForm.data.email}
                            autoComplete="email"
                            onChange={(event) => employerForm.setData('email', event.target.value)}
                            className={inputClassName}
                        />
                        <InputError message={employerForm.errors.email} />
                    </div>

                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div>
                            <label
                                htmlFor="employer-industry"
                                className="block text-sm font-medium text-slate-700"
                            >
                                Industry
                            </label>
                            <input
                                id="employer-industry"
                                type="text"
                                name="industry"
                                value={employerForm.data.industry}
                                onChange={(event) =>
                                    employerForm.setData('industry', event.target.value)
                                }
                                className={inputClassName}
                            />
                            <InputError message={employerForm.errors.industry} />
                        </div>

                        <div>
                            <label
                                htmlFor="employer-size"
                                className="block text-sm font-medium text-slate-700"
                            >
                                Company size
                            </label>
                            <select
                                id="employer-size"
                                name="size"
                                value={employerForm.data.size}
                                onChange={(event) =>
                                    employerForm.setData('size', event.target.value)
                                }
                                className={inputClassName}
                            >
                                {companySizes.map((option) => (
                                    <option key={option.value} value={option.value}>
                                        {option.label}
                                    </option>
                                ))}
                            </select>
                            <InputError message={employerForm.errors.size} />
                        </div>
                    </div>

                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div>
                            <label
                                htmlFor="employer-country"
                                className="block text-sm font-medium text-slate-700"
                            >
                                Country (ISO-2)
                            </label>
                            <input
                                id="employer-country"
                                type="text"
                                name="country"
                                maxLength={2}
                                placeholder="NG"
                                value={employerForm.data.country}
                                onChange={(event) =>
                                    employerForm.setData(
                                        'country',
                                        event.target.value.toUpperCase(),
                                    )
                                }
                                className={inputClassName}
                            />
                            <InputError message={employerForm.errors.country} />
                        </div>

                        <div>
                            <label
                                htmlFor="employer-job-title"
                                className="block text-sm font-medium text-slate-700"
                            >
                                Job title
                            </label>
                            <input
                                id="employer-job-title"
                                type="text"
                                name="job_title"
                                value={employerForm.data.job_title}
                                onChange={(event) =>
                                    employerForm.setData('job_title', event.target.value)
                                }
                                className={inputClassName}
                            />
                            <InputError message={employerForm.errors.job_title} />
                        </div>
                    </div>

                    <div>
                        <label
                            htmlFor="employer-password"
                            className="block text-sm font-medium text-slate-700"
                        >
                            Password
                        </label>
                        <input
                            id="employer-password"
                            type="password"
                            name="password"
                            value={employerForm.data.password}
                            autoComplete="new-password"
                            onChange={(event) =>
                                employerForm.setData('password', event.target.value)
                            }
                            className={inputClassName}
                        />
                        <InputError message={employerForm.errors.password} />
                    </div>

                    <div>
                        <label
                            htmlFor="employer-password-confirmation"
                            className="block text-sm font-medium text-slate-700"
                        >
                            Confirm password
                        </label>
                        <input
                            id="employer-password-confirmation"
                            type="password"
                            name="password_confirmation"
                            value={employerForm.data.password_confirmation}
                            autoComplete="new-password"
                            onChange={(event) =>
                                employerForm.setData('password_confirmation', event.target.value)
                            }
                            className={inputClassName}
                        />
                    </div>

                    <PrimaryButton disabled={employerForm.processing}>
                        {employerForm.processing
                            ? 'Creating company account…'
                            : 'Create company account'}
                    </PrimaryButton>
                </form>
            )}

            <p className="mt-4 text-center text-sm text-slate-600">
                Already have an account?{' '}
                <Link href="/login" className="font-medium text-indigo-600 hover:text-indigo-500">
                    Sign in
                </Link>
            </p>
        </GuestLayout>
    );
}
