<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\ApplyGenerationUpdate;
use App\Actions\RejectGeneration;
use App\Enums\PixelforgeErrorCode;
use App\Jobs\SubmitGeneration;
use App\Models\Generation;
use App\Services\Pixelforge\PixelforgeClient;
use App\Services\Pixelforge\PixelforgeException;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;
use Throwable;

#[Signature('generations:reconcile
    {--stale-after-seconds=60 : Poll generations with no update for this long}
    {--limit=20 : Most generations to poll per run, since each poll counts against the API rate limit}')]
#[Description('Poll Pixelforge for quiet generations and recover lost submissions')]
final class ReconcileGenerations extends Command
{
    private const int SUBMISSION_LOST_AFTER_MINUTES = 5;

    public function handle(PixelforgeClient $pixelforge, ApplyGenerationUpdate $applyUpdate, RejectGeneration $reject): int
    {
        $this->recoverLostSubmissions($reject);

        foreach ($this->quietGenerations() as $generation) {
            try {
                $updated = $applyUpdate->handle($generation, $pixelforge->getGeneration($generation->pixelforge_id));
                $this->line($generation->pixelforge_id.': '.$updated->status->value);
            } catch (PixelforgeException $exception) {
                $this->warn($generation->pixelforge_id.': '.$exception->errorCode->value);

                if ($exception->errorCode === PixelforgeErrorCode::RateLimitExceeded) {
                    break;
                }
            } catch (Throwable $exception) {
                report($exception);
                $this->error($generation->pixelforge_id.': '.$exception->getMessage());
            }
        }

        return self::SUCCESS;
    }

    /** @return Collection<int, Generation> */
    private function quietGenerations(): Collection
    {
        return Generation::query()
            ->quietSince(now()->subSeconds((int) $this->option('stale-after-seconds')))
            ->limit((int) $this->option('limit'))
            ->get();
    }

    private function recoverLostSubmissions(RejectGeneration $reject): void
    {
        $lost = Generation::query()
            ->unsubmittedSince(now()->subMinutes(self::SUBMISSION_LOST_AFTER_MINUTES))
            ->get();

        foreach ($lost as $generation) {
            if ($this->pastRetryWindow($generation)) {
                $reject->handle($generation);
                $this->line($generation->uuid.': rejected (gave up)');

                continue;
            }

            $generation->touch();
            SubmitGeneration::dispatch($generation);
            $this->line($generation->uuid.': re-queued');
        }
    }

    private function pastRetryWindow(Generation $generation): bool
    {
        return $generation->created_at->addMinutes(SubmitGeneration::GIVE_UP_AFTER_MINUTES)->isPast();
    }
}
