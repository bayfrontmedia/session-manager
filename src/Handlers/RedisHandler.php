<?php /** @noinspection PhpComposerExtensionStubsInspection */

namespace Bayfront\SessionManager\Handlers;

use Redis;
use SessionHandlerInterface;
use SessionUpdateTimestampHandlerInterface;

class RedisHandler implements SessionHandlerInterface, SessionUpdateTimestampHandlerInterface
{

    use RedisHandlerTrait;

    protected Redis $redis;
    protected int $max_lifetime; // In seconds
    protected string $key_prefix;

    /**
     * @param Redis $redis
     * @param int $max_lifetime (In seconds. 0 for no expiration)
     * @param string $key_prefix
     */
    public function __construct(Redis $redis, int $max_lifetime, string $key_prefix = '')
    {
        $this->redis = $redis;
        $this->max_lifetime = $max_lifetime;
        $this->key_prefix = $key_prefix;
    }

    /**
     * @param string $id
     * @return string
     */
    public function read(string $id): string
    {

        if (!$this->isValidId($id)) {
            $this->clearPrefetched();
            return '';
        }

        return $this->takePrefetched($id) ?? $this->fetch($id) ?? '';

    }

    /**
     * Get session data, or NULL if not existing.
     *
     * @param string $id
     * @return string|null
     */
    private function fetch(string $id): ?string
    {
        $read = $this->redis->get($this->getKeyPrefix() . $id);
        return is_string($read) ? $read : null; // Returns false if not existing
    }

    /**
     * @param string $id
     * @param string $data
     * @return bool
     */
    public function write(string $id, string $data): bool
    {

        $this->clearPrefetched();

        if (!$this->isValidId($id)) {
            return false;
        }

        if ($this->max_lifetime > 0) {
            return $this->redis->setex($this->getKeyPrefix() . $id, $this->max_lifetime, $data) === true;
        }

        return $this->redis->set($this->getKeyPrefix() . $id, $data) === true;

    }

    /**
     * @param string $id
     * @return bool
     */
    public function destroy(string $id): bool
    {

        $this->clearPrefetched();

        if ($this->isValidId($id)) {
            $this->redis->del($this->getKeyPrefix() . $id);
        }

        return true;

    }

    /**
     * Check if session ID exists.
     *
     * The session data is kept to be returned by the following read().
     *
     * @param string $id
     * @return bool
     */
    public function validateId(string $id): bool
    {

        if (!$this->isValidId($id)) {
            return false;
        }

        $data = $this->fetch($id);

        if ($data === null) {
            return false;
        }

        $this->setPrefetched($id, $data);

        return true;

    }

    /**
     * Refresh expiration of unchanged session.
     *
     * @param string $id
     * @param string $data
     * @return bool
     */
    public function updateTimestamp(string $id, string $data): bool
    {

        if ($this->max_lifetime > 0
            && $this->isValidId($id)
            && $this->redis->expire($this->getKeyPrefix() . $id, $this->max_lifetime) === true) {
            return true;
        }

        return $this->write($id, $data);

    }

}
