<?php

use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Packstub\FormBuilder\Livewire\FormBuilderForm;

it('hides a password-protected form\'s fields from the definition until it is unlocked', function (): void {
    contactForm(['settings' => ['password' => 'open-sesame']]);

    $locked = $this->getJson('/forms/contact/definition')->assertOk();

    expect($locked->json('fields'))->toBe([])
        ->and($locked->json('sections'))->toBe([])
        ->and($locked->json('protection.token'))->toBeNull()
        ->and($locked->json('protection.password'))->toBeTrue()
        ->and($locked->json('protection.locked'))->toBeTrue()
        ->and(json_encode($locked->json()))->not->toContain('Interests');

    $key = $this->postJson('/forms/contact/unlock', ['password' => 'open-sesame'])->assertOk()->json('key');

    $open = $this->getJson('/forms/contact/definition?_fb_key='.urlencode($key))->assertOk();

    expect($open->json('fields'))->not->toBe([])
        ->and($open->json('protection.token'))->toBeString()
        ->and($open->json('protection.locked'))->toBeFalse();
});

it('does not let the browser unlock the Livewire form', function (): void {
    contactForm(['settings' => ['password' => 'open-sesame']]);

    Livewire::test(FormBuilderForm::class, ['form' => 'contact'])
        ->assertSet('locked', true)
        ->set('locked', false);
})->throws(CannotUpdateLockedPropertyException::class);
