<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\CreateGeneration;
use App\Enums\ImageQuality;
use App\Enums\ImageSize;
use App\Http\Requests\CreateGenerationRequest;
use App\Http\Requests\StoreGenerationRequest;
use App\Http\Resources\GenerationDraftResource;
use App\Http\Resources\OptionResource;
use App\Services\Billing\CostCalculator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class GenerationController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('Generations/Index', [
            'generations' => $user->generations()
                ->newestFirst()
                ->paginate(12)
                ->toResourceCollection(),
            'hasInFlight' => $user->generations()
                ->inFlight()
                ->exists(),
        ]);
    }

    public function create(CreateGenerationRequest $request, CostCalculator $calculator): Response
    {
        $draft = $request->draft();

        return Inertia::render('Generations/Create', [
            'sizes' => OptionResource::collection(ImageSize::cases()),
            'qualities' => OptionResource::collection(ImageQuality::cases()),
            'markupInPercent' => $calculator->markupInPercent(),
            'draft' => $draft === null ? null : new GenerationDraftResource($draft),
        ]);
    }

    public function store(StoreGenerationRequest $request, CreateGeneration $createGeneration): RedirectResponse
    {
        $createGeneration->handle(
            $request->user(),
            $request->prompt(),
            $request->size(),
            $request->quality(),
            $request->referenceImages(),
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Generation submitted. It usually takes 10–30 seconds.']);

        return to_route('generations.index');
    }
}
