import { zodResolver } from '@hookform/resolvers/zod';
import { useQuery } from '@tanstack/react-query';
import { useForm } from 'react-hook-form';
import { useNavigate, useParams } from 'react-router';
import {
    Field,
    SelectField,
    TextAreaField,
    ToggleField,
} from '@/components/form/Field';
import { SubmitButton } from '@/components/form/SubmitButton';
import { PageHeader, Section } from '@/components/ui/PageHeader';
import { ErrorState, FormSkeleton } from '@/components/ui/States';
import { api } from '@/lib/api';
import { applyServerErrors } from '@/lib/forms';
import { useCan } from '@/lib/permissions';
import { type Paginated, queryString } from '@/lib/query';
import { toast } from '@/stores/toast';
import { type BranchDetail, useBranch, useSaveBranch } from './api';
import {
    type BranchValues,
    branchSchema,
    days,
    toForm,
    toPayload,
} from './schema';

export default function BranchFormPage() {
    const params = useParams();
    const id = params.id ? Number(params.id) : null;
    const query = useBranch(id);
    const can = useCan();
    const back = { to: '/branches', label: 'Cabang' };

    if (id !== null && !query.data) {
        return (
            <>
                <PageHeader title="Cabang" back={back} />
                {query.error ? (
                    <ErrorState
                        error={query.error}
                        onRetry={() => query.refetch()}
                    />
                ) : (
                    <FormSkeleton />
                )}
            </>
        );
    }

    if (id === null && !can('branches.create')) {
        return <ErrorState error={new Error('Anda tidak punya akses.')} />;
    }

    return (
        <>
            <PageHeader
                title={query.data?.data.name ?? 'Cabang baru'}
                back={back}
            />
            {/* Keyed so that switching branch starts a fresh form. */}
            <BranchForm key={id ?? 'new'} id={id} detail={query.data} />
        </>
    );
}

