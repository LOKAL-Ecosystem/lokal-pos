import { ChevronLeft, ChevronRight, Plus } from 'lucide-react';
import { useState } from 'react';
import { Field, SelectField } from '@/components/form/Field';
import { SubmitButton } from '@/components/form/SubmitButton';
import { ConfirmDialog } from '@/components/ui/ConfirmDialog';
import { Dialog } from '@/components/ui/Dialog';
import { PageHeader } from '@/components/ui/PageHeader';
import { EmptyState, ErrorState, FormSkeleton } from '@/components/ui/States';
import { ApiError } from '@/lib/api';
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

function Week({ branchId }: { branchId: number }) {
    const [start, setStart] = useState(() => monday(isoDay(new Date())));
    const end = addDays(start, 6);
    const query = useShifts(branchId, start, end);
    const remove = useDeleteShift(branchId);
    const [editing, setEditing] = useState<Shift | 'new' | null>(null);
    const [deleting, setDeleting] = useState<Shift | null>(null);
    const days = Array.from({ length: 7 }, (_, i) => addDays(start, i));

    return (
        <>
            <PageHeader
                title="Jadwal shift"
                actions={
                    <button
                        type="button"
                        className="btn btn-primary"
                        onClick={() => setEditing('new')}
                    >
                        <Plus className="size-4" aria-hidden />
                        Tambah shift
                    </button>
                }
            />
            <ScheduleTabs />
            <div className="mb-4 flex items-center gap-2">
                <button
                    type="button"
                    className="btn btn-ghost btn-sm"
                    aria-label="Minggu sebelumnya"
                    onClick={() => setStart(addDays(start, -7))}
                >
                    <ChevronLeft className="size-4" aria-hidden />
                </button>
                <span className="text-sm font-medium">
                    {longDay(start)} – {longDay(end)}
                </span>
                <button
                    type="button"
                    className="btn btn-ghost btn-sm"
                    aria-label="Minggu berikutnya"
                    onClick={() => setStart(addDays(start, 7))}
                >
                    <ChevronRight className="size-4" aria-hidden />
                </button>
            </div>

            {query.data ? (
                query.data.length === 0 ? (
                    <EmptyState title="Belum ada shift minggu ini">
                        Tambahkan shift supaya keterlambatan dan lembur bisa
                        dihitung dari jadwal.
                    </EmptyState>
                ) : (
                    <div className="grid max-w-3xl gap-4">
                        {days.map((day) => {
                            const shifts = query.data.filter(
                                (s) => s.date === day,
                            );

                            return (
                                <section key={day}>
                                    <h2 className="mb-1 text-sm font-semibold">
                                        {longDay(day)}
                                    </h2>
                                    {shifts.length === 0 ? (
                                        <p className="text-sm">
                                            Tidak ada shift.
                                        </p>
                                    ) : (
                                        <ul className="border-base-300 rounded-box divide-base-300 divide-y border">
                                            {shifts.map((shift) => (
                                                <li
                                                    key={shift.id}
                                                    className="flex flex-wrap items-center justify-between gap-2 p-3"
                                                >
                                                    <span>
                                                        <span className="font-medium">
                                                            {shift.employee}
                                                        </span>{' '}
                                                        <span className="tabular-nums">
                                                            {shift.start_time}–
                                                            {shift.end_time}
                                                            {shift.ends_next_day &&
                                                                ' (esok hari)'}
                                                        </span>
                                                        {shift.note && (
                                                            <span className="block text-sm">
                                                                {shift.note}
                                                            </span>
                                                        )}
                                                    </span>
                                                    <span className="whitespace-nowrap">
                                                        <button
                                                            type="button"
                                                            className="btn btn-ghost btn-sm"
                                                            onClick={() =>
                                                                setEditing(
                                                                    shift,
                                                                )
                                                            }
                                                        >
                                                            Ubah
                                                        </button>
                                                        <button
                                                            type="button"
                                                            className="btn btn-ghost btn-sm text-error"
                                                            onClick={() =>
                                                                setDeleting(
                                                                    shift,
                                                                )
                                                            }
                                                        >
                                                            Hapus
                                                        </button>
                                                    </span>
                                                </li>
                                            ))}
                                        </ul>
                                    )}
                                </section>
                            );
                        })}
                    </div>
                )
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
                title={editing === 'new' ? 'Tambah shift' : 'Ubah shift'}
                onClose={() => setEditing(null)}
            >
                {editing && (
                    <ShiftForm
                        branchId={branchId}
                        shift={editing === 'new' ? null : editing}
                        defaultDate={start}
                        onDone={() => setEditing(null)}
                    />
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
