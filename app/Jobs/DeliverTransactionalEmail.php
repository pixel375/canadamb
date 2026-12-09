<?php

namespace App\Jobs;

use App\Support\TransactionalEmail;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

final class DeliverTransactionalEmail implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public readonly int $event) {}

    public function handle(): void
    {
        TransactionalEmail::deliver($this->event);
    }
}
