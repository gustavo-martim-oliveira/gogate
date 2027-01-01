<?php

namespace App\Jobs;

use App\Services\SlackNotifier;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SendSlackNotificationJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [10, 60, 180];

    /**
     * @param  array<string, mixed>  $event
     */
    public function __construct(public readonly array $event) {}

    public function handle(SlackNotifier $notifier): void
    {
        $notifier->sendEvent($this->event);
    }
}
