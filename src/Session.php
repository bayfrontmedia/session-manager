<?php /** @noinspection PhpPluralMixedCanBeReplacedWithArrayInspection */

namespace Bayfront\SessionManager;

use Bayfront\ArrayHelpers\Arr;
use Bayfront\Cookies\Cookie;
use SessionHandlerInterface;

class Session
{

    protected SessionHandlerInterface $handler;

    /**
     * @var array{
     *     cookie_name: string,
     *     cookie_path: string,
     *     cookie_domain: string,
     *     cookie_secure: bool,
     *     cookie_http_only: bool,
     *     cookie_same_site: 'Lax'|'Strict'|'None',
     *     sess_regenerate_duration: int,
     *     sess_lifetime: int,
     *     sess_gc_probability: int,
     *     sess_gc_divisor: int,
     *     sess_strict_mode: bool
     * }
     */
    protected array $config;

    /**
     * @var array<mixed>
     */
    protected array $flash_data = [];

    /**
     * Whether flash data has been rotated for the current session.
     *
     * @var bool
     */
    private bool $flash_loaded = false;

    /**
     * Kept for backwards compatibility.
     * The session state is determined using session_status().
     *
     * @var bool
     */
    protected static bool $session_started = false;

    /**
     * @param SessionHandlerInterface $handler
     * @param array<string, mixed> $config
     */
    public function __construct(SessionHandlerInterface $handler, array $config)
    {

        $this->handler = $handler;

        $default_config = [
            'cookie_name' => 'bfm_sess',
            'cookie_path' => '/',
            'cookie_domain' => '',
            'cookie_secure' => true,
            'cookie_http_only' => true,
            'cookie_same_site' => 'Lax', // None, Lax or Strict
            'sess_regenerate_duration' => 300, // 0 to disable
            'sess_lifetime' => 3600, // 0 "until the browser is closed"
            'sess_gc_probability' => 1, // 0 to disable garbage collection
            'sess_gc_divisor' => 100,
            'sess_strict_mode' => true // Reject uninitialized session ID's
        ];

        $config = array_merge($default_config, $config);

        $this->config = [
            'cookie_name' => self::toString($config['cookie_name'], $default_config['cookie_name']),
            'cookie_path' => self::toString($config['cookie_path'], $default_config['cookie_path']),
            'cookie_domain' => self::toString($config['cookie_domain'], $default_config['cookie_domain']),
            'cookie_secure' => self::toBool($config['cookie_secure'], $default_config['cookie_secure']),
            'cookie_http_only' => self::toBool($config['cookie_http_only'], $default_config['cookie_http_only']),
            'cookie_same_site' => self::toSameSite($config['cookie_same_site']),
            'sess_regenerate_duration' => self::toInt($config['sess_regenerate_duration'], $default_config['sess_regenerate_duration']),
            'sess_lifetime' => self::toInt($config['sess_lifetime'], $default_config['sess_lifetime']),
            'sess_gc_probability' => self::toInt($config['sess_gc_probability'], $default_config['sess_gc_probability']),
            'sess_gc_divisor' => self::toInt($config['sess_gc_divisor'], $default_config['sess_gc_divisor']),
            'sess_strict_mode' => self::toBool($config['sess_strict_mode'], $default_config['sess_strict_mode'])
        ];

    }

    /*
     * Config values are converted the same way PHP coerces scalar arguments.
     * Values which cannot be converted use the default value.
     */

    /**
     * Convert config value to string.
     *
     * @param mixed $value
     * @param string $default
     * @return string
     */
    private static function toString(mixed $value, string $default = ''): string
    {
        return is_scalar($value) ? (string)$value : $default;
    }

    /**
     * Convert config value to bool.
     *
     * @param mixed $value
     * @param bool $default
     * @return bool
     */
    private static function toBool(mixed $value, bool $default): bool
    {
        return is_scalar($value) ? (bool)$value : $default;
    }

    /**
     * Normalize SameSite config value.
     *
     * Unrecognized values default to "Lax", which is how browsers treat them.
     *
     * @param mixed $value
     * @return 'Lax'|'Strict'|'None'
     */
    private static function toSameSite(mixed $value): string
    {
        return match (strtolower(self::toString($value))) {
            'strict' => 'Strict',
            'none' => 'None',
            default => 'Lax'
        };
    }

