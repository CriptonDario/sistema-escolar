<?php

namespace Tests\Feature;

use App\Enums\MetodoPago;
use App\Models\Alumno;
use App\Models\Apoderado;
use App\Models\CobroEnLinea;
use App\Models\ConceptoPago;
use App\Models\Grado;
use App\Models\Pago;
use App\Models\Seccion;
use App\Models\SolicitudMatricula;
use App\Services\Matriculas\MatriculaEnLinea;
use App\Support\Integraciones;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Pensiones en línea y la confirmación inmediata de los pagos: por el aviso de
 * la pasarela, por la página de retorno o preguntando mientras el apoderado espera.
 */
class PensionesEnLineaTest extends TestCase
{
    use RefreshDatabase;

    private Apoderado $maria;

    private Alumno $ana;

    private ConceptoPago $pension;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Http::preventStrayRequests();
        // Junio: marzo, abril y mayo vencidas; junio a diciembre pendientes.
        $this->travelTo('2026-06-10 10:00:00');

        $aula = Seccion::factory()->for(Grado::factory()->create(['nombre' => '2do Secundaria']))->create(['nombre' => 'A']);
        $this->ana = Alumno::factory()->for($aula)->create(['nombres' => 'Ana', 'apellidos' => 'Pérez']);
        $this->maria = Apoderado::factory()->create(['nombres' => 'María Pérez']);
        $this->maria->user->update(['debe_cambiar_clave' => false]);
        $this->maria->hijos()->attach($this->ana, ['parentesco' => 'madre']);

        $this->pension = ConceptoPago::query()->create(['nombre' => 'Pensión', 'tipo' => 'pension', 'monto' => 250]);
        $config = app(Integraciones::class);
        $config->guardar('mp_activo', '1');
        $config->guardar('mp_token', 'TEST-token-del-colegio');

