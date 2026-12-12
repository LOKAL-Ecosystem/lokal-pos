import { LogIn, LogOut } from 'lucide-react';
import { PageHeader } from '@/components/ui/PageHeader';
import { EmptyState, ErrorState, FormSkeleton } from '@/components/ui/States';
import { ApiError } from '@/lib/api';
import { toast } from '@/stores/toast';
import { duration, useAttendance, useClock, useMyAttendance } from './api';
import {
    addDays,
    BranchGate,
    isoDay,
    longDay,
    ScheduleTabs,
} from './ScheduleLayout';

export default function ClockPage() {
    return (
        <BranchGate title="Jadwal dan absensi">
            {(branch) => <Clock branchId={branch.id} />}
        </BranchGate>
    );
}

function Clock({ branchId }: { branchId: number }) {
    const mine = useMyAttendance(branchId);
    const clock = useClock(branchId);
    const today = isoDay(new Date());
    const recent = useAttendance(branchId, {
        from: addDays(today, -6),
        to: today,
        employee_id: '',
    });

    return (
        <>
            <PageHeader title="Jadwal dan absensi" />
            <ScheduleTabs />
            {mine.data ? (
                <div className="grid max-w-3xl gap-6">
                    <section className="border-base-300 rounded-box border p-5">
                        {mine.data.open ? (
                            <>
                                <p className="text-sm">
                                    {mine.data.open.here
                                        ? 'Anda sedang bekerja'
                                        : 'Anda masih absen masuk di cabang lain'}
                                </p>
                                <p className="mt-1 text-2xl font-semibold tabular-nums">
                                    Masuk {mine.data.open.clock_in}
                                </p>
                                {mine.data.open.late_minutes > 0 && (
                                    <p className="text-sm">
                                        Terlambat{' '}
                                        {duration(mine.data.open.late_minutes)}
                                    </p>
                                )}
                                {mine.data.open.here && (
                                    <button
                                        type="button"
                                        className="btn btn-primary mt-4"
                                        disabled={clock.isPending}
                                        onClick={() =>
                                            clock.mutate('clock-out', {
                                                onSuccess: () =>
                                                    toast.success(
                                                        'Absen pulang tercatat.',
                                                    ),
                                            })
                                        }
                                    >
                                        <LogOut
                                            className="size-4"
                                            aria-hidden
                                        />
                                        Absen pulang
                                    </button>
                                )}
                            </>
                        ) : (
                            <>
                                <p className="text-sm">
                                    Anda belum absen masuk
                                </p>
                                <button
                                    type="button"
                                    className="btn btn-primary mt-3"
                                    disabled={clock.isPending}
                                    onClick={() =>
                                        clock.mutate('clock-in', {
                                            onSuccess: () =>
                                                toast.success(
                                                    'Absen masuk tercatat.',
                                                ),
                                        })
                                    }
                                >
                                    <LogIn className="size-4" aria-hidden />
                                    Absen masuk
                                </button>
                            </>
                        )}
                    </section>

                    <section>
                        <h2 className="mb-2 font-semibold">Shift Anda</h2>
                        {mine.data.shifts.length === 0 ? (
                            <p className="text-sm">
                                Belum ada shift untuk 7 hari ke depan.
                            </p>
                        ) : (
                            <ul className="flex flex-col gap-1 text-sm">
                                {mine.data.shifts.map((shift) => (
                                    <li key={shift.id}>
                                        {longDay(shift.date)} ·{' '}
                                        <span className="tabular-nums">
                                            {shift.start_time}–{shift.end_time}
                                        </span>
                                        {shift.note && ` · ${shift.note}`}
                                    </li>
                                ))}
                            </ul>
                        )}
                    </section>

                    <section>
                        <h2 className="mb-2 font-semibold">
                            Absensi 7 hari terakhir
                        </h2>
                        {recent.data && recent.data.length === 0 ? (
                            <p className="text-sm">Belum ada absensi.</p>
                        ) : (
                            <ul className="flex flex-col gap-1 text-sm">
                                {recent.data?.map((a) => (
                                    <li key={a.id} className="tabular-nums">
                                        {longDay(a.date)} · {a.clock_in}–
                                        {a.clock_out ?? 'belum pulang'}
                                        {a.worked_minutes !== null &&
                                            ` (${duration(a.worked_minutes)})`}
                                        {a.late_minutes > 0 &&
                                            ` · terlambat ${duration(a.late_minutes)}`}
                                        {a.overtime_minutes > 0 &&
                                            ` · lembur ${duration(a.overtime_minutes)}`}
                                    </li>
                                ))}
                            </ul>
                        )}
                    </section>
                </div>
            ) : mine.error ? (
                mine.error instanceof ApiError && mine.error.status === 403 ? (
                    <EmptyState title="Akun ini tidak punya absensi">
                        Absen untuk karyawan yang terdaftar di cabang ini.
                        Pemilik yang bukan karyawan tidak absen.
                    </EmptyState>
                ) : (
                    <ErrorState
                        error={mine.error}
                        onRetry={() => mine.refetch()}
                    />
                )
            ) : (
                <FormSkeleton />
            )}
        </>
    );
}
