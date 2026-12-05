<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\FiltersByMonthRange;
use App\Http\Controllers\Controller;
use App\Http\Requests\CashBankStoreRequest;
use App\Http\Requests\CashBankUpdateRequest;
use App\Http\Resources\CashBankResource;
use App\Models\CashBank;
use App\Models\CashBankDetail;
use App\Models\DebitNoteBilling;
use Illuminate\Http\Request;
use Yajra\DataTables\Facades\DataTables;

class CashBankController extends Controller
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
            'status' => 'nullable|string',
            'currency_code' => 'nullable|string|max:3',
        ]);

        $query = CashBank::with('contact', 'chartOfAccount', 'contraAccount')->orderBy('created_at', 'desc')
            ->when($request->filled('type'), fn ($q) => $q->where('type', $request->input('type')))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))
            ->when($request->filled('currency_code'), fn ($q) => $q->where('currency_code', $request->input('currency_code')));
        $this->applyMonthRange($query, $request, 'date');

        return DataTables::eloquent($query)
            ->addColumn('contact_name', function (CashBank $cashBank){
                return $cashBank->contact->display_name;
            })
            ->filterColumn('contact_name', function ($query, $keyword) {
                $query->whereHas('contact', function ($query) use ($keyword) {
                    $query->where('display_name', 'like', "%$keyword%");
                });
            })
            ->make(true);
    }

    public function show($id)
    {
        try {
            $cashBank = CashBank::with(['contact', 'chartOfAccount', 'contraAccount', 'cashBankDetails.debitNote'])->findOrFail($id);
            return response()->json([
                'success' => true,
                'data' => new CashBankResource($cashBank)
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Cash Bank not found'
            ], 404);
        }
    }

    public function store(CashBankStoreRequest $request)
    {
        try {
            $data = $request->validated();

            $data['date'] = date('Y-m-d', strtotime($data['date']));

            // Create CashBank
            $cashBank = CashBank::create([
                'type' => $data['type'],
                'transaction_type' => $data['transaction_type'],
                'number' => $data['number'],
                'contact_id' => $data['contact_id'],
                'date' => $data['date'],
                'chart_of_account_id' => $data['chart_of_account_id'],
                'contra_account_id' => $data['contra_account_id'] ?? null,
                'amount' => $data['amount'],
                'currency_code' => $data['currency_code'] ?? 'IDR',
                'exchange_rate' => $data['exchange_rate'] ?? 1,
                'description' => $data['description'],
                'status' => $data['status'],
                // 'created_by' => auth()->id()
            ]);

            return response()->json([
                'message' => 'Data has been created',
                'data' => new CashBankResource($cashBank->load('cashBankDetails.debitNote'))
            ], 201);
        }
        catch (\Exception $e) {
            return response()->json([
                'errors' => [
                    'message' => [
                        'Something went wrong: ' . $e->getMessage()
                    ]
                ]
            ], 500);
        }
    }

    public function update(CashBankUpdateRequest $request, $id)
    {
        try {
            $cashBank = CashBank::findOrFail($id);
            $data = $request->validated();

            $data['date'] = date('Y-m-d', strtotime($data['date']));

            // Update CashBank
            $cashBank->update([
                'type' => $data['type'],
                'transaction_type' => $data['transaction_type'],
                'number' => $data['number'],
                'contact_id' => $data['contact_id'],
                'date' => $data['date'],
                'chart_of_account_id' => $data['chart_of_account_id'],
                'contra_account_id' => $data['contra_account_id'] ?? null,
                'amount' => $data['amount'],
                'currency_code' => $data['currency_code'] ?? 'IDR',
                'exchange_rate' => $data['exchange_rate'] ?? 1,
                'description' => $data['description'],
                'status' => $data['status'],
                // 'updated_by' => auth()->id()
            ]);

            return response()->json([
                'message' => 'Data has been updated',
                'data' => new CashBankResource($cashBank->fresh()->load('cashBankDetails.debitNote'))
            ]);
        }
        catch (\Exception $e) {
            return response()->json([
                'errors' => [
                    'message' => [
                        'Something went wrong: ' . $e->getMessage()
                    ]
                ]
            ], 500);
        }
    }
}