        Sanctum::actingAs($this->maria->user);
    }

    /** Mercado Pago responde por un pago. */
    private function pagoEnMercadoPago(string $id, string $referencia, float $monto, string $estado = 'approved', string $moneda = 'PEN'): void
    {
        Http::fake(["api.mercadopago.com/v1/payments/{$id}" => Http::response([
            'id' => (int) $id, 'status' => $estado, 'external_reference' => $referencia,
            'transaction_amount' => $monto, 'currency_id' => $moneda,
        ])]);
    }

    private function iniciarPago(array $meses = [3, 4]): CobroEnLinea
    {
        Http::fake(['api.mercadopago.com/checkout/preferences' => Http::response(['id' => 'pref-9', 'init_point' => 'https://www.mercadopago.com.pe/checkout/v1/redirect?pref_id=pref-9'], 201)]);

        $this->postJson("/api/v1/hijos/{$this->ana->id}/pensiones/pagar", ['meses' => $meses])->assertCreated();

        return CobroEnLinea::query()->latest('id')->firstOrFail();
    }

    // ── Pagar ────────────────────────────────────────────────────────────────

    public function test_el_estado_de_cuenta_ofrece_pagar_en_linea_al_apoderado(): void
    {
        $this->getJson("/api/v1/hijos/{$this->ana->id}/pagos")->assertOk()
            ->assertJsonPath('pago_en_linea', true)
            ->assertJsonPath('monto_pension', 250)
            ->assertJsonPath('pensiones_vencidas', 3);

        app(Integraciones::class)->guardar('mp_activo', '0');
        $this->getJson("/api/v1/hijos/{$this->ana->id}/pagos")->assertJsonPath('pago_en_linea', false);
    }

    public function test_elige_los_meses_y_recibe_la_direccion_para_pagar(): void
    {
        Http::fake(['api.mercadopago.com/checkout/preferences' => Http::response(['id' => 'pref-9', 'init_point' => 'https://www.mercadopago.com.pe/checkout/v1/redirect?pref_id=pref-9'], 201)]);

        $respuesta = $this->postJson("/api/v1/hijos/{$this->ana->id}/pensiones/pagar", ['meses' => [4, 3, 3]])->assertCreated()
            ->assertJsonPath('url', 'https://www.mercadopago.com.pe/checkout/v1/redirect?pref_id=pref-9')
            ->assertJsonPath('estado', 'pendiente')
            ->assertJsonPath('pagado', false)
            ->assertJsonPath('monto', 500)
            ->assertJsonPath('meses', [3, 4])
            ->assertJsonPath('detalle', 'Pensión de marzo y abril de 2026');

        $this->assertStringStartsWith('PEN-', $respuesta->json('referencia'));
        Http::assertSent(fn ($peticion) => $peticion->hasHeader('Authorization', 'Bearer TEST-token-del-colegio')
            && $peticion['external_reference'] === $respuesta->json('referencia')
            && $peticion['items'][0]['unit_price'] == 500
            && $peticion['items'][0]['currency_id'] === 'PEN'
            && str_contains($peticion['items'][0]['title'], 'Ana Pérez'));
    }

    public function test_no_se_paga_un_mes_ya_pagado_ni_un_hijo_ajeno_ni_sin_pasarela(): void
    {
        Pago::query()->create(['alumno_id' => $this->ana->id, 'concepto_id' => $this->pension->id, 'anio' => 2026, 'mes' => 3,
            'monto' => 250, 'fecha' => '2026-03-05', 'metodo' => MetodoPago::Efectivo]);

        $this->postJson("/api/v1/hijos/{$this->ana->id}/pensiones/pagar", ['meses' => [3]])
            ->assertUnprocessable()->assertJsonValidationErrors(['meses' => 'Elige meses de pensión que estén pendientes.']);
        $this->postJson("/api/v1/hijos/{$this->ana->id}/pensiones/pagar", ['meses' => [1]])->assertJsonValidationErrors('meses');
        $this->postJson("/api/v1/hijos/{$this->ana->id}/pensiones/pagar", ['meses' => []])->assertJsonValidationErrors('meses');

        $ajeno = Alumno::factory()->create();
        $this->postJson("/api/v1/hijos/{$ajeno->id}/pensiones/pagar", ['meses' => [4]])->assertForbidden();

        app(Integraciones::class)->guardar('mp_activo', '0');
        $this->postJson("/api/v1/hijos/{$this->ana->id}/pensiones/pagar", ['meses' => [4]])
            ->assertJsonValidationErrors(['meses' => 'El pago en línea de pensiones no está disponible. Puedes pagar en secretaría.']);

        Http::assertNothingSent();
        $this->assertSame(0, CobroEnLinea::query()->count());
    }

    public function test_solo_se_pagan_las_pensiones_del_anio_en_curso(): void
    {
        Http::fake(['api.mercadopago.com/checkout/preferences' => Http::response(['id' => 'pref-9', 'init_point' => 'https://www.mercadopago.com.pe/x'], 201)]);

        $this->postJson("/api/v1/hijos/{$this->ana->id}/pensiones/pagar", ['anio' => 2031, 'meses' => [4]])->assertCreated();

        $this->assertSame(2026, CobroEnLinea::query()->sole()->anio);
    }

    // ── Nunca dos cobros por el mismo mes ────────────────────────────────────

    public function test_si_ya_pago_en_otro_intento_se_confirma_y_no_se_le_cobra_de_nuevo(): void
    {
        $primero = $this->iniciarPago([3]);
        // Pagó, pero el aviso de Mercado Pago todavía no llega; vuelve a intentar.
        Http::fake([
            'api.mercadopago.com/v1/payments/search*' => Http::response(['results' => [['id' => 777]]]),
            'api.mercadopago.com/v1/payments/777' => Http::response(['id' => 777, 'status' => 'approved', 'external_reference' => $primero->referencia, 'transaction_amount' => 250, 'currency_id' => 'PEN']),
        ]);

        $this->postJson("/api/v1/hijos/{$this->ana->id}/pensiones/pagar", ['meses' => [3]])
            ->assertJsonValidationErrors(['meses' => 'Elige meses de pensión que estén pendientes.']);

        $this->assertSame(CobroEnLinea::PAGADO, $primero->refresh()->estado);
        $this->assertSame(1, CobroEnLinea::query()->count());
        $this->assertSame(1, Pago::query()->where('mes', 3)->count());
    }

    public function test_si_otro_apoderado_esta_pagando_esos_meses_se_espera(): void
    {
        $this->iniciarPago([3, 4]);
        Http::fake(['api.mercadopago.com/v1/payments/search*' => Http::response(['results' => []])]);

        $papa = Apoderado::factory()->create();
        $papa->hijos()->attach($this->ana, ['parentesco' => 'padre']);
        Sanctum::actingAs($papa->user);

        $this->postJson("/api/v1/hijos/{$this->ana->id}/pensiones/pagar", ['meses' => [4, 5]])
            ->assertJsonValidationErrors(['meses' => 'Otro apoderado está pagando la pensión de marzo y abril de 2026 en este momento. Revisa en unos minutos si ya quedó pagada.']);
        $this->assertSame(1, CobroEnLinea::query()->count());

        // Un mes que nadie está pagando, sí.
        $this->postJson("/api/v1/hijos/{$this->ana->id}/pensiones/pagar", ['meses' => [5]])->assertCreated();

        // La misma mamá puede volver a intentarlo (por ejemplo, si cerró la página de pago).
        Sanctum::actingAs($this->maria->user);
        $this->postJson("/api/v1/hijos/{$this->ana->id}/pensiones/pagar", ['meses' => [3, 4]])->assertCreated();

        // Pasado un rato sin pagar, el papá también puede.
        $this->travel(16)->minutes();
        Sanctum::actingAs($papa->user);
        $this->postJson("/api/v1/hijos/{$this->ana->id}/pensiones/pagar", ['meses' => [4]])->assertCreated();
    }

    public function test_al_abrir_los_pagos_solo_se_revisan_los_cobros_mas_recientes(): void
    {
        foreach ([3, 4, 5, 6] as $mes) {
            $ultimo = $this->iniciarPago([$mes]);
        }
        Http::fake(['api.mercadopago.com/v1/payments/search*' => Http::response(['results' => []])]);
        $busquedas = fn () => collect(Http::recorded())->filter(fn ($par) => str_contains($par[0]->url(), 'payments/search'))->count();

        $this->getJson("/api/v1/hijos/{$this->ana->id}/pagos")->assertOk();
        $this->assertSame(3, $busquedas(), 'Solo los tres más recientes.');

        // Volver a abrir enseguida no vuelve a preguntar...
        $this->getJson("/api/v1/hijos/{$this->ana->id}/pagos")->assertOk();
        $this->assertSame(3, $busquedas());

        // ...pero la app que espera la confirmación sí pregunta.
        $this->getJson("/api/v1/pagos-en-linea/{$ultimo->referencia}")->assertOk();
        $this->assertSame(4, $busquedas());
    }

    // ── Confirmación inmediata ───────────────────────────────────────────────

    public function test_el_aviso_de_la_pasarela_registra_un_pago_por_mes_y_avisa_a_la_familia(): void
    {
        $cobro = $this->iniciarPago([3, 4]);
        $this->pagoEnMercadoPago('777', $cobro->referencia, 500);
        $this->app['auth']->forgetGuards();

        $this->postJson('/api/v1/pagos/mercadopago', ['type' => 'payment', 'data' => ['id' => '777']])->assertOk();
        // Mercado Pago repite el aviso: no se duplica nada.
        $this->postJson('/api/v1/pagos/mercadopago', ['type' => 'payment', 'data' => ['id' => '777']])->assertOk();

        $this->assertSame(CobroEnLinea::PAGADO, $cobro->refresh()->estado);
        $pagos = Pago::query()->orderBy('mes')->get();
        $this->assertSame([3, 4], $pagos->pluck('mes')->all());
        $this->assertSame([250.0, 250.0], $pagos->pluck('monto')->all());
        $this->assertSame(MetodoPago::EnLinea, $pagos->first()->metodo);
        $this->assertSame('777', $pagos->first()->numero_operacion);

        $mensaje = $this->maria->mensajes()->sole();
        $this->assertSame('Pago recibido', $mensaje->titulo);
        $this->assertStringContainsString('marzo y abril de 2026', $mensaje->cuerpo);
        $this->assertStringContainsString('S/ 500.00', $mensaje->cuerpo);

        // El estado de cuenta ya lo muestra.
        Sanctum::actingAs($this->maria->user);
        $this->getJson("/api/v1/hijos/{$this->ana->id}/pagos")->assertJsonPath('pensiones_vencidas', 1);
    }

    public function test_mientras_el_apoderado_espera_se_confirma_sin_el_aviso_automatico(): void
    {
        $cobro = $this->iniciarPago([5]);

        // La pasarela: primero no tiene nada con esa referencia; luego, el pago aprobado.
        Http::fake([
            'api.mercadopago.com/v1/payments/search*' => Http::sequence()
                ->push(['results' => []])
                ->push(['results' => [['id' => 888]]]),
            'api.mercadopago.com/v1/payments/888' => Http::response(['id' => 888, 'status' => 'approved', 'external_reference' => $cobro->referencia, 'transaction_amount' => 250, 'currency_id' => 'PEN']),
        ]);

        // Todavía no pagó.
        $this->getJson("/api/v1/pagos-en-linea/{$cobro->referencia}")->assertOk()->assertJsonPath('pagado', false);

        // Pagó: la app vuelve a preguntar unos segundos después y ya se confirma.
        $this->travel(5)->seconds();
        $respuesta = $this->getJson("/api/v1/pagos-en-linea/{$cobro->referencia}")->assertOk()
            ->assertJsonPath('pagado', true)
            ->assertJsonPath('estado', 'pagado');
        $this->assertCount(1, $respuesta->json('recibos'));
        Http::assertSent(fn ($peticion) => str_contains($peticion->url(), 'external_reference='.urlencode($cobro->referencia)));
        $this->assertDatabaseHas('pagos', ['alumno_id' => $this->ana->id, 'mes' => 5, 'metodo' => 'en_linea']);
    }

    public function test_preguntar_seguido_no_satura_a_la_pasarela_y_nadie_ve_cobros_ajenos(): void
    {
        $cobro = $this->iniciarPago([5]);
        Http::fake(['api.mercadopago.com/v1/payments/search*' => Http::response(['results' => []])]);

        for ($i = 0; $i < 5; $i++) {
            $this->getJson("/api/v1/pagos-en-linea/{$cobro->referencia}")->assertOk();
        }
        // Cinco preguntas seguidas, una sola búsqueda en la pasarela (Http::fake reinicia el registro).
        Http::assertSentCount(1);

        $otro = Apoderado::factory()->create();
        Sanctum::actingAs($otro->user);
        $this->getJson("/api/v1/pagos-en-linea/{$cobro->referencia}")->assertNotFound();
        $this->getJson('/api/v1/pagos-en-linea/PEN-no-existe')->assertNotFound();
    }

    public function test_un_pago_incompleto_en_otra_moneda_o_rechazado_no_se_aplica(): void
    {
        $cobro = $this->iniciarPago([3, 4]);
        $this->app['auth']->forgetGuards();

        $this->pagoEnMercadoPago('901', $cobro->referencia, 250);
        $this->postJson('/api/v1/pagos/mercadopago', ['type' => 'payment', 'data' => ['id' => '901']]);
        $this->pagoEnMercadoPago('902', $cobro->referencia, 500, moneda: 'USD');
        $this->postJson('/api/v1/pagos/mercadopago', ['type' => 'payment', 'data' => ['id' => '902']]);
        $this->pagoEnMercadoPago('903', $cobro->referencia, 500, 'rejected');
        $this->postJson('/api/v1/pagos/mercadopago', ['type' => 'payment', 'data' => ['id' => '903']]);

        $this->assertTrue($cobro->refresh()->pendiente());
        $this->assertSame(0, Pago::query()->count());
    }

    public function test_si_secretaria_ya_cobro_un_mes_no_se_registra_dos_veces(): void
    {
        $cobro = $this->iniciarPago([3, 4]);
        Pago::query()->create(['alumno_id' => $this->ana->id, 'concepto_id' => $this->pension->id, 'anio' => 2026, 'mes' => 3,
            'monto' => 250, 'fecha' => '2026-06-10', 'metodo' => MetodoPago::Efectivo]);
        $this->pagoEnMercadoPago('777', $cobro->referencia, 500);
        $this->app['auth']->forgetGuards();

        $this->postJson('/api/v1/pagos/mercadopago', ['type' => 'payment', 'data' => ['id' => '777']]);

        $this->assertSame(CobroEnLinea::PAGADO, $cobro->refresh()->estado);
        $this->assertSame(1, Pago::query()->where(['mes' => 3])->count());
        $this->assertSame(1, Pago::query()->where(['mes' => 4, 'metodo' => 'en_linea'])->count());
    }

    public function test_la_pagina_de_retorno_confirma_la_pension(): void
    {
        $cobro = $this->iniciarPago([4]);
        $this->pagoEnMercadoPago('555', $cobro->referencia, 250);
        $this->app['auth']->forgetGuards();

        $this->get('/matricula/retorno?payment_id=555&status=approved')->assertOk()
            ->assertSee('Pago recibido')->assertSee('La pensión quedó pagada.');
        $this->assertFalse($cobro->refresh()->pendiente());
    }

    // ── Matrícula: también se confirma al volver ─────────────────────────────

    public function test_la_matricula_pagada_se_confirma_al_abrirla_aunque_no_llegue_el_aviso(): void
    {
        ConceptoPago::query()->create(['nombre' => 'Matrícula', 'tipo' => 'matricula', 'monto' => 300]);
        $segundo = Grado::factory()->create(['nombre' => '3ro Secundaria']);
        Seccion::factory()->for($segundo)->create(['nombre' => 'A']);
        app(MatriculaEnLinea::class)->configurar(true, 2027, null);

        $this->postJson("/api/v1/matricula/hijos/{$this->ana->id}", ['grado_id' => $segundo->id])->assertOk();
        $solicitud = SolicitudMatricula::query()->sole();
        Http::fake(['api.mercadopago.com/checkout/preferences' => Http::response(['id' => 'pref-m', 'init_point' => 'https://www.mercadopago.com.pe/x'], 201)]);
        $this->postJson("/api/v1/matricula/solicitudes/{$solicitud->id}/pagar")->assertOk();

        Http::fake([
            'api.mercadopago.com/v1/payments/search*' => Http::response(['results' => [['id' => 321]]]),
            'api.mercadopago.com/v1/payments/321' => Http::response(['id' => 321, 'status' => 'approved', 'external_reference' => $solicitud->refresh()->referencia, 'transaction_amount' => 300, 'currency_id' => 'PEN']),
        ]);

        $this->getJson('/api/v1/matricula')->assertOk();

        $this->assertSame(SolicitudMatricula::MATRICULADO, $solicitud->refresh()->estado);
        $this->assertDatabaseHas('matriculas', ['alumno_id' => $this->ana->id, 'anio' => 2027]);
    }

    // ── Portal web de padres ─────────────────────────────────────────────────

    public function test_el_portal_de_padres_tambien_paga_pensiones_en_linea(): void
    {
        $this->actingAs($this->maria->user, 'web');
        Http::fake(['api.mercadopago.com/checkout/preferences' => Http::response(['id' => 'pref-w', 'init_point' => 'https://www.mercadopago.com.pe/checkout/v1/redirect?pref_id=pref-w'], 201)]);

        $this->get("/familia/hijos/{$this->ana->id}?ver=pagos")->assertOk()
            ->assertSee('Pagar en línea los meses marcados')
            ->assertSee('S/ 250.00 por mes');

        $this->post("/familia/hijos/{$this->ana->id}/pensiones/pagar", ['meses' => [3, 4, 5]])
            ->assertRedirect('https://www.mercadopago.com.pe/checkout/v1/redirect?pref_id=pref-w');
        $this->assertSame([3, 4, 5], CobroEnLinea::query()->sole()->meses);

        $ajeno = Alumno::factory()->create();
        $this->post("/familia/hijos/{$ajeno->id}/pensiones/pagar", ['meses' => [4]])->assertForbidden();
    }
}
