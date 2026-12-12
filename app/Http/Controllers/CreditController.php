<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\BuyCredits;
use App\Http\Requests\StoreCreditRequest;
use App\Http\Resources\CreditSummaryResource;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class CreditController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('Credits/Index', [
            'credit' => new CreditSummaryResource($user),
            'creditPacksInDollars' => config()->array('billing.credit_packs_in_dollars'),
            'entries' => $user->ledgerEntries()
                ->recent()
                ->get()
                ->toResourceCollection(),
        ]);
    }

    public function store(StoreCreditRequest $request, BuyCredits $buyCredits): RedirectResponse
    {
        $amountInDollars = $request->amountInDollars();

        $buyCredits->handle($request->user(), $amountInDollars);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Added '.Money::format(Money::fromDollars($amountInDollars)).' to your balance.']);

        return back();
    }
}
