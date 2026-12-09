<?php

use Illuminate\Support\Facades\Hash;
use Packstub\FormBuilder\Models\Form;
use Packstub\FormBuilder\Submissions\ProtectionToken;
use Packstub\FormBuilder\Tests\Fixtures\RecordingSink;
use Packstub\FormBuilder\Tests\Fixtures\Team;
use Packstub\FormBuilder\Tests\Fixtures\User;
use Packstub\FormBuilder\Tests\TestCase;

pest()->extend(TestCase::class)->in('Feature', 'Security');

pest()->beforeEach(function (): void {
    RecordingSink::$received = [];
});

/**
 * @param  array<string, mixed>  $attributes
 */
function createUser(array $attributes = []): User
{
    $sequence = User::query()->count() + 1;

    return User::query()->create([
        'name' => "User {$sequence}",
        'email' => "user{$sequence}@example.com",
        'password' => Hash::make('secret'),
        ...$attributes,
    ]);
}

/**
 * One builder item.
 *
 * @param  array<string, mixed>  $data
 * @return array{type: string, data: array<string, mixed>}
 */
function field(string $type, string $label, array $data = []): array
{
    return ['type' => $type, 'data' => ['label' => $label, ...$data]];
}

/**
 * A contact form: name, email (required), message, newsletter opt-in.
 *
 * @param  array<string, mixed>  $attributes
 */
function contactForm(array $attributes = []): Form
{
    return Form::query()->create([
        'name' => 'Contact',
        'slug' => 'contact',
        'fields' => [
            field('text', 'Name', ['required' => true, 'width' => 'half']),
            field('email', 'Email', ['required' => true, 'width' => 'half']),
            field('select', 'Topic', ['choices' => ['sales' => 'Sales', 'support' => 'Support']]),
            field('textarea', 'Message', ['required' => true, 'rows' => 5]),
            field('checkbox', 'Newsletter', ['key' => 'newsletter']),
            field('checkboxes', 'Interests', ['choices' => ['php' => 'PHP', 'js' => 'JavaScript']]),
            field('hidden', 'Source', ['key' => 'source', 'default' => 'website']),
            field('heading', 'Almost done'),
        ],
        ...$attributes,
    ]);
}

/**
 * Valid input for contactForm(), with the protection token.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function contactInput(Form $form, array $overrides = []): array
{
    return [
        'name' => 'Ada Lovelace',
        'email' => 'Ada@Example.com',
        'topic' => 'sales',
        'message' => 'Hello there',
        'interests' => ['php'],
        app(ProtectionToken::class)->field() => app(ProtectionToken::class)->make($form),
        ...$overrides,
    ];
}

function section(string $label, array $fields, array $data = []): array
{
    return ['type' => 'section', 'data' => ['label' => $label, 'fields' => $fields, ...$data]];
}

function wizardForm(array $settings = ['mode' => 'wizard']): Form
{
    return Form::query()->create([
        'name' => 'Registration',
        'slug' => 'registration',
        'settings' => $settings,
        'fields' => [
            field('paragraph', 'Intro', ['text' => 'Welcome']),
            section('Attendee', [
                field('text', 'Name', ['required' => true]),
                field('email', 'Email', ['required' => true]),
            ], ['description' => 'Who is coming']),
            section('Ticket', [
                field('radio', 'Type', ['key' => 'type', 'choices' => ['free' => 'Free', 'paid' => 'Paid'], 'required' => true]),
                field('text', 'Voucher', ['key' => 'voucher']),
            ]),
            section('Payment', [
                field('text', 'Card holder', ['key' => 'holder', 'required' => true]),
            ], ['visibility' => 'when', 'visibility_rules' => [['field' => 'type', 'operator' => 'equals', 'value' => 'paid']]]),
            section('Hidden', [field('text', 'Ghost', ['key' => 'ghost'])], ['hidden' => true]),
        ],
    ]);
}

function conditionalForm(): Form
{
    return Form::query()->create([
        'name' => 'Conditional',
        'slug' => 'conditional',
        'fields' => [
            field('radio', 'Attendance', ['key' => 'attendance', 'choices' => ['in_person' => 'In person', 'virtual' => 'Virtual'], 'required' => true]),
            field('select', 'T-shirt', ['key' => 'tshirt', 'choices' => ['s' => 'S', 'm' => 'M'], 'required' => true,
                'visibility' => 'when', 'visibility_rules' => [['field' => 'attendance', 'operator' => 'equals', 'value' => 'in_person']]]),
            field('text', 'Allergies', ['key' => 'allergies', 'required' => true,
                'visibility' => 'when', 'visibility_rules' => [['field' => 'tshirt', 'operator' => 'is_not_empty']]]),
            field('text', 'Company', ['key' => 'company', 'required' => true,
                'requirement' => 'when', 'requirement_rules' => [['field' => 'attendance', 'operator' => 'equals', 'value' => 'virtual']]]),
            field('text', 'Never', ['key' => 'never', 'hidden' => true, 'required' => true]),
        ],
    ]);
}

/**
 * A workspace of the panel with tenancy (Fixtures\TeamPanelProvider), with its members.
 */
function createTeam(string $slug, User ...$members): Team
{
    $team = Team::query()->create(['name' => ucfirst($slug), 'slug' => $slug]);
    $team->users()->attach(array_map(fn (User $user): int => $user->id, $members));

    return $team;
}
