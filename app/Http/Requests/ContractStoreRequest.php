<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

class ContractStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        // Get contract ID from route if exists (for update)
        $contractId = $this->route('id');
        
        return [
            'contract_status' => 'required|in:renewal,new',
            'contract_type_id' => 'required|exists:contract_types,id',
            'number' => [
                'nullable',
                'max:100',
                Rule::unique('contracts', 'number')
                    ->where('company_id', auth()->user()->company_id)
                    ->ignore($contractId),
            ],
            'cover_note_number' => 'nullable|max:150',
            'policy_number' => 'nullable|max:150',
            'policy_fee' => 'nullable|numeric',
            'contact_id' => 'required|exists:contacts,id',
            'billing_address_id' => 'nullable|exists:billing_addresses,id',
            'period_start' => 'required|date',
            'period_end' => [
                Rule::requiredIf(function () {
                    $contractTypeId = $this->input('contract_type_id');
                    if (!$contractTypeId) return true; // required if not selected
                    $contractType = \App\Models\ContractType::find($contractTypeId);
                    return !in_array($contractType->name ?? '', ['MARINE CARGO EXPORT INSURANCE', 'MARINE CARGO IMPORT INSURANCE', 'IN LAND TRANSIT INSURANCE']);
                }),
                'nullable',
                'date',
            ],
            'currency_code' => 'required|exists:currencies,code',
            'exchange_rate' => 'nullable|numeric',
            'coverage_amount' => 'required|numeric',
            // 'gross_premium' => 'required|numeric',
            // 'discount' => 'required|numeric',
            // 'discount_amount' => 'required|numeric',
            'stamp_fee' => 'required|numeric',
            // 'amount' => 'required|numeric',
            'memo' => 'nullable',
            'installment_count' => 'required|integer|min:1',
            'details' => 'required|array',
            'details.*.insurance_id' => 'required|exists:contacts,id',
            'details.*.description' => 'nullable',
            'details.*.percentage' => 'required|numeric',
            'details.*.brokerage_fee' => 'required|numeric',
            'details.*.eng_fee' => 'required|numeric',
            'covered_item' => 'nullable|numeric',
            'endorsements' => 'nullable|array',
            'endorsements.*.contract_reference_id' => 'nullable|exists:contracts,id',
            'endorsements.*.endorsement_number' => 'nullable|string|max:100',
        ];
    }

    protected function prepareForValidation(): void
    {
        $installmentCount = $this->input('installment_count');

        if (is_numeric($installmentCount) && (float) $installmentCount === 0.0) {
            $this->merge(['installment_count' => 1]);
        }
    }

    // messages
    public function messages(): array
    {
        return [
            'contract_status.required' => 'Contract status is required',
            'contract_status.in' => 'Contract status is invalid',
            'contract_type_id.required' => 'Contract type is required',
            'contract_type_id.exists' => 'Contract type is invalid',
            'number.max' => 'Number must not be greater than 100 characters',
            'number.unique' => 'Number already exists',
            'cover_note_number.max' => 'Cover note number must not be greater than 150 characters',
            'policy_number.max' => 'Policy number must not be greater than 150 characters',
            'contact_id.required' => 'Contact is required',
            'contact_id.exists' => 'Contact is invalid',
            'period_start.required' => 'Period start is required',
            'period_start.date' => 'Period start must be a date',
            'period_end.required' => 'Period end is required',
            'period_end.date' => 'Period end must be a date',
            'currency_code.required' => 'Currency code is required',
            'currency_code.exists' => 'Currency code is invalid',
            'exchange_rate.numeric' => 'Exchange rate must be a number',
            'coverage_amount.required' => 'Total Sum Insured (TSI) is required',
            'coverage_amount.numeric' => 'Total Sum Insured (TSI) must be a number',
            'gross_premium.required' => 'Gross premium is required',
            'gross_premium.numeric' => 'Gross premium must be a number',
            'discount.required' => 'Discount is required',
            'discount.numeric' => 'Discount must be a number',
            'discount_amount.required' => 'Discount amount is required',
            'discount_amount.numeric' => 'Discount amount must be a number',
            'stamp_fee.required' => 'Stamp fee is required',
            'stamp_fee.numeric' => 'Stamp fee must be a number',
            'amount.required' => 'Amount is required',
            'amount.numeric' => 'Amount must be a number',
            'memo.max' => 'Memo must not be greater than 255 characters',
            'installment_count.required' => 'Installment count is required',
            'installment_count.integer' => 'Installment count must be a whole number',
            'installment_count.min' => 'Installment count must be at least 1',
            'details.required' => 'Details is required',
            'details.array' => 'Details must be an array',
            'details.*.insurance_id.required' => 'Insurance is required',
            'details.*.insurance_id.exists' => 'Insurance is invalid',
            'details.*.description.required' => 'Description is required',
            'details.*.percentage.required' => 'Percentage is required',
            'details.*.percentage.numeric' => 'Percentage must be a number',
            'details.*.brokerage_fee.required' => 'Brokerage fee is required',
            'details.*.brokerage_fee.numeric' => 'Brokerage fee must be a number',
            'details.*.eng_fee.required' => 'Eng fee is required',
            'details.*.eng_fee.numeric' => 'Eng fee must be a number',
        ];
    }

    // withValidator details percentage must be 100
    public function withValidator(Validator $validator)
    {
        $validator->after(function ($validator) {
            $coverNoteNumber = trim((string) $this->input('cover_note_number', ''));
            $policyNumber = trim((string) $this->input('policy_number', ''));

            $isCoverNoteFilled = $coverNoteNumber !== '';
            $isPolicyFilled = $policyNumber !== '';

            if (!$isCoverNoteFilled && !$isPolicyFilled) {
                $validator->errors()->add('cover_note_number', 'Nomor Cover Note atau Nomor Polis wajib diisi salah satu.');
            }

            $totalPercentage = collect($this->input('details'))->sum('percentage');

            if ($totalPercentage != 100) {
                $validator->errors()->add('details', 'Total percentage must be 100');
            }
        });
    }

    protected function failedValidation(Validator $validator)
    {
        throw new HttpResponseException(response([
            'errors' => $validator->errors()
        ], 400));
    }
}
