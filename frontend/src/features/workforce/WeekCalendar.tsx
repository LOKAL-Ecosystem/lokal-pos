import { Plus } from 'lucide-react';
import { useRef, useState } from 'react';
import { useEntrance } from '@/lib/motion';
import type { Shift } from './api';
import { isoDay, longDay } from './ScheduleLayout';

const shortDay = new Intl.DateTimeFormat('id-ID', { weekday: 'short' });

/**
 * Seven days side by side. With `onMove`, a card can be dragged to another
 * day; touch screens do not drag, so tapping a card opens the same change.
 */
export function WeekCalendar({
    days,
    shifts,
    movingId,
    onAdd,
    onOpen,
    onMove,
}: {
    days: string[];
    shifts: Shift[];
    movingId: number | null;
    onAdd?: (day: string) => void;
    onOpen?: (shift: Shift) => void;
    onMove?: (shift: Shift, day: string) => void;
}) {
    const [dragged, setDragged] = useState<Shift | null>(null);
    const [over, setOver] = useState<string | null>(null);
    const grid = useRef<HTMLDivElement>(null);
    useEntrance(grid, days[0] ?? '');
    const today = isoDay(new Date());

    const accepts = (day: string) => dragged !== null && dragged.date !== day;
    const settle = () => {
        setDragged(null);
        setOver(null);
    };

    return (
        <div
            ref={grid}
            className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4 xl:grid-cols-7"
        >
            {days.map((day) => {
                const list = shifts.filter((s) => s.date === day);
                const current = day === today;

                return (
                    <section
                        key={day}
                        aria-label={longDay(day)}
                        className={`rounded-box flex min-w-0 flex-col gap-2 border p-2 transition-colors ${
                            over === day
                                ? 'border-secondary bg-base-200 border-dashed'
                                : current
                                  ? 'border-accent border-2'
                                  : 'border-base-300'
                        }`}
                        onDragOver={(event) => {
                            if (!accepts(day)) return;

                            event.preventDefault();
                            setOver(day);
                        }}
                        onDragLeave={(event) => {
                            const next = event.relatedTarget as Node | null;

                            if (!event.currentTarget.contains(next)) {
                                setOver((now) => (now === day ? null : now));
                            }
                        }}
                        onDrop={(event) => {
                            event.preventDefault();

                            if (dragged && accepts(day)) onMove?.(dragged, day);

                            settle();
                        }}
                    >
                        <h2 className="flex items-baseline justify-between gap-1 px-1">
                            <span className="text-sm font-semibold">
                                {shortDay.format(new Date(`${day}T12:00:00`))}{' '}
                                <span className="text-lg tabular-nums">
                                    {Number(day.slice(8))}
                                </span>
                            </span>
                            {current && (
                                <span className="badge badge-accent badge-sm">
                                    Hari ini
                                </span>
                            )}
                        </h2>

                        {list.length === 0 ? (
                            <p className="text-base-content/70 px-1 text-sm">
                                Tidak ada shift.
                            </p>
                        ) : (
                            <ul className="flex flex-col gap-2">
                                {list.map((shift) => (
                                    <li key={shift.id}>
                                        <ShiftCard
                                            shift={shift}
                                            moving={movingId === shift.id}
                                            onOpen={onOpen}
                                            onDragStart={
                                                onMove
                                                    ? () => setDragged(shift)
                                                    : undefined
                                            }
                                            onDragEnd={settle}
                                        />
                                    </li>
                                ))}
                            </ul>
                        )}

                        {onAdd && (
                            <button
                                type="button"
                                className="btn btn-ghost btn-sm mt-auto max-sm:min-h-11"
                                aria-label={`Tambah di ${longDay(day)}`}
                                onClick={() => onAdd(day)}
                            >
                                <Plus className="size-4" aria-hidden />
                            </button>
                        )}
                    </section>
                );
            })}
        </div>
    );
}

function ShiftCard({
    shift,
    moving,
    onOpen,
    onDragStart,
    onDragEnd,
}: {
    shift: Shift;
    moving: boolean;
    onOpen?: (shift: Shift) => void;
    onDragStart?: () => void;
    onDragEnd: () => void;
}) {
    const body = (
        <>
            <span className="block truncate text-sm font-semibold">
                {shift.employee}
            </span>
            <span className="block text-sm tabular-nums">
                {shift.start_time}–{shift.end_time}
                {shift.ends_next_day && ' (esok hari)'}
            </span>
            {shift.note && (
                <span className="text-base-content/70 block text-xs break-words">
                    {shift.note}
                </span>
            )}
        </>
    );
    const look = `rounded-field bg-base-200 block w-full p-2 text-left ${moving ? 'opacity-50' : ''}`;

    if (!onOpen) {
        return <div className={look}>{body}</div>;
    }

    return (
        <button
            type="button"
            className={`${look} hover:ring-secondary transition-shadow hover:ring-2 ${onDragStart ? 'cursor-grab active:cursor-grabbing' : 'cursor-pointer'}`}
            title="Ubah shift"
            draggable={onDragStart !== undefined}
            onDragStart={(event) => {
                // Firefox starts no drag without data.
                event.dataTransfer.setData('text/plain', String(shift.id));
                event.dataTransfer.effectAllowed = 'move';
                onDragStart?.();
            }}
            onDragEnd={onDragEnd}
            onClick={() => onOpen(shift)}
        >
            {body}
        </button>
    );
}
