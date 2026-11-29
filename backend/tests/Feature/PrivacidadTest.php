<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** La política de privacidad es pública: la revisan Google y Apple sin cuenta. */
class PrivacidadTest extends TestCase
{
    use RefreshDatabase;

    public function test_se_ve_sin_iniciar_sesion_y_explica_como_eliminar_la_cuenta(): void
    {
        config(['colegio.contacto.correo' => 'secretaria@colegio.edu.pe']);

        $this->get('/privacidad')
            ->assertOk()
            ->assertSee('Política de privacidad')
            ->assertSee('id="eliminar-cuenta"', false)
            ->assertSee('secretaria@colegio.edu.pe');
    }

    public function test_sin_correo_configurado_remite_a_secretaria(): void
    {
        config(['colegio.contacto' => ['correo' => null, 'telefono' => null, 'direccion' => null]]);

        $this->get('/privacidad')->assertOk()->assertSee('secretaría del colegio');
    }
}
