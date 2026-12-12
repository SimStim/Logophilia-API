<?php

declare(strict_types=1);

namespace App\Services;

use App\Config;
use App\Http\Result;

final class ContactService
{
    public static function process(
        string $email,
        string $message,
        string $consent,
        string $ip,
        Config $config,
        ?EmailVerifier $verifier = null,
        ?Mailer $mailer = null,
    ): Result {
        $verifier ??= new EmailVerifier();
        $mailer ??= new Mailer();
        $error = $verifier->verify($email);
        if ($error !== null) return Result::json([
            'message' => strtoupper(string: $error),
            'status' => 'error'
        ], 422);

        $headers = [
            'From: ' . $config->mailFrom,
            'Reply-To: ' . $email,
            "Cc: $email",
            'Content-Type: text/plain; charset=UTF-8',
            'X-Mailer: Logophilia-Contact/1.0',
        ];
        $body = "Contact form submission from Logophilia.EU\n";
        $body .= "==========================================\n\n";
        $body .= "Email:   $email\n";
        $body .= "Message:\n$message\n\n";
        $body .= "---\n";
        $body .= "Consent: $consent\n";
        $body .= "IP: $ip\n";
        $body .= "Time: " . date(format: 'Y-m-d H:i:s T') . "\n";
        if (!$mailer->send(
            to: $config->contactRecipient,
            subject: "[Logophilia Contact]",
            body: $body,
            headers: $headers
        )) {
            return Result::json([
                'message' => strtoupper(string: 'Failed to send message. Please try again later.'),
                'status' => 'error'
            ], 500);
        }
        return Result::json([
            'message' => 'Message sent successfully.',
            'status' => 'success'
        ]);
    }
}
