<?php

namespace App\Http\Resources;

use App\Models\Training;
use Illuminate\Http\Resources\Json\JsonResource;

class TrainingResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'employee' => $this->whenLoaded('employee', fn () => [
                'id' => $this->employee->id,
                'name' => $this->employee->name,
                'employee_code' => $this->employee->employee_code,
            ]),
            'employee_id' => $this->employee_id,
            'training_title' => $this->training_title,
            'training_type' => $this->training_type,
            'institute_name' => $this->institute_name,
            'country' => $this->country,
            'start_date' => $this->start_date?->toDateString(),
            'end_date' => $this->end_date?->toDateString(),
            'duration_hours' => $this->duration_hours,
            'cost' => $this->cost,
            'status' => $this->status,
            'status_label' => $this->statusLabel(),
            'remarks' => $this->remarks,
            'created_at' => $this->created_at?->toISOString(),
        ];
    }

    private function statusLabel(): string
    {
        return Training::statusLabels()[(int) $this->status] ?? 'Unknown';
    }
}
