<?php

namespace App\Http\Controllers;

use App\Mail\ContactSubmission;
use App\Models\Site;
use App\Support\NetworkUrl;
use App\Support\PrivateMail;
use App\Support\Turnstile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class ContactController extends Controller
{
    private const TOPICS = [
        'general' => ['General feedback', 'Include a brief description and the relevant page, if there is one.'],
        'safety' => ['Safety concern', 'Include the page or listing link and what happened.'],
        'community' => ['Discussion or event concern', 'Include a link to the discussion, comment or event and describe the concern.'],
        'business' => ['Business or job concern', 'Include the business or job posting link and what needs attention.'],
        'news' => ['News correction', 'Include the article link, the detail that needs correcting and a source if available.'],
        'privacy' => ['Privacy or account request', 'Tell us if you need access, a correction, deletion or other help. We will explain any identity verification needed.'],
        'copyright' => ['Copyright complaint', 'Identify the work, the exact page and your authority to report it.'],
        'appeal' => ['Moderation appeal', 'Include the decision or page reference and why it should be reconsidered.'],
        'accessibility' => ['Accessibility concern', 'Tell us which page or feature caused difficulty and what you were trying to do.'],
    ];

    private const FORM = '/contact#send-message';

    public function show(Request $request, Turnstile $turnstile)
    {
        $site = $request->attributes->get('site');
        $email = $this->recipient($site);
        $selected = $request->old('topic', $request->query->all()['topic'] ?? 'general');
        if (! is_string($selected) || ! isset(self::TOPICS[$selected])) {
            $selected = 'general';
        }

        return view('pages.contact', [
            'email' => $email,
            'portal' => $site->name,
            'topics' => self::TOPICS,
            'selected' => $selected,
            'formAvailable' => $this->available($turnstile, $email),
        ]);
    }

    public function store(Request $request, Turnstile $turnstile): RedirectResponse
    {
        $site = $request->attributes->get('site');
        $recipient = $this->recipient($site);
        try {
            $data = $request->validate([
                'topic' => ['required', 'string', Rule::in(array_keys(self::TOPICS))],
                'email' => ['required', 'string', 'email:rfc', 'max:254'],
                'message' => ['required', 'string', 'max:3000'],
                'contact_confirmation' => ['prohibited'],
            ]);
        } catch (ValidationException $exception) {
            if ($request->expectsJson()) {
                throw $exception;
            }

            return self::recover($request, $exception->errors());
        }

        if (! $this->available($turnstile, $recipient)) {
            return self::recover($request, ['contact' => 'The online form is unavailable.']);
        }

        $key = 'contact:recent:'.hash('sha256', implode("\0", [
            $site->code,
            strtolower($data['email']),
            $data['topic'],
            str_replace(["\r\n", "\r"], "\n", $data['message']),
        ]));
        $cache = Cache::store('database');
        if (! $cache->add($key, true, now()->addMinutes(10))) {
            return self::recover($request, ['contact' => 'An identical message was recently submitted. Please wait before trying again.']);
        }

        try {
            Mail::mailer(PrivateMail::transport())->to($recipient)
                ->send(new ContactSubmission($site->name, self::TOPICS[$data['topic']][0], $data['email'], $data['message']));
        } catch (TransportExceptionInterface) {
            $cache->forget($key);
            Log::warning('Contact form mail transport unavailable.', ['portal' => $site->code]);

            return self::recover($request, ['contact' => 'We could not confirm delivery. Try again or use the email link.']);
        }

        return redirect(self::FORM)->with('contact_status', 'Your message was sent.');
    }

    public static function recover(Request $request, array $errors): RedirectResponse
    {
        $input = [];
        foreach (['topic' => 40, 'email' => 254, 'message' => 3000] as $field => $limit) {
            $value = $request->input($field);
            if (is_string($value)) {
                $input[$field] = Str::substr($value, 0, $limit);
            }
        }

        return redirect(self::FORM)->withInput($input)->withErrors($errors);
    }

    private function recipient(Site $site): ?string
    {
        $recipient = $site->contact_email ?: NetworkUrl::main()->contact_email;

        return filter_var($recipient, FILTER_VALIDATE_EMAIL) === false ? null : $recipient;
    }

    private function available(Turnstile $turnstile, ?string $recipient): bool
    {
        return $recipient !== null && config('mail.contact_form_enabled') && PrivateMail::smtpReady()
            && ! config('network.staging') && $turnstile->active('contact') && $turnstile->ready();
    }
}
