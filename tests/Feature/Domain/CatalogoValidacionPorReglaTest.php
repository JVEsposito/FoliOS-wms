<?php

namespace Tests\Feature\Domain;

use App\Models\CalibreValidacion;
use App\Models\ClienteValidacion;
use App\Models\CsgValidacion;
use App\Models\EnvaseValidacion;
use App\Models\EspecieValidacion;
use App\Models\MarcaValidacion;
use App\Models\Temporada;
use App\Models\VariedadValidacion;
use App\Services\Validacion\CatalogoOperativoValidacion;
use App\Services\Validacion\CompatibilidadCatalogoValidacion;
use App\Services\Validacion\ComposicionCalibresValidacion;
use App\Services\Validacion\ServicioCatalogoJerarquicoValidacion;
use App\Services\Validacion\ServicioProyeccionCatalogoValidacion;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * La regla «el CSG autoriza la variedad y el envase es genérico o del cliente» reemplaza al
 * cruce guardado: con los pares precalculados apagados, un calibre nuevo no escribe
 * combinaciones y la combinación se guarda cuando un pallet la usa.
 */
class CatalogoValidacionPorReglaTest extends TestCase
{
    use RefreshDatabase;

    private Temporada $temporada;

    /** @var array<string, array<string, mixed>> */
    private array $datos = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->temporada = Temporada::where('activa', true)->sole();
        $clientes = collect(['Exportadora A', 'Exportadora B'])->mapWithKeys(fn (string $nombre): array => [$nombre => ClienteValidacion::create([
            'temporada_id' => $this->temporada->id, 'nombre' => $nombre, 'activo' => true])]);
        foreach ($clientes as $cliente) {
            MarcaValidacion::create(['cliente_validacion_id' => $cliente->id, 'nombre' => 'Marca '.$cliente->nombre, 'activo' => true]);
        }
        foreach (['Cereza' => 'Santina', 'Kiwi' => 'Hayward'] as $nombre => $variedadNombre) {
            $especie = EspecieValidacion::create(['temporada_id' => $this->temporada->id, 'nombre' => $nombre, 'activo' => true]);
            $variedad = VariedadValidacion::create(['especie_validacion_id' => $especie->id, 'nombre' => $variedadNombre, 'activo' => true]);
            CalibreValidacion::create(['especie_validacion_id' => $especie->id, 'nombre' => 'J', 'activo' => true]);
            foreach ($clientes as $cliente) {
                EnvaseValidacion::create(['especie_validacion_id' => $especie->id, 'cliente_validacion_id' => $cliente->id, 'nombre' => 'Caja '.$cliente->nombre, 'activo' => true]);
            }
            $csg = CsgValidacion::create(['temporada_id' => $this->temporada->id, 'codigo' => 'CSG-'.$nombre, 'predio' => 'Predio '.$nombre, 'activo' => true]);
            $csg->variedades()->attach($variedad->id);
            $this->datos[$nombre] = compact('especie', 'variedad', 'csg');
        }
        app(ServicioProyeccionCatalogoValidacion::class)->reconstruir($this->temporada);
    }

    private function articulo(string $especie, string $calibre, string $cliente): object
    {
        return DB::table('articulos_validacion')->where('temporada_id', $this->temporada->id)->where('activo', true)
            ->where('especie', $especie)->where('calibre', $calibre)->where('envase', 'Caja '.$cliente)->sole();
    }

    private function origen(string $especie, string $cliente): object
    {
        return DB::table('origenes_validacion')->where('temporada_id', $this->temporada->id)->where('activo', true)
            ->where('csg', 'CSG-'.$especie)->where('cliente', $cliente)->sole();
    }

    private function preparar(object $articulo, object $origen): array
    {
        return app(ComposicionCalibresValidacion::class)->preparar(
            [['articulo_validacion_id' => $articulo->id, 'origen_validacion_id' => $origen->id, 'cantidad_cajas' => 100]],
            $articulo, $this->temporada->id, 100, '2026-11-30',
        )->first();
    }

    public function test_sin_pares_precalculados_un_calibre_nuevo_no_escribe_combinaciones_y_el_pallet_guarda_la_suya(): void
    {
        config(['validacion.pares_precalculados' => false]);
        $guardadas = DB::table('combinaciones_validacion')->count();
        $this->assertSame(4, $guardadas, 'Cada origen con los artículos de su variedad y de su envase.');

        app(ServicioCatalogoJerarquicoValidacion::class)->guardarCalibre(['especie_validacion_id' => $this->datos['Cereza']['especie']->id, 'nombre' => '2J']);
        $this->assertSame($guardadas, DB::table('combinaciones_validacion')->count());
        $articulo = $this->articulo('Cereza', '2J', 'Exportadora A');
        $origen = $this->origen('Cereza', 'Exportadora A');
        $this->assertSame(6, app(CompatibilidadCatalogoValidacion::class)->contarPermitidas($this->temporada->id));

        $linea = $this->preparar($articulo, $origen);
        $this->assertSame($guardadas + 1, DB::table('combinaciones_validacion')->count());
        $this->assertSame($linea['combinacion_validacion_id'], DB::table('combinaciones_validacion')
            ->where('articulo_validacion_id', $articulo->id)->where('origen_validacion_id', $origen->id)->where('activo', true)->value('id'));
        $this->assertSame($linea['combinacion_validacion_id'], $this->preparar($articulo, $origen)['combinacion_validacion_id'], 'Reutiliza la combinación.');
        $this->assertSame($guardadas + 1, DB::table('combinaciones_validacion')->count());

        // Con los pares encendidos, el cálculo previo da exactamente los pares de la regla.
        config(['validacion.pares_precalculados' => true]);
        app(ServicioProyeccionCatalogoValidacion::class)->reconstruir($this->temporada);
        $this->assertSame(6, DB::table('combinaciones_validacion')->where('activo', true)->count());
        $this->assertSame($linea['combinacion_validacion_id'], $this->preparar($articulo, $origen)['combinacion_validacion_id']);
    }

    public function test_la_regla_rechaza_envase_de_otro_cliente_y_variedad_no_autorizada(): void
    {
        config(['validacion.pares_precalculados' => false]);
        $casos = [
            CompatibilidadCatalogoValidacion::MOTIVO_ENVASE => [$this->articulo('Cereza', 'J', 'Exportadora B'), $this->origen('Cereza', 'Exportadora A')],
            CompatibilidadCatalogoValidacion::MOTIVO_VARIEDAD => [$this->articulo('Kiwi', 'J', 'Exportadora A'), $this->origen('Cereza', 'Exportadora A')],
        ];
        $antes = DB::table('combinaciones_validacion')->count();
        foreach ($casos as $motivo => [$articulo, $origen]) {
            try {
                $this->preparar($articulo, $origen);
                $this->fail('Debía rechazar: '.$motivo);
            } catch (DomainException $error) {
                $this->assertSame($motivo, $error->getMessage());
            }
        }
        $this->assertSame($antes, DB::table('combinaciones_validacion')->count());

        // Quitar la variedad del CSG retira el par sin recalcular combinaciones.
        $this->datos['Cereza']['csg']->variedades()->detach();
        $this->expectExceptionMessage(CompatibilidadCatalogoValidacion::MOTIVO_VARIEDAD);
        $this->preparar($this->articulo('Cereza', 'J', 'Exportadora A'), $this->origen('Cereza', 'Exportadora A'));
    }

    public function test_correccion_y_conteo_de_oficina_coinciden_con_los_pares_precalculados(): void
    {
        app(ServicioCatalogoJerarquicoValidacion::class)->guardarCalibre(['especie_validacion_id' => $this->datos['Kiwi']['especie']->id, 'nombre' => '30']);
        $guardados = DB::table('combinaciones_validacion as c')->join('origenes_validacion as o', 'o.id', '=', 'c.origen_validacion_id')
            ->where('c.activo', true)->where('o.cliente', 'Exportadora A')
            ->orderBy('c.origen_validacion_id')->orderBy('c.articulo_validacion_id')
            ->get(['c.origen_validacion_id', 'c.articulo_validacion_id'])->map(fn (object $f): array => (array) $f)->all();
        $porRegla = app(CompatibilidadCatalogoValidacion::class)->paresDelCliente($this->temporada->id, 'Exportadora A')
            ->sortBy(fn (object $f): string => $f->origen_validacion_id.$f->articulo_validacion_id)->map(fn (object $f): array => (array) $f)->values()->all();
        $this->assertCount(3, $guardados);
        $this->assertSame($guardados, $porRegla);
        $this->assertSame(DB::table('combinaciones_validacion')->where('activo', true)->count(),
            app(CompatibilidadCatalogoValidacion::class)->contarPermitidas($this->temporada->id));
        $this->assertCount(2, app(CatalogoOperativoValidacion::class)->delCliente($this->temporada->id, 'Exportadora A')['articulos_por_origen']);
    }
}
