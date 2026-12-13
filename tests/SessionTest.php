<?php

namespace Bayfront\SessionManager\Tests;

use Bayfront\SessionManager\Handlers\LocalHandler;
use Bayfront\SessionManager\Handlers\PredisHandler;
use Bayfront\SessionManager\Session;
use PHPUnit\Framework\TestCase;
use Predis\Client;
use Predis\Response\Status;
use SessionHandlerInterface;

/**
 * Sessions modify global state, so each test runs in its own process.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class SessionTest extends TestCase
{

    private string $root;

    private SessionHandlerInterface $handler;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/session-manager-tests-' . bin2hex(random_bytes(8));
        $this->handler = new LocalHandler($this->root);
    }

    protected function tearDown(): void
    {

        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        foreach (glob($this->root . '/*') ?: [] as $file) {
            unlink($file);
        }

        if (is_dir($this->root)) {
            rmdir($this->root);
        }

    }

    /**
     * @param array<string, mixed> $config
     * @return Session
     */
    private function newSession(array $config = []): Session
    {
        return new Session($this->handler, array_merge([
            'cookie_secure' => false
        ], $config));
    }

    /**
     * Simulate the next request using the same session ID.
     *
     * @param array<string, mixed> $config
     * @return Session
     */
    private function nextRequest(array $config = []): Session
    {

        session_write_close();
        $_SESSION = [];

        return $this->newSession($config)->start();

    }

    public function testStart(): void
    {

        $session = $this->newSession()->start();

        $this->assertSame(PHP_SESSION_ACTIVE, session_status());
        $this->assertNotSame('', $session->getId());
        $this->assertGreaterThan(0, $session->getLastActive());
        $this->assertGreaterThan(0, $session->getLastRegenerate());
        $this->assertSame('1', ini_get('session.use_strict_mode'));

    }

    public function testStrictModeCanBeDisabled(): void
    {
        $this->newSession(['sess_strict_mode' => false])->start();
        $this->assertSame('0', ini_get('session.use_strict_mode'));
    }

    public function testStartTwiceDoesNotError(): void
    {

        $session = $this->newSession()->start();
        $id = $session->getId();

        $session->start();

        $this->assertSame($id, $session->getId());

    }

    public function testInvalidSameSiteDefaultsToLax(): void
    {
        $this->newSession(['cookie_same_site' => 'invalid'])->start();
        $this->assertSame('Lax', ini_get('session.cookie_samesite'));
    }

    public function testSameSiteIsNormalized(): void
    {
        $this->newSession(['cookie_same_site' => 'strict'])->start();
        $this->assertSame('Strict', ini_get('session.cookie_samesite'));
    }

    public function testDataPersistsBetweenRequests(): void
    {

        $session = $this->newSession()->start();
        $id = $session->getId();
        $session->set('user.id', 5);

        $session = $this->nextRequest();

        $this->assertSame($id, $session->getId());
        $this->assertSame(5, $session->get('user.id'));
        $this->assertTrue($session->has('user.id'));

        $session->forget('user.id');
        $this->assertFalse($session->has('user.id'));

    }

    public function testZeroLifetimeDoesNotExpireSession(): void
    {

        $session = $this->newSession(['sess_lifetime' => 0])->start();
        $session->set('foo', 'bar');
        $session->set('__sess.last_active', time() - 100);

        $session = $this->nextRequest(['sess_lifetime' => 0]);

        $this->assertSame('bar', $session->get('foo'));

    }

    public function testZeroLifetimeDoesNotSetGcMaxLifetime(): void
    {

        $default = ini_get('session.gc_maxlifetime');

        $this->newSession(['sess_lifetime' => 0])->start();

        $this->assertSame($default, ini_get('session.gc_maxlifetime'));

    }

    public function testExpiredSessionStartsNew(): void
    {

        $session = $this->newSession(['sess_lifetime' => 10])->start();
        $id = $session->getId();
        $session->set('foo', 'bar');
        $session->set('__sess.last_active', time() - 100);

        $session = $this->nextRequest(['sess_lifetime' => 10]);

        $this->assertNull($session->get('foo'));
        $this->assertNotSame($id, $session->getId());

    }

    public function testRegenerate(): void
    {

        $session = $this->newSession()->start();
        $id = $session->getId();
        $session->set('foo', 'bar');

        $session->regenerate(true);

        $this->assertNotSame($id, $session->getId());
        $this->assertSame('bar', $session->get('foo'));

    }

    public function testRegenerateAfterHeadersSent(): void
    {

        $session = $this->newSession()->start();
        $id = $session->getId();
        $last_regenerate = $session->getLastRegenerate();

        echo ' ';
        ob_flush(); // Send output so headers are sent

        $this->assertTrue(headers_sent());
        $this->assertSame($session, $session->regenerate(true));
        $this->assertSame($id, $session->getId());
        $this->assertSame($last_regenerate, $session->getLastRegenerate());

    }

    public function testAutomaticRegenerate(): void
    {

        $session = $this->newSession(['sess_regenerate_duration' => 10])->start();
        $id = $session->getId();
        $session->set('__sess.last_regenerate', time() - 100);

        $session = $this->nextRequest(['sess_regenerate_duration' => 10]);

        $this->assertNotSame($id, $session->getId());
        $this->assertGreaterThan(time() - 10, $session->getLastRegenerate());

    }

    public function testStartNew(): void
    {

        $session = $this->newSession()->start();
        $id = $session->getId();
        $session->set('foo', 'bar');

        $session->startNew();

        $this->assertSame(PHP_SESSION_ACTIVE, session_status());
        $this->assertNotSame($id, $session->getId());
        $this->assertNull($session->get('foo'));

    }

    public function testDestroy(): void
    {

        $session = $this->newSession()->start();
        $session->set('foo', 'bar');

        $session->destroy();

        $this->assertSame(PHP_SESSION_NONE, session_status());
        $this->assertSame([], $session->get());

    }

    public function testMethodsBeforeStartDoNotError(): void
    {

        $session = $this->newSession();

        $this->assertSame([], $session->get());
        $this->assertNull($session->get('foo'));
        $this->assertFalse($session->has('foo'));
        $this->assertSame(0, $session->getLastActive());
        $this->assertSame($session, $session->regenerate());
        $this->assertSame($session, $session->destroy());

    }

    public function testNonScalarConfigUsesDefaults(): void
    {

        $this->newSession([
            'cookie_name' => null,
            'cookie_path' => [],
            'sess_lifetime' => 'invalid'
        ])->start();

        $this->assertSame('bfm_sess', session_name());
        $this->assertSame('/', session_get_cookie_params()['path']);
        $this->assertSame(3600, session_get_cookie_params()['lifetime']);

    }

    public function testExternalSessionIsNotRegeneratedOrDestroyed(): void
    {

        session_set_save_handler($this->handler, true);
        session_start();
        $id = session_id();

        $session = $this->newSession();

        $session->regenerate();
        $this->assertSame($id, session_id());

        $session->destroy();
        $this->assertSame(PHP_SESSION_ACTIVE, session_status());

    }

    public function testRegenerateAndDestroyAfterWriteClose(): void
    {

        $session = $this->newSession()->start();
        session_write_close();

        $this->assertSame($session, $session->regenerate());
        $this->assertSame($session, $session->destroy());

    }

    public function testStrictModeReadsStorageOncePerRequest(): void
    {

        /** @var array<string, string> $store */
        $store = [];
        $gets = 0;

        $client = $this->getMockBuilder(Client::class)
            ->disableOriginalConstructor()
            ->addMethods(['get', 'setex', 'exists', 'expire'])
            ->getMock();

        $client->method('expire')->willReturn(1);

        $client->expects($this->never())->method('exists');

        $client->method('get')->willReturnCallback(function (string $key) use (&$store, &$gets): ?string {
            $gets++;
            return $store[$key] ?? null;
        });

        $client->method('setex')->willReturnCallback(function (string $key, int $ttl, string $data) use (&$store): Status {
            $store[$key] = $data;
            return Status::get('OK');
        });

        $this->handler = new PredisHandler($client, 3600);

        $session = $this->newSession()->start();
        $session->set('foo', 'bar');

        $gets = 0;

        $session = $this->nextRequest();

        $this->assertSame('bar', $session->get('foo'));
        $this->assertSame(1, $gets);

        session_write_close(); // Close while the mock is still active

    }

    public function testFlashData(): void
    {

        $session = $this->newSession()->start();
        $session->flash('status', 'success');

        $this->assertSame('success', $session->getFlash('status'));
        $this->assertTrue($session->hasFlash('status'));

        $session = $this->nextRequest();

        $this->assertSame('success', $session->getFlash('status'));

        $session = $this->nextRequest();

        $this->assertFalse($session->hasFlash('status'));
        $this->assertSame([], $session->getFlash());

    }

    public function testNestedFlashDataShapeIsConsistent(): void
    {

        $session = $this->newSession()->start();
        $session->flash('form.name', 'John');

        $expected = ['form' => ['name' => 'John']];

        $this->assertSame($expected, $session->getFlash());

        $session = $this->nextRequest();

        $this->assertSame($expected, $session->getFlash());
        $this->assertSame('John', $session->getFlash('form.name'));

    }

    public function testStartTwiceKeepsFlashData(): void
    {

        $session = $this->newSession()->start();
        $session->flash('status', 'success');

        $session->start();

        $this->assertTrue($session->hasFlash('status'));

        $session = $this->nextRequest();

        $this->assertSame('success', $session->getFlash('status'));

    }

    public function testKeepFlash(): void
    {

        $session = $this->newSession()->start();
        $session->flash('keep', 1)->flash('drop', 2);

        $session = $this->nextRequest();
        $session->keepFlash(['keep']);

        $session = $this->nextRequest();

        $this->assertSame(1, $session->getFlash('keep'));
        $this->assertFalse($session->hasFlash('drop'));

    }

    public function testReflash(): void
    {

        $session = $this->newSession()->start();
        $session->flash('a', 1)->flash('b', 2);

        $session = $this->nextRequest();
        $session->reflash();

        $session = $this->nextRequest();

        $this->assertSame(['a' => 1, 'b' => 2], $session->getFlash());

    }

}
