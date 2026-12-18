<?php

namespace Tests\Unit\EtiquetasCaja;

use App\Services\Etiquetas\DataMatrixEcc200;
use App\Services\EtiquetasCaja\CamposEtiquetaCaja;
use App\Services\EtiquetasCaja\GeneradorEtiquetaCajaNlbl;
use PHPUnit\Framework\TestCase;
use SimpleXMLElement;
use ZipArchive;

class GeneradorEtiquetaCajaNlblTest extends TestCase
{
    private const PERFIL = ['codigo' => 'ZEBRA', 'nombre' => 'Zebra ZT231', 'fabricante' => 'Zebra', 'modelo' => 'ZT231', 'lenguaje' => 'zpl',
        'dpi' => 203, 'ancho_mm' => 100, 'alto_mm' => 50, 'orientacion' => 'horizontal'];

    public function test_un_formato_por_linea_con_la_cantidad_en_el_nombre_y_tamano_de_la_caja(): void
    {
        $formatos = (new GeneradorEtiquetaCajaNlbl)->formatos($this->etiquetas(), self::PERFIL);

        $this->assertSame(['Linea-1-CSG-116078-XLD-500-etiquetas', 'Linea-2-CSG-105411-XL-40-etiquetas'], array_keys($formatos));
        $doc = new SimpleXMLElement(substr($formatos['Linea-1-CSG-116078-XLD-500-etiquetas'], 3));
        $this->assertSame('100000', (string) $doc->Media->Width);
        $this->assertSame('50000', (string) $doc->Media->Height);
        $this->assertSame('ZDesigner ZT231-203dpi ZPL', (string) $doc->PrintScenarioCollection->PrintScenarioCollection->Printer->Name);
    }

    public function test_textos_editables_codigo_128_y_categoria_en_blanco_sobre_negro(): void
    {
        $doc = $this->documento();
        $textos = [];
        foreach ($doc->xpath('//Item[@Type="TextDocumentItem"]') as $item) {
            $textos[base64_decode((string) $item->FixedContents)] = (string) $item->Color;
        }
        foreach (['XLD', 'GGN: 4052852763714', 'SECTOR: SAN MANUEL & <HIJOS>', 'PACKING DATE/FECHA PRODUCCIÓN', 'EMB: GFLKV501LM', 'HOUR: 23:38'] as $valor) {
            $this->assertArrayHasKey($valor, $textos, $valor);
        }
        $this->assertSame('FFFFFFFF', $textos['CAT1'], 'La categoría va en blanco sobre el recuadro negro.');
        $codigos = $doc->xpath('//Item[@Type="BarcodeDocumentItem"]');
        $this->assertCount(1, $codigos);
        $this->assertSame('700006795', (string) $codigos[0]->FixedContents);
        $this->assertSame('Code128BarcodeData', (string) $codigos[0]->BarcodeData['Type']);
    }

    public function test_el_datamatrix_se_dibuja_con_rectangulos_que_reproducen_la_matriz(): void
    {
        $doc = $this->documento();
        $rectangulos = array_filter($doc->xpath('//Item[@Type="RectangleDocumentItem"]'), fn ($r) => str_starts_with((string) $r->Name, 'DataMatrix'));
        $this->assertNotEmpty($rectangulos);
        $matriz = (new DataMatrixEcc200)->matriz('700006795');
        $lado = count($matriz);
        // Reconstruye la grilla desde los rectángulos (centro y tamaño en milésimas de mm).
        $tramos = array_map(fn ($r) => [(int) $r->Geometry->Left - intdiv((int) $r->Geometry->Width, 2), (int) $r->Geometry->Top - intdiv((int) $r->Geometry->Height, 2),
            (int) $r->Geometry->Width, (int) $r->Geometry->Height], $rectangulos);
        $x0 = min(array_column($tramos, 0));
        $y0 = min(array_column($tramos, 1));
        $modulo = min(array_column($tramos, 3));
        $grilla = array_fill(0, $lado, array_fill(0, $lado, false));
        foreach ($tramos as [$x, $y, $ancho, $alto]) {
            $fila = (int) round(($y - $y0) / $modulo);
            $inicio = (int) round(($x - $x0) / $modulo);
            for ($c = 0; $c < (int) round($ancho / $modulo); $c++) {
                $grilla[$fila][$inicio + $c] = true;
            }
        }
        $this->assertSame($matriz, $grilla);
        $this->assertLessThanOrEqual(13000, $lado * $modulo, 'Cabe en el espacio del diseño.');
    }

    public function test_el_archivo_es_una_solucion_nicelabel_con_sus_formatos(): void
    {
        $archivo = (new GeneradorEtiquetaCajaNlbl)->generar($this->etiquetas(), self::PERFIL, '700006795');
        $ruta = tempnam(sys_get_temp_dir(), 'nlbl');
        file_put_contents($ruta, $archivo);
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($ruta) === true);
        $nombres = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $nombres[] = $zip->getNameIndex($i);
        }
        $zip->close();
        unlink($ruta);
        $this->assertSame(['Formats/Linea-1-CSG-116078-XLD-500-etiquetas', 'Formats/Linea-2-CSG-105411-XL-40-etiquetas', 'Etiquetas de caja 700006795.slnx'], $nombres);
    }

    private function documento(): SimpleXMLElement
    {
        $formatos = (new GeneradorEtiquetaCajaNlbl)->formatos($this->etiquetas(), self::PERFIL);

        return new SimpleXMLElement(substr((string) reset($formatos), 3));
    }

    private function etiquetas(): array
    {
        $campos = CamposEtiquetaCaja::completar([
            'especie' => 'CHERRIES/CEREZAS', 'variedad' => 'LAPINS', 'categoria' => 'CAT1', 'calibre' => 'XLD', 'lote' => '10190',
            'fecha_embalaje' => '10/12/26', 'hora' => '23:38', 'prc' => 'AR0110123', 'codigo_linea' => 'TTB/S99/L7', 'marca' => 'LA AGUADA',
            'csp' => '3176555', 'comuna_planta' => 'RENGO', 'provincia_planta' => 'CACHAPOAL', 'region_planta' => '6',
            'predio' => 'SAN MANUEL & <HIJOS>', 'csg' => '116078', 'comuna_productor' => 'CODEGUA', 'provincia_productor' => 'CACHAPOAL',
            'region_productor' => '6', 'ggn' => '4052852763714', 'embalaje' => 'GFLKV501LM', 'peso_neto' => '5 KG', 'cse' => '118414',
            'exportador' => 'FRUTOS LA AGUADA S.A', 'origen' => 'PRODUCE OF CHILE / PRODUCTO DE CHILE', 'codigo' => '700006795',
        ]);

        return [
            ['indice' => 0, 'cantidad' => 500, 'campos' => $campos],
            ['indice' => 1, 'cantidad' => 40, 'campos' => [...$campos, 'csg' => '105411', 'calibre' => 'XL']],
        ];
    }
}
