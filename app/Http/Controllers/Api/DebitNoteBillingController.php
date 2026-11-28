<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DebitNoteBilling;
use App\Models\Cashout;
use App\Models\CreditNote;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Yajra\DataTables\Facades\DataTables;

class DebitNoteBillingController extends Controller
{
    public function datatables(Request $request)
    {
        $request->validate([
            'status' => 'nullable|string',
            'insurance_type' => 'nullable|integer|exists:contract_types,id',
            'from_month' => 'nullable|date_format:Y-m',
            'to_month' => 'nullable|date_format:Y-m',
        ]);

        $query = DebitNoteBilling::with([
            'debitNote',
            'debitNote.contract',
            'debitNote.contract.contractType',
            'debitNote.contract.contact',
            'debitNote.billingAddress'
        ]);

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        if ($request->filled('insurance_type')) {
            $query->whereHas('debitNote.contract', function ($query) use ($request) {
                $query->where('contract_type_id', $request->input('insurance_type'));
            });
        }

        if ($request->filled('from_month')) {
            $query->whereDate('date', '>=', Carbon::createFromFormat('!Y-m', $request->input('from_month'))
                ->startOfMonth()->toDateString());
        }

        if ($request->filled('to_month')) {
            $query->whereDate('date', '<=', Carbon::createFromFormat('!Y-m', $request->input('to_month'))
                ->endOfMonth()->toDateString());
        }

        $dataTable = DataTables::of($query)
            ->addColumn('number', function (DebitNoteBilling $billing) {
                return $billing->billing_number ?? '-';
            })
            ->addColumn('type', function (DebitNoteBilling $billing) {
                return $billing->debitNote?->contract?->contractType?->name ?? '-';
            })
            ->addColumn('contact', function (DebitNoteBilling $billing) {
                $billingAddressName = $billing->debitNote?->billingAddress?->name;
                if ($billingAddressName) {
                    return $billingAddressName;
                }

                return $billing->debitNote?->contract?->contact?->display_name
                    ?? $billing->debitNote?->contract?->contact?->name
                    ?? '-';
            })
            ->addColumn('contract_number', function (DebitNoteBilling $billing) {
                return $billing->debitNote?->contract?->number ?? '-';
            })
            ->addColumn('debit_note_number', function (DebitNoteBilling $billing) {
                return $billing->debitNote?->number ?? '-';
            })
            ->addColumn('is_posted_to_cashout', function (DebitNoteBilling $billing) {
                $hasLinkedCashout = Cashout::where('debit_note_billing_id', $billing->id)->exists();
                return $hasLinkedCashout ? 'Yes' : 'No';
            })
            ->addColumn('action', function (DebitNoteBilling $billing) {
                $hasLinkedCashout = Cashout::where('debit_note_billing_id', $billing->id)->exists();

                if (!$hasLinkedCashout && $billing->status === 'paid') {
                    return '<button class="btn btn-primary btn-sm" onclick="postBillingToCashout(\'' . $billing->id . '\')">
                        <i class="fas fa-paper-plane"></i> Post to Cashout
                    </button>';
                } elseif ($hasLinkedCashout) {
                    return '<span class="badge bg-success">Posted</span>';
                } else {
                    return '<span class="badge bg-secondary">Not Ready</span>';
                }
            })
            ->rawColumns(['action']);

        if ($request->boolean('disable_pagination')) {
            $dataTable->skipPaging();
        }

        return $dataTable->make(true);
    }

    public function select2(Request $request)
    {
        $search = $request->get('q', '');

        $billings = DebitNoteBilling::with(['debitNote', 'debitNote.contract'])
            ->where(function ($query) use ($search) {
                if ($search) {
                    $query->where('billing_number', 'like', "%{$search}%")
                        ->orWhereHas('debitNote', function ($q) use ($search) {
                            $q->where('number', 'like', "%{$search}%");
                        })
                        ->orWhereHas('debitNote.contract', function ($q) use ($search) {
                            $q->where('number', 'like', "%{$search}%");
                        });
                }
            })
            ->orderBy('created_at', 'desc')
            ->get();

        $data = $billings->map(function ($billing) {
            $text = $billing->billing_number;
            if ($billing->debitNote) {
                $text .= ' - ' . $billing->debitNote->number;
                if ($billing->debitNote->contract) {
                    $text .= ' (' . $billing->debitNote->contract->number . ')';
                }
            }

            return [
                'id' => $billing->id,
                'text' => $text
            ];
        });

        return response()->json([
            'items' => $data
        ]);
    }

