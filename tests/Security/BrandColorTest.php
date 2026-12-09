<?php

use Illuminate\Support\Facades\Blade;
use Packstub\FormBuilder\Filament\Resources\FormResource\Pages\CreateForm;
use Packstub\FormBuilder\Models\Form;

it('prints only a hex brand colour', function (string $color, ?string $expected): void {
    $form = contactForm(['settings' => ['brand_color' => $color]]);

    expect($form->brandColor())->toBe($expected);

    $html = Blade::render('<x-form-builder::form form="contact" />');

    expect($html)->not->toContain('position:fixed')->not->toContain('evil');
})->with([
    'overlay' => ['red;position:fixed;inset:0;z-index:2147483647;background:url(https://evil.example/x.png)', null],
    'six digits' => ['#1A2b3C', '#1A2b3C'],
    'three digits' => ['#abc', '#abc'],
    'a name' => ['red', null],
]);

it('refuses a brand colour that is not hex in the editor', function (): void {
    Filament\Facades\Filament::setCurrentPanel('admin');
    $this->actingAs(createUser());

    Pest\Livewire\livewire(CreateForm::class)
        ->fillForm(['name' => 'Brand', 'settings' => ['brand_color' => 'red;position:fixed']])
        ->call('create')
        ->assertHasFormErrors(['settings.brand_color']);

    expect(Form::query()->count())->toBe(0);
});
