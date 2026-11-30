<?php

namespace App\Http\Controllers\Transaction;

use App\Http\Controllers\Controller;
use App\Models\CashBank;
use App\Models\CashBankDetail;
use App\Models\Cashout;
use App\Models\DebitNoteBilling;
use App\Models\PaymentAllocation;
use App\Models\CreditNote;
use App\Models\ChartOfAccount;
use App\Models\Scopes\CompanyScope;
use Illuminate\Http\Request;

class PaymentAllocationController extends Controller
{
    public function index()
    {
        return view('transaction.paymentallocation.index');
    }

    public function create($cashBankId = null)
    {
        $currentDate = date('d-m-Y');
        $cashBank = CashBankDetail::with(['cashBank', 'debitNote' => function($query) {
            $query->with('creditNotes'); // Load credit notes related to debit note
        }])->where('cash_bank_id', $cashBankId)->get();
        $dataCashBank = CashBank::find($cashBankId);
        return view('transaction.paymentallocation.create', [
            'currentDate' => $currentDate,
            'cashBank' => $cashBank,
            'dataCashBank' => $dataCashBank
        ]);
    }

    public function show($id)
    {
        $cashBank = CashBank::with('contact')->where('id', $id)->first();
        
        // Check if type is 'receive' or 'pay'
        if ($cashBank->type === 'receive') {
            // Luminous receivables belong to BIB as the billed contact, but are linked to an insurer through their source cashout.
            $debitNoteBillings = DebitNoteBilling::where(function ($query) use ($cashBank) {
                $query->whereHas('debitNote', function ($query) use ($cashBank) {
                    $query->where('contact_id', $cashBank->contact_id);
                })->orWhereHas('debitNote.sourceCashout', function ($query) use ($cashBank) {
                    $query->withoutGlobalScope(CompanyScope::class)
                        ->where('insurance_id', $cashBank->contact_id);
                });
            })
            ->where('status', '!=', 'pending')
            ->with(['debitNote.contract', 'debitNote' => function($query) {
                $query->select('id', 'number', 'currency_code', 'contact_id', 'contract_id');
            }])
            ->select([
                'id',
                'debit_note_id',
                'billing_number',
                'date',
                'due_date',
                'amount',
                'status'
            ])
            ->orderBy('date', 'desc')
            ->get()
            ->map(function($billing) use ($cashBank){
                $billingAllocations = PaymentAllocation::where('debit_note_billing_id', $billing->id)
                    ->get()
                    ->groupBy('cash_bank_id')
                    ->map(fn ($allocations) => $allocations->sortByDesc('created_at')->first());

                // A billing is allocated once per cash bank; ignore legacy duplicate rows.
                $total_allocated = $billingAllocations->sum('allocation');
                $allocated_on_this_cashbank = $billingAllocations->get($cashBank->id)?->allocation ?? 0;

                // Calculate total credit note amount applied to this billing (reduce outstanding)
                $credit_note = CreditNote::where('billing_id', $billing->id);
                $credit_note_amount = $credit_note->sum('amount');

                // Net amount after credit notes
                $net_amount = floatval($billing->amount) - floatval($credit_note_amount);

                // Expose both amounts to the view: total allocated and allocated for this cash bank
                $billing->total_allocated = $total_allocated;
                $billing->allocated_amount = $allocated_on_this_cashbank;

                // Expose credit note and net amount to the view for clarity
                $billing->credit_note_amount = $credit_note_amount;
                $billing->amount = $net_amount;

                // Remaining amount is net amount minus total allocations (across all cash banks)
                // Clamp to 0 to avoid negative values from rounding or over-allocation
                $billing->remaining_amount = max(0, round($net_amount - $total_allocated, 2));
                return $billing;
            })
            // Only include billings that still have remaining amount (i.e., not fully allocated)
            // ->filter(function($billing) {
            //     return ($billing->remaining_amount ?? 0) > 0;
            // })
            ->values();

            return view('transaction.paymentallocation.show', [
                'cashBank' => $cashBank,
                'debitNoteBillings' => $debitNoteBillings,
                'cashouts' => collect([])
            ]);
        } else {
            // Type is 'pay' - get cashouts (hutang asuransi) of the insurance linked to this cash bank
            $cashouts = Cashout::with(['insurance', 'debitNote', 'debitNoteBilling'])
                ->where('insurance_id', $cashBank->contact_id)
                ->where(function ($query) use ($cashBank) {
                    $query->where('status', 'pending')
                        ->orWhere(function ($query) use ($cashBank) {
                        $query->whereIn('status', ['paid', 'cancelled'])
                                ->whereIn('id', PaymentAllocation::query()
                                    ->select('cashout_id')
                                    ->where('cash_bank_id', $cashBank->id)
                                    ->whereIn('status', ['posted', 'cancelled'])
                                    ->whereNotNull('cashout_id'));
                        });
                })
                ->orderBy('date', 'desc')
                ->get()
                ->map(function($cashout) use ($cashBank) {
                    // Calculate allocated amount for this cashout across ALL cash banks
                    $total_allocated = PaymentAllocation::where('cashout_id', $cashout->id)
                        ->sum('allocation');
                    // Calculate allocated amount from this cash bank specifically
                    $allocated_on_this_cashbank = PaymentAllocation::where('cashout_id', $cashout->id)
                        ->where('cash_bank_id', $cashBank->id)
                        ->sum('allocation');

                    $cashout->total_allocated = $total_allocated;
                    $cashout->allocated_amount = $allocated_on_this_cashbank;
                    $cashout->remaining_amount = max(0, round($cashout->amount - $total_allocated, 2));

                    return $cashout;
                })
                // Only include cashouts that still have remaining amount
                // ->filter(function($cashout) {
                //     return ($cashout->remaining_amount ?? 0) > 0;
                // })
                ->values();

            return view('transaction.paymentallocation.show', [
                'cashBank' => $cashBank,
                'debitNoteBillings' => collect([]),
                'cashouts' => $cashouts
            ]);
        }
    }

