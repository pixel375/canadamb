<?php

namespace App\Console\Commands;

use App\Support\NewsDraftPacket;
use Illuminate\Console\Command;
use Throwable;

final class InspectNewsDraftPacket extends Command
{
    protected $signature = 'news:inspect-draft-packet';

    protected $description = 'Validate a private daily packet from stdin without writing, publishing or contacting sources';

    public function handle(NewsDraftPacket $packet): int
    {
        try {
            $input = stream_get_contents(STDIN, 65537);
            if (strlen($input) > 65536) {
                return self::FAILURE;
            }
            $result = $packet->inspect(json_decode($input, true, 16, JSON_THROW_ON_ERROR));
            $this->line(json_encode($result, JSON_THROW_ON_ERROR));

            return $result['rejected'] === 0 ? self::SUCCESS : self::FAILURE;
        } catch (Throwable) {
            $this->error('Packet inspection unavailable or invalid.');

            return self::FAILURE;
        }
    }
}
