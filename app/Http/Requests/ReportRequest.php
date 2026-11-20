<?php

namespace App\Http\Requests;

use App\Support\ReportPeriod;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Validates the report period for the PDF endpoint. */
class ReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'mode' => ['required', Rule::in(ReportPeriod::MODES)],
            'date' => ['required_if:mode,daily', 'nullable', 'date_format:Y-m-d'],
            'month' => ['required_if:mode,monthly', 'nullable', 'date_format:Y-m'],
            'from' => ['required_if:mode,custom', 'nullable', 'date_format:Y-m-d'],
            'to' => ['required_if:mode,custom', 'nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ];
    }

    public function period(): ReportPeriod
    {
        return ReportPeriod::fromInput($this->input('mode'), $this->input('date'), $this->input('month'), $this->input('from'), $this->input('to'));
    }
}
