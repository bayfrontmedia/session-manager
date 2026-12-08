<?php

namespace Bayfront\SessionManager\Tests;

use Bayfront\SessionManager\Handlers\PredisHandler;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Predis\Client;
use Predis\Response\Status;

class PredisHandlerTest extends TestCase
{

    /**
     * @var Client&MockObject
     */
    private Client $client;

    protected function setUp(): void
    {
        $this->client = $this->getMockBuilder(Client::class)
            ->disableOriginalConstructor()
            ->addMethods(['get', 'set', 'setex', 'del', 'exists', 'expire'])
            ->getMock();
    }

    public function testKeyPrefix(): void
    {

        $this->client->expects($this->once())
            ->method('get')
            ->with('prod:session:abc123')
            ->willReturn('data');

        $handler = new PredisHandler($this->client, 3600, 'prod:session');

        $this->assertSame('data', $handler->read('abc123'));

    }

    public function testReadMissing(): void
    {

        $this->client->method('get')->willReturn(null);

        $handler = new PredisHandler($this->client, 3600);

        $this->assertSame('', $handler->read('abc123'));

    }

    public function testWriteWithExpiration(): void
    {

        $this->client->expects($this->once())
            ->method('setex')
            ->with('abc123', 3600, 'data')
            ->willReturn(Status::get('OK'));

        $handler = new PredisHandler($this->client, 3600);

        $this->assertTrue($handler->write('abc123', 'data'));

    }

    public function testWriteWithoutExpiration(): void
    {

        $this->client->expects($this->never())->method('setex');
        $this->client->expects($this->once())
            ->method('set')
            ->with('abc123', 'data')
            ->willReturn(Status::get('OK'));

        $handler = new PredisHandler($this->client, 0);

        $this->assertTrue($handler->write('abc123', 'data'));

    }

    public function testDestroyUsesSingleCommand(): void
    {

        $this->client->expects($this->never())->method('exists');
        $this->client->expects($this->once())->method('del')->with('abc123')->willReturn(0);

        $handler = new PredisHandler($this->client, 3600);

        $this->assertTrue($handler->destroy('abc123'));

    }

    public function testInvalidIdDoesNotQuery(): void
    {

        $this->client->expects($this->never())->method('get');
        $this->client->expects($this->never())->method('setex');
        $this->client->expects($this->never())->method('del');

        $handler = new PredisHandler($this->client, 3600);

        $this->assertSame('', $handler->read('bad id'));
        $this->assertFalse($handler->write('bad id', 'data'));
        $this->assertTrue($handler->destroy('bad id'));
        $this->assertFalse($handler->validateId('bad id'));

    }

    public function testValidateId(): void
    {

        $this->client->method('get')->willReturnOnConsecutiveCalls('data', null);

        $handler = new PredisHandler($this->client, 3600);

        $this->assertTrue($handler->validateId('abc123'));
        $this->assertFalse($handler->validateId('abc123'));

    }

    public function testValidateIdDataIsReusedByRead(): void
    {

        $this->client->expects($this->once())->method('get')->with('abc123')->willReturn('data');
        $this->client->expects($this->never())->method('exists');

        $handler = new PredisHandler($this->client, 3600);

        $this->assertTrue($handler->validateId('abc123'));
        $this->assertSame('data', $handler->read('abc123'));

    }

    public function testPrefetchedDataIsOnlyUsedOnceAndForSameId(): void
    {

        $this->client->expects($this->exactly(4))
            ->method('get')
            ->willReturnOnConsecutiveCalls('first', 'other', 'second', 'third');
        $this->client->method('setex')->willReturn(Status::get('OK'));

        $handler = new PredisHandler($this->client, 3600);

        $this->assertTrue($handler->validateId('abc123')); // get: first
        $this->assertSame('other', $handler->read('def456')); // Different ID: get

        $this->assertTrue($handler->validateId('abc123')); // get: second
        $this->assertSame('second', $handler->read('abc123')); // Prefetched
        $this->assertSame('third', $handler->read('abc123')); // Only used once: get

    }

    public function testWriteClearsPrefetchedData(): void
    {

        $this->client->expects($this->exactly(2))
            ->method('get')
            ->willReturnOnConsecutiveCalls('old', 'new');
        $this->client->method('setex')->willReturn(Status::get('OK'));

        $handler = new PredisHandler($this->client, 3600);

        $this->assertTrue($handler->validateId('abc123'));
        $handler->write('abc123', 'new');
        $this->assertSame('new', $handler->read('abc123'));

    }

    public function testUpdateTimestamp(): void
    {

        $this->client->expects($this->once())->method('expire')->with('abc123', 3600)->willReturn(1);
        $this->client->expects($this->never())->method('setex');

        $handler = new PredisHandler($this->client, 3600);

        $this->assertTrue($handler->updateTimestamp('abc123', 'data'));

    }

}