function BranchForm({
    id,
    detail,
}: {
    id: number | null;
    detail?: BranchDetail;
}) {
    const navigate = useNavigate();
    const save = useSaveBranch(id);
    const can = useCan();
    const editable = detail ? detail.can.update : true;
    const canChangeStatus = detail?.can.change_status ?? false;

    const staff = useQuery({
        queryKey: ['employees', { branch_id: id, per_page: 100 }],
        queryFn: () =>
            api<Paginated<{ id: number; name: string }>>(
                'GET',
                `/employees${queryString({ branch_id: id, per_page: 100 })}`,
            ),
        enabled: id !== null && can('employees.view'),
    });
    // The current manager stays selectable while the staff list loads.
    const manager = detail?.data.manager;
    const candidates = staff.data?.data ?? (manager ? [manager] : []);

    const {
        register,
        handleSubmit,
        setError,
        formState: { errors, isDirty },
        reset,
    } = useForm<BranchValues>({
        resolver: zodResolver(branchSchema),
        defaultValues: toForm(detail?.data),
    });

    const submit = handleSubmit((values) => {
        const payload: Record<string, unknown> = toPayload(values);

        if (!canChangeStatus) {
            delete payload.is_active;
        }

        save.mutate(payload, {
            onSuccess: ({ data }) => {
                toast.success('Cabang disimpan.');
                reset(toForm(data));

                if (id === null) {
                    navigate(`/branches/${data.id}`, { replace: true });
                }
            },
            onError: (error) => {
                applyServerErrors(error, setError);
                toast.error(error.message);
            },
        });
    });

    return (
        <form onSubmit={submit} noValidate>
            <fieldset disabled={!editable}>
                <Section title="Identitas">
                    <div className="grid gap-4 sm:grid-cols-[10rem_1fr]">
                        <Field
                            label="Kode"
                            hint="Dipakai di nomor struk."
                            error={errors.code?.message}
                            {...register('code')}
                        />
                        <Field
                            label="Nama cabang"
                            error={errors.name?.message}
                            {...register('name')}
                        />
                    </div>
                    <TextAreaField
                        label="Alamat"
                        error={errors.address?.message}
                        {...register('address')}
                    />
                    <Field
                        label="Telepon"
                        type="tel"
                        error={errors.phone?.message}
                        {...register('phone')}
                    />
                    {id !== null && (
                        <SelectField
                            label="Manajer cabang"
                            hint="Hanya karyawan yang ditugaskan ke cabang ini."
                            error={errors.manager_employee_id?.message}
                            // Re-mounted when the options arrive.
                            key={candidates.length}
                            {...register('manager_employee_id')}
                        >
                            <option value="">Belum ditentukan</option>
                            {candidates.map((person) => (
                                <option key={person.id} value={person.id}>
                                    {person.name}
                                </option>
                            ))}
                        </SelectField>
                    )}
                    <SelectField
                        label="Zona waktu"
                        error={errors.timezone?.message}
                        {...register('timezone')}
                    >
                        <option value="">Ikuti pengaturan bisnis</option>
                        <option value="Asia/Jakarta">WIB (Jakarta)</option>
                        <option value="Asia/Makassar">WITA (Makassar)</option>
                        <option value="Asia/Jayapura">WIT (Jayapura)</option>
                    </SelectField>
                    {canChangeStatus && (
                        <ToggleField
                            label="Cabang aktif"
                            hint="Cabang nonaktif tidak dipakai berjualan; riwayatnya tetap ada."
                            {...register('is_active')}
                        />
                    )}
                </Section>

                <Section title="Pajak dan pembayaran">
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field
                            label="Pajak (%)"
                            inputMode="decimal"
                            error={errors.tax_rate?.message}
                            {...register('tax_rate')}
                        />
                        <Field
                            label="Biaya layanan (%)"
                            inputMode="decimal"
                            error={errors.service_charge_rate?.message}
                            {...register('service_charge_rate')}
                        />
                    </div>
                    <ToggleField
                        label="Harga sudah termasuk pajak"
                        {...register('tax_inclusive')}
                    />
                    <ToggleField
                        label="Pajak juga dikenakan atas biaya layanan"
                        {...register('tax_on_service')}
                    />
                    <SelectField
                        label="Pembulatan tunai"
                        error={errors.cash_rounding?.message}
                        {...register('cash_rounding')}
                    >
                        <option value="0">Tanpa pembulatan</option>
                        {[50, 100, 500, 1000].map((step) => (
                            <option key={step} value={step}>
                                Ke Rp{step.toLocaleString('id-ID')} terdekat
                            </option>
                        ))}
                    </SelectField>
                </Section>

                <Section title="Aturan operasional">
                    <Field
                        label="Batas diskon kasir (%)"
                        inputMode="decimal"
                        hint="Dari total sebelum diskon. Manajer ke atas tidak dibatasi."
                        error={errors.cashier_discount_limit?.message}
                        {...register('cashier_discount_limit')}
                    />
                    <ToggleField
                        label="Izinkan bayar belakangan (open bill)"
                        hint="Pesanan dine-in bisa dikirim ke dapur sebelum dibayar."
                        {...register('allow_open_bill')}
                    />
                    <ToggleField
                        label="Izinkan stok minus"
                        hint="Jika mati, penjualan ditolak saat stok bahan tidak cukup."
                        {...register('allow_negative_stock')}
                    />
                </Section>

                <Section
                    title="Jam operasional"
                    description="Kosongkan hari libur."
                >
                    {days.map(([day, label]) => (
                        <div key={day}>
                            <div className="grid grid-cols-[5rem_1fr_1fr] items-center gap-2">
                                <span className="text-sm">{label}</span>
                                <input
                                    type="time"
                                    className="input w-full"
                                    aria-label={`${label}, jam buka`}
                                    {...register(`operating_hours.${day}.open`)}
                                />
                                <input
                                    type="time"
                                    className="input w-full"
                                    aria-label={`${label}, jam tutup`}
                                    {...register(
                                        `operating_hours.${day}.close`,
                                    )}
                                />
                            </div>
                            {errors.operating_hours?.[day]?.close && (
                                <p className="text-error mt-1 text-sm">
                                    {errors.operating_hours[day].close.message}
                                </p>
                            )}
                        </div>
                    ))}
                </Section>

                <Section title="Struk">
                    <TextAreaField
                        label="Teks atas"
                        error={errors.receipt_header?.message}
                        {...register('receipt_header')}
                    />
                    <TextAreaField
                        label="Teks bawah"
                        error={errors.receipt_footer?.message}
                        {...register('receipt_footer')}
                    />
                    <SelectField
                        label="Lebar kertas"
                        {...register('receipt_width')}
                    >
                        <option value="58">58 mm</option>
                        <option value="80">80 mm</option>
                    </SelectField>
                </Section>
            </fieldset>

            {editable && (
                <div className="border-base-300 bg-base-100 sticky bottom-0 flex justify-end gap-2 border-t py-3">
                    <SubmitButton
                        pending={save.isPending}
                        disabled={id !== null && !isDirty}
                    >
                        Simpan cabang
                    </SubmitButton>
                </div>
            )}
        </form>
    );
}
