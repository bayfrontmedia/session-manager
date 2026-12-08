<?php

namespace Bayfront\SessionManager\Tests;

use Bayfront\SessionManager\Handlers\RedisHandler;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Redis;

class RedisHandlerTest extends TestCase
{

    /**
     * @var Redis&MockObject
     */
    private Redis $redis;

    protected function setUp(): void
    {

        if (!extension_loaded('redis')) {
            $this->markTestSkipped('The redis extension is not loaded.');
        }

        $this->redis = $this->createMock(Redis::class);

    }

    public function testReadMissingReturnsEmptyString(): void
    {

        $this->redis->expects($this->once())
            ->method('get')
            ->with('prod:session:abc123')
            ->willReturn(false);

        $handler = new RedisHandler($this->redis, 3600, 'prod:session:');

        $this->assertSame('', $handler->read('abc123'));

    }

    public function testWriteWithExpiration(): void
    {

        $this->redis->expects($this->once())
            ->method('setex')
            ->with('abc123', 3600, 'data')
            ->willReturn(true);

        $handler = new RedisHandler($this->redis, 3600);

        $this->assertTrue($handler->write('abc123', 'data'));

    }

    public function testWriteWithoutExpiration(): void
    {

        $this->redis->expects($this->never())->method('setex');
        $this->redis->expects($this->once())
            ->method('set')
            ->with('abc123', 'data')
            ->willReturn(true);

        $handler = new RedisHandler($this->redis, 0);

        $this->assertTrue($handler->write('abc123', 'data'));

    }

    public function testDestroyUsesSingleCommand(): void
    {

        $this->redis->expects($this->never())->method('exists');
        $this->redis->expects($this->once())->method('del')->with('abc123')->willReturn(0);

        $handler = new RedisHandler($this->redis, 3600);

        $this->assertTrue($handler->destroy('abc123'));

    }

    public function testInvalidIdDoesNotQuery(): void
    {

        $this->redis->expects($this->never())->method('get');
        $this->redis->expects($this->never())->method('setex');
        $this->redis->expects($this->never())->method('del');

        $handler = new RedisHandler($this->redis, 3600);

        $this->assertSame('', $handler->read('bad id'));
        $this->assertFalse($handler->write('bad id', 'data'));
        $this->assertTrue($handler->destroy('bad id'));
        $this->assertFalse($handler->validateId('bad id'));

    }

    public function testValidateId(): void
    {

        $this->redis->method('get')->willReturnOnConsecutiveCalls('data', false);

        $handler = new RedisHandler($this->redis, 3600);

        $this->assertTrue($handler->validateId('abc123'));
        $this->assertFalse($handler->validateId('abc123'));

    }

    public function testValidateIdDataIsReusedByRead(): void
    {

        $this->redis->expects($this->once())->method('get')->with('abc123')->willReturn('data');
        $this->redis->expects($this->never())->method('exists');

        $handler = new RedisHandler($this->redis, 3600);

        $this->assertTrue($handler->validateId('abc123'));
        $this->assertSame('data', $handler->read('abc123'));

    }

    public function testPrefetchedDataIsOnlyUsedOnceAndForSameId(): void
    {

        $this->redis->expects($this->exactly(4))
            ->method('get')
            ->willReturnOnConsecutiveCalls('first', 'other', 'second', 'third');
        $this->redis->method('setex')->willReturn(true);

        $handler = new RedisHandler($this->redis, 3600);

        $this->assertTrue($handler->validateId('abc123')); // get: first
        $this->assertSame('other', $handler->read('def456')); // Different ID: get

        $this->assertTrue($handler->validateId('abc123')); // get: second
        $this->assertSame('second', $handler->read('abc123')); // Prefetched
        $this->assertSame('third', $handler->read('abc123')); // Only used once: get

    }

    public function testWriteClearsPrefetchedData(): void
    {

        $this->redis->expects($this->exactly(2))
            ->method('get')
            ->willReturnOnConsecutiveCalls('old', 'new');
        $this->redis->method('setex')->willReturn(true);

        $handler = new RedisHandler($this->redis, 3600);

        $this->assertTrue($handler->validateId('abc123'));
        $handler->write('abc123', 'new');
        $this->assertSame('new', $handler->read('abc123'));

    }

}
