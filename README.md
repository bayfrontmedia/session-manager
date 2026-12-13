## Session Manager

A framework-agnostic PHP library to manage sessions using multiple storage options.

- [License](#license)
- [Author](#author)
- [Requirements](#requirements)
- [Installation](#installation)
- [Tests](#tests)
- [Usage](#usage)

## License

This project is open source and available under the [MIT License](LICENSE).

## Author

<img src="https://cdn1.onbayfront.com/bfm/brand/bfm-logo.svg" alt="Bayfront Media" width="250" />

- [Bayfront Media homepage](https://www.bayfrontmedia.com?utm_source=github&amp;utm_medium=direct)
- [Bayfront Media GitHub](https://github.com/bayfrontmedia)

## Requirements

- PHP `^8.0` (Tested up to `8.5`)
- PDO PHP extension (when using `PdoHandler`)
- Redis PHP extension (when using `RedisHandler`)

## Installation

```shell
composer require bayfrontmedia/session-manager
```

## Tests

```shell
composer install
composer test
composer analyse
```

## Usage

### Session handler

A `\SessionHandlerInterface` must be passed to the `Bayfront\SessionManager\Session` constructor.
There are a variety of session handlers available, each with their own required configuration. 

In addition, you may also create and use your own session handlers to be used with Session Manager.
To support [strict mode](#start-using-session-manager), your own handlers should also implement `\SessionUpdateTimestampHandlerInterface`.

**LocalHandler**

The `LocalHandler` allows you to store sessions in the local filesystem using native PHP.

The directory will be created with `0700` permissions if it does not already exist,
and session files are created with `0600` permissions.

```php
use Bayfront\SessionManager\Handlers\LocalHandler;

$handler = new LocalHandler('/root_path');
```

**PdoHandler**

The `PdoHandler` allows you to use a `PDO` instance for session storage in a MySQL/MariaDB database.

NOTE: The `PdoHandler` sets the error mode of the `PDO` instance to `PDO::ERRMODE_EXCEPTION`.

```php
use Bayfront\SessionManager\Handlers\PdoHandler;

$dbh = new PDO('mysql:host=localhost;dbname=DATABASE_NAME', 'USERNAME', 'PASSWORD');

// Pass the table name to be used in the constructor - "sessions" by default
$handler = new PdoHandler($dbh, 'sessions');
```

Before using the `PdoHandler`, the required database table must be created with the `up` method, 
and may throw a `Bayfront\SessionManager\HandlerException` exception:

```php
try {
    $handler->up();
} catch (HandlerException $e) {
    die($e->getMessage());
}
```

**PredisHandler**

The `PredisHandler` allows you to use a [Predis](https://github.com/predis/predis) `Client` instance 
for session storage in Redis.

The constructor requires a `Client` instance, along with the max lifetime value (in seconds),
which should match the `sess_lifetime` Session config value. A value of `0` stores sessions without expiration.
An optional key prefix can also be defined.

```php
$client = new Client([
    'scheme' => 'tcp',
    'host' => '10.0.0.1',
    'port' => 6379,
    'tcp_nodelay' => true,
    'persistent' => true,
    'username' => 'USERNAME',
    'password' => 'PASSWORD'
]);


$handler = new PredisHandler($client, 3600, 'prod:session:');
```

NOTE: When using the `PredisHandler`, Redis automatically deletes expired sessions based on the defined max lifetime.
Therefore, the `sess_gc_probability` Session config value should be `0` to disable PHP's session garbage collection.

**RedisHandler**

The `RedisHandler` allows you to use a [Redis](https://github.com/phpredis/phpredis) instance using the 
`redis` PHP extension for session storage in Redis.

The constructor requires a `Redis` instance, along with the max lifetime value (in seconds),
which should match the `sess_lifetime` Session config value. A value of `0` stores sessions without expiration.
An optional key prefix can also be defined.

```php
$redis = new Redis();

$redis->pconnect('10.0.0.1', 6379, 2, 'persist_id');

$redis->auth([
    'USERNAME',
    'PASSWORD'
]);

$redis->setOption(Redis::OPT_PREFIX, 'global:prefix:');

$handler = new RedisHandler($redis, 3600, 'prod:session:');
```

NOTE: When using the `RedisHandler`, Redis automatically deletes expired sessions based on the defined max lifetime.
Therefore, the `sess_gc_probability` Session config value should be `0` to disable PHP's session garbage collection.

### Start using Session Manager

Once your handler has been created, it can be used with Session Manager. 
In addition, a configuration array should be passed to the constructor.

Unless otherwise specified, the default configuration will be used, as shown below:

```php
use Bayfront\SessionManager\Handlers\LocalHandler;
use Bayfront\SessionManager\Session;

$handler = new LocalHandler('/root_path');

$config = [
    'cookie_name' => 'bfm_sess',
    'cookie_path' => '/',
    'cookie_domain' => '',
    'cookie_secure' => true,
    'cookie_http_only' => true,
    'cookie_same_site' => 'Lax', // None, Lax or Strict
    'sess_regenerate_duration' => 300, // 0 to disable
    'sess_lifetime' => 3600, // 0 for "until the browser is closed"
    'sess_gc_probability' => 1, // 0 to disable garbage collection
    'sess_gc_divisor' => 100,
    'sess_strict_mode' => true
];

$session = new Session($handler, $config);
```

The `cookie_*` keys allow you to configure the 
[session cookie parameters](https://www.php.net/manual/en/function.session-set-cookie-params.php).

The `sess_regenerate_duration` key is the number of seconds interval before 
a new session is automatically created (prevents session fixation).
Set to `0` to disable automatically regenerating sessions.

The `sess_lifetime` key is the number of seconds the session will be valid. 
Set to `0` for the session to be valid only "until the browser is closed".

The `cookie_same_site` key must be `None`, `Lax` or `Strict`. Any other value will be treated as `Lax`.

The `sess_gc_*` keys define the [probability](https://www.php.net/manual/en/session.configuration.php#ini.session.gc-probability) and [divisor](https://www.php.net/manual/en/session.configuration.php#ini.session.gc-divisor) for the garbage cleanup.
When `sess_lifetime` is `0`, PHP's `session.gc_maxlifetime` setting is used to determine when sessions are garbage collected.

The `sess_strict_mode` key enables PHP's [strict mode](https://www.php.net/manual/en/session.configuration.php#ini.session.use-strict-mode),
which rejects uninitialized session ID's to help prevent session fixation.
This value overrides the `session.use_strict_mode` setting in `php.ini`.

NOTE: Strict mode requires the handler to implement `SessionUpdateTimestampHandlerInterface`,
which all included handlers do. When using your own handler, implement its `validateId` method to return
whether a session with the given ID exists. Otherwise, PHP will accept any session ID, even with strict mode enabled.

**NOTE:** Be sure to call [start](#start) before using any other methods to ensure the session has begun.

### Public methods

- [start](#start)
- [startNew](#startnew)
- [regenerate](#regenerate)
- [destroy](#destroy)
- [getId](#getid)
- [getLastActive](#getlastactive)
- [getLastRegenerate](#getlastregenerate)
- [get](#get)
- [has](#has)
- [set](#set)
- [forget](#forget)
- [flash](#flash)
- [getFlash](#getflash)
- [hasFlash](#hasflash)
- [keepFlash](#keepflash)
- [reflash](#reflash)

<hr />

### start

**Description:**

Start a new session.

**Parameters:**

- None

**Returns:**

- (self)

**Example:**

```php
$session->start();
```

<hr />

### startNew

**Description:**

Destroy existing and start a new session.

**Parameters:**

- None

**Returns:**

- (self)

**Example:**

```php
$session->startNew();
```

<hr />

### regenerate

**Description:**

Regenerate new session ID.

When `$delete_old_session = TRUE`, the old session file will be deleted.

The session ID is not regenerated if headers have already been sent,
as PHP is unable to send the new session cookie.

**Parameters:**

- `$delete_old_session = false` (bool)

**Returns:**

- (self)

**Example:**

```php
$session->regenerate();
```

<hr />

### destroy

**Description:**

Destroy the current session file and cookie.

**Parameters:**

- None

**Returns:**

- (self)

**Example:**

```php
$session->destroy();
```

<hr />

### getId

**Description:**

Return current session ID

**Parameters:**

- None

**Returns:**

- (string)

**Example:**

```php
echo $session->getId();
```

<hr />

### getLastActive

**Description:**

Return the last active time of the session.

**Parameters:**

- None

**Returns:**

- (int)

**Example:**

```php
echo $session->getLastActive();
```

<hr />

### getLastRegenerate

**Description:**

Return the last regenerated time of the session.

**Parameters:**

- None

**Returns:**

- (int)

**Example:**

```php
echo $session->getLastRegenerate();
```

<hr />

### get

**Description:**

Returns value of single `$_SESSION` array key in dot notation, or entire array, with optional default value.

**Parameters:**

- `$key = NULL` (string): Returns the entire array when `NULL`
- `$default = NULL` (mixed)

**Returns:**

- (mixed)

**Example:**

```php
echo $session->get('user.id');
```

<hr />

### has

**Description:**

Checks if `$_SESSION` array key exists in dot notation.

**Parameters:**

- `$key` (string)

**Returns:**

- (bool)

**Example:**

```php
if ($session->has('user.id')) {
    // Do something
}
```

<hr />

### set

**Description:**

Sets a value for a `$_SESSION` key in dot notation.

**Parameters:**

- `$key` (string)
- `$value` (mixed)

**Returns:**

- (self)

**Example:**

```php
$session->set('user.id', 5);
```

<hr />

### forget

**Description:**

Remove a single key, or an array of keys from the `$_SESSION` array using dot notation.

**Parameters:**

- `$keys` (string|array)

**Returns:**

- (self)

**Example:**

```php
$session->forget('user.id');
```

<hr />

### flash

**Description:**

Sets a value for flash data in dot notation.

Flash data is available immediately and during the subsequent request.

**Parameters:**

- `$key` (string)
- `$value` (mixed)

**Returns:**

- (self)

**Example:**

```php
$session->flash('status', 'Task was successful');
```

<hr />

### getFlash

**Description:**

Returns value of single flash data key in dot notation, or entire array, with optional default value.

**Parameters:**

- `$key = NULL` (string): Returns the entire flash array when `NULL`
- `$default = NULL` (mixed)

**Returns:**

- (mixed)

**Example:**

```php
echo $session->getFlash('status');
```

<hr />

### hasFlash

**Description:**

Checks if flash data key exists in dot notation.

**Parameters:**

- `$key` (string)

**Returns:**

- (bool)

**Example:**

```php
if ($session->hasFlash('status')) {
    // Do something
}
```

<hr />

### keepFlash

**Description:**

Keeps specific flash data keys available for the subsequent request.

**Parameters:**

- `$keys` (array)

**Returns:**

- (self)

**Example:**

```php
$session->keepFlash([
    'status'
]);
```

<hr />

### reflash

**Description:**

Keeps all flash data keys available for the subsequent request.

**Parameters:**

- None

**Returns:**

- (self)

**Example:**

```php
$session->reflash();
```