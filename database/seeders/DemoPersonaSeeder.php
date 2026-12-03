<?php

namespace Database\Seeders;

use App\Models\Edificio;
use App\Models\Persona;
use Illuminate\Database\Eloquent\Factories\Sequence;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DemoPersonaSeeder extends Seeder
{
    private const PRIMER_CI = 8_000_000;

    private const TOTAL = 500;

    public function run(): void
    {
        $edificios = Edificio::query()->pluck('id')->all();
        $ultimoCi = (string) (self::PRIMER_CI + self::TOTAL - 1);

        $yaGeneradas = Persona::withTrashed()
            ->whereBetween('ci', [(string) self::PRIMER_CI, $ultimoCi])
            ->count() >= self::TOTAL;

        if ($yaGeneradas) {
            $this->command?->info('Las 500 personas de demostración ya existen.');

            return;
        }

        DB::transaction(function () use ($edificios): void {
            Persona::factory()
                ->count(self::TOTAL)
                ->sequence(function (Sequence $sequence) use ($edificios): array {
                    $indice = $sequence->index;

                    return [
                        'ci' => (string) (self::PRIMER_CI + $indice),
                        'ci_complemento' => '',
                        'edificio_id' => $edificios === []
                            ? null
                            : $edificios[$indice % count($edificios)],
                        'activo' => true,
                    ];
                })
                ->create();
        });

        $this->command?->info('Se crearon 500 personas de demostración.');
    }
}
