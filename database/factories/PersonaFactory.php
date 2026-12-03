<?php

namespace Database\Factories;

use App\Enums\TipoPersona;
use App\Models\Edificio;
use App\Models\Persona;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class PersonaFactory extends Factory
{
    protected $model = Persona::class;

    public function definition(): array
    {
        return [
            'ci' => (string) fake()->unique()->numberBetween(1000000, 9999999),
            'ci_complemento' => '',
            'nombre' => Str::upper(fake()->firstName().' '.fake()->lastName()),
            'fecha_nacimiento' => fake()->date(),
            'edificio_id' => fn () => Edificio::query()->inRandomOrder()->value('id'),
            'tipo' => fake()->randomElement(TipoPersona::valores()),
            'puesto' => fake()->randomElement(['TECNICO', 'ANALISTA', 'AUDITOR', 'COORDINADOR']),
            'activo' => true,
        ];
    }

    public function inactiva(): static
    {
        return $this->state(fn (): array => ['activo' => false]);
    }

    public function conComplemento(string $complemento = '1A'): static
    {
        return $this->state(fn (): array => ['ci_complemento' => $complemento]);
    }
}