    public function post(Request $request, $id)
    {
        $paymentAllocation = PaymentAllocation::find($id);
        if (!$paymentAllocation) {
            return redirect()->back()->with('error', 'Payment Allocation not found.');
        }

        if ($paymentAllocation->status === 'posted') {
            return redirect()->back()->with('error', 'Payment Allocation is already posted.');
        }
        $contracts = $paymentAllocation->debitNote->contract->details;
        foreach ($contracts as $contract) {
            Cashout::create([
                'debit_note_id' => $paymentAllocation->debit_note_id,
                'insurance_id' => $contract->insurance_id,
                'number' => $this->generateCashoutNumber(),
                'date' => $paymentAllocation->debitNote->date,
                'due_date' => $paymentAllocation->debitNote->due_date,
                'currency_code' => $paymentAllocation->debitNote->currency_code,
                'exchange_rate' => $paymentAllocation->debitNote->exchange_rate,
                'amount' => $paymentAllocation->allocation * $contract->percentage / 100,
                'description' => 'Cashout for Payment Allocation ID: ' . $paymentAllocation->id,
                'status' => 'paid',
                'created_by' => 1, // TODO: Replace with proper auth user ID when authentication is implemented

            ]);
        }
        // Update the status to 'posted'
        $paymentAllocation->status = 'posted';
        $paymentAllocation->save();

        return redirect()->back()->with('success', 'Payment Allocation has been posted successfully.');
    }
    private function generateCashoutNumber(): string
    {
        $prefix = 'CSH';
        $date = now()->format('Ym');
        $sequence = Cashout::whereRaw('DATE_FORMAT(created_at, "%Y%m") = ?', [$date])->count() + 1;

        return "{$prefix}-{$date}-" . str_pad($sequence, 6, '0', STR_PAD_LEFT);
    }

    /**
     * Print Jurnal Penerimaan (for receive type cash bank)
     */
    public function print($id)
    {
        $cashBank = CashBank::with(['contact', 'chartOfAccount', 'contraAccount'])->findOrFail($id);
        $debitAccount = $cashBank->chartOfAccount;
        $creditAccount = ChartOfAccount::where('code', '1200')->first();
        
        // Get allocations for this cash bank with billing details
        $allocations = PaymentAllocation::where('cash_bank_id', $id)
            ->whereNotNull('debit_note_billing_id')
            ->where('status', 'posted')
            ->with(['debitNoteBilling.debitNote.contract'])
            ->get();

        // A billing should have one allocation per cash bank; use the latest record if duplicates exist.
        $displayAllocations = $allocations->groupBy('debit_note_billing_id')->map(
            fn ($billingAllocations) => $billingAllocations->sortByDesc('created_at')->first()
        )->values();

        // Keep journal totals consistent with the de-duplicated billing details.
        $allocations = $displayAllocations;
        
        // Build description based on allocations
        $description = $this->buildAllocationDescription($cashBank, $displayAllocations);
        $allocationDetails = $displayAllocations->map(function ($allocation) {
            $billing = $allocation->debitNoteBilling;
            $debitNote = $billing?->debitNote;

            return [
                'policy_number' => $debitNote?->contract?->policy_number ?? '-',
                'debit_note_number' => $debitNote?->number ?? '-',
                'billing_number' => $billing?->billing_number ?? '-',
                'installment' => preg_match('/-INST(\d+)/i', $billing?->billing_number ?? '', $matches)
                    ? $matches[1]
                    : '-',
                'allocation' => number_format((float) $allocation->allocation, 2, ',', '.'),
            ];
        });
        
        return view('transaction.paymentallocation.print', [
            'cashBank' => $cashBank,
            'debitAccount' => $debitAccount,
            'creditAccount' => $creditAccount,
            'allocations' => $allocations,
            'allocationDescription' => $description,
            'allocationDetails' => $allocationDetails,
        ]);
    }

