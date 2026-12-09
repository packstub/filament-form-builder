<?php

namespace Packstub\FormBuilder\Listeners;

use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Packstub\FormBuilder\Events\SubmissionReceived;
use Packstub\FormBuilder\FormBuilder;
use Packstub\FormBuilder\Listeners\Concerns\ReportsFailures;
use Packstub\FormBuilder\Mail\Autoresponder;

class SendAutoresponder
{
    use ReportsFailures;

    protected function process(SubmissionReceived $event): void
    {
        if (FormBuilder::faking()) {
            return;
        }

        $form = $event->form;

        if (! FormBuilder::allowsAutoresponder() || ! (bool) $form->setting('autoresponder', false)) {
            return;
        }

        $key = $form->setting('autoresponder_field');
        $email = null;

        if (is_string($key) && $key !== '') {
            $email = $event->submission->value($key);
        } else {
            foreach ($form->inputFields() as $field) {
                if ($field->type::id() === 'email' && filled($event->submission->value($field->key))) {
                    $email = $event->submission->value($field->key);
                    break;
                }
            }
        }

        if (! is_string($email) || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return;
        }

        if (! $this->withinLimits($form->getKey(), $email)) {
            return;
        }

        $mailable = new Autoresponder($event->submission);
        $pending = Mail::to($email);

        config('packstub-form-builder.submissions.queue_notifications', true) && $event->submission->exists
            ? $pending->queue($mailable)
            : $pending->send($mailable);
    }

    /**
     * One more email to this address from this form, and from the form at
     * all, within "notifications.autoresponder_per_address" and
     * "autoresponder_per_form" ("attempts,minutes"; null: no limit). The
     * address is the visitor's to choose, so without a limit the form
     * would send as many emails to anyone as it is posted.
     */
    protected function withinLimits(mixed $formKey, string $email): bool
    {
        $limits = [
            'form-builder:autoresponder:'.$formKey.':'.sha1(strtolower(trim($email))) => config('packstub-form-builder.notifications.autoresponder_per_address', '1,60'),
            'form-builder:autoresponder:'.$formKey => config('packstub-form-builder.notifications.autoresponder_per_form', '500,1440'),
        ];

        $hits = [];

        foreach ($limits as $key => $limit) {
            if (! is_string($limit) || $limit === '') {
                continue;
            }

            [$attempts, $minutes] = array_map('intval', explode(',', $limit, 2) + [1 => 1]);

            if (RateLimiter::tooManyAttempts($key, max(1, $attempts))) {
                return false;
            }

            $hits[$key] = max(1, $minutes) * 60;
        }

        foreach ($hits as $key => $seconds) {
            RateLimiter::hit($key, $seconds);
        }

        return true;
    }
}
