<?php

namespace Tests\Feature\Office;

use DOMDocument;
use DOMXPath;
use Tests\TestCase;

class ShellFoliosV2Test extends TestCase
{
    private function xpath(string $path): DOMXPath
    {
        $dom = new DOMDocument;
        $dom->loadHTML($this->get($path)->assertOk()->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);

        return new DOMXPath($dom);
    }

    public function test_el_menu_muestra_las_seis_areas_del_gajo_en_orden_y_operacion_ahora_al_centro(): void
    {
        $xpath = $this->xpath('/oficina/romana');

        $areas = [];
        foreach ($xpath->query('//button[@data-domain-key]') as $link) {
            $areas[] = [$link->getAttribute('data-domain-key'), trim($link->textContent)];
        }
        $this->assertSame([
            ['materia-prima', 'Materia Prima'],
            ['frigorifico', 'Frigorífico'],
            ['materiales', 'Materiales'],
            ['consultas', 'Consultas'],
            ['gerencia', 'Gerencia'],
            ['administracion', 'Administración'],
        ], $areas);

        foreach (['materia-prima', 'frigorifico', 'materiales', 'consultas', 'gerencia', 'administracion'] as $area) {
            $this->assertSame(1, $xpath->query("//button[@data-domain-key='{$area}']/*[local-name()='svg'][@data-area='{$area}']")->length, $area);
        }
        $this->assertSame(1, $xpath->query("//a[@data-office-key='operacion-ahora'][@data-office-domain='gerencia']/*[local-name()='svg'][@data-area='operacion']")->length);
        $this->assertSame(1, $xpath->query("//*[@data-office-shell][@data-folios-area='materia-prima']")->length);
        // Las oficinas del área activa quedan anidadas bajo su área.
        $this->assertSame(1, $xpath->query("//button[@data-domain-key='materia-prima']/following-sibling::nav[1]//a[@data-office-key='romana'][@aria-current='page']")->length);
    }

    public function test_cada_gajo_despliega_sus_oficinas_sin_navegar_y_solo_el_area_actual_parte_abierta(): void
    {
        $xpath = $this->xpath('/oficina/materiales/capacidad');

        foreach (['materia-prima', 'frigorifico', 'materiales', 'consultas', 'gerencia', 'administracion'] as $area) {
            // El gajo es un botón: abrirlo no cambia de pantalla.
            $button = $xpath->query("//button[@data-domain-key='{$area}'][@type='button']")->item(0);
            $this->assertNotNull($button, $area);
            $this->assertFalse($button->hasAttribute('href'), $area);
            $this->assertSame("officeAreaOffices-{$area}", $button->getAttribute('aria-controls'), $area);

            // Todas las áreas traen sus oficinas para poder mirarlas desde cualquier pantalla.
            $panel = $xpath->query("//nav[@id='officeAreaOffices-{$area}'][@data-office-area-offices='{$area}']")->item(0);
            $this->assertNotNull($panel, $area);
            $this->assertGreaterThan(0, $xpath->query(".//a[@data-office-domain='{$area}']", $panel)->length, $area);

            $abierta = $area === 'materiales';
            $this->assertSame($abierta ? 'true' : 'false', $button->getAttribute('aria-expanded'), $area);
            $this->assertSame(! $abierta, $panel->hasAttribute('inert'), $area);
        }

        // La oficina actual se marca una sola vez, aunque «resumen» exista en varias áreas.
        $this->assertSame(1, $xpath->query("//a[@aria-current='page']")->length);
        $this->assertSame(1, $xpath->query("//nav[@id='officeAreaOffices-materiales']//a[@data-office-key='capacidad'][@aria-current='page']")->length);
        $this->assertSame(0, $xpath->query("//nav[@id='officeAreaOffices-administracion']//a[@data-office-key='resumen'][contains(@class, 'is-active')]")->length);
    }

    public function test_en_operacion_ahora_ninguna_area_parte_abierta(): void
    {
        $xpath = $this->xpath('/oficina/operacion-ahora');

        $this->assertSame(0, $xpath->query("//button[@data-domain-key][@aria-expanded='true']")->length);
        $this->assertSame(6, $xpath->query('//nav[@data-office-area-offices][@inert]')->length);
    }

    public function test_panel_gerencial_y_operacion_ahora_pertenecen_a_gerencia(): void
    {
        $this->get('/oficina/gerencia')
            ->assertOk()
            ->assertSee('data-active-domain="gerencia"', false)
            ->assertSee('data-folios-area="gerencia"', false)
            ->assertSee('aria-label="Oficinas de Gerencia"', false);

        $this->get('/oficina/operacion-ahora')
            ->assertOk()
            ->assertSee('data-active-office="operacion-ahora"', false)
            ->assertSee('data-folios-area="operacion"', false);

        // El panel gerencial queda en el gajo de Gerencia, no entre las oficinas de Administración.
        $xpath = $this->xpath('/oficina/accesos');
        $this->assertSame(1, $xpath->query("//header[@data-active-domain='administracion']")->length);
        $this->assertSame(0, $xpath->query("//nav[@data-office-area-offices='administracion']//a[@data-office-key='panel']")->length);
        $this->assertSame(1, $xpath->query("//nav[@data-office-area-offices='gerencia'][@inert]//a[@data-office-key='panel']")->length);
    }

    public function test_el_rotulo_de_servidor_es_opcional(): void
    {
        config(['app.server_label' => null]);
        $this->get('/oficina/romana')->assertOk()->assertDontSee('data-office-server', false);

        config(['app.server_label' => 'Servidor oficial']);
        $this->get('/oficina/romana')->assertOk()->assertSee('data-office-server>Servidor oficial</span>', false);
    }

    public function test_la_identidad_vive_al_pie_del_menu_lateral(): void
    {
        $xpath = $this->xpath('/oficina/validacion');

        foreach (['officeInitials', 'officeUserName', 'officeUserRole', 'officeLogoutButton'] as $id) {
            $this->assertSame(1, $xpath->query("//aside[@id='officeSidebar']//*[@id='{$id}']")->length, $id);
        }
        $this->assertSame(1, $xpath->query('//header[@data-office-shell-header]//select[@data-office-theme-select]')->length);
        $this->assertSame(1, $xpath->query('//header[@data-office-shell-header]//*[@data-office-context-refresh]')->length);
    }
}
