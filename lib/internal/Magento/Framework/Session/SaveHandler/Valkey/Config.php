<?php
/**
 * Copyright 2026 Mage-OS
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Framework\Session\SaveHandler\Valkey;

use Magento\Framework\Session\SaveHandler\Redis\Config as RedisConfig;

/**
 * Settings of the Valkey session save handler, from the session/valkey group in app/etc/env.php
 *
 * Valkey speaks the Redis protocol, so the Redis save handler stores the sessions with these settings.
 */
class Config extends RedisConfig
{
    public const PARAM_LOG_LEVEL = 'session/valkey/log_level';
    public const PARAM_HOST = 'session/valkey/host';
    public const PARAM_PORT = 'session/valkey/port';
    public const PARAM_DATABASE = 'session/valkey/database';
    public const PARAM_PASSWORD = 'session/valkey/password';
    public const PARAM_TIMEOUT = 'session/valkey/timeout';
    public const PARAM_RETRIES = 'session/valkey/retries';
    public const PARAM_PERSISTENT_IDENTIFIER = 'session/valkey/persistent_identifier';
    public const PARAM_COMPRESSION_THRESHOLD = 'session/valkey/compression_threshold';
    public const PARAM_COMPRESSION_LIBRARY = 'session/valkey/compression_library';
    public const PARAM_MAX_CONCURRENCY = 'session/valkey/max_concurrency';
    public const PARAM_MAX_LIFETIME = 'session/valkey/max_lifetime';
    public const PARAM_MIN_LIFETIME = 'session/valkey/min_lifetime';
    public const PARAM_DISABLE_LOCKING = 'session/valkey/disable_locking';
    public const PARAM_BOT_LIFETIME = 'session/valkey/bot_lifetime';
    public const PARAM_BOT_FIRST_LIFETIME = 'session/valkey/bot_first_lifetime';
    public const PARAM_FIRST_LIFETIME = 'session/valkey/first_lifetime';
    public const PARAM_BREAK_AFTER = 'session/valkey/break_after';
    public const PARAM_SENTINEL_SERVERS = 'session/valkey/sentinel_servers';
    public const PARAM_SENTINEL_MASTER = 'session/valkey/sentinel_master';
    public const PARAM_SENTINEL_VERIFY_MASTER = 'session/valkey/sentinel_verify_master';
    public const PARAM_SENTINEL_CONNECT_RETRIES = 'session/valkey/sentinel_connect_retries';
}
