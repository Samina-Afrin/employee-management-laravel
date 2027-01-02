<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LoanResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'employee' => $this->whenLoaded('employee', fn () => [
                'id' => $this->employee->id,
                'name' => $this->employee->name,
                'employee_code' => $this->employee->employee_code,
            ]),
            'employee_id' => $this->employee_id,
            'loan_type' => $this->loan_type,
            'loan_type_label' => $this->loan_type_label,
            'amount' => $this->amount,
            'loan_date' => $this->loan_date?->toDateString(),
            'purpose' => $this->purpose,
            'lender_name' => $this->lender_name,
            'total_installments' => $this->total_installments,
            'emi_amount' => $this->emi_amount,
            'month' => $this->month,
            'year' => $this->year,
            'status' => $this->status,
            'status_label' => $this->status_label,
            'remarks' => $this->remarks,
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
