<?php

namespace Bayfront\SessionManager\Handlers;

use Predis\Client;
use SessionHandlerInterface;
use SessionUpdateTimestampHandlerInterface;

class PredisHandler implements SessionHandlerInterface, SessionUpdateTimestampHandlerInterface
{

    use RedisHandlerTrait;

    protected Client $client;
    protected int $max_lifetime; // In seconds
    protected string $key_prefix;

    /**
     * @param Client $client
     * @param int $max_lifetime (In seconds. 0 for no expiration)
     * @param string $key_prefix
     */
    public function __construct(Client $client, int $max_lifetime, string $key_prefix = '')
    {
        $this->client = $client;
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
            return '';
        }

        return $this->client->get($this->getKeyPrefix() . $id) ?? '';

    }

    /**
     * @param string $id
     * @param string $data
     * @return bool
     */
    public function write(string $id, string $data): bool
    {

        if (!$this->isValidId($id)) {
            return false;
        }

        if ($this->max_lifetime > 0) {
            $status = $this->client->setex($this->getKeyPrefix() . $id, $this->max_lifetime, $data);
        } else {
            $status = $this->client->set($this->getKeyPrefix() . $id, $data);
        }

        return $status !== null && $status->getPayload() === 'OK';

    }

    /**
     * @param string $id
     * @return bool
     */
    public function destroy(string $id): bool
    {

        if ($this->isValidId($id)) {
            $this->client->del($this->getKeyPrefix() . $id);
        }

        return true;

    }

    /**
     * Check if session ID exists.
     *
     * @param string $id
     * @return bool
     */
    public function validateId(string $id): bool
    {
        return $this->isValidId($id) && $this->client->exists($this->getKeyPrefix() . $id) > 0;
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
            && $this->client->expire($this->getKeyPrefix() . $id, $this->max_lifetime) === 1) {
            return true;
        }

        return $this->write($id, $data);

    }

}
