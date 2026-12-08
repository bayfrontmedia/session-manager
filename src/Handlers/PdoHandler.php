<?php /** @noinspection PhpComposerExtensionStubsInspection */

namespace Bayfront\SessionManager\Handlers;

use Bayfront\SessionManager\HandlerException;
use PDO;
use PDOException;
use SessionHandlerInterface;
use SessionUpdateTimestampHandlerInterface;

class PdoHandler implements SessionHandlerInterface, SessionUpdateTimestampHandlerInterface
{

    use HandlerTrait;

    protected PDO $pdo;

    protected string $table;

    /**
     * PDO constructor.
     *
     * NOTE: The PDO error mode is set to PDO::ERRMODE_EXCEPTION.
     *
     * @param PDO $pdo
     * @param string $table
     */
    public function __construct(PDO $pdo, string $table = 'sessions')
    {

        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); // Throw exceptions

        $this->pdo = $pdo;
        $this->table = $table;

    }

    /**
     * Get quoted table name, supporting "database.table" notation.
     *
     * @return string
     */
    private function getTable(): string
    {

        $segments = [];

        foreach (explode('.', $this->table) as $segment) {

            if (strlen($segment) > 1 && str_starts_with($segment, '`') && str_ends_with($segment, '`')) { // Already quoted
                $segments[] = $segment;
            } else {
                $segments[] = '`' . str_replace('`', '``', $segment) . '`';
            }

        }

        return implode('.', $segments);

    }

    /**
     * Create the database table if not existing.
     *
     * @return void
     * @throws HandlerException
     */
    public function up(): void
    {

        try {

            $query = $this->pdo->prepare("CREATE TABLE IF NOT EXISTS {$this->getTable()} (`id` varchar(128) NOT NULL PRIMARY KEY, `contents` mediumblob NOT NULL, `last_active` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, INDEX `last_active` (`last_active`))");

            $query->execute();

        } catch (PDOException $e) {

            throw new HandlerException($e->getMessage(), 0, $e);

        }

    }

    /**
     * @param string $path
     * @param string $name (Name of cookie to be set)
     * @return bool
     */
    public function open(string $path, string $name): bool
    {
        return true;
    }

    /**
     * Do not set $this->pdo as NULL here, as this causes errors when attempting to
     * regenerate a new id via session_regenerate_id.
     *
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
     * Fetch session contents, or NULL if not existing or on failure.
     *
     * @param string $id
     * @return string|null
     */
    private function fetch(string $id): ?string
    {

        try {

            $stmt = $this->pdo->prepare("SELECT contents FROM {$this->getTable()} WHERE id = :id");

            $stmt->execute([
                ':id' => $id
            ]);

            $read = $stmt->fetchColumn(); // Returns false if not existing

            if ($read === false || !is_scalar($read)) {
                return null;
            }

            return (string)$read;

        } catch (PDOException) {

            return null;

        }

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

        try {

            // Named parameters cannot be reused when emulated prepares are disabled
            $stmt = $this->pdo->prepare("INSERT INTO {$this->getTable()} (id, contents, last_active) VALUES (:id, :contents, CURRENT_TIMESTAMP) ON DUPLICATE KEY UPDATE contents = :contents_update, last_active = CURRENT_TIMESTAMP");

            $stmt->execute([
                ':id' => $id,
                ':contents' => $data,
                ':contents_update' => $data
            ]);

        } catch (PDOException) {

            return false;

        }

        return true;

    }

    /**
     * @param string $id
     * @return bool
     */
    public function destroy(string $id): bool
    {

        $this->clearPrefetched();

        if (!$this->isValidId($id)) {
            return true;
        }

        try {

            $stmt = $this->pdo->prepare("DELETE FROM {$this->getTable()} WHERE id = :id");

            $stmt->execute([
                ':id' => $id
            ]);

        } catch (PDOException) {
            return false;
        }

        return true;

    }

    /**
     * Returns number of deleted sessions, or false on failure.
     *
     * @param int $max_lifetime
     * @return int|false
     */
    public function gc(int $max_lifetime): int|false
    {

        try {

            $stmt = $this->pdo->prepare("DELETE FROM {$this->getTable()} WHERE last_active < DATE_SUB(NOW(), INTERVAL " . $max_lifetime . " SECOND)");

            $stmt->execute();

            return $stmt->rowCount();

        } catch (PDOException) {

            return false;

        }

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
     * Update last active time of unchanged session.
     *
     * @param string $id
     * @param string $data
     * @return bool
     */
    public function updateTimestamp(string $id, string $data): bool
    {
        return $this->write($id, $data);
    }

}
