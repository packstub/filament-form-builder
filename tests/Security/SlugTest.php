<?php

use Filament\Facades\Filament;
use Packstub\FormBuilder\Facades\FormBuilder;
use Packstub\FormBuilder\Filament\Resources\FormResource\Pages\CreateForm;
use Packstub\FormBuilder\Models\Form;

use function Pest\Livewire\livewire;

beforeEach(function (): void {
    Filament::setCurrentPanel('admin');
    $this->actingAs(createUser());
});

it('refuses a slug that saves as one already taken', function (): void {
    contactForm(['slug' => 'contact-us']);

    livewire(CreateForm::class)
        ->fillForm(['name' => 'Other', 'slug' => 'contact_us'])
        ->call('create')
        ->assertHasFormErrors(['slug']);

    expect(Form::query()->count())->toBe(1);
});

it('gives a form whose name makes a taken slug a free one', function (): void {
    contactForm(['slug' => 'contact']);

    livewire(CreateForm::class)
        ->fillForm(['name' => 'Contact', 'slug' => ''])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Form::query()->pluck('slug')->sort()->values()->all())->toBe(['contact', 'contact-2']);
});

it('finds a form whose slug is all digits by its slug', function (): void {
    $first = contactForm(['slug' => 'first']);
    $digits = contactForm(['slug' => (string) ($first->id + 5)]);

    expect(FormBuilder::find((string) ($first->id + 5))?->is($digits))->toBeTrue()
        ->and(FormBuilder::find($first->id)?->is($first))->toBeTrue()
        ->and(FormBuilder::find((string) $first->id)?->is($first))->toBeTrue();
});