    /**
     * Print Jurnal Pembayaran (for payment type cash bank)
     */
    public function printPayment($id)
    {
        $cashBank = CashBank::with(['contact', 'chartOfAccount', 'contraAccount'])->findOrFail($id);
        
        // Get allocations for this cash bank with billing details
        $allocations = PaymentAllocation::where('cash_bank_id', $id)
            ->whereNotNull('debit_note_billing_id')
            ->with(['debitNoteBilling.debitNote.contract'])
            ->get();
        
        // Build description based on allocations
        $description = $this->buildPaymentDescription($cashBank, $allocations);
        $allocationDetails = $allocations->map(function ($allocation) {
            $billing = $allocation->debitNoteBilling;
            $debitNote = $billing?->debitNote;

            return [
                'policy_number' => $debitNote?->contract?->policy_number ?? '-',
                'debit_note_number' => $debitNote?->number ?? '-',
                'billing_number' => $billing?->billing_number ?? '-',
                'installment' => preg_match('/-INST(\d+)/i', $billing?->billing_number ?? '', $matches)
                    ? $matches[1]
                    : '-',
                'allocation' => number_format((float) $allocation->allocation, 2, ',', '.'),
            ];
        });
        
        return view('transaction.paymentallocation.print-payment', [
            'cashBank' => $cashBank,
            'allocations' => $allocations,
            'allocationDescription' => $description,
            'allocationDetails' => $allocationDetails,
        ]);
    }

    private function buildAllocationDescription($cashBank, $allocations)
    {
        $contactName = $cashBank->contact->display_name ?? '-';
        
        if ($allocations->isEmpty()) {
            return "Pembayaran {$contactName} - Belum ada alokasi";
        }
        
        // Group allocations by debit note
        $groupedByDebitNote = $allocations->groupBy(function($alloc) {
            return $alloc->debitNoteBilling->debitNote->number ?? '-';
        });

        $descriptions = [];
        foreach ($groupedByDebitNote as $debitNoteNumber => $allocs) {
            // Extract installment numbers from billing numbers
            $installments = [];
            foreach ($allocs as $alloc) {
                $billingNumber = $alloc->debitNoteBilling->billing_number ?? '';
                if (preg_match('/-INST(\d+)/i', $billingNumber, $matches)) {
                    $installments[] = $matches[1];
                }
            }
            
            if (!empty($installments)) {
                sort($installments);
                $installmentStr = implode(', ', $installments);
                $descriptions[] = "terhadap {$debitNoteNumber} installment {$installmentStr}";
            } else {
                $descriptions[] = "terhadap {$debitNoteNumber}";
            }
        }

        return "Pembayaran {$contactName} " . implode(', ', $descriptions);
    }

    private function buildPaymentDescription($cashBank, $allocations)
    {
        $contactName = $cashBank->contact->display_name ?? '-';
        
        if ($allocations->isEmpty()) {
            return "Pembayaran kepada {$contactName} - Belum ada alokasi";
        }
        
        // Group allocations by debit note
        $groupedByDebitNote = $allocations->groupBy(function($alloc) {
            return $alloc->debitNoteBilling->debitNote->number ?? '-';
        });

        $descriptions = [];
        foreach ($groupedByDebitNote as $debitNoteNumber => $allocs) {
            // Extract installment numbers from billing numbers
            $installments = [];
            foreach ($allocs as $alloc) {
                $billingNumber = $alloc->debitNoteBilling->billing_number ?? '';
                if (preg_match('/-INST(\d+)/i', $billingNumber, $matches)) {
                    $installments[] = $matches[1];
                }
            }
            
            if (!empty($installments)) {
                sort($installments);
                $installmentStr = implode(', ', $installments);
                $descriptions[] = "terhadap {$debitNoteNumber} installment {$installmentStr}";
            } else {
                $descriptions[] = "terhadap {$debitNoteNumber}";
            }
        }

        return "Pembayaran kepada {$contactName} " . implode(', ', $descriptions);
    }
}
