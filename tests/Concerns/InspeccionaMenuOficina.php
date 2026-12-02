<?php

namespace Tests\Concerns;

use DOMDocument;
use DOMXPath;
use Illuminate\Testing\TestResponse;

/**
 * El menú lateral de Oficina trae las oficinas de las seis áreas (cada gajo se despliega sin
 * navegar), pero solo el área actual parte abierta. Para saber qué oficinas ofrece la pantalla
 * en su área hay que mirar el gajo abierto, no buscar el texto en toda la página.
 */
trait InspeccionaMenuOficina
{
    /** @return array<string, string> clave de oficina => rótulo, del gajo que parte abierto. */
    protected function oficinasDelAreaAbierta(TestResponse|string $respuesta): array
    {
        $html = $respuesta instanceof TestResponse ? $respuesta->assertOk()->getContent() : $respuesta;
        $dom = new DOMDocument;
        $dom->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($dom);

        $oficinas = [];
        foreach ($xpath->query('//nav[@data-office-area-offices][not(@inert)]//a[@data-office-key]') as $enlace) {
            $oficinas[$enlace->getAttribute('data-office-key')] = trim($enlace->textContent);
        }

        return $oficinas;
    }
}
