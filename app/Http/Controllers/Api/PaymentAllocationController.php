<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\FiltersByMonthRange;
use App\Http\Controllers\Controller;
use App\Http\Requests\CashBankStoreRequest;
use App\Http\Requests\PaymentAllocationStoreRequest;
use App\Http\Resources\CashBankResource;
use App\Models\CashBank;
use App\Models\Cashout;
use App\Models\CreditNote;
use App\Models\DebitNote;
use App\Models\DebitNoteBilling;
use App\Models\PaymentAllocation;
use Faker\Provider\ar_EG\Payment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Yajra\DataTables\Facades\DataTables;

class PaymentAllocationController extends Controller
{
    use FiltersByMonthRange;

    public function index()
    {
        $q = request('q');

        $cashBanks = CashBank::where(function ($query) use ($q) {
            $query->where('number', 'like', "%$q%")
                ->orWhereHas('contact', function ($query) use ($q) {
                    $query->where('display_name', 'like', "%$q%");
                });
            })
            ->orderBy('created_at', 'desc')
            ->paginate(10);

        return CashBankResource::collection($cashBanks);
    }

    public function datatables(Request $request)
    {
        $this->validateMonthRange($request, [
            'type' => 'nullable|in:receive,pay',
            'currency_code' => 'nullable|string|max:3',
            'status' => 'nullable|in:available,fully_allocated,advance_applied,advance_payment',
        ]);

        // Cash banks and posted advances are listed together; an advance row carries its own amount/balance.
        $cashBanks = CashBank::query()
            ->leftJoin('contacts', 'contacts.id', '=', 'cash_banks.contact_id')
            ->select([
                'cash_banks.id as id',
                DB::raw("'cash_bank' as source"),
                DB::raw('NULL as advance_id'),
                'cash_banks.number as number',
                'cash_banks.type as type',
                'contacts.display_name as contact_name',
                'cash_banks.date as date',
                'cash_banks.currency_code as currency_code',
                'cash_banks.amount as amount',
                'cash_banks.created_at as created_at',
            ])
            ->toBase();

        $advances = PaymentAllocation::query()
            ->join('cash_banks', 'cash_banks.id', '=', 'payment_allocations.cash_bank_id')
            ->leftJoin('contacts', 'contacts.id', '=', 'cash_banks.contact_id')
            ->where('payment_allocations.type', 'advance')
            ->whereNull('payment_allocations.debit_note_id')
            ->where('payment_allocations.status', 'posted')
            ->select([
                'cash_banks.id as id',
                DB::raw("'advance' as source"),
                'payment_allocations.id as advance_id',
                'cash_banks.number as number',
                'cash_banks.type as type',
                'contacts.display_name as contact_name',
                'cash_banks.date as date',
                'cash_banks.currency_code as currency_code',
                'payment_allocations.allocation as amount',
                'payment_allocations.created_at as created_at',
            ])
            ->distinct()
            ->toBase();

        $query = DB::query()
            ->fromSub($cashBanks->unionAll($advances), 'rows')
            ->when($request->filled('type'), fn ($q) => $q->where('type', $request->input('type')))
            ->when($request->filled('currency_code'), fn ($q) => $q->where('currency_code', $request->input('currency_code')))
            ->when($request->filled('status'), function ($q) use ($request) {
                $status = $request->input('status');

                if ($status === 'advance_payment') {
                    $q->where('source', 'advance');
                } elseif ($status === 'advance_applied') {
                    $q->where('source', 'cash_bank')
                        ->whereExists(function ($subquery) {
                            $subquery->selectRaw('1')
                                ->from('payment_allocations')
                                ->whereColumn('payment_allocations.cash_bank_id', 'rows.id')
                                ->where('payment_allocations.type', 'advance')
                                ->where('payment_allocations.status', 'posted');
                        });
                } else {
                    $q->where('source', 'cash_bank')
                        ->whereNotExists(function ($subquery) {
                            $subquery->selectRaw('1')
                                ->from('payment_allocations')
                                ->whereColumn('payment_allocations.cash_bank_id', 'rows.id')
                                ->where('payment_allocations.type', 'advance')
                                ->where('payment_allocations.status', 'posted');
                        })
                        ->whereRaw(
                            '(rows.amount - COALESCE((SELECT SUM(payment_allocations.allocation) FROM payment_allocations WHERE payment_allocations.cash_bank_id = rows.id AND payment_allocations.status = ?), 0)) ' .
                                ($status === 'fully_allocated' ? '<=' : '>') . ' 0',
                            ['posted']
                        );
                }
            })
            ->orderBy('created_at', 'desc');
        $this->applyMonthRange($query, $request, 'date');

        return DataTables::query($query)
            ->addColumn('display_date', function ($row) {
                return date('d M Y', strtotime($row->date));
            })
            ->addColumn('display_amount', function ($row) {
                return number_format($row->amount, 2, '.', ',');
            })
            ->addColumn('is_advance', function ($row) {
                return $row->source === 'advance';
            })
            ->addColumn('available_for_allocation', function ($row) {
                return $this->rowAvailable($row);
            })
            ->addColumn('available_for_allocation_formatted', function ($row) {
                return number_format($this->rowAvailable($row), 2, ',', '.');
            })
            ->addColumn('is_fully_allocated', function ($row) {
                return $this->rowAvailable($row) <= 0;
            })
            ->addColumn('has_advance', function ($row) {
                return $row->source === 'cash_bank'
                    && PaymentAllocation::where('cash_bank_id', $row->id)
                        ->where('type', 'advance')
                        ->where('status', 'posted')
                        ->exists();
            })
            ->addColumn('has_posted_allocation', function ($row) {
                return $row->source === 'cash_bank'
                    && PaymentAllocation::where('cash_bank_id', $row->id)
                        ->where('status', 'posted')
                        ->exists();
            })
            ->make(true);
    }

