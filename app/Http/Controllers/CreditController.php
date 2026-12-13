<?php

namespace App\Http\Controllers;

use App\Billing\CreditLedger;
use App\Billing\Money;
use App\Enums\CreditTransactionType;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class CreditController extends Controller
{
    /** A fake purchase: no payment, the credits are simply added. */
    public function store(Request $request, CreditLedger $ledger): RedirectResponse
    {
        $validated = $request->validate([
            'amount' => ['required', 'integer', Rule::in(config('pixelforge.credit_packs'))],
        ]);

        $ledger->credit(
            $request->user(),
            Money::usdToNano($validated['amount']),
            CreditTransactionType::Purchase,
            'Bought $'.$validated['amount'].' of credits',
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Added $'.$validated['amount'].' of credits.']);

        return back();
    }
}
