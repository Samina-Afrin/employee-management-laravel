<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

class EmployeeProfileResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'employee_id' => $this->id,
            'employee_code' => $this->employee_code,
            'name' => $this->name,
            'photo' => $this->photo
                ? Storage::disk('public')->url($this->photo)
                : null,
            'email' => $this->user?->email,
            'phone' => $this->phone,
            'father_name' => $this->father_name,
            'mother_name' => $this->mother_name,
            'date_of_birth' => $this->date_of_birth?->toDateString(),
            'gender' => $this->gender,
            'marital_status' => $this->marital_status,
            'blood_group' => $this->blood_group,
            'joining_date' => $this->joining_date?->toDateString(),
            'address' => $this->address,
            'present_address' => $this->present_address,
            'permanent_address' => $this->permanent_address,
            'department' => $this->department?->department_name,
            'designation' => $this->designation?->designation_name,
            'employment_status' => $this->status,
        ];
    }
}
