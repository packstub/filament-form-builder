<?php

namespace Packstub\FormBuilder\Webhooks;

use Packstub\FormBuilder\FormBuilder;

/**
 * Where the people who build forms may send webhooks and channel messages.
 * Unless config "webhooks.private_networks" allows it, only http(s) URLs
 * whose host resolves to public addresses, so a form can't make the server
 * call itself, the internal network or a cloud metadata endpoint and show
 * the answer in the deliveries log.
 */
final class OutboundUrl
{
    /**
     * Ranges PHP's filter lets through as public that still reach another
     * network or many hosts: NAT64 (an IPv4 address inside IPv6),
     * deprecated site-local, IPv4-compatible IPv6, and multicast.
     */
    private const BLOCKED = [
        '64:ff9b::/96', '64:ff9b:1::/48', 'fec0::/10', '::/96', 'ff00::/8', '224.0.0.0/4',
    ];

    /**
     * Whether webhooks may reach private, loopback and reserved addresses:
     * config "webhooks.private_networks", or when it is null (the default),
     * only outside tenancy, where the people who build forms are the
     * site's own.
     */
    public static function allowsPrivateNetworks(): bool
    {
        $allowed = config('packstub-form-builder.webhooks.private_networks');

        return $allowed === null ? FormBuilder::tenantColumn() === null : (bool) $allowed;
    }

    /**
     * The public address to connect to for a URL, or null when the URL may
     * not be called: not http(s), a host that doesn't resolve, or one that
     * resolves to any address outside the public internet.
     */
    public static function resolve(string $url): ?string
    {
        $parts = parse_url($url);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower(trim((string) ($parts['host'] ?? ''), '[]'));

        if (! in_array($scheme, ['http', 'https'], true) || $host === '') {
            return null;
        }

        $ports = config('packstub-form-builder.webhooks.ports', [80, 443]);
        $port = (int) ($parts['port'] ?? ($scheme === 'https' ? 443 : 80));

        if (is_array($ports) && ! in_array($port, array_map('intval', $ports), true)) {
            return null;
        }

        $addresses = filter_var($host, FILTER_VALIDATE_IP) !== false ? [$host] : self::lookup($host);

        if ($addresses === []) {
            return null;
        }

        foreach ($addresses as $address) {
            if (! self::isPublic($address)) {
                return null;
            }
        }

        return $addresses[0];
    }

    /**
     * Whether a URL may be called (see resolve()); always true when
     * private networks are allowed.
     */
    public static function allows(string $url): bool
    {
        return self::allowsPrivateNetworks() || self::resolve($url) !== null;
    }

    public static function isPublic(string $address): bool
    {
        if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE | FILTER_FLAG_GLOBAL_RANGE) === false) {
            return false;
        }

        foreach (self::BLOCKED as $range) {
            if (self::inRange($address, $range)) {
                return false;
            }
        }

        return true;
    }

    private static function inRange(string $address, string $range): bool
    {
        [$network, $bits] = explode('/', $range);
        $ip = inet_pton($address);
        $net = inet_pton($network);

        if ($ip === false || $net === false || strlen($ip) !== strlen($net)) {
            return false;
        }

        $bytes = intdiv((int) $bits, 8);
        $rest = (int) $bits % 8;

        if (substr($ip, 0, $bytes) !== substr($net, 0, $bytes)) {
            return false;
        }

        if ($rest === 0) {
            return true;
        }

        $mask = (0xFF << (8 - $rest)) & 0xFF;

        return (ord($ip[$bytes]) & $mask) === (ord($net[$bytes]) & $mask);
    }

    /**
     * @return array<int, string>
     */
    private static function lookup(string $host): array
    {
        $addresses = [];
        $v4 = @gethostbynamel($host);

        if (is_array($v4)) {
            $addresses = $v4;
        }

        $v6 = @dns_get_record($host, DNS_AAAA);

        foreach (is_array($v6) ? $v6 : [] as $record) {
            if (is_string($record['ipv6'] ?? null)) {
                $addresses[] = $record['ipv6'];
            }
        }

        return array_values(array_unique($addresses));
    }
}
