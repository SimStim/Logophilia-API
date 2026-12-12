<?php

declare(strict_types=1);

namespace App\Services;

use App\Config;
use App\Http\Result;

final class NewsletterService
{
    public static function process(string $email, string $consent, string $ip, Config $config): Result
    {
        $error = EmailVerifier::verify($email);
        if ($error !== null) return Result::json([
            'message' => strtoupper(string: $error),
            'status' => 'error'
        ], 422);

        $headers = [
            'From: ' . $config->mailFrom,
            "Cc: $email",
            'Content-Type: text/plain; charset=UTF-8',
            'X-Mailer: Logophilia-Newsletter/1.0',
        ];
        $body = "New newsletter subscriber: $email\n";
        $body .= "Consent: $consent\n";
        $body .= "IP: $ip\n";
        $body .= "Time: " . date(format: 'Y-m-d H:i:s T') . "\n";
        if (!Mailer::send(
            to: $config->newsletterRecipient,
            subject: "[Logophilia Newsletter New Subscriber]",
            body: $body,
            headers: $headers
        )) {
            return Result::json([
                'message' => strtoupper(string: 'Failed to subscribe. Please try again later.'),
                'status' => 'error'
            ], 500);
        }
        return Result::json([
            'message' => 'You are subscribed to the Logophilia newsletter.',
            'status' => 'success'
        ]);
    }
}
