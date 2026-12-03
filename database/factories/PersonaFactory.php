<?php

namespace Database\Factories;

use App\Enums\TipoPersona;
use App\Models\Edificio;
use App\Models\Persona;
use Illuminate\Database\Eloquent\Factories\Factory;

class PersonaFactory extends Factory
{
    protected $model = Persona::class;

    public function definition(): array
    {
        $nombres = [
            'ALFREDO MONTOYA CALDERON',
            'JOSÉ ÁLVAREZ MÉNDEZ',
            'MARÍA ÑUÑEZ ESPINOZA',
            'CARLOS ANDRÉS PÉREZ',
            'LUZ MARINA GÓMEZ',
            'ÁNGEL RODRÍGUEZ RUÍZ',
        ];

        return [
            'ci' => (string) fake()->unique()->numberBetween(1000000, 9999999),
            'ci_complemento' => '',
            'nombre' => fake()->randomElement($nombres).' '.fake()->lastName(),
            'fecha_nacimiento' => fake()->date(),
            'edificio_id' => Edificio::query()->inRandomOrder()->value('id'),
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
