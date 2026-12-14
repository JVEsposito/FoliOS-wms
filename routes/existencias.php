<?php

use App\Http\Controllers\Api\ConsolidacionPtController;
use App\Http\Controllers\Api\ExistenciaController;
use Illuminate\Support\Facades\Route;

Route::get('/existencias/{tipo}/consulta', [ExistenciaController::class, 'consulta'])
    ->middleware('throttle:existencias-consultas');

Route::middleware('auth:sanctum')->prefix('existencias')->group(function (): void {
    Route::get('/', [ExistenciaController::class, 'index']);
    Route::prefix('consolidacion-pt')->middleware('can:consolidar-existencia-pt')->group(function (): void {
        Route::get('/alcances', [ConsolidacionPtController::class, 'alcances']);
        Route::get('/', [ConsolidacionPtController::class, 'index'])->middleware('throttle:15,1');
        Route::post('/aplicar', [ConsolidacionPtController::class, 'aplicar'])->middleware('throttle:10,1');
        Route::get('/historial', [ConsolidacionPtController::class, 'historial']);
    });
    Route::get('/{tipo}/corte', [ExistenciaController::class, 'corte'])
        ->middleware('throttle:existencias-cortes');
    Route::post('/{tipo}/conexion-excel', [ExistenciaController::class, 'crearConexion']);
    Route::post('/conexiones/{conexionExistencia}/revocar', [ExistenciaController::class, 'revocar']);
});
