<?php

namespace Tito10047\AltchaBundle\Tests\Functional;

use Symfony\Component\HttpFoundation\Request;
use Tito10047\AltchaBundle\Tests\App\KernelTestCase;

/**
 * @see https://github.com/tito10047/altcha-bundle/issues/79
 */
class AssetMapperControllerPathTest extends KernelTestCase
{
    public function testControllerPathIsRegisteredInAssetMapper(): void
    {
        $kernel = static::bootKernel(['configDir' => 'AssetMapper/config']);

        $asset = static::getContainer()->get('asset_mapper')
            ->getAsset('@tito10047/altcha-bundle/altcha_controller.js');

        $this->assertNotNull($asset, 'Controller path "@tito10047/altcha-bundle" is not registered in asset mapper');
        $this->assertSame(
            realpath(__DIR__.'/../../assets/controllers/altcha_controller.js'),
            realpath($asset->sourcePath),
        );

        $response = $kernel->handle(Request::create('/'));

        $this->assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        $this->assertStringContainsString('@tito10047/altcha-bundle/altcha_controller.js', (string) $response->getContent());
    }
}
