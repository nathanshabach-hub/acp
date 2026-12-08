<?php
declare(strict_types=1);

namespace App\Test\TestCase\Deployment;

use App\Deployment\StageProgramDemo;
use Cake\Http\Exception\ServiceUnavailableException;
use Cake\TestSuite\TestCase;

final class StageProgramDemoTest extends TestCase
{
    private string $webroot;

    protected function setUp(): void
    {
        parent::setUp();
        $this->webroot = sys_get_temp_dir() . '/stage-program-demo-' . bin2hex(random_bytes(8));
        mkdir($this->webroot . '/stage-program', 0700, true);
    }

    protected function tearDown(): void
    {
        foreach (['index.html', 'demo-build.txt'] as $file) {
            $path = $this->webroot . '/stage-program/' . $file;
            if (is_file($path)) {
                unlink($path);
            }
        }
        rmdir($this->webroot . '/stage-program');
        rmdir($this->webroot);
        parent::tearDown();
    }

    public function testOnlyMarkedDemoBuildIsUsed(): void
    {
        file_put_contents($this->webroot . '/stage-program/index.html', '<!doctype html>');
        file_put_contents($this->webroot . '/stage-program/demo-build.txt', "ACP_STAGE_PROGRAM_DEMO_V1\n");

        $this->assertSame('/acp_demo/stage-program/index.html', StageProgramDemo::url('/acp_demo/', $this->webroot));
    }

    public function testMissingBuildIsRejected(): void
    {
        $this->expectException(ServiceUnavailableException::class);
        StageProgramDemo::url('/acp_demo', $this->webroot);
    }

    public function testInvalidBuildIsRejected(): void
    {
        file_put_contents($this->webroot . '/stage-program/index.html', '<!doctype html>');
        file_put_contents($this->webroot . '/stage-program/demo-build.txt', 'wrong build');

        $this->expectException(ServiceUnavailableException::class);
        StageProgramDemo::url('/acp_demo', $this->webroot);
    }
}
