<?php

it('counts wrong passwords per form, so one form cannot lock a visitor out of the others', function (): void {
    $this->rebootWith(['packstub-form-builder.submissions.throttle' => '3,1']);
    contactForm(['slug' => 'one', 'settings' => ['password' => 'secret']]);
    $two = contactForm(['slug' => 'two']);

    foreach (range(1, 3) as $i) {
        $this->postJson('/forms/one/unlock', ['password' => 'wrong'])->assertStatus(422);
    }

    $this->postJson('/forms/one/unlock', ['password' => 'wrong'])->assertStatus(429);
    $this->postJson('/forms/two', contactInput($two))->assertOk();
});

it('counts submits and password attempts apart', function (): void {
    $this->rebootWith(['packstub-form-builder.submissions.throttle' => '2,1']);
    $form = contactForm(['settings' => ['password' => 'secret']]);

    $this->postJson('/forms/contact/unlock', ['password' => 'wrong'])->assertStatus(422);
    $this->postJson('/forms/contact/unlock', ['password' => 'wrong'])->assertStatus(422);

    $this->postJson('/forms/contact', contactInput($form))->assertStatus(403);
});
