<?php

namespace Bayfront\SessionManager\Handlers;

/**
 * Shared session handler helpers.
 *
 * @internal
 */
trait HandlerTrait
{

    /**
     * Session data fetched by validateId(), as [id, data].
     *
     * When strict mode is enabled, PHP calls validateId() immediately before read()
     * with the same ID. Keeping the data fetched by validateId() allows read()
     * to return it without fetching it from storage a second time.
     *
     * @var array{0: string, 1: string}|null
     */
    private ?array $prefetched = null;

    /**
     * Check session ID only contains characters PHP may generate.
     *
     * Protects storage keys and file paths from unexpected input.
     *
     * @param string $id
     * @return bool
     */
    private function isValidId(string $id): bool
    {
        return preg_match('/^[a-zA-Z0-9,-]{1,256}$/', $id) === 1;
    }

    /**
     * Keep session data fetched by validateId() for the following read().
     *
     * @param string $id
     * @param string $data
     * @return void
     */
    private function setPrefetched(string $id, string $data): void
    {
        $this->prefetched = [$id, $data];
    }

    /**
     * Return and clear prefetched session data for ID, or NULL if none exists.
     *
     * Prefetched data is only ever used once.
     *
     * @param string $id
     * @return string|null
     */
    private function takePrefetched(string $id): ?string
    {

        $prefetched = $this->prefetched;
        $this->prefetched = null;

        if ($prefetched !== null && $prefetched[0] === $id) {
            return $prefetched[1];
        }

        return null;

    }

    /**
     * Clear prefetched session data.
     *
     * @return void
     */
    private function clearPrefetched(): void
    {
        $this->prefetched = null;
    }

}
