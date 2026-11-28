<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Monitoring\Data\MonitoringResultData;
use App\Domain\Monitoring\UseCases\ProcessMonitoringResult;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Validator;
use Throwable;

#[Signature('app:consume-monitor-results {--once : Process one message and exit} {--max-iterations=10000 : Stop after N iterations so Supervisor can restart the process and reclaim memory}')]
#[Description('Consume monitor results from Redis and persist them.')]
class ConsumeMonitorResults extends Command
{
    private const int SUMMARY_EVERY = 500;

    private int $processedSinceSummary = 0;

    private float $lastSummaryAt = 0.0;

    public function handle(ProcessMonitoringResult $useCase): int
    {
        if (! config('monitoring.results_consumer.enabled', true)) {
            $this->warn('Monitor results consumer is disabled by configuration.');

            return self::SUCCESS;
        }

        $this->lastSummaryAt = microtime(true);

        if ($this->option('once')) {
            $this->consumeOnce($useCase);

            return self::SUCCESS;
        }

        $this->info('Starting monitor results consumer...');

        $maxIterations = (int) $this->option('max-iterations');
        $iterations = 0;

        while (true) {
            $this->consumeOnce($useCase);
            $iterations++;

            if ($maxIterations > 0 && $iterations >= $maxIterations) {
                $this->flushSummary(force: true);
                $this->info("Reached {$maxIterations} iterations. Stopping to allow Supervisor to restart and reclaim memory.");
                break;
            }
        }

        return self::SUCCESS;
    }

    private function flushSummary(bool $force = false): void
    {
        if ($this->processedSinceSummary === 0) {
            return;
        }

        $elapsed = microtime(true) - $this->lastSummaryAt;
        if (! $force && $this->processedSinceSummary < self::SUMMARY_EVERY && $elapsed < 60.0) {
            return;
        }

        $this->info(sprintf(
            '[%s] Processed %d monitor results in %.1fs',
            now()->toDateTimeString(),
            $this->processedSinceSummary,
            max($elapsed, 0.1)
        ));

        $this->processedSinceSummary = 0;
        $this->lastSummaryAt = microtime(true);
    }

    private function consumeOnce(ProcessMonitoringResult $useCase): void
    {
        $queue = (string) config('monitoring.results_consumer.queue', 'monitoring:results');
        $failedQueue = (string) config('monitoring.results_consumer.failed_queue', 'monitoring:results:failed');
        $blockSeconds = (int) config('monitoring.results_consumer.block_seconds', 5);
        $maxAttempts = (int) config('monitoring.results_consumer.max_attempts', 5);

        /** @var array{0:string,1:string}|null $result */
        $result = Redis::brpop([$queue], $blockSeconds);
        if (! is_array($result) || count($result) < 2) {
            return;
        }

        $payload = json_decode($result[1], true);
        if (! is_array($payload)) {
            $this->warn('Skipping invalid monitor result payload: invalid JSON.');
            Log::warning('ConsumeMonitorResults: invalid JSON payload', ['raw' => substr($result[1], 0, 200)]);

            return;
        }

        $attempt = isset($payload['_attempt']) ? (int) $payload['_attempt'] : 1;
        unset($payload['_attempt']);

        $validator = Validator::make($payload, [
            'configuration_id' => ['required', 'integer', 'min:1'],
            'status' => ['required', 'string', 'in:up,down,slow'],
            'response_time_ms' => ['nullable', 'integer'],
            'error_message' => ['nullable', 'string', 'max:1000'],
            'metadata' => ['nullable', 'array'],
            'scheduled_at' => ['nullable', 'date'],
            'executed_at' => ['nullable', 'date'],
        ]);

        if ($validator->fails()) {
            $this->warn('Skipping invalid monitor result payload: '.$validator->errors()->first());
            Log::warning('ConsumeMonitorResults: validation failed', ['errors' => $validator->errors()->toArray(), 'payload' => $payload]);

            return;
        }

        $validated = $validator->validated();

        $dto = new MonitoringResultData(
            configurationId: $validated['configuration_id'],
            status: $validated['status'],
            responseTimeMs: $validated['response_time_ms'] ?? null,
            errorMessage: $validated['error_message'] ?? null,
            metadata: $validated['metadata'] ?? null,
            scheduledAt: $validated['scheduled_at'] ?? null,
            executedAt: $validated['executed_at'] ?? null,
        );

        try {
            $useCase->execute($dto);
            $this->processedSinceSummary++;
            $this->flushSummary();
        } catch (ModelNotFoundException) {
            $this->warn(sprintf('Skipping monitor result for missing configuration_id=%d.', $dto->configurationId));
            Log::warning('ConsumeMonitorResults: configuration not found, skipped', [
                'configuration_id' => $dto->configurationId,
            ]);
        } catch (Throwable $exception) {
            $retryPayload = $validated;
            $retryPayload['_attempt'] = $attempt + 1;

            if ($attempt >= $maxAttempts) {
                Redis::lpush($failedQueue, (string) json_encode($retryPayload, JSON_THROW_ON_ERROR));
                $this->error(sprintf(
                    'Failed to process monitor result for configuration_id=%d after %d attempts. Moved to %s. Last error: %s',
                    $dto->configurationId,
                    $attempt,
                    $failedQueue,
                    $exception->getMessage()
                ));
                Log::error('ConsumeMonitorResults: moved to failed queue', [
                    'configuration_id' => $dto->configurationId,
                    'attempts' => $attempt,
                    'error' => $exception->getMessage(),
                ]);

                return;
            }

            Redis::lpush($queue, (string) json_encode($retryPayload, JSON_THROW_ON_ERROR));
            $this->error(sprintf(
                'Failed to process monitor result for configuration_id=%d (attempt %d/%d). Requeued to %s. Error: %s',
                $dto->configurationId,
                $attempt,
                $maxAttempts,
                $queue,
                $exception->getMessage()
            ));
            Log::warning('ConsumeMonitorResults: processing failed, requeued', [
                'configuration_id' => $dto->configurationId,
                'attempt' => $attempt,
                'max_attempts' => $maxAttempts,
                'error' => $exception->getMessage(),
            ]);
        }
    }
}
