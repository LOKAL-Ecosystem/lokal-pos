import { useState } from 'react';
import { DataTable } from '@/components/data/DataTable';
import { Field, SelectField } from '@/components/form/Field';
import { SubmitButton } from '@/components/form/SubmitButton';
import { Dialog } from '@/components/ui/Dialog';
import { PageHeader } from '@/components/ui/PageHeader';
import { EmptyState } from '@/components/ui/States';
import { ApiError } from '@/lib/api';
import { toast } from '@/stores/toast';
import {
    type Attendance,
    duration,
    useAttendance,
    useCorrectAttendance,
    useStaff,
} from './api';
import {
    addDays,
    BranchGate,
    isoDay,
    longDay,
    ScheduleTabs,
} from './ScheduleLayout';

export default function AttendancePage() {
    return (
        <BranchGate title="Rekap absensi">
            {(branch) => <Records branchId={branch.id} />}
        </BranchGate>
    );
}

function Records({ branchId }: { branchId: number }) {
    const today = isoDay(new Date());
    const [from, setFrom] = useState(addDays(today, -6));
    const [to, setTo] = useState(today);
    const [employee, setEmployee] = useState('');
    const staff = useStaff(branchId, true);
    const query = useAttendance(branchId, { from, to, employee_id: employee });
    const [correcting, setCorrecting] = useState<Attendance | null>(null);

    return (
        <>
            <PageHeader title="Rekap absensi" />
            <ScheduleTabs />
            <div className="mb-4 grid gap-3 sm:grid-cols-3">
                <Field
                    label="Dari"
                    type="date"
                    value={from}
                    max={to}
                    onChange={(e) => setFrom(e.target.value)}
                />
                <Field
                    label="Sampai"
                    type="date"
                    value={to}
                    min={from}
                    onChange={(e) => setTo(e.target.value)}
                />
                <SelectField
                    label="Karyawan"
                    value={employee}
                    onChange={(e) => setEmployee(e.target.value)}
                >
                    <option value="">Semua</option>
                    {staff.data?.map((s) => (
                        <option key={s.id} value={s.id}>
                            {s.name}
                        </option>
                    ))}
                </SelectField>
            </div>
            <DataTable
                rows={query.data}
                rowKey={(a) => a.id}
                error={query.error}
                onRetry={() => query.refetch()}
                empty={
                    <EmptyState title="Tidak ada absensi">
                        Belum ada yang absen pada rentang ini.
                    </EmptyState>
                }
                columns={[
                    {
                        header: 'Karyawan',
                        cell: (a) => (
                            <>
                                <span className="font-medium">
                                    {a.employee}
                                </span>
                                <span className="block text-sm">
                                    {longDay(a.date)}
                                </span>
                            </>
                        ),
                    },
                    {
                        header: 'Jam',
                        className: 'whitespace-nowrap tabular-nums',
                        cell: (a) => (
                            <>
                                {a.clock_in}–{a.clock_out ?? 'belum pulang'}
                                {a.corrected && (
                                    <span
                                        className="badge badge-soft badge-info ml-2"
                                        title={a.correction_reason ?? ''}
                                    >
                                        Dikoreksi
                                    </span>
                                )}
                            </>
                        ),
                    },
                    {
                        header: 'Durasi',
                        className: 'hidden sm:table-cell whitespace-nowrap',
                        cell: (a) =>
                            a.worked_minutes === null
                                ? '-'
                                : duration(a.worked_minutes),
                    },
                    {
                        header: 'Terlambat / lembur',
                        className: 'hidden md:table-cell whitespace-nowrap',
                        cell: (a) =>
                            [
                                a.late_minutes > 0 &&
                                    `terlambat ${duration(a.late_minutes)}`,
                                a.overtime_minutes > 0 &&
                                    `lembur ${duration(a.overtime_minutes)}`,
                            ]
                                .filter(Boolean)
                                .join(', ') || '-',
                    },
                    {
                        header: 'Aksi',
                        className: 'text-right',
                        cell: (a) => (
                            <button
                                type="button"
                                className="btn btn-ghost btn-sm"
                                onClick={() => setCorrecting(a)}
                            >
                                Koreksi
                            </button>
                        ),
                    },
                ]}
            />
            <Dialog
                open={correcting !== null}
                title="Koreksi absensi"
                onClose={() => setCorrecting(null)}
            >
                {correcting && (
                    <CorrectionForm
                        branchId={branchId}
                        attendance={correcting}
                        onDone={() => setCorrecting(null)}
                    />
                )}
            </Dialog>
        </>
    );
}

const field = { clock_in: 'in', clock_out: 'out' } as const;

function CorrectionForm({
    branchId,
    attendance,
    onDone,
}: {
    branchId: number;
    attendance: Attendance;
    onDone: () => void;
}) {
    const save = useCorrectAttendance(branchId);
    const [clockIn, setClockIn] = useState(attendance.clock_in_local);
    const [clockOut, setClockOut] = useState(attendance.clock_out_local ?? '');
    const [reason, setReason] = useState('');
    const [errors, setErrors] = useState<Record<string, string>>({});

    const submit = () => {
        if (reason.trim() === '') {
            setErrors({ reason: 'Alasan koreksi wajib diisi.' });

            return;
        }

        save.mutate(
            {
                id: attendance.id,
                body: {
                    clock_in: clockIn,
                    clock_out: clockOut || null,
                    reason: reason.trim(),
                },
            },
            {
                onSuccess: () => {
                    toast.success('Absensi dikoreksi.');
                    onDone();
                },
                onError: (error) => {
                    if (error instanceof ApiError) {
                        setErrors(
                            Object.fromEntries(
                                Object.entries(error.errors).map(([k, v]) => [
                                    field[k as keyof typeof field] ?? k,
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
            <p className="text-sm">
                {attendance.employee}, {longDay(attendance.date)}. Catatan asli
                tetap tersimpan.
            </p>
            <Field
                label="Jam masuk"
                type="datetime-local"
                error={errors.in}
                value={clockIn}
                onChange={(e) => setClockIn(e.target.value)}
            />
            <Field
                label="Jam pulang"
                type="datetime-local"
                hint="Kosongkan kalau masih bekerja."
                error={errors.out}
                value={clockOut}
                onChange={(e) => setClockOut(e.target.value)}
            />
            <Field
                label="Alasan koreksi"
                maxLength={255}
                error={errors.reason}
                value={reason}
                onChange={(e) => setReason(e.target.value)}
            />
            <SubmitButton pending={save.isPending}>Simpan koreksi</SubmitButton>
        </form>
    );
}
