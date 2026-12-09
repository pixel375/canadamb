<?php

namespace Tests\Feature;

use App\Mail\ActivityEmail;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ActivityEmailRenderingTest extends TestCase
{
    public function test_activity_email_renders_the_right_body_and_destination_for_both_kinds(): void
    {
        foreach ([
            [true, 'message', 'private message', 'messages'],
            [false, 'notification', 'account notification', 'notifications'],
        ] as [$privateMessage, $subject, $body, $path]) {
            $destination = 'https://canadamb.ca/account/'.$path;

            $sent = Mail::mailer('array')->to('activity@example.test')
                ->send(new ActivityEmail($privateMessage, $destination));
            $this->assertNotNull($sent);

            $email = $sent->getSymfonySentMessage()->getOriginalMessage();
            $text = $email->getTextBody();
            $this->assertNotNull($text);
            $this->assertSame('New CanadaMB '.$subject, $email->getSubject());
            $this->assertStringContainsString('You have a new '.$body.' on CanadaMB.', $text);
            $this->assertStringContainsString($destination, $text);
            $this->assertStringNotContainsString(
                $privateMessage ? 'new account notification' : 'new private message',
                $text,
            );
        }
    }
}
