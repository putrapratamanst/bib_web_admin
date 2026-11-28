<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use App\Models\Scopes\CompanyScope;

class CashBank extends Model
{
    use HasFactory, HasUuids, BelongsToCompany;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'type',
        'transaction_type',
        'number',
        'contact_id',
        'date',
        'chart_of_account_id',
        'contra_account_id',
        'amount',
        'currency_code',
        'exchange_rate',
        'description',
        'reference',
        'status',
        'created_by',
        'updated_by',
    ];

    // atribut display_date
    protected $appends = [
        'display_type',
        'display_date',
        'display_amount',
        'available_for_allocation',
        'available_for_allocation_formatted',
    ];

    public function getDisplayTypeAttribute(): string
    {
        return $this->type === 'receive' ? 'Receive' : 'Payment';
    }

    public function getDisplayDateAttribute(): string
    {
        return date('d M Y', strtotime($this->date));
    }

    public function getDisplayAmountAttribute(): string
    {
        return number_format($this->amount, 2, '.', ',');
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class, 'contact_id', 'id');
    }

    public function chartOfAccount(): BelongsTo
    {
        return $this->belongsTo(ChartOfAccount::class, 'chart_of_account_id', 'id')
            ->withoutGlobalScope(CompanyScope::class);
    }

    public function contraAccount(): BelongsTo
    {
        return $this->belongsTo(ChartOfAccount::class, 'contra_account_id', 'id')
            ->withoutGlobalScope(CompanyScope::class);
    }

    protected static function crossCompanyRelationTables(): array
    {
        return auth()->user()?->company?->code === 'LUMINOUS'
            ? ['chart_of_accounts']
            : [];
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by', 'id');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by', 'id');
    }

    public function cashBankDetails(): HasMany
    {
        return $this->hasMany(CashBankDetail::class, 'cash_bank_id', 'id');
    }

    public function paymentAllocations(): HasMany
    {
        return $this->hasMany(PaymentAllocation::class, 'cash_bank_id', 'id');
    }

    /**
     * Get total allocated amount from payment allocations
     */
    public function getTotalAllocatedAttribute(): float
    {
        return $this->paymentAllocations()->where('status', 'posted')->sum('allocation');
    }

    /**
     * Get available amount for allocation
     * Formula: amount - total_allocated
     */
    public function getAvailableForAllocationAttribute(): float
    {
        return $this->amount - $this->getTotalAllocatedAttribute();
    }

    /**
     * Get formatted available for allocation
     */
    public function getAvailableForAllocationFormattedAttribute(): string
    {
        return number_format($this->available_for_allocation, 2, ',', '.');
    }
}
