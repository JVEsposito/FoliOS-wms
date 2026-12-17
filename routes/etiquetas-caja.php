<?php

use App\Http\Controllers\Api\EtiquetaCajaController;
use Illuminate\Support\Facades\Route;

// Etiquetas de caja Zebra/Bixolon desde la composición de un folio PT (docs/MODULO_ETIQUETAS_CAJA.md).
Route::middleware(['auth:sanctum', 'can:imprimir-etiquetas-pt'])->prefix('etiquetas-caja')->group(function (): void {
    Route::get('/plantillas', [EtiquetaCajaController::class, 'plantillas']);
    Route::get('/perfiles', [EtiquetaCajaController::class, 'perfiles']);
    Route::post('/vista-previa', [EtiquetaCajaController::class, 'vistaPrevia']);
    Route::get('/folios', [EtiquetaCajaController::class, 'folios']);
    Route::get('/folios/{folio}/borrador', [EtiquetaCajaController::class, 'borrador'])->whereUuid('folio');
    Route::get('/impresiones', [EtiquetaCajaController::class, 'historial']);
    Route::post('/impresiones', [EtiquetaCajaController::class, 'imprimir']);
    Route::get('/impresiones/{impresion}/zpl', [EtiquetaCajaController::class, 'zpl'])->whereUuid('impresion');
    Route::get('/impresiones/{impresion}/archivo', [EtiquetaCajaController::class, 'archivo'])->whereUuid('impresion');
    Route::post('/impresiones/{impresion}/resultado', [EtiquetaCajaController::class, 'resultado'])->whereUuid('impresion');
    Route::middleware('can:gestionar-plantillas-etiqueta-caja')->group(function (): void {
        Route::post('/plantillas', [EtiquetaCajaController::class, 'crearPlantilla']);
        Route::put('/plantillas/{plantilla}', [EtiquetaCajaController::class, 'actualizarPlantilla'])->whereUuid('plantilla');
    });
});
