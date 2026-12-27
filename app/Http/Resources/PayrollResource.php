<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PayrollResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'month' => (int) $this->month,
            'year' => (int) $this->year,
            'basic_salary' => $this->formatAmount($this->basic_salary),
            'total_allowance' => $this->formatAmount($this->total_allowance),
            'total_deduction' => $this->formatAmount($this->total_deduction),
            'gross_salary' => $this->formatAmount($this->gross_salary),
            'net_salary' => $this->formatAmount($this->net_salary),
            'status' => $this->status,
            'payment_date' => $this->payment_date?->toDateString(),
            'employee' => $this->whenLoaded('employee', fn () => [
                'name' => $this->employee?->name,
                'employee_code' => $this->employee?->employee_code,
                'department' => $this->employee?->department?->department_name,
                'designation' => $this->employee?->designation?->designation_name,
                'joining_date' => $this->employee?->joining_date?->toDateString(),
            ]),
            'details' => $this->whenLoaded(
                'details',
                fn () => $this->details->map(fn ($detail) => [
                    'type' => $detail->type,
                    'title' => $detail->title,
                    'amount' => $this->formatAmount($detail->amount),
                ])->values()
            ),
        ];
    }

    private function formatAmount(mixed $amount): string
    {
        return number_format((float) $amount, 2, '.', '');
    }
}
