<?php

namespace Bayfront\SessionManager\Tests;

use Bayfront\SessionManager\HandlerException;
use Bayfront\SessionManager\Handlers\PdoHandler;
use PDO;
use PDOException;
use PDOStatement;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class PdoHandlerTest extends TestCase
{

    /**
     * @var PDO&MockObject
     */
    private PDO $pdo;

    protected function setUp(): void
    {
        $this->pdo = $this->createMock(PDO::class);
    }

    /**
     * @return PDOStatement&MockObject
     */
    private function statement(): PDOStatement
    {
        return $this->createMock(PDOStatement::class);
    }

    public function testTableNameIsQuoted(): void
    {

        $stmt = $this->statement();
        $stmt->method('fetchColumn')->willReturn('data');

        $this->pdo->expects($this->once())
            ->method('prepare')
            ->with('SELECT contents FROM `db`.`sess``ions` WHERE id = :id')
            ->willReturn($stmt);

        $handler = new PdoHandler($this->pdo, 'db.sess`ions');

        $this->assertSame('data', $handler->read('abc123'));

    }

    public function testQuotedTableNameIsUnchanged(): void
    {

        $stmt = $this->statement();
        $stmt->method('fetchColumn')->willReturn(false);

        $this->pdo->expects($this->once())
            ->method('prepare')
            ->with('SELECT contents FROM `sessions` WHERE id = :id')
            ->willReturn($stmt);

        $handler = new PdoHandler($this->pdo, '`sessions`');

        $this->assertSame('', $handler->read('abc123'));

    }

    public function testWriteDoesNotReuseNamedParameters(): void
    {

        $stmt = $this->statement();

        $stmt->expects($this->once())
            ->method('execute')
            ->with([
                ':id' => 'abc123',
                ':contents' => 'data',
                ':contents_update' => 'data'
            ])
            ->willReturn(true);

        $this->pdo->expects($this->once())
            ->method('prepare')
            ->with($this->logicalAnd(
                $this->stringContains(':contents_update'),
                $this->logicalNot($this->stringContains('contents=:contents,'))
            ))
            ->willReturn($stmt);

        $handler = new PdoHandler($this->pdo);

        $this->assertTrue($handler->write('abc123', 'data'));

    }

    public function testInvalidIdDoesNotQuery(): void
    {

        $this->pdo->expects($this->never())->method('prepare');

        $handler = new PdoHandler($this->pdo);

        $this->assertSame('', $handler->read('bad id'));
        $this->assertFalse($handler->write('bad id', 'data'));
        $this->assertTrue($handler->destroy('bad id'));
        $this->assertFalse($handler->validateId('bad id'));

    }

    public function testGcReturnsFalseOnException(): void
    {

        $this->pdo->method('prepare')->willThrowException(new PDOException('Error'));

        $handler = new PdoHandler($this->pdo);

        $this->assertFalse($handler->gc(60));

    }

    public function testGcReturnsRowCount(): void
    {

        $stmt = $this->statement();
        $stmt->method('rowCount')->willReturn(3);

        $this->pdo->method('prepare')->willReturn($stmt);

        $handler = new PdoHandler($this->pdo);

        $this->assertSame(3, $handler->gc(60));

    }

    public function testValidateId(): void
    {

        $stmt = $this->statement();
        $stmt->method('fetchColumn')->willReturnOnConsecutiveCalls(1, false);

        $this->pdo->method('prepare')->willReturn($stmt);

        $handler = new PdoHandler($this->pdo);

        $this->assertTrue($handler->validateId('abc123'));
        $this->assertFalse($handler->validateId('abc123'));

    }

    public function testValidateIdDataIsReusedByRead(): void
    {

        $stmt = $this->statement();
        $stmt->method('fetchColumn')->willReturn('data');

        $this->pdo->expects($this->once())
            ->method('prepare')
            ->with('SELECT contents FROM `sessions` WHERE id = :id')
            ->willReturn($stmt);

        $handler = new PdoHandler($this->pdo);

        $this->assertTrue($handler->validateId('abc123'));
        $this->assertSame('data', $handler->read('abc123'));

    }

    public function testValidateIdReturnsFalseOnException(): void
    {

        $this->pdo->method('prepare')->willThrowException(new PDOException('Error'));

        $handler = new PdoHandler($this->pdo);

        $this->assertFalse($handler->validateId('abc123'));
        $this->assertSame('', $handler->read('abc123'));

    }

    public function testUpThrowsHandlerException(): void
    {

        $this->pdo->method('prepare')->willThrowException(new PDOException('Error'));

        $handler = new PdoHandler($this->pdo);

        $this->expectException(HandlerException::class);

        $handler->up();

    }

}
