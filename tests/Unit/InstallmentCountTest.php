<?php

namespace Tests\Unit;

use App\Http\Requests\ContractStoreRequest;
use App\Models\Contract;
use App\Models\DebitNote;
use PHPUnit\Framework\TestCase;

class InstallmentCountTest extends TestCase
{
    public function test_zero_installments_are_treated_as_one(): void
    {
        $request = new class extends ContractStoreRequest {
            public function normalizeInstallmentCount(): void
            {
                $this->prepareForValidation();
            }
        };
        $request = $request::create('/', 'POST', ['installment_count' => '0']);
        $request->normalizeInstallmentCount();

        $this->assertSame(1, $request->input('installment_count'));
        $this->assertSame(1, (new Contract(['installment_count' => 0]))->installment_count);
        $this->assertSame(1, (new DebitNote(['installment' => 0]))->installment);
    }
}
