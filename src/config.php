<?php
define('WEBHOOK_SECRET', getenv('WEBHOOK_SECRET') ?: 'mude_esta_chave_secreta');
define('ADMIN_PASSWORD', getenv('ADMIN_PASSWORD') ?: 'admin123');
define('ENCRYPTION_KEY', getenv('ENCRYPTION_KEY') ?: 'chave32caracteres1234567890abcd');
define('DB_PATH', __DIR__ . '/data/config.db');
define('LOG_PATH', __DIR__ . '/data/webhook.log');
