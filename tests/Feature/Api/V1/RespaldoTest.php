<?php

namespace Tests\Feature\Api\V1;

use App\Models\Respaldo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class RespaldoTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->user = $this->usuario();
    }

    private function usuario(): User
    {
        $user = User::factory()->create();
        $user->update(['tenant_id' => $user->id]);

        return $user;
    }

    private function subir(string $contenido, ?string $sha = null)
    {
        return $this->actingAs($this->user, 'sanctum')->post('/api/v1/respaldos', [
            'archivo' => UploadedFile::fake()->createWithContent('r.zip', $contenido),
            'sha256' => $sha ?? hash('sha256', $contenido),
        ], ['Accept' => 'application/json', 'X-App-Version' => '1.0.1+2']);
    }

    public function test_sube_lista_y_descarga_el_mismo_archivo(): void
    {
        $id = $this->subir('PKcontenido')->assertCreated()->json('data.id');

        $this->getJson('/api/v1/respaldos')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.version_app', '1.0.1+2');
        $this->assertSame('PKcontenido', $this->get("/api/v1/respaldos/{$id}/descargar")->assertOk()->streamedContent());
    }

    public function test_rechaza_subidas_cortadas_o_que_no_son_zip(): void
    {
        $this->subir('PKcontenido', hash('sha256', 'otro'))->assertUnprocessable();
        $this->subir('hola')->assertUnprocessable();
        $this->assertSame(0, Respaldo::count());
    }

    public function test_conserva_los_ultimos_cinco(): void
    {
        for ($i = 1; $i <= 7; $i++) {
            $this->subir("PK{$i}")->assertCreated();
        }

        $this->assertSame(5, Respaldo::count());
        $this->assertCount(5, Storage::disk('local')->allFiles('respaldos'));
        $this->assertSame(hash('sha256', 'PK7'), Respaldo::latest('id')->first()->sha256);
    }

    public function test_nadie_ve_ni_descarga_el_respaldo_de_otro(): void
    {
        $id = $this->subir('PKmio')->json('data.id');

        $this->actingAs($this->usuario(), 'sanctum');
        $this->getJson('/api/v1/respaldos')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("/api/v1/respaldos/{$id}/descargar")->assertNotFound();
    }

    public function test_exige_sesion_y_bloquea_a_suspendidos(): void
    {
        $this->getJson('/api/v1/respaldos')->assertUnauthorized();

        $this->user->forceFill(['suspendido_en' => now()])->save();
        $this->subir('PKx')->assertForbidden();
    }
}
