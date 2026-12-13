<?php

namespace App\Http\Requests\Api\V1\Reports;

use App\Http\Requests\Api\V1\Cashbooks\Concerns\EntryFilterRules;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** The report type, the optional book, the §7.3 filter DSL (as top-level keys), and the PDF layout options. */
class ReportRequest extends FormRequest
{
    use EntryFilterRules;

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return $this->filterRules() + [
            'type' => ['required', Rule::in(config('reports.types'))],
            'format' => ['sometimes', Rule::in(['pdf', 'xlsx', 'csv'])],
            'book_id' => ['sometimes', 'nullable', 'string', 'max:40'],
            'columns' => ['sometimes', 'array'],
            'columns.*' => [Rule::in(['remarks', 'contact', 'category', 'mode', 'entered_by', 'balance'])],
            'pdf_settings' => ['sometimes', 'array'],
            'pdf_settings.paper' => ['sometimes', Rule::in(['a4', 'letter'])],
            'pdf_settings.orientation' => ['sometimes', Rule::in(['portrait', 'landscape'])],
            'pdf_settings.header_text' => ['sometimes', 'nullable', 'string', 'max:200'],
            'pdf_settings.footer_text' => ['sometimes', 'nullable', 'string', 'max:200'],
        ];
    }
}
