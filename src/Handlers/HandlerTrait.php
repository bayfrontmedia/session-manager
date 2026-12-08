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

}
