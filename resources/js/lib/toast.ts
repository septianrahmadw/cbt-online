export type ToastTone = 'success' | 'error' | 'warning' | 'info';

export interface ToastPayload {
    tone: ToastTone;
    message: string;
    duration?: number;
}

export const TOAST_EVENT = 'app:toast';

export function showToast(tone: ToastTone, message: string, duration = 5000): void {
    window.dispatchEvent(
        new CustomEvent<ToastPayload>(TOAST_EVENT, {
            detail: { tone, message, duration },
        })
    );
}

export const toast = {
    success: (message: string, duration?: number) => showToast('success', message, duration),
    error: (message: string, duration?: number) => showToast('error', message, duration),
    warning: (message: string, duration?: number) => showToast('warning', message, duration),
    info: (message: string, duration?: number) => showToast('info', message, duration),
};
