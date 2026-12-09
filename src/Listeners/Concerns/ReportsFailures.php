<?php

namespace Packstub\FormBuilder\Listeners\Concerns;

use Packstub\FormBuilder\Events\SubmissionReceived;
use Throwable;

/**
 * A side effect of an accepted submission (an email, a notification, a
 * webhook, a chat message): when it fails, the failure is reported and
 * the other listeners and the response go on. The submission is already
 * accepted, and for a form that doesn't store submissions the sinks hold
 * its only copy.
 */
trait ReportsFailures
{
    public function handle(SubmissionReceived $event): void
    {
        try {
            $this->process($event);
        } catch (Throwable $e) {
            report($e);
        }
    }

    abstract protected function process(SubmissionReceived $event): void;
}
