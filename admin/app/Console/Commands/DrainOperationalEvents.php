<?php

namespace App\Console\Commands;

use App\Services\IncidentRecorder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Redis;
use JsonException;
use Throwable;

class DrainOperationalEvents extends Command
{
    protected $signature = 'gogate:drain-operational-events {--limit=500 : Maximum operational events to drain}';

    protected $description = 'Drain Gateway operational events from Redis into incident history';

    public function handle(IncidentRecorder $recorder): int
    {
        $limit = max(1, min(5000, (int) $this->option('limit')));
        $lock = Cache::lock('gogate:drain-operational-events', 120);
        if (! $lock->get()) {
            $this->info('Another operational event drain is already running.');

            return self::SUCCESS;
        }

        try {
            return $this->drain($recorder, $limit);
        } finally {
            $lock->release();
        }
    }

    private function drain(IncidentRecorder $recorder, int $limit): int
    {
        $drained = 0;
        $queue = 'gogate:operational-events';
        $processing = 'gogate:operational-events:processing';
        $deadLetter = 'gogate:operational-events:dead-letter';

        foreach (Redis::connection()->lRange($processing, 0, $limit - 1) as $pending) {
            $result = $this->process($pending, $recorder, $processing, $deadLetter);
            if ($result === null) {
                return self::FAILURE;
            }
            $drained += $result;
        }

        while ($drained < $limit) {
            $raw = Redis::connection()->rPopLPush($queue, $processing);
            if (! is_string($raw) || $raw === '') {
                break;
            }
            $result = $this->process($raw, $recorder, $processing, $deadLetter);
            if ($result === null) {
                return self::FAILURE;
            }
            $drained += $result;
        }

        $this->info("Drained {$drained} operational events.");

        return self::SUCCESS;
    }

    private function process(string $raw, IncidentRecorder $recorder, string $processing, string $deadLetter): ?int
    {
        try {
            $payload = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            Redis::connection()->multi()
                ->lRem($processing, $raw, 1)
                ->rPush($deadLetter, $raw)
                ->exec();
            $this->error('Moved malformed operational event to dead-letter queue: '.$exception->getMessage());

            return 0;
        }

        if (! is_array($payload)) {
            Redis::connection()->multi()
                ->lRem($processing, $raw, 1)
                ->rPush($deadLetter, $raw)
                ->exec();
            $this->error('Moved non-object operational event to dead-letter queue.');

            return 0;
        }

        try {
            $recorder->record($payload);
            Redis::connection()->lRem($processing, 1, $raw);
        } catch (Throwable $exception) {
            $this->error('Operational event remains queued for retry: '.$exception->getMessage());

            return null;
        }

        return 1;
    }
}
