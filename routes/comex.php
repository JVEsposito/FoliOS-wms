<?php

use App\Comex\Http\Controllers\BookingsController as Bookings;
use App\Comex\Http\Controllers\CatalogoComercialController as Catalogo;
use App\Comex\Http\Controllers\ConfiguracionComexController;
use App\Comex\Http\Controllers\CorreoItinerariosController;
use App\Comex\Http\Controllers\DocumentosComexController;
use App\Comex\Http\Controllers\ExpedientesComexController;
use App\Comex\Http\Controllers\ItinerariosController as Itinerarios;
use App\Comex\Http\Controllers\NotasVentaController as Notas;
use Illuminate\Support\Facades\Route;

/*
 * Comex. Estas rutas leen la operación y escriben solo en la base de Comex; ninguna modifica
 * registros operativos. Ver docs/COMEX.md.
 */
// Itinerarios reenviados por correo: autentica un token compartido, no una sesión. Sin
// COMEX_ITINERARIOS_CORREO_TOKEN responde 404.
Route::post('/comex/itinerarios/correo', CorreoItinerariosController::class)->middleware('throttle:comex-itinerarios-correo');

Route::middleware('auth:sanctum')->prefix('comex')->group(function (): void {
    // Naves y stacking para el calendario y la pantalla de despacho: solo lectura de la base de
    // itinerarios, visible para quien consulta las cargas aunque no vea Comex comercial.
    Route::get('/despacho/naves', [Itinerarios::class, 'naves'])->middleware('can:consultar-cargas-operacion');
    Route::middleware('can:consultar-comercial-comex')->prefix('comercial')->group(function (): void {
        Route::get('/bookings', [Bookings::class, 'index']);
        Route::get('/bookings/{booking}', [Bookings::class, 'show'])->whereUuid('booking');
        Route::get('/bookings/{booking}/notas', [Bookings::class, 'notas'])->whereUuid('booking');
        Route::get('/bookings/{booking}/embarques', [Bookings::class, 'embarques'])->whereUuid('booking');
        Route::get('/bookings/{booking}/historial', [Bookings::class, 'historial'])->whereUuid('booking');
        // Base de itinerarios: la consulta quien ve Comex comercial; las fuentes las gestiona
        // quien gestiona reservas. La búsqueda en línea (sitios de navieras) sigue aparte.
        Route::get('/itinerarios/destinos', [Bookings::class, 'destinosItinerarios']);
        Route::get('/itinerarios/salidas', [Itinerarios::class, 'salidas']);
        Route::get('/itinerarios/cobertura', [Itinerarios::class, 'cobertura']);
        Route::get('/itinerarios/naves', [Itinerarios::class, 'naves']);
        Route::get('/itinerarios/servicios', [Itinerarios::class, 'servicios']);
        Route::get('/itinerarios/fuentes', [Itinerarios::class, 'fuentes']);
        Route::get('/itinerarios/fuentes/{fuente}', [Itinerarios::class, 'fuente'])->whereUuid('fuente');
        Route::get('/itinerarios/fuentes/{fuente}/archivo', [Itinerarios::class, 'archivo'])->whereUuid('fuente')->middleware('throttle:comex-archivos');
        Route::middleware(['can:gestionar-comercial-comex', 'throttle:comex-itinerarios-fuentes'])->group(function (): void {
            Route::post('/itinerarios/fuentes', [Itinerarios::class, 'subir']);
            Route::post('/itinerarios/fuentes/sin-archivo', [Itinerarios::class, 'crearSinArchivo']);
            Route::put('/itinerarios/fuentes/{fuente}', [Itinerarios::class, 'guardar'])->whereUuid('fuente');
            Route::post('/itinerarios/fuentes/{fuente}/leer', [Itinerarios::class, 'leer'])->whereUuid('fuente');
            Route::post('/itinerarios/fuentes/{fuente}/publicar', [Itinerarios::class, 'publicar'])->whereUuid('fuente');
            Route::post('/itinerarios/fuentes/{fuente}/baja', [Itinerarios::class, 'baja'])->whereUuid('fuente');
        });
        Route::middleware('can:gestionar-comercial-comex')->group(function (): void {
            Route::middleware('throttle:comex-itinerarios')->group(function (): void {
                Route::post('/itinerarios', [Bookings::class, 'buscarItinerarios']);
                Route::post('/itinerarios/en-linea/nave', [Itinerarios::class, 'buscarNaveEnLinea']);
                Route::post('/itinerarios/en-linea/destino', [Itinerarios::class, 'buscarDestinoEnLinea']);
                Route::post('/bookings/{booking}/itinerarios', [Bookings::class, 'itinerarios'])->whereUuid('booking');
            });
        });
        Route::get('/notas', [Notas::class, 'index']);
        Route::get('/notas/{nota}', [Notas::class, 'show'])->whereUuid('nota');
        Route::get('/notas/{nota}/revisiones', [Notas::class, 'revisiones'])->whereUuid('nota');
        Route::get('/notas/{nota}/historial', [Notas::class, 'historial'])->whereUuid('nota');
        Route::get('/contexto', [Catalogo::class, 'contexto']);
        Route::get('/partes', [Catalogo::class, 'partes']);
        Route::get('/lugares', [Catalogo::class, 'lugares']);
        Route::get('/clientes-operacion', [Catalogo::class, 'clientes']);
        Route::get('/historial', [Catalogo::class, 'historial']);
        Route::middleware(['can:gestionar-comercial-comex', 'throttle:comex-comercial'])->group(function (): void {
            Route::post('/bookings', [Bookings::class, 'guardar']);
            Route::put('/bookings/{booking}/borrador', [Bookings::class, 'guardar'])->whereUuid('booking');
            Route::post('/bookings/{booking}/transiciones', [Bookings::class, 'transicion'])->whereUuid('booking');
            Route::post('/notas', [Notas::class, 'guardar']);
            Route::put('/notas/{nota}/borrador', [Notas::class, 'guardar'])->whereUuid('nota');
            Route::post('/notas/{nota}/transiciones', [Notas::class, 'transicion'])->whereUuid('nota');
            Route::post('/partes', [Catalogo::class, 'guardarParte']);
            Route::put('/partes/{parte}', [Catalogo::class, 'guardarParte'])->whereUuid('parte');
            Route::post('/lugares', [Catalogo::class, 'guardarLugar']);
            Route::put('/lugares/{lugar}', [Catalogo::class, 'guardarLugar'])->whereUuid('lugar');
        });
    });

    $uuid = '[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}';

    // Expedientes de embarque: el panel y el detalle los ve quien consulta Comex.
    Route::get('/expedientes', [ExpedientesComexController::class, 'index'])
        ->middleware('can:consultar-comex');
    Route::get('/expedientes/{embarque}', [ExpedientesComexController::class, 'show'])
        ->where('embarque', $uuid)
        ->middleware('can:consultar-comex');
    Route::get('/expedientes/{embarque}/packing-list', [ExpedientesComexController::class, 'packingList'])
        ->where('embarque', $uuid)
        ->middleware(['can:consultar-comex', 'throttle:comex-exportaciones']);

    // Documentos: se registran con su respaldo; reemplazar uno deja el anterior en el historial.
    Route::post('/expedientes/{embarque}/documentos/{tipo}', [DocumentosComexController::class, 'store'])
        ->where('embarque', $uuid)
        ->whereNumber('tipo')
        ->middleware(['can:gestionar-documentos-comex', 'throttle:comex-documentos']);
    Route::get('/expedientes/{embarque}/documentos/{tipo}/archivo', [DocumentosComexController::class, 'archivoVigente'])
        ->where('embarque', $uuid)
        ->whereNumber('tipo')
        ->middleware(['can:consultar-comex', 'throttle:comex-archivos']);
    Route::get('/archivos/{archivo}', [DocumentosComexController::class, 'archivo'])
        ->where('archivo', $uuid)
        ->middleware(['can:consultar-comex', 'throttle:comex-archivos']);

    // Configuración: la ve quien consulta Comex; la cambia quien tiene el módulo de configuración.
    Route::get('/configuracion', [ConfiguracionComexController::class, 'index'])
        ->middleware('can:consultar-comex');
    Route::post('/configuracion/tipos', [ConfiguracionComexController::class, 'storeTipo'])
        ->middleware(['can:configurar-comex', 'throttle:comex-configuracion']);
    Route::post('/configuracion/sugeridos', [ConfiguracionComexController::class, 'storeSugeridos'])
        ->middleware(['can:configurar-comex', 'throttle:comex-configuracion']);
    Route::put('/configuracion/tipos/{tipo}', [ConfiguracionComexController::class, 'updateTipo'])
        ->whereNumber('tipo')
        ->middleware(['can:configurar-comex', 'throttle:comex-configuracion']);
    Route::put('/configuracion/clientes/{cliente}', [ConfiguracionComexController::class, 'updateCliente'])
        ->where('cliente', $uuid)
        ->middleware(['can:configurar-comex', 'throttle:comex-configuracion']);
});
