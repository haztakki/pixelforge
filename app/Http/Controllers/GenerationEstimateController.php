<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\EstimateGenerationRequest;
use App\Http\Resources\EstimateResource;
use App\Services\Billing\CostCalculator;
use App\Services\Billing\PricingRepository;

final class GenerationEstimateController extends Controller
{
    public function __invoke(EstimateGenerationRequest $request, PricingRepository $pricingRepository, CostCalculator $calculator): EstimateResource
    {
        return new EstimateResource($calculator->estimate(
            $pricingRepository->current(),
            $request->promptLength(),
            $request->size(),
            $request->quality(),
            $request->referenceImageCount(),
        ));
    }
}
