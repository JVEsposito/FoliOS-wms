<?php

namespace Tests\Unit\EtiquetasCaja;

use App\Services\EtiquetasCaja\CamposEtiquetaCaja;
use App\Services\EtiquetasCaja\DisenoCajaExportacion;
use App\Services\EtiquetasCaja\RenderizadorZplEtiquetaCaja;
use PHPUnit\Framework\TestCase;

class RenderizadorZplEtiquetaCajaTest extends TestCase
{
    public function test_genera_zpl_con_dimensiones_del_perfil_y_cantidad(): void
    {
        $zpl = $this->zpl(['dpi' => 203, 'ancho_mm' => 100, 'alto_mm' => 50, 'orientacion' => 'horizontal'], 12);

        $this->assertStringStartsWith("^XA\n^CI28\n^PW799\n^LL400\n^LH0,0\n", $zpl);
        $this->assertStringContainsString('^PQ12', $zpl);
        $this->assertStringEndsWith("^XZ\n", $zpl);
        $this->assertMatchesRegularExpression('/\^BXN,\d+,200\^FH\\\\\^FD700006795\^FS/', $zpl);
        $this->assertMatchesRegularExpression('/\^BCN,\d+,N,N,N\^FH\\\\\^FD700006795\^FS/', $zpl);
        $this->assertStringContainsString('GGN: 4052852763714', $zpl);
        $this->assertStringContainsString('XLD', $zpl);
    }

    public function test_escapa_caracteres_de_control_zpl(): void
    {
        $zpl = $this->zpl(['dpi' => 203, 'ancho_mm' => 100, 'alto_mm' => 50], 1, ['predio' => 'EL ^SOL~\\']);

        $this->assertStringContainsString('EL \\5ESOL\\7E\\5C', $zpl);
        $this->assertStringNotContainsString('^SOL', $zpl);
    }

    public function test_perfil_vertical_gira_el_diseno(): void
    {
        $zpl = $this->zpl(['dpi' => 300, 'ancho_mm' => 50, 'alto_mm' => 100, 'orientacion' => 'vertical'], 1);

        $this->assertStringContainsString("^PW591\n^LL1181\n", $zpl);
        $this->assertStringContainsString('^BXR,', $zpl);
        $this->assertStringContainsString('^BCR,', $zpl);
        $this->assertStringContainsString('^A0R,', $zpl);
        $this->assertStringNotContainsString('^A0N,', $zpl);
    }

    public function test_ningun_elemento_sale_del_marco(): void
    {
        $elementos = (new DisenoCajaExportacion)->elementos($this->campos());

        $this->assertNotEmpty($elementos);
        foreach ($elementos as $elemento) {
            $ancho = $elemento['w'] ?? 0;
            $alto = $elemento['h'] ?? 0;
            $this->assertGreaterThanOrEqual(0, $elemento['x']);
            $this->assertGreaterThanOrEqual(0, $elemento['y']);
            $this->assertLessThanOrEqual(DisenoCajaExportacion::ANCHO_MM, $elemento['x'] + $ancho, json_encode($elemento));
            $this->assertLessThanOrEqual(DisenoCajaExportacion::ALTO_MM, $elemento['y'] + $alto, json_encode($elemento));
        }
        $tipos = array_column($elementos, 'tipo');
        $this->assertContains('code128', $tipos);
        $this->assertContains('datamatrix', $tipos);
    }

    public function test_texto_largo_reduce_la_fuente_para_caber(): void
    {
        $corto = $this->zpl(['dpi' => 203, 'ancho_mm' => 100, 'alto_mm' => 50], 1, ['exportador' => 'AB']);
        $largo = $this->zpl(['dpi' => 203, 'ancho_mm' => 100, 'alto_mm' => 50], 1, ['exportador' => str_repeat('EXPORTADORA ', 6)]);

        preg_match('/\^A0N,(\d+),\d+\^FB\d+,1,0,L,0\^FH\\\\\^FDAB\^FS/', $corto, $a);
        preg_match('/\^A0N,(\d+),\d+\^FB\d+,1,0,L,0\^FH\\\\\^FDEXPORTADORA( EXPORTADORA)+\^FS/', $largo, $b);
        $this->assertNotEmpty($a);
        $this->assertNotEmpty($b);
        $this->assertLessThan((int) $a[1], (int) $b[1]);
    }

    private function zpl(array $perfil, int $cantidad, array $cambios = []): string
    {
        $elementos = (new DisenoCajaExportacion)->elementos([...$this->campos(), ...$cambios]);

        return (new RenderizadorZplEtiquetaCaja)->renderizar(
            $elementos, DisenoCajaExportacion::ANCHO_MM, DisenoCajaExportacion::ALTO_MM, $perfil, $cantidad,
        );
    }

    private function campos(): array
    {
        $valores = [
            'especie' => 'CHERRIES/CEREZAS', 'variedad' => 'LAPINS', 'categoria' => 'CAT1', 'calibre' => 'XLD',
            'lote' => '10190', 'fecha_embalaje' => '10/12/26', 'hora' => '23:38', 'prc' => 'AR0110123',
            'codigo_linea' => 'TTB/S99/L7', 'marca' => 'LA AGUADA', 'csp' => '3176555', 'comuna_planta' => 'RENGO',
            'provincia_planta' => 'CACHAPOAL', 'region_planta' => '6', 'predio' => 'SAN MANUEL', 'csg' => '116078',
            'comuna_productor' => 'CODEGUA', 'provincia_productor' => 'CACHAPOAL', 'region_productor' => '6',
            'ggn' => '4052852763714', 'embalaje' => 'GFLKV501LM', 'peso_neto' => '5 KG', 'cse' => '118414',
            'exportador' => 'FRUTOS LA AGUADA S.A', 'origen' => 'PRODUCE OF CHILE / PRODUCTO DE CHILE', 'codigo' => '700006795',
        ];
        $this->assertSame(CamposEtiquetaCaja::CAMPOS, array_keys($valores));

        return $valores;
    }
}