    public function show($id)
    {
        try {
            $billing = DebitNoteBilling::with(['debitNote.contract.contact'])->findOrFail($id);
            $debitNote = $billing->debitNote;
            $contract = $debitNote?->contract;

            $grossPremiumDefault = $billing->gross_premium;
            if ($grossPremiumDefault === null) {
                $grossPremiumDefault = $contract?->gross_premium ?? null;
            }

            $discountPercentDefault = $billing->discount_percent ?? ($contract?->discount ?? null);
            $discountAmountDefault = $billing->discount_amount ?? ($contract?->discount_amount ?? null);
            $netPremiumDefault = $billing->net_premium_amount;

            if ($netPremiumDefault === null && $grossPremiumDefault !== null && $discountAmountDefault !== null) {
                $netPremiumDefault = floatval($grossPremiumDefault) - floatval($discountAmountDefault);
            }

            return response()->json([
                'success' => true,
                'data' => $billing,
                'defaults' => [
                    'gross_premium' => $grossPremiumDefault,
                    'discount_percent' => $discountPercentDefault,
                    'discount_amount' => $discountAmountDefault,
                    'net_premium_amount' => $netPremiumDefault,
                ]
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Billing not found'
            ], 404);
        }
    }

    public function postBilling($id)
    {
        try {
            $billing = DebitNoteBilling::with(['debitNote', 'debitNote.contract'])->findOrFail($id);

            // Check if already posted to cashout
            $existingCashout = Cashout::where('debit_note_billing_id', $billing->id)->first();
            if ($existingCashout) {
                return response()->json([
                    'message' => 'Billing sudah di-posting ke cashout sebelumnya',
                    'success' => false
                ], 400);
            }

            // Check if billing is pending
            if ($billing->status !== 'pending') {
                return response()->json([
                    'message' => 'Hanya billing dengan status pending yang dapat di-posting',
                    'success' => false
                ], 400);
            }

            $listInsurance = [];
            $detailContract = $billing->debitNote->contract;
            if ($detailContract->details) {
                $listInsurance = $detailContract->details ?? [];
                $bilAmount = $billing->amount;
                foreach ($listInsurance as $insurance) {
                    $creditNote = CreditNote::where('billing_id', $billing->id)->first();
                    if ($creditNote) {
                        $bilAmount -= $creditNote->amount;
                    }
                    $share = $bilAmount * ($insurance->percentage / 100);
                    $brokerfee = $share * ($insurance->brokerage_fee / 100);
                    $engfee = $share * ($insurance->eng_fee / 100);
                    $amountForCashout = $share - $brokerfee - $engfee;

                    $cashout = Cashout::create([
                        'debit_note_id' => $billing->debit_note_id,
                        'debit_note_billing_id' => $billing->id,
                        'insurance_id' => $insurance->insurance_id,
                        'number' => $this->generateCashoutNumber(),
                        'date' => now()->toDateString(),
                        'due_date' => $billing->due_date,
                        'currency_code' => $billing->debitNote->currency_code,
                        'exchange_rate' => $billing->debitNote->exchange_rate,
                        'amount' => $amountForCashout,
                        'installment_number' => $this->getInstallmentNumber($billing),
                        'description' => "Cashout untuk Billing: {$billing->billing_number}",
                        'status' => 'pending',
                        'created_by' => auth()->id() ?? 1,
                    ]);
                    $bilAmount = $billing->amount;
                }
            }

            // Update billing status to posted
            $billing->update(['status' => 'posted']);

            // Check if all billings are posted, then update debit note status
            $debitNote = $billing->debitNote;
            $allBillings = $debitNote->billings;
            $allPosted = $allBillings->every(function ($b) {
                return $b->status === 'posted';
            });

            if ($allPosted && $debitNote->approval_status === 'pending') {
                $debitNote->update([
                    'approval_status' => 'approved',
                    'approved_by' => auth()->id(),
                    'approved_at' => now(),
                    'approval_notes' => 'Auto-approved: All billings have been posted',
                ]);
            }

            return response()->json([
                'message' => 'Billing berhasil di-posting ke cashout',
                'success' => true,
                'data' => [
                    'billing' => $billing
                ]
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Terjadi kesalahan: ' . $e->getMessage(),
                'success' => false
            ], 500);
        }
    }

