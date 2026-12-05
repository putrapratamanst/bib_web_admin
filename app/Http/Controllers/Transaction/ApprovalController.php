<?php

namespace App\Http\Controllers\Transaction;

use App\Http\Controllers\Controller;
use App\Models\Contract;
use App\Models\ContractType;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ApprovalController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'approval_status' => ['nullable', Rule::in(['pending', 'approved', 'rejected'])],
        ]);
        $contractTypes = ContractType::orderBy('name')->get();
        $contracts = Contract::with([
            'contractType',
            'contact',
            'debitNotes.debitNoteBillings',
            'creditNotes',
        ])
            ->when($filters['approval_status'] ?? null, function ($query, $status) {
                if ($status === 'approved') {
                    $query->where('approval_status', 'approved')
                        ->whereDoesntHave('debitNotes', function ($query) {
                            $query->where('approval_status', '!=', 'approved')
                                ->orWhereHas('debitNoteBillings', function ($query) {
                                    $query->where('status', '!=', 'approved');
                                });
                        })
                        ->whereDoesntHave('creditNotes', function ($query) {
                            $query->where('approval_status', '!=', 'approved');
                        });

                    return;
                }

                $query->where(function ($query) use ($status) {
                    $query->where('approval_status', $status)
                        ->orWhereHas('debitNotes', function ($query) use ($status) {
                            $query->where('approval_status', $status)
                                ->orWhereHas('debitNoteBillings', function ($query) use ($status) {
                                    $query->where('status', $status);
                                });
                        })
                        ->orWhereHas('creditNotes', function ($query) use ($status) {
                            $query->where('approval_status', $status);
                        });
                });
            })
            ->when($request->filled('contract_type_id'), function ($query) use ($request) {
                $query->where('contract_type_id', $request->input('contract_type_id'));
            })
            ->latest()
            ->paginate(10)
            ->withQueryString();

        return view('approval.index', compact('contracts', 'contractTypes'));
    }

    public function show(Contract $contract)
    {
        $contract->load([
            'contractType',
            'contact',
            'billingAddress',
            'details.insurance',
            'endorsements.contractReference.contact',
            'debitNotes.debitNoteBillings',
            'creditNotes.debitNote',
            'creditNotes.billing',
        ]);

        return view('approval.show', compact('contract'));
    }
}
