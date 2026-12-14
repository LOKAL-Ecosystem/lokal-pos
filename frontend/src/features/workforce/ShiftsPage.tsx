import { ChevronLeft, ChevronRight, Plus } from 'lucide-react';
import { useState } from 'react';
import { Field, SelectField } from '@/components/form/Field';
import { SubmitButton } from '@/components/form/SubmitButton';
import { ConfirmDialog } from '@/components/ui/ConfirmDialog';
import { Dialog } from '@/components/ui/Dialog';
import { PageHeader } from '@/components/ui/PageHeader';
import { ErrorState, FormSkeleton } from '@/components/ui/States';
import { ApiError } from '@/lib/api';
import { useCan } from '@/lib/permissions';
import { toast } from '@/stores/toast';
import {
    type Shift,
    useDeleteShift,
    useSaveShift,
    useShifts,
    useStaff,
} from './api';
import {
    addDays,
    BranchGate,
    isoDay,
    longDay,
    ScheduleTabs,
} from './ScheduleLayout';
import { WeekCalendar } from './WeekCalendar';

/** The Monday of the week that holds the given day. */
function monday(day: string): string {
    const weekday = new Date(`${day}T12:00:00`).getDay();

    return addDays(day, weekday === 0 ? -6 : 1 - weekday);
}

export default function ShiftsPage() {
    return (
        <BranchGate title="Jadwal shift">
            {(branch) => <Week branchId={branch.id} />}
        </BranchGate>
    );
}

/** Hours between a shift's real start and end, so overnight ones count right. */
const hours = (shifts: Shift[]) =>
    shifts.reduce(
        (sum, s) => sum + Date.parse(s.ends_at) - Date.parse(s.starts_at),
        0,
    ) / 3_600_000;

const hourFormat = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 1 });

function Week({ branchId }: { branchId: number }) {
    const thisWeek = monday(isoDay(new Date()));
    const [start, setStart] = useState(thisWeek);
    const end = addDays(start, 6);
    const query = useShifts(branchId, start, end);
    const manages = useCan()('shifts.manage');
    const save = useSaveShift(branchId);
    const remove = useDeleteShift(branchId);
    const [only, setOnly] = useState<number | null>(null);
    const [editing, setEditing] = useState<{
        shift: Shift | null;
        date: string;
    } | null>(null);
    const [deleting, setDeleting] = useState<Shift | null>(null);
    const [movingId, setMovingId] = useState<number | null>(null);
    const days = Array.from({ length: 7 }, (_, i) => addDays(start, i));

    const all = query.data ?? [];
    const people = [...new Map(all.map((s) => [s.employee_id, s.employee]))];
    // Someone with no shift in this week cannot stay selected.
    const chosen = people.some(([id]) => id === only) ? only : null;
    const shown = chosen ? all.filter((s) => s.employee_id === chosen) : all;

    const move = (shift: Shift, day: string) => {
        setMovingId(shift.id);
        save.mutate(
            {
                id: shift.id,
                body: {
                    employee_id: shift.employee_id,
                    date: day,
                    start_time: shift.start_time,
                    end_time: shift.end_time,
                    note: shift.note,
                },
            },
            {
                onSuccess: () =>
                    toast.success(
                        `Shift ${shift.employee} dipindah ke ${longDay(day)}.`,
                    ),
                onSettled: () => setMovingId(null),
            },
        );
    };

    const today = isoDay(new Date());
    const addOn = (date: string) => setEditing({ shift: null, date });

    return (
        <>
            <PageHeader
                title="Jadwal shift"
                actions={
                    manages && (
                        <button
                            type="button"
                            className="btn btn-primary"
                            onClick={() =>
                                addOn(days.includes(today) ? today : start)
                            }
                        >
                            <Plus className="size-4" aria-hidden />
                            Tambah shift
                        </button>
                    )
                }
            />
            <ScheduleTabs />
            <div className="mb-4 flex flex-wrap items-center gap-2">
                <div className="flex items-center gap-1">
                    <button
                        type="button"
                        className="btn btn-ghost btn-sm max-sm:min-h-11"
                        aria-label="Minggu sebelumnya"
                        onClick={() => setStart(addDays(start, -7))}
                    >
                        <ChevronLeft className="size-4" aria-hidden />
                    </button>
                    <span className="text-sm font-medium" aria-live="polite">
                        {longDay(start)} – {longDay(end)}
                    </span>
                    <button
                        type="button"
                        className="btn btn-ghost btn-sm max-sm:min-h-11"
                        aria-label="Minggu berikutnya"
                        onClick={() => setStart(addDays(start, 7))}
                    >
                        <ChevronRight className="size-4" aria-hidden />
                    </button>
                </div>
                {start !== thisWeek && (
                    <button
                        type="button"
                        className="btn btn-sm max-sm:min-h-11"
                        onClick={() => setStart(thisWeek)}
                    >
                        Minggu ini
                    </button>
                )}
            </div>

            {query.data ? (
                <>
                    {all.length === 0 ? (
                        <p className="mb-4 text-sm">
                            Belum ada shift minggu ini.
                            {manages &&
                                ' Tambahkan supaya keterlambatan dan lembur bisa dihitung dari jadwal.'}
                        </p>
                    ) : (
                        <div className="mb-4 flex flex-wrap items-center gap-2">
                            {people.length > 1 && (
                                <div
                                    className="flex flex-wrap gap-2"
                                    role="group"
                                    aria-label="Saring karyawan"
                                >
                                    {[[null, 'Semua'] as const, ...people].map(
                                        ([id, name]) => (
                                            <button
                                                key={id ?? 'all'}
                                                type="button"
                                                aria-pressed={chosen === id}
                                                className={`btn btn-sm max-sm:min-h-11 ${chosen === id ? 'btn-primary' : ''}`}
                                                onClick={() => setOnly(id)}
                                            >
                                                {name}
                                            </button>
                                        ),
                                    )}
                                </div>
                            )}
                            <p className="ml-auto text-sm tabular-nums">
                                {shown.length} shift ·{' '}
                                {hourFormat.format(hours(shown))} jam
                            </p>
                        </div>
                    )}

                    <WeekCalendar
                        days={days}
                        shifts={shown}
                        movingId={movingId}
                        onAdd={manages ? addOn : undefined}
                        onOpen={
                            manages
                                ? (shift) =>
                                      setEditing({ shift, date: shift.date })
                                : undefined
                        }
                        onMove={manages ? move : undefined}
                    />

                    {manages && all.length > 0 && (
                        <p className="text-base-content/70 mt-3 text-sm max-lg:hidden">
                            Klik kartu untuk mengubah, atau seret ke hari lain
                            untuk memindahkan.
                        </p>
                    )}
                </>
            ) : query.error ? (
                <ErrorState
                    error={query.error}
                    onRetry={() => query.refetch()}
                />
            ) : (
                <FormSkeleton />
            )}

            <Dialog
                open={editing !== null}
                title={editing?.shift ? 'Ubah shift' : 'Tambah shift'}
                onClose={() => setEditing(null)}
            >
                {editing && (
                    <>
                        <ShiftForm
                            branchId={branchId}
                            shift={editing.shift}
                            defaultDate={editing.date}
                            onDone={() => setEditing(null)}
                        />
                        {editing.shift && (
                            <button
                                type="button"
                                className="btn btn-ghost text-error mt-2 w-full"
                                onClick={() => {
                                    setDeleting(editing.shift);
                                    setEditing(null);
                                }}
                            >
                                Hapus shift
                            </button>
                        )}
                    </>
                )}
            </Dialog>
            <ConfirmDialog
                open={deleting !== null}
                title="Hapus shift?"
                confirmLabel="Hapus"
                pending={remove.isPending}
                onClose={() => setDeleting(null)}
                onConfirm={() =>
                    deleting &&
                    remove.mutate(deleting.id, {
                        onSuccess: () => toast.success('Shift dihapus.'),
                        onSettled: () => setDeleting(null),
                    })
                }
            >
                Shift {deleting?.employee} pada{' '}
                {deleting && longDay(deleting.date)} akan dihapus. Absensi yang
                sudah tercatat tetap ada.
            </ConfirmDialog>
        </>
    );
}

