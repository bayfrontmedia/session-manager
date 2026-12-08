<?php

namespace Bayfront\SessionManager\Handlers;

/**
 * Shared methods for Redis-based session handlers.
 *
 * @internal
 */
trait RedisHandlerTrait
{

    use HandlerTrait;

    /**
     * Get key prefix.
     *
     * @return string
     */
    protected function getKeyPrefix(): string
    {

        $prefix = $this->key_prefix;

        if ($prefix !== '') {
            return rtrim($prefix, ':') . ':';
        }

        return $prefix;

    }

    /**
     * @param string $path
     * @param string $name (Name of cookie to be set)
     *
     * @return bool
     */
    public function open(string $path, string $name): bool
    {
        return true;
    }

    /**
     * @return bool
     */
    public function close(): bool
    {
        $this->clearPrefetched();
        return true;
    }

    /**
     * Redis automatically deletes expired keys.
     *
     * @param int $max_lifetime
     * @return int|false
     */
    public function gc(int $max_lifetime): int|false
    {
        return 0;
    }

}
