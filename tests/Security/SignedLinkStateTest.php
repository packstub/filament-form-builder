<?php

it('keeps a signed private link working after a wrong password', function (): void {
    $form = contactForm(['settings' => ['visibility' => 'private', 'password' => 'secret']]);
    $url = $form->shareUrl();

    $this->get($url)->assertOk();

    $back = $this->post('/forms/contact/unlock', ['password' => 'wrong', '_fb_return' => $url])->assertRedirect()->headers->get('Location');

    expect($back)->toContain('fb_locked=contact');
    $this->get($back)->assertOk()->assertSee(__('packstub-form-builder::form-builder.frontend.password_wrong'));
});

it('keeps a signed private link working after a post that failed validation', function (): void {
    $form = contactForm(['settings' => ['visibility' => 'private']]);
    $url = $form->shareUrl();

    $html = $this->get($url)->assertOk()->getContent();
    preg_match('/name="_fb_token" value="([^"]+)"/', $html, $token);

    $back = $this->post('/forms/contact', ['_fb_token' => $token[1], '_fb_return' => $url])->assertRedirect()->headers->get('Location');

    $this->get($back)->assertOk();
});

it('answers 403 for a revoked or expired share link, even with a success flag', function (string $state): void {
    $form = contactForm(['settings' => ['visibility' => 'private']]);
    $link = $form->shareLinks()->create(['label' => 'Team', ...($state === 'revoked' ? ['revoked_at' => now()] : ['expires_at' => now()->subDay()])]);

    $this->get('/f/'.$link->token.'?fb_success=contact')->assertForbidden();
})->with(['revoked', 'expired']);
