<?php

use Illuminate\Support\Facades\Http;
use Packstub\FormBuilder\Models\WebhookDelivery;
use Packstub\FormBuilder\Submissions\Submitter;
use Packstub\FormBuilder\Webhooks\OutboundUrl;

it('treats special-purpose addresses as not public', function (string $address): void {
    expect(OutboundUrl::isPublic($address))->toBeFalse();
})->with([
    'NAT64' => '64:ff9b::a9fe:a9fe',
    'local NAT64' => '64:ff9b:1::a9fe:a9fe',
    'site-local' => 'fec0::1',
    'IPv4-compatible' => '::a9fe:a9fe',
    'multicast v4' => '224.0.0.1',
    'multicast v4 admin' => '239.255.255.250',
    'multicast v6' => 'ff02::1',
    'loopback' => '127.0.0.1',
    'metadata' => '169.254.169.254',
]);

it('keeps public addresses public', function (string $address): void {
    expect(OutboundUrl::isPublic($address))->toBeTrue();
})->with(['93.184.216.34', '2606:2800:220:1:248:1893:25c8:1946']);

it('calls webhooks on ports 80 and 443 only when private networks are off', function (): void {
    config(['packstub-form-builder.webhooks.private_networks' => false]);

    expect(OutboundUrl::resolve('https://93.184.216.34/hook'))->not->toBeNull()
        ->and(OutboundUrl::resolve('http://93.184.216.34:80/hook'))->not->toBeNull()
        ->and(OutboundUrl::resolve('http://93.184.216.34:6379/hook'))->toBeNull()
        ->and(OutboundUrl::resolve('https://93.184.216.34:8443/hook'))->toBeNull();

    config(['packstub-form-builder.webhooks.ports' => [443, 8443]]);

    expect(OutboundUrl::resolve('https://93.184.216.34:8443/hook'))->not->toBeNull();
});

it('does not send a pinned webhook through a proxy', function (): void {
    config(['packstub-form-builder.webhooks.private_networks' => false]);
    $options = null;
    Http::fake(function ($request, array $requestOptions) use (&$options) {
        $options = $requestOptions;

        return Http::response('ok', 200);
    });
    $form = contactForm(['settings' => ['webhook_url' => 'https://93.184.216.34/hook']]);

    app(Submitter::class)->submit($form, contactInput($form));

    expect($options)->not->toBeNull()
        ->and($options['proxy'] ?? null)->toBe('')
        ->and($options['curl'][CURLOPT_RESOLVE][0] ?? null)->toBe('93.184.216.34:443:93.184.216.34');
});

it('does not retry inside the request on the sync queue', function (): void {
    Http::fake(['*' => Http::response('nope', 500)]);
    $form = contactForm(['settings' => ['webhook_url' => 'https://hooks.example.com/forms']]);

    app(Submitter::class)->submit($form, contactInput($form));

    Http::assertSentCount(1);
    expect(WebhookDelivery::query()->firstOrFail()->status)->toBe('failed');
});
