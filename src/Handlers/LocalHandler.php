<?php

namespace Bayfront\SessionManager\Handlers;

use SessionHandlerInterface;
use SessionUpdateTimestampHandlerInterface;

class LocalHandler implements SessionHandlerInterface, SessionUpdateTimestampHandlerInterface
{

    use HandlerTrait;

    protected string $root;

    public function __construct(string $root = '')
    {
        $this->root = '/' . trim($root, '/'); // Trim slashes
    }

    /**
     * Get path to session file.
     *
     * @param string $id
     * @return string
     */
    private function getPath(string $id): string
    {
        return $this->root . '/sess_' . $id;
    }

    /**
     * @param string $path
     * @param string $name (Name of cookie to be set)
     * @return bool
     */
    public function open(string $path, string $name): bool
    {

        if (!is_dir($this->root)
            && !@mkdir($this->root, 0700, true)
            && !is_dir($this->root)) { // May have been created by a concurrent request
            return false;
        }

        return is_writable($this->root);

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
     * Read session file, or NULL if not existing.
     *
     * @param string $id
     * @return string|null
     */
    private function fetch(string $id): ?string
    {

        if (!is_file($this->getPath($id))) {
            return null;
        }

        $handle = @fopen($this->getPath($id), 'rb');

        if ($handle === false) {
            return null;
        }

        flock($handle, LOCK_SH);
        $read = stream_get_contents($handle);
        flock($handle, LOCK_UN);
        fclose($handle);

        return is_string($read) ? $read : null;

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

        $result = file_put_contents($this->getPath($id), $data, LOCK_EX);

        if (!is_int($result)) {
            return false;
        }

        @chmod($this->getPath($id), 0600);

        return true;

    }

    /**
     * @param string $id
     * @return bool
     */
    public function destroy(string $id): bool
    {

        $this->clearPrefetched();

        if ($this->isValidId($id) && is_file($this->getPath($id))) {
            @unlink($this->getPath($id));
        }

        return true;

    }

    /**
     * Returns number of deleted sessions.
     *
     * @param int $max_lifetime
     * @return int|false
     */
    public function gc(int $max_lifetime): int|false
    {

        $i = 0;

        foreach (glob($this->root . '/sess_*') ?: [] as $file) {

            $mtime = @filemtime($file);

            if ($mtime !== false && $mtime < time() - $max_lifetime && @unlink($file)) {
                $i++;
            }

        }

        return $i;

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
     * Update modified time of unchanged session.
     *
     * @param string $id
     * @param string $data
     * @return bool
     */
    public function updateTimestamp(string $id, string $data): bool
    {

        if ($this->isValidId($id) && is_file($this->getPath($id))) {
            return @touch($this->getPath($id));
        }

        return $this->write($id, $data);

    }

}
