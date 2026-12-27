<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LeaveResource extends JsonResource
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
            'leave_type' => $this->leave_type,
            'leave_type_label' => $this->leave_type_label,
            'leave_year' => $this->leave_year,
            'yearly_limit_days' => $this->yearly_limit_days,
            'start_date' => $this->start_date?->toDateString(),
            'end_date' => $this->end_date?->toDateString(),
            'total_days' => $this->total_days,
            'reason' => $this->reason,
            'status' => $this->status,
            'status_label' => $this->status_label,
            'approver_name' => $this->whenLoaded(
                'approver',
                fn () => $this->approver?->name
            ),
            'decision_note' => $this->decision_note,
            'remaining_balance' => $this->remaining_balance,
            'application_date' => $this->created_at?->toDateString(),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