    private function rowAvailable($row): float
    {
        if ($row->source === 'advance') {
            // Refunds are stored as negative rows tagged with "Advance ID: {id}".
            $refunded = abs((float) PaymentAllocation::where('type', 'refund')
                ->where('cash_bank_id', $row->id)
                ->where('status', 'posted')
                ->where('description', 'like', "%Advance ID: {$row->advance_id}%")
                ->sum('allocation'));

            return round((float) $row->amount - $refunded, 2);
        }

        $allocated = PaymentAllocation::where('cash_bank_id', $row->id)
            ->where('status', 'posted')
            ->sum('allocation');

        return (float) $row->amount - $allocated;
    }

    public function store(PaymentAllocationStoreRequest $request)
    {
        try {
            $data = $request->validated();

            $allocations = [];
            $allocationSums = []; // menyimpan total allocation per cash_bank_id

            foreach ($data['debit_note_id'] as $index => $debitNoteId) {
                $allocationAmount = $data['allocation'][$index] ?? 0;
                $cashBankId = $data['cash_bank_id'][$index] ?? null;

                // skip kalau tidak ada nilai
                if ($allocationAmount <= 0) {
                    continue;
                }

                // Get existing posted allocations for this cash bank
                $cashBank = CashBank::find($cashBankId);
                $existingAllocated = PaymentAllocation::where('cash_bank_id', $cashBankId)
                    ->where('status', 'posted')
                    ->sum('allocation');
                $availableAmount = $cashBank->amount - $existingAllocated;

                $allocationSums[$cashBankId] = ($allocationSums[$cashBankId] ?? 0) + $allocationAmount;
                if ($allocationSums[$cashBankId] > $availableAmount) {
                    return response()->json([
                        'errors' => [
                            'allocation' => [
                                'Total allocation for Cash Bank exceeds available amount. Available: Rp ' . number_format($availableAmount, 2, ',', '.')
                            ]
                        ]
                    ], 400);
                }
                // check if allocation for this debit note already exists for this cash bank
                $existingAllocation = PaymentAllocation::where('cash_bank_id', $data['cash_bank_id'][$index] ?? null)
                    ->where('debit_note_id', $debitNoteId)
                    ->first();
                if ($existingAllocation) {
                    // update existing allocation
                    $existingAllocation->allocation = $allocationAmount;
                    $existingAllocation->status = $data['status'][$index] ?? 'draft';
                    $existingAllocation->save();
                    $allocations[] = $existingAllocation;
                    continue;
                }

                $allocations[] = PaymentAllocation::create([
                    'cash_bank_id'  => $data['cash_bank_id'][$index] ?? null,
                    'debit_note_id' => $debitNoteId,
                    'allocation'    => $allocationAmount,
                    'status'        => $data['status'][$index] ?? 'draft',
                    // 'created_by' => auth()->id()
                ]);
            }

            return response()->json([
                'message' => 'Data has been created',
                'data'    => $allocations, // bisa pakai resource collection juga
            ], 201);
        } catch (\Exception $e) {
            return response()->json([
                'errors' => [
                    'message' => [
                        'Something went wrong',
                        $e->getMessage() // untuk debugging
                    ]
                ]
            ], 500);
        }
    }