    /**
     * Convert config value to int.
     *
     * @param mixed $value
     * @param int $default
     * @return int
     */
    private static function toInt(mixed $value, int $default = 0): int
    {
        return is_numeric($value) ? (int)$value : $default;
    }

    /**
     * Is a session currently active?
     *
     * @return bool
     */
    private function isActive(): bool
    {
        return session_status() === PHP_SESSION_ACTIVE;
    }

    /**
     * Is a session currently active, and was it started using start()?
     *
     * @return bool
     */
    private function isStarted(): bool
    {
        return self::$session_started && $this->isActive();
    }

    /**
     * Start new session if an existing session does not already exist.
     *
     * @return self
     */
    protected function _start(): self
    {

        if (!$this->isActive()) {

            $options = [
                'name' => $this->config['cookie_name'],
                'gc_probability' => $this->config['sess_gc_probability'],
                'gc_divisor' => $this->config['sess_gc_divisor'],
                'use_strict_mode' => $this->config['sess_strict_mode'] ? 1 : 0
            ];

            if ($this->config['sess_lifetime'] > 0) {
                $options['gc_maxlifetime'] = $this->config['sess_lifetime'];
            }

            if (!session_start($options)) {
                self::$session_started = false;
                return $this;
            }

        }

        self::$session_started = true;

        $now = time();

        // -------------------- Check expired --------------------

        if ($this->config['sess_lifetime'] > 0
            && $this->getLastActive() > 0
            && $this->getLastActive() < $now - $this->config['sess_lifetime']) {

            return $this->startNew();

        }

        // -------------------- Regenerate --------------------

        if (!$this->has('__sess.last_regenerate')) {
            $this->set('__sess.last_regenerate', $now);
        }

        if ($this->config['sess_regenerate_duration'] > 0
            && $this->getLastRegenerate() < $now - $this->config['sess_regenerate_duration']) { // Needs to regenerate

            $this->regenerate(true);

        }

        $this->set('__sess.last_active', $now);

        // -------------------- Flash data --------------------

        if (!$this->flash_loaded) {

            $flash_data = $this->get('__sess.flash_data', []); // Empty array if not existing

            $this->flash_data = is_array($flash_data) ? $flash_data : [];

            $this->forget('__sess.flash_data'); // Remove array if existing

            $this->flash_loaded = true;

        }

        return $this;

    }

    /**
     * Start a new session.
     *
     * @return self
     */
    public function start(): self
    {

        if (!$this->isActive()) {

            session_set_save_handler($this->handler, true);

            session_set_cookie_params([
                'lifetime' => $this->config['sess_lifetime'],
                'path' => $this->config['cookie_path'],
                'domain' => $this->config['cookie_domain'],
                'secure' => $this->config['cookie_secure'],
                'httponly' => $this->config['cookie_http_only'],
                'samesite' => $this->config['cookie_same_site']
            ]);

        }

        return $this->_start();

    }

    /**
     * Destroy existing and start a new session.
     *
     * @return self
     */
    public function startNew(): self
    {
        return $this->destroy()->_start();
    }

    /**
     * Regenerate new session ID.
     *
     * When $delete_old_session = TRUE, the old session file will be deleted.
     *
     * The session ID is not regenerated if headers have already been sent,
     * as PHP is unable to send the new session cookie.
     *
     * @param bool $delete_old_session
     * @return self
     */
    public function regenerate(bool $delete_old_session = false): self
    {

        if ($this->isStarted() && !headers_sent()
            && session_regenerate_id($delete_old_session)) {
            $this->set('__sess.last_regenerate', time());
        }

        return $this;

    }

    /**
     * Destroy the current session file and cookie.
     *
     * @return self
     */
    public function destroy(): self
    {

        if ($this->isStarted()) {

            session_unset();
            session_destroy();
            $_SESSION = []; // Manually clear for this request
            Cookie::forget($this->config['cookie_name'], $this->config['cookie_path'], $this->config['cookie_domain'], $this->config['cookie_secure'], $this->config['cookie_http_only'], $this->config['cookie_same_site']); // Remove cookie

            $this->flash_loaded = false;

        }

        self::$session_started = false;

        return $this;

    }

