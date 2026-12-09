<?php

use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Mail;
use Packstub\FormBuilder\Models\FormSubmission;
use Packstub\FormBuilder\Tests\Fixtures\RecordingSink;
use Symfony\Component\Mailer\Exception\TransportException;

/**
 * The mailer fails on every send, as with an SMTP server that is down.
 */
function breakTheMailer(): void
{
    Mail::shouldReceive('to')->andThrow(new TransportException('Connection could not be established'));
}

it('hands a submission that is not stored to the sinks when the mailer fails', function (): void {
    config()->set('packstub-form-builder.sinks', [RecordingSink::class]);
    Exceptions::fake();
    $form = contactForm([
        'store_submissions' => false,
        'notification_emails' => ['inbox@example.com'],
        'settings' => ['autoresponder' => true],
    ]);
    breakTheMailer();

    $this->post('/forms/contact', contactInput($form))->assertRedirect();

    expect(RecordingSink::$received)->toHaveCount(1)
        ->and(RecordingSink::$received[0]->value('name'))->toBe('Ada Lovelace');
    Exceptions::assertReported(TransportException::class);
});

it('accepts a stored submission when the mailer fails on the sync queue', function (): void {
    config()->set('packstub-form-builder.sinks', [RecordingSink::class]);
    Exceptions::fake();
    $form = contactForm(['notification_emails' => ['inbox@example.com'], 'settings' => ['autoresponder' => true]]);
    breakTheMailer();

    $this->post('/forms/contact', contactInput($form))->assertRedirect()->assertSessionHasNoErrors();

    expect(FormSubmission::query()->count())->toBe(1)
        ->and(RecordingSink::$received)->toHaveCount(1);
});
