<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Config;

final class ConfigTest extends ApiTestCase
{
    public function testSplitKeysTrimsAndDropsEmptyEntries(): void
    {
        self::assertSame(
            ['app-current', 'app-stale1', 'app-stale2'],
            Config::splitKeys(' app-current , , app-stale1 ,app-stale2 ')
        );
    }

    public function testSplitKeysOfEmptyStringIsEmptyList(): void
    {
        self::assertSame([], Config::splitKeys(''));
        self::assertSame([], Config::splitKeys(' , , '));
    }

    public function testStaleAppKeysAreTheTailOfTheList(): void
    {
        $config = $this->config(['app-current', 'app-stale1', 'app-stale2']);
        self::assertSame(['app-stale1', 'app-stale2'], $config->staleAppKeys());
    }

    public function testASingleAppKeyHasNoStaleKeys(): void
    {
        self::assertSame([], $this->config(['app-current'])->staleAppKeys());
    }
}
