<?php

namespace Tests\Feature\Office;

use Carbon\CarbonImmutable;
use DOMDocument;
use DOMXPath;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class EstructuraOficinaTest extends TestCase
{
    public function test_informes_de_recepcion_exporta_el_global_y_conserva_la_consulta_individual(): void
    {
        $html = $this->get('/oficina/materia-prima/recepciones-csg')->assertOk()
            ->assertSee('Informes de recepción de fruta')->assertSee('Global diario de todos los clientes')
            ->assertSee('id="receptionCsgDownload"', false)->assertSee('id="receptionCsgSummaryHead"', false)
            ->assertSee('id="receptionCsgGenerated"', false)->getContent();
        if (getenv('ESTIBA_EXPORTAR_UI_TESTS') === '1') {
            File::ensureDirectoryExists(storage_path('app/ui/oficina'));
            File::put(storage_path('app/ui/oficina/recepciones-csg.html'), $html);
        }
    }

    public function test_recepcion_embalada_exporta_la_captura_y_las_indicaciones_de_configuracion(): void
    {
        $html = $this->get('/oficina/recepcion-fruta-embalada')->assertOk()
            ->assertSee('id="receptionConfiguration"', false)->assertSee('id="configurationMessage"', false)
            ->assertSee('Aceptar e ingresar al inventario')->getContent();
        if (getenv('ESTIBA_EXPORTAR_UI_TESTS') === '1') {
            File::ensureDirectoryExists(storage_path('app/ui/oficina'));
            File::put(storage_path('app/ui/oficina/recepcion-fruta-embalada.html'), $html);
        }
    }

    public function test_salud_operacional_exporta_el_control_de_purga(): void
    {
        $html = $this->get('/oficina/administracion/integridad-operacional')->assertOk()
            ->assertSee('id="integrityPurgeDispatched"', false)->getContent();
        if (getenv('ESTIBA_EXPORTAR_UI_TESTS') === '1') {
            File::ensureDirectoryExists(storage_path('app/ui/oficina'));
            File::put(storage_path('app/ui/oficina/integridad-operacional.html'), $html);
        }
    }

    public function test_validacion_abre_la_jornada_vigente_en_hora_de_planta(): void
    {
        config(['app.operational_timezone' => 'America/Santiago']);

        foreach (['2026-11-08T02:00:00-03:00' => '2026-11-07', '2026-11-08T07:00:00-03:00' => '2026-11-08'] as $hora => $fecha) {
            $this->travelTo(CarbonImmutable::parse($hora));

            $this->get('/oficina/validacion')->assertOk()
                ->assertSee('name="fecha" type="date" value="'.$fecha.'"', false);
        }
    }

    public function test_digitacion_lotes_exporta_la_busqueda_y_paginacion(): void
    {
        $html = $this->get('/oficina/materia-prima/lotes')->assertOk()->getContent();
        foreach (['lotFilters', 'lotTableBody', 'lotPageStatus', 'lotPrevious', 'lotNext'] as $id) {
            $this->assertStringContainsString('id="'.$id.'"', $html);
        }
        if (getenv('ESTIBA_EXPORTAR_UI_TESTS') === '1') {
            File::ensureDirectoryExists(storage_path('app/ui/oficina'));
            File::put(storage_path('app/ui/oficina/materia-prima-lotes.html'), $html);
        }
    }

    public function test_cuenta_envases_incluye_conciliacion_y_guia_de_uso(): void
    {
        $html = $this->get('/oficina/envases/cuenta-corriente')->assertOk()->getContent();
        foreach (['duplicateReconciliationOpen', 'duplicateReconciliationDialog', 'duplicateSearchForm', 'duplicatePreviewForm', 'duplicateApplyForm', 'reconciliationGuideDialog', 'statementDialog', 'statementForm', 'statementTypes', 'reassignDialog', 'reassignForm', 'reassignChoices', 'reassignUndo'] as $id) {
            $this->assertStringContainsString('id="'.$id.'"', $html);
        }
        $this->assertStringContainsString('Confirmar conciliación', $html);
        if (getenv('ESTIBA_EXPORTAR_UI_TESTS') === '1') {
            File::ensureDirectoryExists(storage_path('app/ui/oficina'));
            File::put(storage_path('app/ui/oficina/cuenta-corriente.html'), $html);
        }
    }

    public function test_hidrocooler_ofrece_registro_de_patio_y_registro_completo(): void
    {
        $html = $this->get('/oficina/materia-prima/hidrocooler')->assertOk()->getContent();
        foreach (['startModality', 'startForm', 'finishForm', 'releaseForm', 'finishRule'] as $id) {
            $this->assertStringContainsString('id="'.$id.'"', $html);
        }
        $this->assertStringContainsString('Registro de patio', $html);
        $this->assertStringContainsString('Registro completo POEMP-R3', $html);
        if (getenv('ESTIBA_EXPORTAR_UI_TESTS') === '1') {
            File::ensureDirectoryExists(storage_path('app/ui/oficina'));
            File::put(storage_path('app/ui/oficina/hidrocooler.html'), $html);
        }
    }

    public function test_repaletizajes_exporta_la_vista_para_probar_sus_origenes(): void
    {
        $html = $this->get('/oficina/validacion/repaletizajes')->assertOk()->getContent();
        if (getenv('ESTIBA_EXPORTAR_UI_TESTS') === '1') {
            File::ensureDirectoryExists(storage_path('app/ui/oficina'));
            File::put(storage_path('app/ui/oficina/repaletizajes.html'), $html);
        }
    }

    public function test_preparacion_cargas_exporta_las_segregaciones_por_instructivo(): void
    {
        $html = $this->get('/oficina/frigorifico/despacho/cargas')->assertOk()->getContent();
        foreach (['loadInstructions', 'loadInstructionCards', 'loadInstructionSelect', 'folioTableBody'] as $id) {
            $this->assertStringContainsString('id="'.$id.'"', $html);
        }
        if (getenv('ESTIBA_EXPORTAR_UI_TESTS') === '1') {
            File::ensureDirectoryExists(storage_path('app/ui/oficina'));
            File::put(storage_path('app/ui/oficina/cargas.html'), $html);
        }
    }

    public function test_retornos_packing_exporta_el_selector_de_envases_y_cantidades(): void
    {
        $html = $this->get('/oficina/materia-prima/retornos-packing')->assertOk()->getContent();
        foreach (['returnContainerType', 'returnContainerQuantity', 'editReturnContainerType', 'registeredBoxes'] as $id) {
            $this->assertStringContainsString('id="'.$id.'"', $html);
        }
        if (getenv('ESTIBA_EXPORTAR_UI_TESTS') === '1') {
            File::ensureDirectoryExists(storage_path('app/ui/oficina'));
            File::put(storage_path('app/ui/oficina/retornos-packing.html'), $html);
        }
    }

    public function test_ordenes_mp_exporta_el_editor_y_la_correccion_de_entregas(): void
    {
        $html = $this->get('/oficina/materia-prima/ordenes-proceso')->assertOk()->getContent();
        $this->assertStringContainsString('Total programado', $html);
        $this->assertStringContainsString('id="deliveryPackagingForm"', $html);
        if (getenv('ESTIBA_EXPORTAR_UI_TESTS') === '1') {
            File::ensureDirectoryExists(storage_path('app/ui/oficina'));
            File::put(storage_path('app/ui/oficina/ordenes-proceso.html'), $html);
        }
    }

    public function test_operacion_ahora_exporta_la_vista_para_probar_la_disponibilidad(): void
    {
        $html = $this->get('/oficina/operacion-ahora')->assertOk()->getContent();
        if (getenv('ESTIBA_EXPORTAR_UI_TESTS') === '1') {
            File::ensureDirectoryExists(storage_path('app/ui/oficina'));
            File::put(storage_path('app/ui/oficina/operacion-ahora.html'), $html);
        }
    }

    public function test_inicio_folios_exporta_el_gajo_de_atencion(): void
    {
        $html = $this->get('/FoliOS?inicio=1')->assertOk()
            ->assertSee('data-inicio-panel="inicio" hidden', false)
            ->assertSee('data-folios-atencion', false)
            ->getContent();
        if (getenv('ESTIBA_EXPORTAR_UI_TESTS') === '1') {
            File::ensureDirectoryExists(storage_path('app/ui/oficina'));
            File::put(storage_path('app/ui/oficina/inicio-folios.html'), $html);
        }
    }

    public function test_control_personal_exporta_resumen_jornadas_y_edicion(): void
    {
        $html = $this->get('/oficina/frigorifico/control-personal')->assertOk()->getContent();
        foreach (['staffMonth', 'staffSummary', 'staffRecords', 'staffEntryForm', 'staffPeopleForm', 'staffExportSummary', 'staffExportDetail', 'staffAbsences', 'staffAbsenceForm', 'staffExportAbsences', 'staffSheetAll'] as $id) {
            $this->assertStringContainsString('id="'.$id.'"', $html);
        }
        $this->assertStringContainsString('aria-current="page"', $html);
        if (getenv('ESTIBA_EXPORTAR_UI_TESTS') === '1') {
            File::ensureDirectoryExists(storage_path('app/ui/oficina'));
            File::put(storage_path('app/ui/oficina/control-personal.html'), $html);
        }
    }

    public function test_labores_turno_tiene_formulario_navegacion_y_resumen(): void
    {
        $html = $this->get('/oficina/frigorifico/labores-turno')->assertOk()->getContent();
        foreach (['shiftForm', 'shiftAssignments', 'shiftJobs', 'shiftStart', 'shiftEnd'] as $id) {
            $this->assertStringContainsString('id="'.$id.'"', $html);
        }
        $this->assertStringContainsString('aria-current="page"', $html);
        if (getenv('ESTIBA_EXPORTAR_UI_TESTS') === '1') {
            File::ensureDirectoryExists(storage_path('app/ui/oficina'));
            File::put(storage_path('app/ui/oficina/turnos.html'), $html);
        }
    }

    public function test_consumos_por_ot_tiene_filtros_trazabilidad_y_exportacion(): void
    {
        $html = $this->get('/oficina/materiales/consumos')->assertOk()->getContent();
        foreach (['consumptionFilters', 'consumptionOrders', 'exportConsumptions'] as $id) {
            $this->assertStringContainsString('id="'.$id.'"', $html);
        }
        if (getenv('ESTIBA_EXPORTAR_UI_TESTS') === '1') {
            File::ensureDirectoryExists(storage_path('app/ui/oficina'));
            File::put(storage_path('app/ui/oficina/consumos-ot.html'), $html);
        }
    }

    public function test_estandares_de_consumo_tiene_filtros_editor_y_exportacion(): void
    {
        $html = $this->get('/oficina/materiales/estandares')->assertOk()->getContent();
        foreach (['standardsFilters', 'standardsRows', 'standardsExport', 'standardNew', 'standardDetail', 'standardDialog', 'standardLines', 'standardAddLine'] as $id) {
            $this->assertStringContainsString('id="'.$id.'"', $html);
        }
        $this->assertStringContainsString('aria-current="page"', $html);
        if (getenv('ESTIBA_EXPORTAR_UI_TESTS') === '1') {
            File::ensureDirectoryExists(storage_path('app/ui/oficina'));
            File::put(storage_path('app/ui/oficina/estandares-consumo.html'), $html);
        }
    }

    public function test_rebaja_por_estandar_tiene_vista_previa_materiales_y_confirmacion(): void
    {
        $html = $this->get('/oficina/materiales/rebajas-estandar')->assertOk()->getContent();
        foreach (['rebateFilters', 'rebateGroups', 'rebateMaterials', 'rebateConfirm', 'rebateHistory'] as $id) {
            $this->assertStringContainsString('id="'.$id.'"', $html);
        }
        $this->assertStringContainsString('aria-current="page"', $html);
        if (getenv('ESTIBA_EXPORTAR_UI_TESTS') === '1') {
            File::ensureDirectoryExists(storage_path('app/ui/oficina'));
            File::put(storage_path('app/ui/oficina/rebaja-estandar.html'), $html);
        }
    }

    public function test_tomas_inventario_conserva_cierre_historial_y_filtros(): void
    {
        $html = $this->get('/oficina/materiales/tomas')->assertOk()->getContent();
        foreach (['season', 'warehouseLabel', 'closingSummary', 'decisionHistory'] as $id) {
            $this->assertStringContainsString('id="'.$id.'"', $html);
        }
        if (getenv('ESTIBA_EXPORTAR_UI_TESTS') === '1') {
            File::ensureDirectoryExists(storage_path('app/ui/oficina'));
            File::put(storage_path('app/ui/oficina/tomas.html'), $html);
        }
    }

    public function test_estatus_cargas_conserva_el_detalle_de_recepciones(): void
    {
        $html = $this->get('/oficina/frigorifico/despacho/estatus')->assertOk()->getContent();
        $this->assertStringContainsString('id="dispatchMessage"', $html);
        if (getenv('ESTIBA_EXPORTAR_UI_TESTS') === '1') {
            File::ensureDirectoryExists(storage_path('app/ui/oficina'));
            File::put(storage_path('app/ui/oficina/estatus.html'), $html);
        }
    }

    public function test_pantalla_de_despacho_exporta_su_vista(): void
    {
        $html = $this->get('/oficina/frigorifico/despacho/pantalla')->assertOk()->getContent();
        $this->assertStringContainsString('id="dispatchScreenRows"', $html);
        $this->assertStringContainsString('id="dispatchScreenStale"', $html);
        if (getenv('ESTIBA_EXPORTAR_UI_TESTS') === '1') {
            File::ensureDirectoryExists(storage_path('app/ui/oficina'));
            File::put(storage_path('app/ui/oficina/pantalla-despacho.html'), $html);
        }
    }

    public function test_capacidad_materiales_tiene_formularios_y_navegacion(): void
    {
        $html = $this->get('/oficina/materiales/capacidad')->assertOk()->getContent();
        $this->assertStringContainsString('id="capacityWarehouseForm"', $html);
        $this->assertStringContainsString('id="capacitySimulationForm"', $html);
        $this->assertStringContainsString('id="routingPanel"', $html);
        $this->assertStringContainsString('name="motivo"', $html);
        $this->assertStringContainsString('aria-current="page"', $html);
        if (getenv('ESTIBA_EXPORTAR_UI_TESTS') === '1') {
            File::ensureDirectoryExists(storage_path('app/ui/oficina'));
            File::put(storage_path('app/ui/oficina/capacidad.html'), $html);
        }
    }

    public function test_consultas_exporta_el_buscador_y_el_expediente_de_folio(): void
    {
        $html = $this->get('/oficina/consultas/busqueda')->assertOk()->getContent();
        foreach (['globalSearchForm', 'searchResults', 'folioDialog', 'folioDialogBody'] as $id) {
            $this->assertStringContainsString('id="'.$id.'"', $html);
        }
        if (getenv('ESTIBA_EXPORTAR_UI_TESTS') === '1') {
            File::ensureDirectoryExists(storage_path('app/ui/oficina'));
            File::put(storage_path('app/ui/oficina/consultas-busqueda.html'), $html);
        }
    }

    public function test_prefrio_exporta_el_registro_r41_y_la_grilla_de_lecturas(): void
    {
        $html = $this->get('/oficina/prefrio')->assertOk()->getContent();
        foreach (['r41Panel', 'r41Readings', 'r41DataForm', 'r41DownloadButton', 'operationalReadingField', 'operationalReadingNote'] as $id) {
            $this->assertStringContainsString('id="'.$id.'"', $html);
        }
        foreach (['ventilador', 'medio', 'puerta'] as $sector) {
            foreach (['izq_ex', 'izq_in', 'der_in', 'der_ex'] as $punto) {
                $this->assertStringContainsString("name=\"r41_{$sector}_{$punto}\"", $html);
            }
        }
        if (getenv('ESTIBA_EXPORTAR_UI_TESTS') === '1') {
            File::ensureDirectoryExists(storage_path('app/ui/oficina'));
            File::put(storage_path('app/ui/oficina/prefrio.html'), $html);
        }
    }

    public function test_punto_rocio_exporta_registro_grafico_y_dialogos(): void
    {
        $html = $this->get('/oficina/prefrio/punto-rocio')->assertOk()->getContent();
        foreach (['dewDateInput', 'dewChart', 'historyStrip', 'readingsBody', 'readingForm', 'readingResult', 'noteForm', 'roomForm'] as $id) {
            $this->assertStringContainsString('id="'.$id.'"', $html);
        }
        $this->assertStringContainsString('href="/oficina/prefrio/punto-rocio"', $html);
        $this->assertStringContainsString('aria-current="page"', $html);
        if (getenv('ESTIBA_EXPORTAR_UI_TESTS') === '1') {
            File::ensureDirectoryExists(storage_path('app/ui/oficina'));
            File::put(storage_path('app/ui/oficina/punto-rocio.html'), $html);
        }
    }

    public function test_supervision_materiales_tiene_navegacion_y_consulta_sin_acciones_operativas(): void
    {
        $html = $this->get('/oficina/materiales/supervision')->assertOk()->getContent();
        $this->assertStringContainsString('office="supervision"', file_get_contents(resource_path('views/office/material-supervision.blade.php')));
        $this->assertStringContainsString('id="supervisionFilters"', $html);
        $this->assertStringContainsString('aria-current="page"', $html);
        $this->assertStringNotContainsString('Eliminar recepción', $html);
        if (getenv('ESTIBA_EXPORTAR_UI_TESTS') === '1') {
            File::ensureDirectoryExists(storage_path('app/ui/oficina'));
            File::put(storage_path('app/ui/oficina/supervision.html'), $html);
        }
    }

    public function test_despacho_nacional_se_abre_desde_frigorifico(): void
    {
        $html = $this->get('/oficina/frigorifico/despacho/nacional')->assertOk()
            ->assertSee('id="nationalSeparationForm"', false)
            ->assertSee('id="nationalDispatchForm"', false)
            ->assertSee('aria-current="page"', false)
            ->getContent();
        if (getenv('ESTIBA_EXPORTAR_UI_TESTS') === '1') {
            File::ensureDirectoryExists(storage_path('app/ui/oficina'));
            File::put(storage_path('app/ui/oficina/despacho-nacional.html'), $html);
        }
    }

    public function test_configuracion_de_camaras_ofrece_la_altura_del_plano_mp(): void
    {
        $html = $this->get('/oficina/administracion/camaras')->assertOk()
            ->assertSee('name="altura_maxima_bins"', false)
            ->getContent();
        if (getenv('ESTIBA_EXPORTAR_UI_TESTS') === '1') {
            File::ensureDirectoryExists(storage_path('app/ui/oficina'));
            File::put(storage_path('app/ui/oficina/camaras-configuracion.html'), $html);
        }
    }

    public function test_plano_de_camaras_mp_se_abre_desde_materia_prima(): void
    {
        $html = $this->get('/oficina/materia-prima/camaras')->assertOk()
            ->assertSee('id="mpPlanGrid"', false)
            ->assertSee('data-office-key="camaras-mp"', false)
            ->getContent();
        if (getenv('ESTIBA_EXPORTAR_UI_TESTS') === '1') {
            File::ensureDirectoryExists(storage_path('app/ui/oficina'));
            File::put(storage_path('app/ui/oficina/camaras-mp.html'), $html);
        }
    }

    public function test_etiquetas_de_caja_se_abre_desde_frigorifico(): void
    {
        $html = $this->get('/oficina/frigorifico/etiquetas-caja')->assertOk()
            ->assertSee('id="boxLabelLines"', false)
            ->assertSee('data-office-key="etiquetas-caja"', false)
            ->getContent();
        if (getenv('ESTIBA_EXPORTAR_UI_TESTS') === '1') {
            File::ensureDirectoryExists(storage_path('app/ui/oficina'));
            File::put(storage_path('app/ui/oficina/etiquetas-caja.html'), $html);
        }
    }

    public function test_transferencias_entre_clientes_se_abre_desde_frigorifico(): void
    {
        $html = $this->get('/oficina/frigorifico/transferencias-clientes')->assertOk()
            ->assertSee('id="transferForm"', false)
            ->assertSee('data-office-key="transferencias-clientes"', false)
            ->assertSee('aria-current="page"', false)
            ->getContent();
        if (getenv('ESTIBA_EXPORTAR_UI_TESTS') === '1') {
            File::ensureDirectoryExists(storage_path('app/ui/oficina'));
            File::put(storage_path('app/ui/oficina/transferencias-clientes.html'), $html);
        }
    }

    public function test_exporta_bandejas_de_custodia_reposicion_y_niveles(): void
    {
        foreach ([
            'inventario-cc' => ['/oficina/materiales/almacenes', 'custodyTableBody'],
            'reposicion' => ['/oficina/materiales/reposicion', 'replenishmentList'],
            'niveles' => ['/oficina/materiales/items/niveles', 'levelsForm'],
        ] as $archivo => [$ruta, $id]) {
            $html = $this->get($ruta)->assertOk()
                ->assertSee('id="'.$id.'"', false)
                ->assertSee('data-ticket-area="materiales"', false)
                ->getContent();
            if (getenv('ESTIBA_EXPORTAR_UI_TESTS') === '1') {
                File::ensureDirectoryExists(storage_path('app/ui/oficina'));
                File::put(storage_path('app/ui/oficina/'.$archivo.'.html'), $html);
            }
        }
    }

    public function test_cambio_de_atributos_pt_exporta_su_pantalla(): void
    {
        $html = $this->get('/oficina/administracion/atributos-pt')->assertOk()->getContent();
        foreach (['ptaSearch', 'ptaThermalForm', 'ptaProductButton', 'validationCorrectionDialog'] as $id) {
            $this->assertStringContainsString('id="'.$id.'"', $html);
        }
        if (getenv('ESTIBA_EXPORTAR_UI_TESTS') === '1') {
            File::ensureDirectoryExists(storage_path('app/ui/oficina'));
            File::put(storage_path('app/ui/oficina/atributos-pt.html'), $html);
        }
    }

    public function test_control_de_despacho_exporta_su_pantalla(): void
    {
        $html = $this->get('/oficina/frigorifico/control-despacho')->assertOk()->getContent();
        foreach (['dcxFilters', 'dcxRows', 'dcxDetail', 'dcxDownload', 'dcxReopenForm'] as $id) {
            $this->assertStringContainsString('id="'.$id.'"', $html);
        }
        if (getenv('ESTIBA_EXPORTAR_UI_TESTS') === '1') {
            File::ensureDirectoryExists(storage_path('app/ui/oficina'));
            File::put(storage_path('app/ui/oficina/control-despacho.html'), $html);
        }
    }

    public function test_lotes_retenidos_sag_exporta_el_seguimiento_y_sus_resoluciones(): void
    {
        $html = $this->get('/oficina/frigorifico/lotes-retenidos-sag')->assertOk()->getContent();
        foreach (['slFilters', 'slForm', 'slDestinations', 'slExpand', 'slFolios', 'slHistory', 'slEvidence'] as $id) {
            $this->assertStringContainsString('id="'.$id.'"', $html);
        }
        if (getenv('ESTIBA_EXPORTAR_UI_TESTS') === '1') {
            File::ensureDirectoryExists(storage_path('app/ui/oficina'));
            File::put(storage_path('app/ui/oficina/sag-lotes-retenidos.html'), $html);
        }
    }

    public function test_discrepancias_exporta_la_bandeja_y_sus_estados_de_lectura(): void
    {
        $html = $this->get('/oficina/frigorifico/discrepancias')->assertOk()
            ->assertSee('aria-labelledby="discrepanciesRegisterTitle"', false)
            ->assertSee('Consultando discrepancias')
            ->getContent();
        if (getenv('ESTIBA_EXPORTAR_UI_TESTS') === '1') {
            File::ensureDirectoryExists(storage_path('app/ui/oficina'));
            File::put(storage_path('app/ui/oficina/discrepancias.html'), $html);
        }
    }

    public function test_diagramas_sag_exporta_el_editor_de_pallets_y_sus_salidas(): void
    {
        $html = $this->get('/oficina/frigorifico/diagramas-sag')->assertOk()->getContent();
        foreach (['pdForm', 'pdQuick', 'pdPallets', 'pdMarkForm', 'pdDiagram', 'pdSummary', 'pdSaved', 'pdZoom', 'pdPaper', 'pdWarning'] as $id) {
            $this->assertStringContainsString('id="'.$id.'"', $html);
        }
        foreach (['pdf', 'png', 'print'] as $salida) {
            $this->assertStringContainsString('data-export="'.$salida.'"', $html);
        }
        $this->assertStringContainsString('No constituye aprobación del SAG ni del USDA', $html);
        $this->assertDoesNotMatchRegularExpression('/agro\s*rosario/i', $html);
        if (getenv('ESTIBA_EXPORTAR_UI_TESTS') === '1') {
            File::ensureDirectoryExists(storage_path('app/ui/oficina'));
            File::put(storage_path('app/ui/oficina/sag-diagramas.html'), $html);
        }
    }

    public function test_inspeccion_sag_exporta_el_aviso_de_carga(): void
    {
        $html = $this->get('/oficina/frigorifico/inspeccion-sag')->assertOk()->getContent();
        $this->assertStringContainsString('id="sagLoadError"', $html);
        if (getenv('ESTIBA_EXPORTAR_UI_TESTS') === '1') {
            File::ensureDirectoryExists(storage_path('app/ui/oficina'));
            File::put(storage_path('app/ui/oficina/inspeccion-sag.html'), $html);
        }
    }

    public function test_panel_gerencial_exporta_sus_secciones(): void
    {
        $html = $this->get('/oficina/gerencia')->assertOk()->getContent();
        foreach (['productStateRows', 'productExporterRows', 'weighbridgeClientRows', 'weighbridgeSeasonKpi', 'cameraOccupancyChart'] as $id) {
            $this->assertStringContainsString('id="'.$id.'"', $html);
        }
        if (getenv('ESTIBA_EXPORTAR_UI_TESTS') === '1') {
            File::ensureDirectoryExists(storage_path('app/ui/oficina'));
            File::put(storage_path('app/ui/oficina/gerencia.html'), $html);
        }
    }

    public function test_el_panel_gerencial_presenta_indicadores_accionables_por_area(): void
    {
        $this->get('/oficina/gerencia')
            ->assertOk()
            ->assertSee('Panel gerencial')
            ->assertSee('Solo observación')
            ->assertSee('TEMPORADA DEL PANEL')
            ->assertSee('Kilos recepcionados')
            ->assertSee('Producto terminado')
            ->assertSee('Estado de los folios')
            ->assertSee('Kilos por cliente en la temporada')
            ->assertSee('Pallet · bulto completo')
            ->assertSee('Focos operacionales priorizados')
            ->assertSee('Cargas activas y avance operativo')
            ->assertSee('Validación de pallets de hoy')
            ->assertSee('Túneles de prefrío')
            ->assertSee('aria-label="Ocupación por túnel"', false)
            ->assertSee('Tiempo frente al objetivo')
            ->assertSee('Lotes y continuidad hacia proceso')
            ->assertSee('Existencia física y cuenta por cliente')
            ->assertSee('Entradas y salidas · últimos 7 días')
            ->assertSee('Saldos de cuenta por cliente')
            ->assertSee('/oficina/frigorifico/existencias', false)
            ->assertSee('/oficina/materiales/exportaciones', false)
            ->assertSee('/oficina/materia-prima/existencias', false)
            ->assertSee('cameraOccupancyChart', false)
            ->assertSee('materialStockChart', false)
            ->assertSee('weighbridgeReceptionChart', false)
            ->assertSee('containerFlowChart', false)
            ->assertSee('managementLoadList', false)
            ->assertSee('id="precoolingChartRows"', false)
            ->assertSee('id="precoolingChartSummary"', false)
            ->assertSee('refreshDashboardButton', false)
            ->assertSee('managementSeasonSelect', false)
            ->assertDontSee('<form id="create', false);
    }

    public function test_portal_de_clientes_y_calendario_exportan_sus_vistas(): void
    {
        $portal = $this->get('/oficina/clientes')->assertOk()->assertSee('portalLogin', false)->assertSee('portalSlots', false)
            ->assertDontSee('officeSidebar', false)->getContent();
        $this->get('/portal')->assertRedirect('/oficina/clientes');
        $calendario = $this->get('/oficina/frigorifico/despacho/calendario')->assertOk()->assertSee('clientRequestList', false)->getContent();
        if (getenv('ESTIBA_EXPORTAR_UI_TESTS') === '1') {
            File::ensureDirectoryExists(storage_path('app/ui/oficina'));
            File::put(storage_path('app/ui/oficina/portal-clientes.html'), $portal);
            File::put(storage_path('app/ui/oficina/calendario-embarques.html'), $calendario);
        }
    }

    public function test_cabecera_conserva_identidad_y_navegacion_en_las_seis_areas(): void
    {
        foreach (['/oficina/frigorifico/camaras', '/oficina/validacion', '/oficina/validacion/pendientes', '/oficina/envases/cuenta-corriente', '/oficina/materia-prima', '/oficina/frigorifico', '/oficina/materiales', '/oficina/materiales/catalogos', '/oficina/materiales/despachos', '/oficina/materiales/items', '/oficina/administracion', '/oficina/consultas', '/oficina/accesos', '/oficina/porteria', '/oficina/romana', '/oficina/finanzas/tarifario', '/oficina/finanzas/proveedores', '/oficina/rrhh', '/oficina/rrhh/marcaje', '/oficina/comex/comercial', '/oficina/comex/notas', '/oficina/comex/bookings', '/oficina/comex/itinerarios', '/oficina/finanzas/costos-comex', '/oficina/frigorifico/contraparte-sag'] as $path) {
            $html = $this->get($path)->assertOk()->getContent();
            if (getenv('ESTIBA_EXPORTAR_UI_TESTS') === '1') {
                File::ensureDirectoryExists(storage_path('app/ui/oficina'));
                File::put(storage_path('app/ui/oficina/'.basename($path).'.html'), $html);
            }
            $dom = new DOMDocument;
            $dom->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);
            $xpath = new DOMXPath($dom);
            $this->assertSame(6, $xpath->query('//*[@data-domain-key]')->length, $path);
            foreach (['officeUserName', 'officeUserRole', 'officeInitials', 'officeLogoutButton', 'officeSidebar'] as $id) {
                $this->assertSame(1, $xpath->query('//*[@id="'.$id.'"]')->length, $path.' '.$id);
            }
            $this->assertSame(1, $xpath->query('//*[@data-office-context-refresh]')->length, $path);
            $this->assertSame(1, $xpath->query('//*[@data-office-context-status]')->length, $path);
            $this->assertSame(1, $xpath->query('//header[@data-office-shell-header]//*[@data-office-workday]')->length, $path);
            $this->assertSame(1, $xpath->query('//*[@data-office-menu]')->length, $path);
            $this->assertSame(1, $xpath->query('//select[@data-office-theme-select]')->length, $path);
            $this->assertSame(1, $xpath->query('//template[@data-office-theme-mascots]')->length, $path);
            $this->assertSame(0, $xpath->query('//*[@id="officeThemeSelector"]')->length, $path);
            $this->assertSame(1, $xpath->query('//a[@aria-current="page"]')->length, $path);
            $this->assertSame(0, $xpath->query('//*[@data-office-shell]//button[not(@type)]')->length, $path);
        }
    }
}
