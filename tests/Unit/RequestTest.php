<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Http\Request;

final class RequestTest extends ApiTestCase
{
    public function testRouteStripsTheQueryString(): void
    {
        $request = $this->request(uri: '/download?fileName=loot.epub');

        self::assertSame('/download', $request->route());
    }

    public function testQueryReturnsStringsOnly(): void
    {
        $request = $this->request(query: ['fileName' => 'loot.epub', 'array' => ['x']]);

        self::assertSame('loot.epub', $request->query('fileName'));
        self::assertSame('', $request->query('array'));
        self::assertSame('', $request->query('missing'));
    }

    public function testPostTrimsAndRejectsArrays(): void
    {
        $request = $this->request(post: ['email' => ' reader@example.com ', 'array' => ['x']]);

        self::assertSame('reader@example.com', $request->post('email'));
        self::assertSame('', $request->post('array'));
    }

    public function testHeaderUsesTheHttpServerKey(): void
    {
        $request = $this->request(server: ['HTTP_X_API_KEY' => ' secret ', 'HTTP_ORIGIN' => 'https://logophilia.eu']);

        self::assertSame('secret', $request->header('X-Api-key'));
        self::assertSame('https://logophilia.eu', $request->header('Origin'));
        self::assertSame('', $request->header('Referer'));
    }

    public function testMarkedClientMatchesByExactValue(): void
    {
        $marker = 'eu.logophilia.hermes';

        self::assertTrue($this->request(server: ['HTTP_X_CLIENT' => $marker])->isMarkedClient([$marker]));
        self::assertFalse($this->request(server: ['HTTP_X_CLIENT' => $marker . '-x'])->isMarkedClient([$marker]));
        self::assertFalse($this->request()->isMarkedClient([$marker]));
    }

    public function testFilesArePassedThroughUntouched(): void
    {
        $files = ['manuscript' => ['error' => 0, 'size' => 3, 'tmp_name' => '/tmp/x', 'name' => 'a.txt']];

        self::assertSame($files, $this->request(files: $files)->files());
    }
}