    public function printBilling($id)
    {
        try {
            $billing = DebitNoteBilling::with(['debitNote.contract.contact', 'debitNote.contract.details'])->findOrFail($id);

            // Generate PDF or return view for printing
            return view('transaction.billing.print', [
                'billing' => $billing
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Billing not found',
                'success' => false
            ], 404);
        }
    }

    public function postToCashout($id)
    {
        try {
            $billing = DebitNoteBilling::with(['debitNote', 'debitNote.contract'])->findOrFail($id);

            // Check if already posted to cashout
            $existingCashout = Cashout::where('debit_note_billing_id', $billing->id)->first();
            if ($existingCashout) {
                return response()->json([
                    'message' => 'Billing sudah di-posting ke cashout sebelumnya',
                    'success' => false
                ], 400);
            }

            // Check if billing is paid
            if ($billing->status !== 'paid') {
                return response()->json([
                    'message' => 'Billing harus berstatus paid untuk dapat di-posting ke cashout',
                    'success' => false
                ], 400);
            }

            $listInsurance = [];
            $detailContract = $billing->debitNote->contract;
            if ($detailContract->details) {
                $listInsurance = $detailContract->details ?? [];
                $bilAmount = $billing->amount;
                foreach ($listInsurance as $insurance) {
                    $creditNote = CreditNote::where('billing_id', $billing->id)->first();
                    if ($creditNote) {
                        $bilAmount -= $creditNote->amount;
                    }
                    $share = $bilAmount * ($insurance->percentage / 100);
                    $brokerfee = $share * ($insurance->brokerage_fee / 100);
                    $engfee = $share * ($insurance->eng_fee / 100);
                    $amountForCashout = $share - $brokerfee - $engfee;

                    $cashout = Cashout::create([
                        'debit_note_id' => $billing->debit_note_id,
                        'debit_note_billing_id' => $billing->id,
                        'insurance_id' => $insurance->insurance_id,
                        'number' => $this->generateCashoutNumber(),
                        'date' => now()->toDateString(),
                        'due_date' => $billing->due_date,
                        'currency_code' => $billing->debitNote->currency_code,
                        'exchange_rate' => $billing->debitNote->exchange_rate,
                        'amount' => $amountForCashout,
                        'installment_number' => $this->getInstallmentNumber($billing),
                        'description' => "Cashout untuk Billing: {$billing->billing_number}",
                        'status' => 'pending',
                        'created_by' => auth()->id() ?? 1,
                    ]);
                    $bilAmount = $billing->amount;
                }
            }
            //kurangin amount dengan installment asuransi dari contract
            // Create cashout
            // $cashout = Cashout::create([
            //     'debit_note_id' => $billing->debit_note_id,
            //     'debit_note_billing_id' => $billing->id,
            //     'insurance_id' => $billing->debitNote->contract->contact_id ?? null,
            //     'number' => $this->generateCashoutNumber(),
            //     'date' => now()->toDateString(),
            //     'due_date' => $billing->due_date,
            //     'currency_code' => $billing->debitNote->currency_code,
            //     'exchange_rate' => $billing->debitNote->exchange_rate,
            //     'amount' => $billing->amount,
            //     'installment_number' => $this->getInstallmentNumber($billing),
            //     'description' => "Cashout untuk Billing: {$billing->billing_number}",
            //     'status' => 'pending',
            //     'created_by' => auth()->id() ?? 1,
            // ]);

            return response()->json([
                'message' => 'Billing berhasil di-posting ke cashout',
                'success' => true,
                'data' => [
                    'cashout' => $cashout
                ]
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Terjadi kesalahan: ' . $e->getMessage(),
                'success' => false
            ], 500);
        }
    }

        private function generateCashoutNumber(): string
        {
            $prefix = 'CSH';
            $date = now()->format('Ym');
            $sequence = Cashout::whereRaw('DATE_FORMAT(created_at, "%Y%m") = ?', [$date])->count() + 1;

            return "{$prefix}-{$date}-" . str_pad($sequence, 6, '0', STR_PAD_LEFT);
        }

    private function getInstallmentNumber(DebitNoteBilling $billing): int
    {
        // Hitung urutan billing dalam debit note yang sama
        $billingOrder = DebitNoteBilling::where('debit_note_id', $billing->debit_note_id)
            ->where('date', '<=', $billing->date)
            ->orderBy('date')
            ->orderBy('id')
            ->pluck('id')
            ->search($billing->id);

        return $billingOrder !== false ? $billingOrder + 1 : 1;
    }
}
