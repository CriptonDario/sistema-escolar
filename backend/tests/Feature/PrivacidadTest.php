<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** La política de privacidad que enlazan Play Store y App Store. */
class PrivacidadTest extends TestCase
{
    use RefreshDatabase;

    public function test_es_publica_y_explica_el_uso_de_la_camara(): void
    {
        $this->get('/privacidad')
            ->assertOk()
            ->assertSee('Política de privacidad')
            ->assertSee('Ley N.° 29733')
            ->assertSee('Cámara:')
            ->assertSee('eliminar tus datos');
    }
}
