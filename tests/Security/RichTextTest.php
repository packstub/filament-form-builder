<?php

use Filament\Facades\Filament;
use Packstub\FormBuilder\Filament\Resources\FormResource\Pages\EditForm;
use Packstub\FormBuilder\Filament\Resources\FormResource\RelationManagers\SubmissionsRelationManager;
use Packstub\FormBuilder\Models\Form;
use Packstub\FormBuilder\Models\FormSubmission;
use Packstub\FormBuilder\Submissions\SubmissionContext;
use Packstub\FormBuilder\Submissions\Submitter;

use function Pest\Livewire\livewire;

function storyForm(): Form
{
    return Form::query()->create([
        'name' => 'Story',
        'slug' => 'story',
        'fields' => [field('richtext', 'Story', ['key' => 'story'])],
    ]);
}

dataset('rich text payloads', [
    'handler without a space' => '<a href="https://x"onmouseover="alert(1)">A</a>',
    'unquoted javascript: link' => '<a href=javascript:alert(2)>B</a>',
    'entity-encoded scheme' => '<a href="jav&#x61;script:alert(3)">C</a>',
    'style overlay' => '<a href="https://x" style="position:fixed;inset:0;z-index:99999">D</a>',
    'handler on an allowed tag' => '<p onclick="alert(4)">E</p>',
]);

it('stores a visitor\'s rich text answer without handlers, scripts or styles', function (string $payload): void {
    $form = storyForm();

    $result = app(Submitter::class)->submit($form, ['story' => $payload], (new SubmissionContext)->trusted());
    $stored = strtolower((string) $result->submission->data['story']);

    expect($stored)->not->toContain('onmouseover')
        ->not->toContain('onclick')
        ->not->toContain('javascript')
        ->not->toContain('&#x61;')
        ->not->toContain('style=');
})->with('rich text payloads');

it('cleans a rich text answer stored by an earlier version before the panel shows it', function (string $payload): void {
    Filament::setCurrentPanel('admin');
    $this->actingAs(createUser());
    $form = storyForm();
    $submission = FormSubmission::query()->create([
        'form_id' => $form->id,
        'number' => 1,
        'data' => ['story' => $payload],
        'fields' => ['story' => ['type' => 'richtext', 'label' => 'Story']],
    ]);

    $html = strtolower((string) $form->field('story')->type->display($payload, $form->field('story')));

    expect($html)->not->toContain('onmouseover')
        ->not->toContain('onclick')
        ->not->toContain('javascript')
        ->not->toContain('&#x61;')
        ->not->toContain('style=');

    livewire(SubmissionsRelationManager::class, ['ownerRecord' => $form, 'pageClass' => EditForm::class])
        ->mountTableAction('view', $submission)
        ->assertDontSee('onmouseover', false)
        ->assertDontSee('javascript:', false)
        ->assertDontSee('position:fixed', false);
})->with('rich text payloads');

it('keeps the formatting and safe links', function (): void {
    $form = storyForm();

    $result = app(Submitter::class)->submit($form, [
        'story' => '<p>Hello <strong>you</strong>, see <a href="https://example.com/a">this</a> and <a href="mailto:a@example.com">mail</a></p><ul><li>one</li></ul>',
    ], (new SubmissionContext)->trusted());
    $stored = $result->submission->data['story'];

    expect($stored)->toContain('<strong>you</strong>')
        ->toContain('href="https://example.com/a"')
        ->toContain('href="mailto:a&#64;example.com"')
        ->toContain('<ul><li>one</li></ul>');
});
