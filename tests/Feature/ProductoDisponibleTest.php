<?php

namespace Tests\Feature;

use App\Models\Producto;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProductoDisponibleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function entrar(bool $admin)
    {
        $user = User::factory()->create();
        $user->admin = $admin;
        $user->save();
        Sanctum::actingAs($user);
    }

    private function producto(string $nombre, int $categoria)
    {
        return Producto::where('nombre', $nombre)->where('categoria_id', $categoria)->firstOrFail();
    }

    public function test_un_combo_se_desactiva_y_se_vuelve_a_activar()
    {
        $this->entrar(true);
        $chorizo = $this->producto('Chorizo', 4);

        $this->putJson("/api/productos/{$chorizo->id}", ['disponible' => false])->assertOk();
        $this->getJson('/api/productos')->assertOk()->assertJsonMissing(['id' => $chorizo->id, 'nombre' => 'Chorizo']);
        $this->getJson("/api/detalle/{$chorizo->id}")->assertNotFound();
        $this->getJson('/api/admin/productos')->assertOk()->assertJsonFragment(['nombre' => 'Chorizo']);

        $this->putJson("/api/productos/{$chorizo->id}", ['disponible' => true])->assertOk();
        $this->getJson('/api/productos')->assertJsonFragment(['nombre' => 'Chorizo']);
        $this->getJson("/api/detalle/{$chorizo->id}")->assertOk();
    }

    public function test_la_papa_criolla_deja_de_salir_en_los_combos()
    {
        $this->entrar(true);
        $criolla = $this->producto('Papa Criolla', 10);
        $trifasica = $this->producto('Trifasica', 2);
        $papas = fn () => collect($this->getJson("/api/detalle/{$trifasica->id}")->json('options'))
            ->firstWhere('id', 10)['productos'];

        $this->assertContains($criolla->id, array_column($papas(), 'id'));
        $this->putJson("/api/productos/{$criolla->id}", ['disponible' => false])->assertOk();
        $this->assertNotContains($criolla->id, array_column($papas(), 'id'));
    }

    public function test_solo_un_administrador_puede_cambiar_productos()
    {
        $chorizo = $this->producto('Chorizo', 4);
        $this->putJson("/api/productos/{$chorizo->id}", ['disponible' => false])->assertUnauthorized();

        $this->entrar(false);
        $this->putJson("/api/productos/{$chorizo->id}", ['disponible' => false])->assertForbidden();
        $this->getJson('/api/admin/productos')->assertForbidden();
        $this->assertTrue((bool) $chorizo->fresh()->disponible);
    }
}
