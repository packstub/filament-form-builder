<?php

use Filament\Facades\Filament;
use Packstub\FormBuilder\Filament\Resources\FormResource\Pages\CreateForm;
use Packstub\FormBuilder\Models\Form;

use function Pest\Livewire\livewire;

/**
 * A public form with one text field carrying the given extra rules,
 * stored directly (as an import or an older version could have).
 *
 * @param  array<int, string>  $rules
 */
function formWithRules(array $rules): Form
{
    return Form::query()->create([
        'name' => 'Lookup',
        'slug' => 'lookup',
        'fields' => [field('text', 'Value', ['key' => 'value', 'rules' => $rules])],
    ]);
}

function validateValue(string $value): int
{
    return test()->postJson('/forms/lookup/validate', ['_fb_fields' => ['value'], 'value' => $value])->status();
}

it('ignores database rules from a form editor with tenancy, so a visitor cannot probe tables', function (string $rule): void {
    $this->rebootWith([
        'packstub-form-builder.tenancy.enabled' => true,
        'packstub-form-builder.tenancy.resolver' => fn () => 7,
    ]);
    createUser(['email' => 'admin@example.com']);
    formWithRules([$rule]);

    expect(validateValue('admin@example.com'))->toBe(200)
        ->and(validateValue('nobody@example.com'))->toBe(200);
})->with([
    'exists:users,email',
    'unique:users,email',
    'EXISTS:users,email',
    'ex_ists:users,email',
    'exists:missing_table,col',
    'exists:sqlite.users,email',
]);

it('keeps ordinary rules from a form editor with tenancy', function (): void {
    $this->rebootWith([
        'packstub-form-builder.tenancy.enabled' => true,
        'packstub-form-builder.tenancy.resolver' => fn () => 7,
    ]);
    formWithRules(['max:5', 'starts_with:a']);

    expect(validateValue('abc'))->toBe(200)
        ->and(validateValue('abcdefgh'))->toBe(422)
        ->and(validateValue('bcd'))->toBe(422);
});

it('keeps every rule outside tenancy', function (): void {
    createUser(['email' => 'admin@example.com']);
    formWithRules(['exists:users,email']);

    expect(validateValue('admin@example.com'))->toBe(200)
        ->and(validateValue('nobody@example.com'))->toBe(422);
});

it('takes the rule names from validation.allowed_rules', function (): void {
    config(['packstub-form-builder.validation.allowed_rules' => ['max']]);
    createUser(['email' => 'admin@example.com']);
    formWithRules(['exists:users,email', 'max:3']);

    expect(validateValue('abc'))->toBe(200)
        ->and(validateValue('abcd'))->toBe(422);
});

it('drops an invalid pattern instead of failing the page', function (): void {
    formWithRules(['regex:/[a-/']);

    expect(validateValue('abc'))->toBe(200);
});

it('refuses a rule the editor may not add', function (string $rule): void {
    config(['packstub-form-builder.validation.allowed_rules' => ['max', 'regex']]);
    Filament::setCurrentPanel('admin');
    $this->actingAs(createUser());

    livewire(CreateForm::class)
        ->fillForm([
            'name' => 'Lookup',
            'fields' => [
                ['type' => 'text', 'data' => ['label' => 'Value', 'key' => 'value', 'rules' => ['max:10', $rule]]],
            ],
        ])
        ->call('create')
        ->assertHasFormErrors(['fields.0.data.rules.1']);

    expect(Form::query()->count())->toBe(0);
})->with([
    'exists:users,email',
    'regex:/[a-/',
]);
