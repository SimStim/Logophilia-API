<?php

declare(strict_types=1);

namespace App\Services;

final class EmailVerifier
{
    private const int SMTP_TIMEOUT = 5;

    /** @var \Closure(string): ?string */
    private readonly \Closure $check;

    /**
     * @param null|\Closure(string): ?string $check
     *        Test seam: replaces DNS/SMTP verification when supplied.
     */
    public function __construct(?\Closure $check = null)
    {
        $this->check = $check ?? static fn(string $email): ?string => self::verifyAddress($email);
    }

    /**
     * Returns an error message when the address cannot be used, or null when it can.
     */
    public function verify(string $email): ?string
    {
        return ($this->check)($email);
    }

    private static function verifyAddress(string $email): ?string
    {
        if (strpbrk(string: $email, characters: "\r\n") !== false) {
            return 'The email address contains invalid characters.';
        }
        if (!self::domainExists($email)) {
            return "The email domain could not be found.";
        }
        if (self::smtpAccepts($email) === false) {
            return "The email server did not accept the address.";
        }
        return null;
    }

    private static function domainExists(string $email): bool
    {
        $parts = explode(separator: '@', string: $email);
        if (count($parts) !== 2) return false;
        $domain = $parts[1];
        // Check MX records
        if (!getmxrr(hostname: $domain, hosts: $mxHosts)) {
            if (!checkdnsrr(hostname: $domain, type: 'A'))
                return false;
        }
        return true;
    }

    private static function smtpAccepts(string $email): bool
    {
        $parts = explode(separator: '@', string: $email);
        if (count($parts) !== 2)
            return false;
        $domain = $parts[1];
        $mxHosts = [];
        $mxWeights = [];
        if (!getmxrr(hostname: $domain, hosts: $mxHosts, weights: $mxWeights))
            $mxHosts = [$domain];
        if (!empty($mxWeights))
            array_multisort($mxWeights, SORT_ASC, $mxHosts);
        foreach ($mxHosts as $mx) {
            $sock = @fsockopen(
                hostname: $mx,
                port: 25,
                error_code: $errno,
                error_message: $errstr,
                timeout: self::SMTP_TIMEOUT
            );
            if (!$sock) continue;
            stream_set_timeout(stream: $sock, seconds: self::SMTP_TIMEOUT);
            $response = fgets(stream: $sock, length: 1024);
            if (!$response || !str_starts_with(haystack: $response, needle: '220')) {
                fclose($sock);
                continue;
            }
            fwrite($sock, data: "HELO logophilia.eu\r\n");
            fgets(stream: $sock, length: 1024);
            fwrite($sock, data: "MAIL FROM:<verify@logophilia.eu>\r\n");
            fgets(stream: $sock, length: 1024);
            fwrite($sock, data: "RCPT TO:<$email>\r\n");
            $response = fgets(stream: $sock, length: 1024);
            fwrite(stream: $sock, data: "QUIT\r\n");
            fclose(stream: $sock);
            if ($response
                && (str_starts_with(haystack: $response, needle: '250')
                    || str_starts_with(haystack: $response, needle: '251')))
                return true;
            if ($response && str_starts_with($response, '550'))
                return false;
            // Other responses: inconclusive, accept the email (greylisting, etc.)
            return true;
        }
        // Could not connect to any MX - fall back to domain check only
        return self::domainExists($email);
    }
}