    public function storeAll(Request $request, $cashbankID)
    {
        try {
            $cashBank = CashBank::findOrFail($cashbankID);

            // Get all available debit note billings for this contact
            $debitNoteBillings = \App\Models\DebitNoteBilling::whereHas('debitNote', function ($query) use ($cashBank) {
                $query->where('contact_id', $cashBank->contact_id);
            })
                ->with('debitNote')
                ->get()
                ->map(function ($billing) {
                    // Calculate allocated amount
                    $allocated_amount = PaymentAllocation::where('debit_note_billing_id', $billing->id)
                        ->sum('allocation');
                    $billing->allocated_amount = $allocated_amount;
                    $billing->remaining_amount = $billing->amount - $allocated_amount;
                    return $billing;
                })
                ->filter(function ($billing) {
                    return $billing->remaining_amount > 0;
                })
                ->sortBy('due_date');

            // Get total allocated amount for this cash bank (only posted allocations)
            $totalAllocated = PaymentAllocation::where('cash_bank_id', $cashbankID)
                ->where('status', 'posted')
                ->sum('allocation');

            $availableAmount = $cashBank->amount - $totalAllocated;
            $allocations = [];

            // Allocate to each billing until we run out of money
            foreach ($debitNoteBillings as $billing) {
                if ($availableAmount <= 0) break;

                $allocationAmount = min($availableAmount, $billing->remaining_amount);

                if ($allocationAmount > 0) {
                    $allocation = PaymentAllocation::create([
                        'cash_bank_id' => $cashbankID,
                        'debit_note_id' => $billing->debit_note_id,
                        'debit_note_billing_id' => $billing->id,
                        'allocation' => $allocationAmount,
                        'status' => 'posted'
                    ]);

                    $allocations[] = $allocation;
                    $availableAmount -= $allocationAmount;
                }
            }

            return response()->json([
                'message' => 'All available amounts have been allocated successfully',
                'data' => $allocations
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'An error occurred while allocating payments',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function storeByCashBankID(Request $request, $cashbankID)
    {
        $request->merge(['cash_bank_id' => $cashbankID]);
        try {
            $request->validate([
                'cash_bank_id' => 'required|exists:cash_banks,id',
                'debit_note_billing_id' => 'required|exists:debit_note_billings,id',
                'allocation' => 'required|numeric|min:0',
            ]);

            $cashBank = CashBank::findOrFail($request->cash_bank_id);

            // Get debit_note_id from billing
            $billing = DebitNoteBilling::with(['debitNote.contract'])
                ->findOrFail($request->debit_note_billing_id);
            $debitNoteId = $billing->debit_note_id;

            // Use allocation amount directly (policy_fee + stamp_fee already included in billing amount)
            $allocationAmount = floatval($request->allocation);

            // Get total allocated amount for this cash bank (only posted allocations)
            $totalAllocated = PaymentAllocation::where('cash_bank_id', $request->cash_bank_id)
                ->where('status', 'posted')
                ->sum('allocation');

            // Check if allocation exceeds cash bank amount
            if ($allocationAmount >= ($cashBank->amount - $totalAllocated)) {
                if ($totalAllocated + $allocationAmount > $cashBank->amount) {
                    return response()->json([
                        'message' => sprintf(
                            'Total allocation amount cannot exceed cash bank amount. Already allocated: %s, Available: %s',
                            number_format($totalAllocated, 2, ',', '.'),
                            number_format($cashBank->amount - $totalAllocated, 2, ',', '.')
                        )
                    ], 422);
                }
            }

            $allocation = PaymentAllocation::updateOrCreate(
                [
                    'cash_bank_id' => $request->cash_bank_id,
                    'debit_note_billing_id' => $request->debit_note_billing_id,
                ],
                [
                    'debit_note_id' => $debitNoteId,
                    'allocation' => $allocationAmount,
                    'status' => 'posted',
                    // 'created_by' => auth()->id(),
                ]
            );

            // lakukan cashout disini
            $detailContract = $billing->debitNote->contract;
            if ($totalAllocated == 0) {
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
                    $engfee = $share * ($insurance->eng_fee / 100); // ini basos
                    $discount = $share * ($detailContract->discount / 100); // ini tambahan discount
                    $komisi = $brokerfee - $discount; // komisi setelah diskon
                    $pph = $komisi * 0.02; // contoh perhitungan PPh 2%
                    $stamp = 0;
                    if ($insurance->description === 'Leader') {
                        $stamp = $detailContract->stamp; // materai untuk leader
                    }

                    $amountForCashout = $share - $discount - $komisi + $pph + $stamp;
                    Cashout::create([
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
                        'created_by' => 1,
                        'updated_by' => 1,

                    ]);
                    // sepertinya cashout saya tidak save , bantu cek
                    $bilAmount = $billing->amount;
                }
            }
            }

            return response()->json([
                'message' => 'Allocation has been saved successfully',
                'data' => $allocation
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'An error occurred while saving the allocation',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function storeByCashBankIDForCashout(Request $request, $cashbankID)
    {
        $request->merge(['cash_bank_id' => $cashbankID]);
        try {
            $request->validate([
                'cash_bank_id' => 'required|exists:cash_banks,id',
                'cashout_id' => 'required|exists:cashouts,id',
                'allocation' => 'required|numeric|min:0',
            ]);

            return DB::transaction(function () use ($request) {
                $cashBank = CashBank::whereKey($request->cash_bank_id)
                    ->lockForUpdate()
                    ->firstOrFail();

                // Get total allocated amount for this cash bank (only posted allocations)
                $totalAllocated = PaymentAllocation::where('cash_bank_id', $request->cash_bank_id)
                    ->where('status', 'posted')
                    ->sum('allocation');

                // Check if allocation exceeds cash bank amount
                if ($request->allocation >= ($cashBank->amount - $totalAllocated)) {
                    if ($totalAllocated + $request->allocation > $cashBank->amount) {
                        return response()->json([
                            'message' => sprintf(
                                'Total allocation amount cannot exceed cash bank amount. Already allocated: %s, Available: %s',
                                number_format($totalAllocated, 2, ',', '.'),
                                number_format($cashBank->amount - $totalAllocated, 2, ',', '.')
                            )
                        ], 422);
                    }
                }

                // Type pay - handle cashout
                $cashout = Cashout::with('insurance')
                    ->whereKey($request->cashout_id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $allocation = PaymentAllocation::create([
                    'cash_bank_id' => $request->cash_bank_id,
                    'debit_note_id' => $cashout->debit_note_id,
                    'allocation' => $request->allocation,
                    'status' => 'posted',
                    'cashout_id' => $request->cashout_id,
                ]);

                // Update cashout status to paid if fully allocated
                $totalCashoutAllocated = PaymentAllocation::where('cashout_id', $cashout->id)
                    ->sum('allocation');

                if ($totalCashoutAllocated >= $cashout->amount) {
                    $cashout->status = 'paid';
                    $cashout->save();
                }

                return response()->json([
                    'message' => 'Cashout allocation has been saved successfully',
                    'data' => $allocation
                ], 200);
            });
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'An error occurred while saving the cashout allocation',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function cancel(Request $request, $cashbankID)
    {
        $request->validate([
            'debit_note_billing_id' => 'nullable|exists:debit_note_billings,id',
            'cashout_id' => 'nullable|exists:cashouts,id',
        ]);

        if (!$request->filled('debit_note_billing_id') && !$request->filled('cashout_id')) {
            return response()->json([
                'message' => 'Billing atau cashout wajib dipilih.'
            ], 422);
        }

        return DB::transaction(function () use ($request, $cashbankID) {
            $cashout = $request->filled('cashout_id')
                ? Cashout::whereKey($request->cashout_id)->lockForUpdate()->firstOrFail()
                : null;

            $query = PaymentAllocation::where('cash_bank_id', $cashbankID)
                ->where('status', 'posted')
                ->where('allocation', '>', 0);

            if ($request->filled('debit_note_billing_id')) {
                $query->where('debit_note_billing_id', $request->debit_note_billing_id);
            } else {
                $query->where('cashout_id', $request->cashout_id);
            }

            $updated = $query->update([
                'allocation' => 0,
                'status' => 'cancelled',
                // 'updated_by' => auth()->id(),
                'updated_at' => now(),
            ]);

            if ($updated === 0) {
                return response()->json([
                    'message' => 'Allocation aktif tidak ditemukan.'
                ], 404);
            }

            if ($cashout && $cashout->status === 'paid' && ! $cashout->paid_at) {
                $totalAllocated = PaymentAllocation::where('cashout_id', $cashout->id)
                    ->where('status', 'posted')
                    ->sum('allocation');

                if ($totalAllocated < $cashout->amount) {
                    $cashout->status = 'cancelled';
                    $cashout->save();
                }
            }

            return response()->json([
                'message' => 'Payment allocation berhasil dibatalkan.'
            ]);
        });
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
        $previousBillingsCount = DebitNoteBilling::where('debit_note_id', $billing->debit_note_id)
            ->where('id', '<', $billing->id)
            ->count();

        return $previousBillingsCount + 1;
    }

    /**
     * Update write off (Loss/Gain on Collection) for a payment allocation
     */
    public function writeOff(Request $request, $cashbankID)
    {
        try {
            $request->validate([
                'debit_note_billing_id' => 'required|exists:debit_note_billings,id',
                'write_off_amount' => 'required|numeric|min:0',
                'write_off_type' => 'required|in:none,loss,gain',
            ]);

            // Find existing allocation for this billing on this cash bank
            $allocation = PaymentAllocation::where('cash_bank_id', $cashbankID)
                ->where('debit_note_billing_id', $request->debit_note_billing_id)
                ->first();

            if (!$allocation) {
                return response()->json([
                    'message' => 'Allocation not found for this billing. Please save allocation first before applying write off.'
                ], 404);
            }

            // Update write off fields
            $allocation->write_off_amount = $request->write_off_amount;
            $allocation->write_off_type = $request->write_off_type;
            $allocation->save();

            return response()->json([
                'message' => 'Write off has been saved successfully',
                'data' => $allocation
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'An error occurred while saving write off',
                'error' => $e->getMessage()
            ], 500);
        }
    }
}
