<?php

namespace App\Http\Requests\Admin;

use App\Enums\DisputeResolutionAction;
use App\Models\Dispute;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ResolveDisputeRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Dispute $dispute */
        $dispute = $this->route('dispute');

        return $this->user()->can('review', $dispute);
    }

    public function rules(): array
    {
        /** @var Dispute $dispute */
        $dispute = $this->route('dispute');
        $partyIds = [
            $dispute->booking->customer_id,
            $dispute->booking->providerProfile->user_id,
        ];

        return [
            'resolution_action' => ['required', Rule::enum(DisputeResolutionAction::class)],
            'resolution_reason' => ['required', 'string', 'min:10', 'max:1000'],
            'refund_amount' => [
                'nullable',
                'required_if:resolution_action,' . DisputeResolutionAction::PartialRefund->value,
                'numeric',
                'min:1',
            ],
            'target_user_id' => [
                'nullable',
                'integer',
                Rule::in($partyIds),
            ],
            'suspension_days' => [
                'nullable',
                'required_if:resolution_action,' . DisputeResolutionAction::Suspension->value,
                'integer',
                'min:1',
                'max:365',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'resolution_reason.min' => 'Give a clear decision note (at least 10 characters) for both parties.',
            'refund_amount.required_if' => 'Enter the partial refund amount in BDT.',
            'suspension_days.required_if' => 'Enter how many days the account should be suspended.',
        ];
    }
}
