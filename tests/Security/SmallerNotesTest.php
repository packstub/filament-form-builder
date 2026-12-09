<?php

use Illuminate\Validation\ValidationException;
use Packstub\FormBuilder\Models\Form;
use Packstub\FormBuilder\Submissions\SubmissionContext;
use Packstub\FormBuilder\Submissions\Submitter;

it('stores a date as Y-m-d and shows it in formats.date', function (): void {
    config(['packstub-form-builder.formats.date' => 'd/m/Y']);
    $form = Form::query()->create(['name' => 'D', 'slug' => 'd', 'fields' => [field('date', 'Day', ['key' => 'day']), field('datetime', 'When', ['key' => 'when'])]]);

    $submission = app(Submitter::class)->submit($form, ['day' => '2026-12-09T00:00:00', 'when' => '2026-12-09T10:30'], (new SubmissionContext)->trusted())->submission;

    expect($submission->value('day'))->toBe('2026-12-09')
        ->and($submission->value('when'))->toBe('2026-12-09 10:30:00')
        ->and($submission->formatted()['day']['value'])->toBe('09/12/2026');
});

it('never lets a file field raise the upload limit', function (): void {
    config(['packstub-form-builder.uploads.max_kb' => 100]);
    $form = Form::query()->create(['name' => 'F', 'slug' => 'f', 'fields' => [
        field('file', 'Big', ['key' => 'big', 'max_kb' => 999999]),
        field('file', 'Small', ['key' => 'small', 'max_kb' => 10]),
    ]]);

    expect($form->field('big')->type->maxKb($form->field('big')))->toBe(100)
        ->and($form->field('small')->type->maxKb($form->field('small')))->toBe(10);
});

it('accepts nothing in a choice field without choices', function (mixed $value): void {
    $form = Form::query()->create(['name' => 'C', 'slug' => 'c', 'fields' => [field('select', 'Pick', ['key' => 'pick', 'choices' => []])]]);

    expect(fn () => app(Submitter::class)->submit($form, ['pick' => $value], (new SubmissionContext)->trusted()))
        ->toThrow(ValidationException::class);
})->with(['anything', [['a' => ['b' => 'c']]]]);
