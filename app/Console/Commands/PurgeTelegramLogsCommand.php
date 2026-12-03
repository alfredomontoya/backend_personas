<?php

namespace App\Console\Commands;

use App\Models\TelegramConsulta;
use Illuminate\Console\Command;

class PurgeTelegramLogsCommand extends Command
{
    protected $signature = 'app:purge-telegram-logs {--days= : Días de retención (por defecto el configurado)}';

    protected $description = 'Elimina consultas del bot Telegram más antiguas que la retención configurada';

    public function handle(): int
    {
        $days = (int) ($this->option('days') ?? config('telegram.query_retention_days', 90));
        $days = max(1, $days);

        $deleted = TelegramConsulta::query()
            ->where('created_at', '<', now()->subDays($days))
            ->delete();

        $this->info("Consultas eliminadas (más de {$days} días): {$deleted}");

        return self::SUCCESS;
    }
}
