<?php

namespace Tests\Feature;

use App\Enums\Rol;
use App\Models\Alumno;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Al marcar, la portería recibe la dirección de la foto para comparar la cara
 * con quien presenta el carné (evita el carné prestado).
 */
class FotoAlMarcarTest extends TestCase
{
    use RefreshDatabase;

    public function test_al_marcar_llega_la_direccion_de_la_foto_y_el_guardia_puede_verla(): void
    {
        Storage::fake('local');
        $ruta = UploadedFile::fake()->image('ana.jpg', 300, 380)->store('fotos/alumnos', 'local');
        $ana = Alumno::factory()->create(['codigo' => 'ANA01', 'foto' => $ruta]);

        $this->comoRol(Rol::Guardia);

        $foto = $this->postJson('/api/v1/asistencia/marcar', ['codigo' => 'ANA01'])
            ->assertOk()
            ->json('persona.foto');

        $this->assertStringContainsString("/api/v1/alumnos/{$ana->id}/foto", $foto);
        $this->get($foto)->assertOk();
    }

    public function test_sin_foto_llega_null_para_mostrar_las_iniciales(): void
    {
        Alumno::factory()->create(['codigo' => 'LUIS01', 'foto' => null]);

        $this->comoRol(Rol::Guardia);

        $this->postJson('/api/v1/asistencia/marcar', ['codigo' => 'LUIS01'])
            ->assertOk()
            ->assertJsonPath('persona.foto', null);
    }
}
