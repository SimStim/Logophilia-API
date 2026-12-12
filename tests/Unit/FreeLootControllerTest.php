<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controllers\FreeLootController;

final class FreeLootControllerTest extends ApiTestCase
{
    public function testAnEmptyManifestIsStillASuccess(): void
    {
        $base = $this->tempDir('logophilia-loot-');
        mkdir($base . 'downloads', 0777, true);

        [$result, $body] = $this->respond(fn() => FreeLootController::processFreeLoot(
            $this->request(),
            $this->config(base: $base),
        ));

        self::assertTrue($result);
        self::assertSame(200, http_response_code());
        self::assertSame('success', $this->json($body)['status']);
        self::assertSame([], $this->json($body)['freeloot']);
    }

    public function testAnotherMethodIsRejected(): void
    {
        $base = $this->tempDir('logophilia-loot-');
        mkdir($base . 'downloads', 0777, true);

        [$result, $body] = $this->respond(fn() => FreeLootController::processFreeLoot(
            $this->request(method: 'POST'),
            $this->config(base: $base),
        ));

        self::assertFalse($result);
        self::assertSame(405, http_response_code());
        self::assertSame('METHOD NOT PERMITTED FOR THIS ROUTE.', $this->json($body)['message']);
    }
}
