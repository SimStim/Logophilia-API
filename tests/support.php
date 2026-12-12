<?php

declare(strict_types=1);

use App\Config;

require_once __DIR__ . '/../vendor/autoload.php';

/**
 * Configuration for the scratch directories used by the test suite.
 * Everything points outside the repository and no mail is ever sent.
 */
function test_config(string $base): Config
{
    return new Config(
        downloads: $base . '/downloads/',
        uploads: $base . '/uploads/',
        ratelimits: $base . '/ratelimit/',
        allowedOrigins: ['https://logophilia.eu', 'https://www.logophilia.eu'],
        allowedClients: [Config::APP_CLIENT_MARKER],
        rateLimitMax: 4,
        rateLimitWindow: 3600,
        maxUploadMb: 10,
        mailFrom: 'noreply@test.invalid',
        contactRecipient: 'contact@test.invalid',
        newsletterRecipient: 'newsletter@test.invalid',
        submissionFrom: 'postmaster@test.invalid',
        submissionRecipient: 'submission@test.invalid',
        websiteKey: '',
        appKeys: [],
    );
}

/** The same configuration with different API keys, for the auth tests. */
function test_config_with_keys(Config $base, string $websiteKey, string $rawAppKeys = ''): Config
{
    return new Config(
        downloads: $base->downloads,
        uploads: $base->uploads,
        ratelimits: $base->ratelimits,
        allowedOrigins: $base->allowedOrigins,
        allowedClients: $base->allowedClients,
        rateLimitMax: $base->rateLimitMax,
        rateLimitWindow: $base->rateLimitWindow,
        maxUploadMb: $base->maxUploadMb,
        mailFrom: $base->mailFrom,
        contactRecipient: $base->contactRecipient,
        newsletterRecipient: $base->newsletterRecipient,
        submissionFrom: $base->submissionFrom,
        submissionRecipient: $base->submissionRecipient,
        websiteKey: $websiteKey,
        appKeys: Config::splitKeys($rawAppKeys),
    );
}
