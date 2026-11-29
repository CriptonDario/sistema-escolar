<?php

namespace Tests\Feature;

use App\Enums\Rol;
use App\Models\Apoderado;
use App\Models\User;
use App\Services\Cuentas\ClaveInicial;
use App\Services\Cuentas\CreadorDeCuentas;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Sin COLEGIO_CLAVE_INICIAL, cada cuenta nace con su propia clave al azar: ya
 * no basta con saber el teléfono de un apoderado para entrar a su cuenta.
 */
class ClaveInicialTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['colegio.clave_inicial' => null]);
    }

    public function test_cada_cuenta_nace_con_una_clave_propia_y_legible(): void
    {
        $cuentas = app(CreadorDeCuentas::class);
        $a = $cuentas->crear('Padre Uno', '911111111', Rol::Apoderado);
        $b = $cuentas->crear('Padre Dos', '922222222', Rol::Apoderado);

        $this->assertMatchesRegularExpression('/^[A-Z2-9]{4}-[A-Z2-9]{4}$/', $a->clave_inicial);
        $this->assertNotSame($a->clave_inicial, $b->clave_inicial);
        $this->assertDoesNotMatchRegularExpression('/[01OIL]/', $a->clave_inicial.$b->clave_inicial);

        // Se guarda cifrada y nunca sale en las respuestas.
        $this->assertStringNotContainsString($a->clave_inicial, (string) User::query()->toBase()->where('id', $a->id)->value('clave_inicial'));
        $this->assertArrayNotHasKey('clave_inicial', $a->toArray());
    }

    public function test_la_clave_comun_123456_ya_no_abre_una_cuenta_nueva(): void
    {
        $user = app(CreadorDeCuentas::class)->crear('Padre Uno', '911111111', Rol::Apoderado);
        Apoderado::factory()->create(['telefono' => '911111111', 'user_id' => $user->id]);

        $this->postJson('/api/v1/auth/login', ['usuario' => '911111111', 'clave' => '123456'])->assertUnauthorized();
        $this->postJson('/api/v1/auth/login', ['usuario' => '911111111', 'clave' => $user->clave_inicial])->assertOk();
    }

    public function test_al_crear_su_contrasena_la_clave_inicial_se_borra(): void
    {
        $user = app(CreadorDeCuentas::class)->crear('Padre Uno', '911111111', Rol::Apoderado);
        Apoderado::factory()->create(['telefono' => '911111111', 'user_id' => $user->id]);
        $inicial = $user->clave_inicial;

        $token = $this->postJson('/api/v1/auth/login', ['usuario' => '911111111', 'clave' => $inicial])->json('token');
        $this->withToken($token)->postJson('/api/v1/auth/clave', [
            'clave_actual' => $inicial,
            'clave_nueva' => 'MiClave2026',
            'clave_nueva_confirmation' => 'MiClave2026',
        ])->assertOk();

        $this->assertNull($user->fresh()->clave_inicial);
        $this->assertFalse($user->fresh()->debe_cambiar_clave);
    }

    public function test_restablecer_entrega_una_clave_nueva_distinta(): void
    {
        $user = app(CreadorDeCuentas::class)->crear('Padre Uno', '911111111', Rol::Apoderado);
        $apoderado = Apoderado::factory()->create(['telefono' => '911111111', 'user_id' => $user->id]);
        $anterior = $user->clave_inicial;

        $this->actingAs(User::factory()->rol(Rol::Admin)->create())
            ->post(route('apoderados.restablecer', $apoderado))
            ->assertSessionHas('ok', fn (string $mensaje) => str_contains($mensaje, $user->fresh()->clave_inicial));

        $this->assertNotSame($anterior, $user->fresh()->clave_inicial);
    }

    public function test_la_hoja_de_claves_muestra_solo_las_cuentas_sin_activar_y_solo_al_admin(): void
    {
        $cuentas = app(CreadorDeCuentas::class);
        $pendiente = $cuentas->crear('Padre Pendiente', '911111111', Rol::Apoderado);
        $activado = $cuentas->crear('Padre Activado', '922222222', Rol::Apoderado);
        $activado->forceFill(['password' => 'MiClave2026', 'clave_inicial' => null, 'debe_cambiar_clave' => false])->save();

        $this->actingAs(User::factory()->rol(Rol::Admin)->create())
            ->get(route('claves.pendientes'))
            ->assertOk()
            ->assertSee('Padre Pendiente')
            ->assertSee($pendiente->clave_inicial)
            ->assertDontSee('Padre Activado');

        $this->actingAs(User::factory()->rol(Rol::Guardia)->create())
            ->get(route('claves.pendientes'))
            ->assertForbidden();
    }

    public function test_con_una_clave_fija_configurada_se_usa_esa(): void
    {
        config(['colegio.clave_inicial' => 'Colegio2026']);

        $this->assertSame('Colegio2026', ClaveInicial::generar());
    }
}
