<?php

namespace App\Http\Requests\Api\V1;

use App\Domain\Identity\Enums\Permission;
use App\Domain\Identity\Models\Branch;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class AttendanceCorrectionRequest extends FormRequest
{
    private const FORMAT = 'Y-m-d\TH:i';

    public function authorize(): bool
    {
        return (bool) $this->user()?->can(Permission::ShiftsManage->value);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'clock_in' => ['required', 'date_format:'.self::FORMAT],
            'clock_out' => ['nullable', 'date_format:'.self::FORMAT],
            'reason' => ['required', 'string', 'max:255'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['clock_in' => 'jam masuk', 'clock_out' => 'jam pulang', 'reason' => 'alasan'];
    }

    /** @return list<callable> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty() || ! $this->filled('clock_out')) {
                return;
            }

            $in = CarbonImmutable::createFromFormat(self::FORMAT, (string) $this->input('clock_in'));
            $out = CarbonImmutable::createFromFormat(self::FORMAT, (string) $this->input('clock_out'));

            if ($in === null || $out === null || $out->lessThanOrEqualTo($in)) {
                $validator->errors()->add('clock_out', 'Jam pulang harus setelah jam masuk.');
            } elseif ($in->diffInHours($out) > 24) {
                $validator->errors()->add('clock_out', 'Satu absensi tidak bisa lebih dari 24 jam.');
            }
        }];
    }

    /**
     * Times typed in the branch's wall clock, as UTC instants.
     *
     * @return array{CarbonImmutable, CarbonImmutable|null}
     */
    public function moments(Branch $branch): array
    {
        $zone = $branch->zone();
        $in = CarbonImmutable::createFromFormat(self::FORMAT, (string) $this->input('clock_in'), $zone);
        $out = $this->filled('clock_out') ? CarbonImmutable::createFromFormat(self::FORMAT, (string) $this->input('clock_out'), $zone) : null;

        return [$in->utc(), $out?->utc()];
    }
}
