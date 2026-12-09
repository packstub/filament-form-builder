<?php

use Illuminate\Support\Facades\Mail;
use Packstub\FormBuilder\Mail\Autoresponder;
use Packstub\FormBuilder\Models\Form;
use Packstub\FormBuilder\Submissions\SubmissionContext;
use Packstub\FormBuilder\Submissions\Submitter;

function autoresponderForm(array $settings = []): Form
{
    return contactForm(['settings' => ['autoresponder' => true, 'autoresponder_subject' => 'Thanks {name}', ...$settings]]);
}

function submitAs(Form $form, string $email, string $name = 'Ada Lovelace'): void
{
    app(Submitter::class)->submit($form, contactInput($form, ['email' => $email, 'name' => $name]), new SubmissionContext(ip: '10.0.0.'.random_int(1, 250)));
}

it('sends no autoresponder with tenancy unless the app allows it', function (): void {
    $this->rebootWith([
        'packstub-form-builder.tenancy.enabled' => true,
        'packstub-form-builder.tenancy.resolver' => fn () => 7,
    ]);
    Mail::fake();
    $form = autoresponderForm();

    submitAs($form, 'victim@example.org');
    Mail::assertNothingOutgoing();

    config(['packstub-form-builder.notifications.autoresponder' => true]);
    submitAs($form, 'visitor@example.org');
    Mail::assertQueued(Autoresponder::class, fn (Autoresponder $mail): bool => $mail->hasTo('visitor@example.org'));
});

it('sends one autoresponder per address and form within the window', function (): void {
    Mail::fake();
    $form = autoresponderForm();

    submitAs($form, 'victim@example.org');
    submitAs($form, 'VICTIM@example.org');
    submitAs($form, 'victim@example.org');

    Mail::assertQueuedCount(1);

    $this->travel(61)->minutes();
    submitAs($form, 'victim@example.org');

    Mail::assertQueuedCount(2);
});

it('caps the autoresponders a form sends a day', function (): void {
    config(['packstub-form-builder.notifications.autoresponder_per_form' => '3,1440']);
    Mail::fake();
    $form = autoresponderForm();

    foreach (range(1, 5) as $i) {
        submitAs($form, "visitor{$i}@example.org");
    }

    Mail::assertQueuedCount(3);
});

it('keeps links a visitor typed out of the autoresponder subject', function (string $name): void {
    Mail::fake();
    $form = autoresponderForm();

    submitAs($form, 'victim@example.org', $name);

    Mail::assertQueued(Autoresponder::class, function (Autoresponder $mail): bool {
        $subject = strtolower($mail->envelope()->subject);

        return ! str_contains($subject, 'evil') && ! str_contains($subject, 'http') && str_starts_with($subject, 'thanks');
    });
})->with([
    'Claim your prize at https://evil.example/win',
    'Claim your prize at evil.example/win',
    'Claim at www.evil.example',
    "Ada\nhttp://evil.example",
]);

it('keeps a visitor\'s name in the subject', function (): void {
    Mail::fake();

    submitAs(autoresponderForm(), 'ada@example.com', 'Ada Lovelace');

    Mail::assertQueued(Autoresponder::class, fn (Autoresponder $mail): bool => $mail->envelope()->subject === 'Thanks Ada Lovelace');
});
