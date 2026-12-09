<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Packstub\FormBuilder\Models\Form;
use Packstub\FormBuilder\Submissions\SubmissionContext;
use Packstub\FormBuilder\Submissions\Submitter;
use Packstub\FormBuilder\Uploads\Uploads;

function cvForm(string $slug = 'cv'): Form
{
    return Form::query()->create(['name' => 'CV', 'slug' => $slug, 'fields' => [field('file', 'CV', ['key' => 'cv'])]]);
}

function submitCv(Form $form): string
{
    $result = app(Submitter::class)->submit($form, [
        'cv' => [UploadedFile::fake()->create('cv.pdf', 10, 'application/pdf')],
    ], (new SubmissionContext)->trusted());

    return $result->submission->value('cv')[0];
}

it('deletes a form\'s uploads with the form', function (): void {
    Storage::fake('local');
    $form = cvForm();
    $other = cvForm('other');
    $path = submitCv($form);
    $kept = submitCv($other);

    $form->delete();

    Storage::disk('local')->assertMissing($path);
    Storage::disk('local')->assertMissing(Uploads::directory($form));
    Storage::disk('local')->assertExists($kept);
});

it('prunes the upload directories of forms deleted without their model events', function (): void {
    Storage::fake('local');
    $form = cvForm();
    $other = cvForm('other');
    $path = submitCv($form);
    $kept = submitCv($other);

    Form::query()->whereKey($form->getKey())->delete();
    Storage::disk('local')->assertExists($path);

    $this->artisan('form-builder:prune')->assertSuccessful();

    Storage::disk('local')->assertMissing($path);
    Storage::disk('local')->assertExists($kept);
});
