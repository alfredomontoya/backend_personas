<?php

return [
    // Vigencia por defecto de los tokens de usuarios (admin/consulta).
    'default_expiration_minutes' => (int) env('SANCTUM_TOKEN_EXPIRATION', 43200),

    // Vigencia de los tokens de servicio (bot de Telegram).
    'service_expiration_minutes' => (int) env('TELEGRAM_BOT_TOKEN_EXPIRATION', 525600),
];
