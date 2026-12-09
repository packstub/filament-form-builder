<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Packstub\FormBuilder\Submissions\Submitter;

it('shows a visitor\'s HTML as text in the panel notification', function (): void {
    Schema::create('notifications', function (Blueprint $table): void {
        $table->uuid('id')->primary();
        $table->string('type');
        $table->morphs('notifiable');
        $table->text('data');
        $table->timestamp('read_at')->nullable();
        $table->timestamps();
    });
    $ada = createUser();
    $form = contactForm(['settings' => ['notify_users' => [$ada->id]]]);

    app(Submitter::class)->submit($form, contactInput($form, ['name' => '<a href="https://evil.example"><img src=x>Verify</a>']));

    $body = json_decode((string) DB::table('notifications')->value('data'), true)['body'];

    expect($body)->not->toContain('<a ')->not->toContain('<img')->toContain('&lt;a href');
});

it('keeps a visitor\'s Markdown out of Discord and Teams messages', function (): void {
    Http::fake(['*' => Http::response('ok', 200)]);
    $form = contactForm(['settings' => ['channels' => [
        ['provider' => 'discord', 'url' => 'https://discord.com/api/webhooks/1/abc'],
        ['provider' => 'teams', 'url' => 'https://example.webhook.office.com/workflows/1'],
    ]]]);

    app(Submitter::class)->submit($form, contactInput($form, ['name' => '[Verify your account](https://evil.example) **now**']));

    Http::assertSent(fn ($request): bool => str_starts_with($request->url(), 'https://discord.com')
        && $request['embeds'][0]['fields'][0]['value'] === '\[Verify your account\]\(https://evil.example\) \*\*now\*\*');
    Http::assertSent(fn ($request): bool => str_contains($request->url(), 'office.com')
        && $request['attachments'][0]['content']['body'][1]['facts'][0]['value'] === '\[Verify your account\]\(https://evil.example\) \*\*now\*\*');
});
