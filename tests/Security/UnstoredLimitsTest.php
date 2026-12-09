<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Packstub\FormBuilder\Exceptions\FormClosedException;
use Packstub\FormBuilder\Models\Form;
use Packstub\FormBuilder\Submissions\SubmissionContext;
use Packstub\FormBuilder\Submissions\Submitter;
use Packstub\FormBuilder\Tests\Fixtures\RecordingSink;

function unstoredForm(array $attributes = []): Form
{
    config()->set('packstub-form-builder.sinks', [RecordingSink::class]);

    return contactForm(['store_submissions' => false, ...$attributes]);
}

function visitor(): SubmissionContext
{
    return new SubmissionContext(ip: '10.0.0.1', userAgent: 'Pest');
}

it('closes a form that does not store submissions once max_submissions is reached', function (): void {
    $form = unstoredForm(['settings' => ['max_submissions' => 2]]);

    app(Submitter::class)->submit($form, contactInput($form), visitor());
    app(Submitter::class)->submit($form, contactInput($form), new SubmissionContext(ip: '10.0.0.2'));

    expect(fn () => app(Submitter::class)->submit($form, contactInput($form), new SubmissionContext(ip: '10.0.0.3')))
        ->toThrow(FormClosedException::class)
        ->and(RecordingSink::$received)->toHaveCount(2)
        ->and($form->closedReason())->not->toBeNull();
});

it('takes one submission per person on a form that does not store submissions', function (): void {
    $form = unstoredForm(['settings' => ['one_per_person' => true]]);

    app(Submitter::class)->submit($form, contactInput($form), visitor());

    expect(fn () => app(Submitter::class)->submit($form, contactInput($form), visitor()))
        ->toThrow(FormClosedException::class)
        ->and(RecordingSink::$received)->toHaveCount(1);
});

it('fills a share link of a form that does not store submissions', function (): void {
    $form = unstoredForm(['settings' => ['visibility' => 'private']]);
    $link = $form->shareLinks()->create(['label' => 'Team', 'max_submissions' => 1]);

    app(Submitter::class)->submit($form, contactInput($form, ['_fb_link' => $link->token]), visitor());

    expect($link->fresh()->status())->toBe('full')
        ->and(fn () => app(Submitter::class)->submit($form, contactInput($form, ['_fb_link' => $link->token]), new SubmissionContext(ip: '10.0.0.9')))
        ->toThrow(FormClosedException::class);
});

it('keeps the uploads a sink was handed when pruning', function (): void {
    Storage::fake('local');
    $form = unstoredForm(['fields' => [field('file', 'CV', ['key' => 'cv'])]]);

    app(Submitter::class)->submit($form, [
        'cv' => [UploadedFile::fake()->create('cv.pdf', 10, 'application/pdf')],
    ], (new SubmissionContext)->trusted());
    $path = RecordingSink::$received[0]->value('cv')[0];

    $this->travel(30)->days();
    $this->artisan('form-builder:prune')->assertSuccessful();

    Storage::disk('local')->assertExists($path);
});
