<?php

namespace Tests\Unit\Estiba;

use App\Enums\TipoPasoManiobra;
use App\Models\Camara;
use App\Models\Posicion;
use App\Models\TareaMovimiento;
use Tests\TestCase;

class NivelesAutomaticosTest extends TestCase
{
    public function test_el_nombre_fisico_distingue_la_camara_siete_de_su_codigo_interno(): void
    {
        $siete = new Camara(['codigo' => 'CAM-09', 'nombre' => 'CAMARA DE TRANSITO 07', 'contenido' => 'productos']);
        $otra = new Camara(['codigo' => 'CAM-07', 'nombre' => 'Cámara de tránsito 05', 'contenido' => 'productos']);
        $this->assertTrue($siete->admiteNivelAutomatico(1));
        $this->assertFalse($siete->admiteNivelAutomatico(2));
        $this->assertTrue($otra->admiteNivelAutomatico(2));

        config(['planificador.camaras_solo_piso' => ['cam-07']]);
        $this->assertTrue($siete->admiteNivelAutomatico(2));
        $this->assertFalse($otra->admiteNivelAutomatico(2));
        config(['planificador.camaras_solo_piso' => ['*']]);
        $this->assertFalse($siete->admiteNivelAutomatico(2));
        foreach (['materiales', 'materia_prima'] as $contenido) {
            $siete->contenido = $contenido;
            $this->assertTrue($siete->admiteNivelAutomatico(2));
        }
        config(['planificador.camaras_solo_piso' => []]);
        $this->assertTrue($otra->admiteNivelAutomatico(2));
    }

    public function test_solo_se_respetan_el_nivel_del_retorno_en_custodia_y_la_posicion_manual_de_oficina(): void
    {
        $camara = new Camara(['codigo' => 'CT07', 'nombre' => 'Cámara de tránsito 07', 'contenido' => 'productos']);
        $arriba = (new Posicion)->forceFill(['id' => 'arriba', 'nivel' => 2]);
        $paso = new TareaMovimiento(['posicion_destino_id' => 'arriba', 'tipo_paso_maniobra' => TipoPasoManiobra::MovimientoPermanente]);
        $this->assertFalse($paso->admiteNivelDestino($camara, $arriba));
        $paso->contexto = ['designado_por_admin' => 12];
        $this->assertTrue($paso->admiteNivelDestino($camara, $arriba));
        $paso->posicion_destino_id = 'otra';
        $this->assertFalse($paso->admiteNivelDestino($camara, $arriba));
        $paso->tipo_paso_maniobra = TipoPasoManiobra::RetornoBanda;
        $paso->contexto = ['nivel_retorno' => 1];
        $this->assertFalse($paso->admiteNivelDestino($camara, $arriba));
        $paso->contexto = ['nivel_retorno' => 2];
        $this->assertTrue($paso->admiteNivelDestino($camara, $arriba));
    }
}
