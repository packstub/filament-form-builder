<?php

use Illuminate\Support\Facades\Blade;
use Packstub\FormBuilder\Models\Form;

function linkedConsentForm(string $url, array $extra = []): Form
{
    return Form::query()->create([
        'name' => 'Terms',
        'slug' => 'terms',
        'fields' => [
            field('consent', 'I accept the', ['key' => 'terms', 'link_text' => 'terms', 'link_url' => $url]),
            field('textarea', 'Message', ['key' => 'message', ...$extra]),
        ],
    ]);
}

it('drops a consent link that is not a web address', function (string $url): void {
    $form = linkedConsentForm($url);

    expect($form->field('terms')->option('link_url'))->toBeNull()
        ->and(Blade::render('<x-form-builder::form form="terms" />'))->not->toContain('javascript')
        ->and(json_encode($this->getJson('/forms/terms/definition')->json()))->not->toContain('javascript');
})->with([
    'javascript:alert(document.domain)',
    'JavaScript:alert(1)',
    ' javascript:alert(1)',
    'data:text/html,<script>alert(1)</script>',
    '//evil.example/terms',
]);

it('keeps a consent link to a web page', function (): void {
    $form = linkedConsentForm('https://example.com/terms');

    expect($form->field('terms')->option('link_url'))->toBe('https://example.com/terms')
        ->and(Blade::render('<x-form-builder::form form="terms" />'))->toContain('href="https://example.com/terms"');
});

it('builds the embed\'s textarea rows as a number', function (): void {
    $script = file_get_contents(__DIR__.'/../../resources/js/embed.js');

    expect($script)->not->toContain("' rows=\"' + (opts.rows || 4) + '\"")
        ->toContain('parseInt(opts.rows, 10)');
});
