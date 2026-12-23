import { CalendarClock } from 'lucide-react';
import type { ReactNode } from 'react';
import { combineDateTime, formatDateTimeId, splitDateTime } from '../lib/datetime';
import { Input, Label } from './ui';

export function DateTimeField({
    id,
    label,
    value,
    onChange,
    error,
    required = false,
    footer,
}: {
    id: string;
    label: string;
    value: string;
    onChange: (value: string) => void;
    error?: string;
    required?: boolean;
    footer?: ReactNode;
}) {
    const { date, time } = splitDateTime(value);

    return (
        <div className="min-w-0">
            <Label htmlFor={`${id}-date`}>
                {label} {required && <span className="text-rose-500">*</span>}
            </Label>
            <div className="grid min-w-0 grid-cols-1 gap-2 min-[420px]:grid-cols-[minmax(0,1fr)_minmax(7rem,8.5rem)]">
                <Input
                    id={`${id}-date`}
                    type="date"
                    value={date}
                    onChange={(event) => onChange(combineDateTime(event.target.value, time || '00:00'))}
                    required={required}
                    className="w-full min-w-0"
                />
                <Input
                    id={`${id}-time`}
                    type="time"
                    value={time}
                    onChange={(event) => onChange(combineDateTime(date, event.target.value))}
                    step={60}
                    required={required}
                    className="w-full min-w-0"
                />
            </div>
            <p className="mt-1.5 flex min-w-0 items-start gap-1.5 text-xs text-slate-500 dark:text-slate-400">
                <CalendarClock size={13} className="mt-0.5 shrink-0" />
                <span className="min-w-0 break-words">{formatDateTimeId(value)}</span>
            </p>
            {footer && <div className="mt-2 flex flex-wrap gap-1.5">{footer}</div>}
            {error && <p className="mt-1 text-xs text-rose-600 dark:text-rose-400">{error}</p>}
        </div>
    );
}
