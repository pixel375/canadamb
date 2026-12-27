<?php

namespace App\Http\Controllers;

use App\Mail\ContactSubmission;
use App\Models\Site;
use App\Support\NetworkUrl;
use App\Support\PrivateMail;
use App\Support\Turnstile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class ContactController extends Controller
{
    public function show(Request $request, Turnstile $turnstile)
    {
        $email = $this->recipient($request->attributes->get('site'));

        return view('pages.contact', ['email' => $email, 'formAvailable' => $this->available($turnstile, $email)]);
    }

    public function store(Request $request, Turnstile $turnstile)
    {
        $site = $request->attributes->get('site');
        $recipient = $this->recipient($site);
        try {
            $data = $request->validate([
                'email' => ['required', 'string', 'email:rfc', 'max:254'],
                'message' => ['required', 'string', 'max:3000'],
            ]);
        } catch (ValidationException $exception) {
            throw $exception->redirectTo('/contact#send-message');
        }

        if (! $this->available($turnstile, $recipient)) {
            return redirect('/contact#send-message')->withInput($data)
                ->withErrors(['message' => 'The online form is unavailable. Please use the email link.']);
        }

        try {
            Mail::mailer(PrivateMail::transport())->to($recipient)
                ->send(new ContactSubmission($site->name, $data['email'], $data['message']));
        } catch (TransportExceptionInterface) {
            Log::warning('Contact form mail transport unavailable.', ['portal' => $site->code]);

            return redirect('/contact#send-message')->withInput($data)
                ->withErrors(['message' => 'We could not confirm delivery. Try again or use the email link.']);
        }

        return redirect('/contact#send-message')->with('contact_status', 'Your message was sent.');
    }

    private function recipient(Site $site): ?string
    {
        $recipient = $site->contact_email ?: NetworkUrl::main()->contact_email;

        return filter_var($recipient, FILTER_VALIDATE_EMAIL) === false ? null : $recipient;
    }

    private function available(Turnstile $turnstile, ?string $recipient): bool
    {
        return $recipient !== null && config('mail.contact_form_enabled') && PrivateMail::smtpReady()
            && $turnstile->active('contact') && $turnstile->ready();
    }
}