function ShiftForm({
    branchId,
    shift,
    defaultDate,
    onDone,
}: {
    branchId: number;
    shift: Shift | null;
    defaultDate: string;
    onDone: () => void;
}) {
    const staff = useStaff(branchId, true);
    const save = useSaveShift(branchId);
    const [employee, setEmployee] = useState(
        shift ? String(shift.employee_id) : '',
    );
    const [date, setDate] = useState(shift?.date ?? defaultDate);
    const [startTime, setStartTime] = useState(shift?.start_time ?? '08:00');
    const [endTime, setEndTime] = useState(shift?.end_time ?? '16:00');
    const [note, setNote] = useState(shift?.note ?? '');
    const [errors, setErrors] = useState<Record<string, string>>({});

    const submit = () => {
        if (!employee) {
            setErrors({ employee: 'Pilih karyawan.' });

            return;
        }

        save.mutate(
            {
                id: shift?.id,
                body: {
                    employee_id: Number(employee),
                    date,
                    start_time: startTime,
                    end_time: endTime,
                    note: note.trim() || null,
                },
            },
            {
                onSuccess: () => {
                    toast.success('Shift disimpan.');
                    onDone();
                },
                onError: (error) => {
                    if (error instanceof ApiError) {
                        setErrors(
                            Object.fromEntries(
                                Object.entries(error.errors).map(([k, v]) => [
                                    k === 'employee_id' ? 'employee' : k,
                                    v[0] ?? '',
                                ]),
                            ),
                        );
                    }
                },
            },
        );
    };

    return (
        <form
            noValidate
            className="flex flex-col gap-4"
            onSubmit={(event) => {
                event.preventDefault();
                submit();
            }}
        >
            <SelectField
                label="Karyawan"
                value={employee}
                error={errors.employee}
                onChange={(e) => setEmployee(e.target.value)}
            >
                <option value="">Pilih karyawan</option>
                {staff.data?.map((s) => (
                    <option key={s.id} value={s.id}>
                        {s.name}
                    </option>
                ))}
            </SelectField>
            <Field
                label="Tanggal"
                type="date"
                error={errors.date}
                value={date}
                onChange={(e) => setDate(e.target.value)}
            />
            <div className="grid grid-cols-2 gap-3">
                <Field
                    label="Jam mulai"
                    type="time"
                    error={errors.start_time}
                    value={startTime}
                    onChange={(e) => setStartTime(e.target.value)}
                />
                <Field
                    label="Jam selesai"
                    type="time"
                    hint="Lebih awal dari jam mulai berarti esok hari."
                    error={errors.end_time}
                    value={endTime}
                    onChange={(e) => setEndTime(e.target.value)}
                />
            </div>
            <Field
                label="Catatan"
                maxLength={255}
                value={note}
                onChange={(e) => setNote(e.target.value)}
            />
            <SubmitButton pending={save.isPending}>Simpan shift</SubmitButton>
        </form>
    );
}
