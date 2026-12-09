<?php

use Illuminate\Support\Facades\Blade;
use Livewire\Livewire;
use Packstub\FormBuilder\Livewire\FormBuilderForm;
use Packstub\FormBuilder\Models\Form;

function consentForm(array $consent = []): Form
{
    return Form::query()->create([
        'name' => 'Consent',
        'slug' => 'consent',
        'fields' => [
            field('text', 'Name', ['key' => 'name']),
            field('consent', 'Send me offers', ['key' => 'ads', ...$consent]),
            field('checkbox', 'Newsletter', ['key' => 'news', ...$consent]),
            field('toggle', 'Updates', ['key' => 'updates', ...$consent]),
        ],
    ]);
}

it('never ticks a consent or checkbox from the page URL', function (): void {
    consentForm();

    $html = $this->get('/forms/consent?ads=1&news=1&updates=1&name=Ada')->assertOk()->getContent();

    expect($html)->toContain('value="Ada"')
        ->and(preg_match_all('/<input[^>]*\schecked/', $html))->toBe(0);
});

it('never ticks a consent or checkbox from a stored default', function (): void {
    $form = consentForm(['default' => true]);

    expect($form->field('ads')->default)->toBeNull()
        ->and($form->field('news')->default)->toBeNull();

    $html = Blade::render('<x-form-builder::form form="consent" />');

    expect(preg_match_all('/<input[^>]*\schecked/', $html))->toBe(0);
});

it('never ticks a consent in the Livewire form from the URL or a default', function (): void {
    consentForm(['default' => true]);

    Livewire::withQueryParams(['ads' => '1', 'news' => '1', 'name' => 'Ada'])
        ->test(FormBuilderForm::class, ['form' => 'consent'])
        ->assertSet('data.name', 'Ada')
        ->assertSet('data.ads', false)
        ->assertSet('data.news', false);
});