    /**
     * Return current session ID
     *
     * @return string
     */
    public function getId(): string
    {
        $id = session_id();
        return is_string($id) ? $id : '';
    }

    /**
     * Return the last active time of the session.
     *
     * @return int
     */
    public function getLastActive(): int
    {
        return self::toInt($this->get('__sess.last_active', 0));
    }

    /**
     * Return the last regenerated time of the session.
     *
     * @return int
     */
    public function getLastRegenerate(): int
    {
        return self::toInt($this->get('__sess.last_regenerate', 0));
    }

    /**
     * Get the $_SESSION array, or an empty array if not existing.
     *
     * @return array<mixed>
     */
    private function getSessionArray(): array
    {
        return $_SESSION ?? [];
    }

    /**
     * Ensure the $_SESSION array exists before it is modified.
     *
     * @return void
     */
    private function ensureSessionArray(): void
    {
        if (!isset($_SESSION)) {
            $_SESSION = [];
        }
    }

    /**
     * Returns value of single $_SESSION array key in dot notation, or entire array, with optional default value.
     *
     * @param string|null $key (Returns the entire array when NULL)
     * @param mixed|null $default
     * @return mixed
     */
    public function get(?string $key = NULL, mixed $default = NULL): mixed
    {
        if (NULL === $key) {
            return $this->getSessionArray();
        }

        return Arr::get($this->getSessionArray(), $key, $default);

    }

    /**
     * Checks if $_SESSION array key exists in dot notation.
     *
     * @param string $key
     * @return bool
     */
    public function has(string $key): bool
    {
        return Arr::has($this->getSessionArray(), $key);
    }

    /**
     * Sets a value for a $_SESSION key in dot notation.
     *
     * @param string $key
     * @param mixed $value
     * @return self
     */
    public function set(string $key, mixed $value): self
    {
        $this->ensureSessionArray();
        Arr::set($_SESSION, $key, $value);
        return $this;
    }

    /**
     * Remove a single key, or an array of keys from the $_SESSION array using dot notation.
     *
     * @param array<string>|string $keys
     * @return self
     */
    public function forget(array|string $keys): self
    {
        $this->ensureSessionArray();
        Arr::forget($_SESSION, $keys);
        return $this;
    }

    /*
     * ############################################################
     * Flash data
     * ############################################################
     */

    /**
     * Sets a value for flash data in dot notation.
     *
     * Flash data is available immediately and during the subsequent request.
     *
     * @param string $key
     * @param mixed $value
     * @return self
     */
    public function flash(string $key, mixed $value): self
    {
        $this->set('__sess.flash_data.' . $key, $value);
        Arr::set($this->flash_data, $key, $value); // Make available for current request
        return $this;
    }

    /**
     * Returns value of single flash data key in dot notation, or entire array, with optional default value.
     *
     * @param string|null $key (Returns the entire flash array when NULL)
     * @param mixed|null $default
     * @return mixed
     */
    public function getFlash(?string $key = NULL, mixed $default = NULL): mixed
    {

        if (NULL === $key) {
            return $this->flash_data;
        }

        return Arr::get($this->flash_data, $key, $default);

    }

    /**
     * Checks if flash data key exists in dot notation.
     *
     * @param string $key
     * @return bool
     */
    public function hasFlash(string $key): bool
    {
        return Arr::has($this->flash_data, $key);
    }

    /**
     * Keeps specific flash data keys available for the subsequent request.
     *
     * @param array<string> $keys
     * @return self
     */
    public function keepFlash(array $keys): self
    {

        foreach ($keys as $key) {

            if ($this->hasFlash($key)) {
                $this->flash($key, $this->getFlash($key));
            }

        }

        return $this;

    }

    /**
     * Keeps all flash data keys available for the subsequent request.
     *
     * @return self
     */
    public function reflash(): self
    {

        foreach ($this->flash_data as $k => $v) {
            $this->flash((string)$k, $v);
        }

        return $this;

    }

}
