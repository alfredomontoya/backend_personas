<?php

return [
    // Cabecera con el ID del usuario final de Telegram.
    'user_id_header' => 'X-Telegram-User-Id',

    // Allowlist opcional por configuración. Si está vacía, manda la tabla
    // telegram_usuarios_autorizados.
    'allowed_user_ids' => array_values(array_filter(array_map(
        'intval',
        array_filter(explode(',', (string) env('TELEGRAM_ALLOWED_USER_IDS', '')))
    ))),

    // Firma HMAC-SHA256 sobre "{timestamp}.{body}" (defensa en profundidad).
    'signature_enabled' => (bool) env('TELEGRAM_SIGNATURE_ENABLED', false),
    'secret' => env('TELEGRAM_WEBHOOK_SECRET'),
    'signature_tolerance' => (int) env('TELEGRAM_SIGNATURE_TOLERANCE', 300),

    // Retención del log de consultas del bot.
    'query_retention_days' => (int) env('TELEGRAM_QUERY_RETENTION_DAYS', 90),
];
