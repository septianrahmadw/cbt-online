import { Link, usePage } from '@inertiajs/react';
import { GraduationCap } from 'lucide-react';
import type { ReactNode } from 'react';
import type { SharedProps } from '../types/shared';
import { ThemeToggle } from '../components/ThemeToggle';
import { ToastContainer } from '../components/ToastContainer';

export function ExamLayout({ children, wide = false }: { children: ReactNode; wide?: boolean }) {
    const { institution } = usePage<SharedProps>().props;

    return (
        <div className="relative min-h-screen overflow-hidden bg-gradient-to-br from-brand-100 via-brand-50 to-brand-100 dark:from-slate-950 dark:via-slate-900 dark:to-brand-900 print:bg-white print:bg-none">
            <div aria-hidden="true" className="pointer-events-none absolute inset-0 overflow-hidden print:hidden">
                <div className="absolute -left-24 -top-32 h-72 w-72 rounded-full bg-brand-300/40 blur-3xl dark:bg-brand-600/20" />
                <div className="absolute -bottom-32 -right-24 h-80 w-80 rounded-full bg-brand-200/50 blur-3xl dark:bg-brand-500/15" />
            </div>

            <header className="relative z-10 border-b border-slate-200 bg-white/70 backdrop-blur dark:border-slate-800 dark:bg-slate-900/70">
                <div className="mx-auto flex max-w-6xl items-center gap-3 px-4 py-3">
                    <Link href="/exam/login" className="flex min-w-0 items-center gap-3">
                        {institution?.logo_url ? (
                            <img
                                src={institution.logo_url}
                                alt={institution.school_name}
                                className="h-9 w-9 shrink-0 rounded-xl bg-white object-contain p-1 shadow-md shadow-brand-200 dark:shadow-none"
                            />
                        ) : (
                            <div className="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-brand-600 text-white shadow-md shadow-brand-200 dark:shadow-none">
                                <GraduationCap size={20} />
                            </div>
                        )}
                        <div className="min-w-0">
                            <p className="truncate text-sm font-semibold text-slate-900 dark:text-white">
                                {institution?.school_name}
                            </p>
                            <p className="truncate text-xs text-slate-500 dark:text-slate-400">
                                {institution?.exam_event_name ?? 'Ujian Berbasis Komputer'}
                            </p>
                        </div>
                    </Link>
                    <div className="ml-auto">
                        <ThemeToggle />
                    </div>
                </div>
            </header>

            <main
                className={`relative z-10 ${wide ? 'mx-auto max-w-7xl px-4 py-6' : 'mx-auto flex max-w-3xl px-4 py-10'}`}
            >
                {children}
            </main>

            <ToastContainer />
        </div>
    );
}
