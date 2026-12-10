import { usePage } from '@inertiajs/react';
import { AlertTriangle, CheckCircle2, Info, X, XCircle } from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';
import { cn } from '../lib/utils';
import { TOAST_EVENT, type ToastPayload, type ToastTone } from '../lib/toast';
import type { SharedProps } from '../types/shared';

interface ToastItem extends ToastPayload {
    id: number;
}

const toneConfig: Record<
    ToastTone,
    { icon: typeof CheckCircle2; iconClass: string; borderClass: string }
> = {
    success: {
        icon: CheckCircle2,
        iconClass: 'bg-emerald-100 text-emerald-600 dark:bg-emerald-500/15 dark:text-emerald-300',
        borderClass: 'border-emerald-200 dark:border-emerald-500/30',
    },
    error: {
        icon: XCircle,
        iconClass: 'bg-rose-100 text-rose-600 dark:bg-rose-500/15 dark:text-rose-300',
        borderClass: 'border-rose-200 dark:border-rose-500/30',
    },
    warning: {
        icon: AlertTriangle,
        iconClass: 'bg-amber-100 text-amber-600 dark:bg-amber-500/15 dark:text-amber-300',
        borderClass: 'border-amber-200 dark:border-amber-500/30',
    },
    info: {
        icon: Info,
        iconClass: 'bg-brand-50 text-brand-600 dark:bg-brand-500/15 dark:text-brand-300',
        borderClass: 'border-brand-200 dark:border-brand-500/30',
    },
};

function ToastCard({ toast, onDismiss }: { toast: ToastItem; onDismiss: (id: number) => void }) {
    const [visible, setVisible] = useState(false);
    const [leaving, setLeaving] = useState(false);
    const closed = useRef(false);
    const config = toneConfig[toast.tone];
    const Icon = config.icon;

    const close = useCallback(() => {
        if (closed.current) {
            return;
        }

        closed.current = true;
        setLeaving(true);
        window.setTimeout(() => onDismiss(toast.id), 180);
    }, [onDismiss, toast.id]);

    useEffect(() => {
        const frame = window.requestAnimationFrame(() => setVisible(true));
        const timer = window.setTimeout(close, toast.duration ?? 5000);

        return () => {
            window.cancelAnimationFrame(frame);
            window.clearTimeout(timer);
        };
    }, [close, toast.duration]);

    return (
        <div
            role={toast.tone === 'error' ? 'alert' : 'status'}
            className={cn(
                'pointer-events-auto flex w-full items-start gap-3 rounded-2xl border bg-white p-4 shadow-lg shadow-slate-900/5 transition-all duration-200 dark:bg-slate-900 dark:shadow-black/20',
                config.borderClass,
                visible && !leaving ? 'translate-y-0 opacity-100' : '-translate-y-2 opacity-0'
            )}
        >
            <span
                className={cn(
                    'flex h-8 w-8 shrink-0 items-center justify-center rounded-lg',
                    config.iconClass
                )}
            >
                <Icon size={18} />
            </span>

            <div className="min-w-0 flex-1 pt-0.5 text-sm font-medium leading-5 text-slate-700 dark:text-slate-200">
                {toast.message}
            </div>

            <button
                type="button"
                onClick={close}
                className="-mr-1 -mt-1 flex h-8 w-8 shrink-0 items-center justify-center rounded-lg text-slate-400 transition hover:bg-slate-100 hover:text-slate-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 dark:hover:bg-slate-800 dark:hover:text-slate-200"
                aria-label="Tutup notifikasi"
            >
                <X size={16} />
            </button>
        </div>
    );
}

export function ToastContainer() {
    const { flash } = usePage<SharedProps>().props;
    const [toasts, setToasts] = useState<ToastItem[]>([]);
    const nextId = useRef(1);
    const lastFlash = useRef<SharedProps['flash'] | null>(null);

    const dismiss = useCallback((id: number) => {
        setToasts((current) => current.filter((item) => item.id !== id));
    }, []);

    useEffect(() => {
        if (!flash || lastFlash.current === flash) {
            return;
        }

        lastFlash.current = flash;

        const items: ToastItem[] = [];
        if (flash.success) {
            items.push({ id: nextId.current++, tone: 'success', message: flash.success });
        }
        if (flash.error) {
            items.push({ id: nextId.current++, tone: 'error', message: flash.error });
        }
        if (flash.warning) {
            items.push({ id: nextId.current++, tone: 'warning', message: flash.warning });
        }
        if (flash.info) {
            items.push({ id: nextId.current++, tone: 'info', message: flash.info });
        }

        if (items.length > 0) {
            setToasts((current) => [...current, ...items]);
        }
    }, [flash]);

    useEffect(() => {
        const handler = (event: Event) => {
            const detail = (event as CustomEvent<ToastPayload>).detail;

            if (!detail?.message) {
                return;
            }

            setToasts((current) => [...current, { id: nextId.current++, ...detail }]);
        };

        window.addEventListener(TOAST_EVENT, handler);

        return () => window.removeEventListener(TOAST_EVENT, handler);
    }, []);

    if (toasts.length === 0) {
        return null;
    }

    return (
        <div
            aria-live="polite"
            className="pointer-events-none fixed inset-x-4 top-20 z-[60] flex flex-col items-end gap-3 sm:left-auto sm:right-6 sm:w-full sm:max-w-sm"
        >
            {toasts.map((item) => (
                <ToastCard key={item.id} toast={item} onDismiss={dismiss} />
            ))}
        </div>
    );
}
