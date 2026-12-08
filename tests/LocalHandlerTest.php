<?php

namespace Bayfront\SessionManager\Tests;

use Bayfront\SessionManager\Handlers\LocalHandler;
use PHPUnit\Framework\TestCase;

class LocalHandlerTest extends TestCase
{

    private string $root;

    private LocalHandler $handler;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/session-manager-tests-' . bin2hex(random_bytes(8)) . '/sessions';
        $this->handler = new LocalHandler($this->root);
    }

    protected function tearDown(): void
    {

        foreach (glob($this->root . '/*') ?: [] as $file) {
            unlink($file);
        }

        if (is_dir($this->root)) {
            rmdir($this->root);
            rmdir(dirname($this->root));
        }

    }

    public function testOpenCreatesPrivateDirectory(): void
    {
        $this->assertTrue($this->handler->open('', 'test'));
        $this->assertDirectoryExists($this->root);
        $this->assertSame('0700', substr(sprintf('%o', fileperms($this->root)), -4));
    }

    public function testWriteAndRead(): void
    {

        $this->handler->open('', 'test');

        $this->assertTrue($this->handler->write('abc123', 'data'));
        $this->assertSame('data', $this->handler->read('abc123'));
        $this->assertSame('0600', substr(sprintf('%o', fileperms($this->root . '/sess_abc123')), -4));

    }

    public function testReadMissingReturnsEmptyString(): void
    {
        $this->handler->open('', 'test');
        $this->assertSame('', $this->handler->read('missing'));
    }

    public function testReadZeroString(): void
    {
        $this->handler->open('', 'test');
        $this->handler->write('abc123', '0');
        $this->assertSame('0', $this->handler->read('abc123'));
    }

    public function testInvalidIdIsRejected(): void
    {

        $this->handler->open('', 'test');

        $this->assertFalse($this->handler->write('../escape', 'data'));
        $this->assertSame('', $this->handler->read('../escape'));
        $this->assertFalse($this->handler->validateId('../escape'));
        $this->assertTrue($this->handler->destroy('../escape'));
        $this->assertFileDoesNotExist(dirname($this->root) . '/escape');

    }

    public function testDestroy(): void
    {

        $this->handler->open('', 'test');
        $this->handler->write('abc123', 'data');

        $this->assertTrue($this->handler->destroy('abc123'));
        $this->assertSame('', $this->handler->read('abc123'));
        $this->assertTrue($this->handler->destroy('abc123')); // Not existing

    }

    public function testGc(): void
    {

        $this->handler->open('', 'test');
        $this->handler->write('old', 'data');
        $this->handler->write('new', 'data');

        touch($this->root . '/sess_old', time() - 100);

        $this->assertSame(1, $this->handler->gc(50));
        $this->assertFalse($this->handler->validateId('old'));
        $this->assertTrue($this->handler->validateId('new'));

    }

    public function testGcWithMissingDirectory(): void
    {
        $this->assertSame(0, $this->handler->gc(50));
    }

    public function testValidateIdDataIsReusedByRead(): void
    {

        $this->handler->open('', 'test');
        $this->handler->write('abc123', 'data');

        $this->assertTrue($this->handler->validateId('abc123'));

        unlink($this->root . '/sess_abc123'); // Prove read() does not access the file

        $this->assertSame('data', $this->handler->read('abc123'));
        $this->assertSame('', $this->handler->read('abc123')); // Only used once

    }

    public function testDestroyClearsPrefetchedData(): void
    {

        $this->handler->open('', 'test');
        $this->handler->write('abc123', 'data');

        $this->assertTrue($this->handler->validateId('abc123'));
        $this->handler->destroy('abc123');

        $this->assertSame('', $this->handler->read('abc123'));

    }

    public function testUpdateTimestamp(): void
    {

        $this->handler->open('', 'test');
        $this->handler->write('abc123', 'data');

        touch($this->root . '/sess_abc123', time() - 100);
        clearstatcache();

        $this->assertTrue($this->handler->updateTimestamp('abc123', 'data'));
        clearstatcache();
        $this->assertGreaterThan(time() - 10, filemtime($this->root . '/sess_abc123'));

    }

}
