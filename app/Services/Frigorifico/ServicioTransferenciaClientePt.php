<?php

namespace App\Services\Frigorifico;

use App\Enums\TipoBulto;
use App\Exceptions\ConflictoOperacion;
use App\Exceptions\FoliosCargaInvalidos;
use App\Exceptions\OperacionNoAutorizada;
use App\Models\Cliente;
use App\Models\Folio;
use App\Models\ReservaCargaFolio;
use App\Models\TransferenciaClientePt;
use App\Models\TransferenciaClientePtFolio;
use App\Models\User;
use App\Services\Autorizacion\AlcanceOperacionalUsuario;
use App\Services\Portal\AlcancePortalCliente;
use App\Services\Temporadas\ServicioTemporadaActiva;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Transferencia de folios PT completos entre clientes: un cliente le compra a otro cajas que ya
 * están en la planta. Los folios no se mueven ni cambian su número, composición o trazabilidad de
 * origen (el cliente por línea identifica al dueño del lote de materia prima). Cambian su
 * exportadora y su cliente comercial, que Finanzas cobra: el comprador asume también el almacenaje
 * ya devengado. Ver docs/TRANSFERENCIA_CLIENTES_PT.md.
 */
final class ServicioTransferenciaClientePt
{
    public const MAXIMO_FOLIOS = 100;

    public function __construct(
        private readonly AlcanceOperacionalUsuario $alcance,
        private readonly AlcancePortalCliente $nombres,
        private readonly ServicioTemporadaActiva $temporadas,
    ) {}

    /**
     * Revisa sin cambiar nada: los folios que se transferirían y los rechazos.
     *
     * @param  array{cliente_origen_id: string, cliente_destino_id: string, folios: list<string>}  $datos
     * @return array{folios: list<array<string, mixed>>, errores: list<array{folio: string, codigo: string, mensaje: string}>}
     */
    public function revisar(array $datos, User $usuario): array
    {
        $this->asegurarAutorizado($usuario);
        [$origen] = $this->clientes($datos);
        $numeros = $this->numeros($datos['folios']);
        $folios = Folio::query()->whereIn('numero_folio', $numeros)
            ->with(['ubicacionActual.camara:id,codigo', 'ubicacionActual.posicion:id,etiqueta'])
            ->get()->keyBy('numero_folio');

        return $this->evaluar($numeros, $folios, $origen);
    }

    /**
     * @param  array{operacion_id: string, cliente_origen_id: string, cliente_destino_id: string, folios: list<string>, motivo: string, referencia?: string|null}  $datos
     */
    public function transferir(array $datos, User $usuario): TransferenciaClientePt
    {
        $this->asegurarAutorizado($usuario);
        $numeros = $this->numeros($datos['folios']);
        $motivo = trim($datos['motivo']);
        $referencia = filled($datos['referencia'] ?? null) ? trim((string) $datos['referencia']) : null;
        $hash = hash('sha256', json_encode([
            $datos['cliente_origen_id'], $datos['cliente_destino_id'], $numeros, $motivo, $referencia,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

        return DB::transaction(function () use ($datos, $numeros, $motivo, $referencia, $hash, $usuario): TransferenciaClientePt {
            $previa = TransferenciaClientePt::query()->where('operacion_id', $datos['operacion_id'])->lockForUpdate()->first();
            if ($previa) {
                if (! hash_equals($previa->payload_hash, $hash)) {
                    throw new ConflictoOperacion('El identificador de la operación ya fue utilizado con otros datos.');
                }

                return $this->cargar($previa);
            }

            $temporada = $this->temporadas->buscar(bloquear: true);
            if ($temporada === null) {
                throw new DomainException('No hay una temporada activa para transferir folios.');
            }
            [$origen, $destino] = $this->clientes($datos);
            $folios = Folio::query()->whereIn('numero_folio', $numeros)->orderBy('id')->lockForUpdate()->get()->keyBy('numero_folio');
            $revision = $this->evaluar($numeros, $folios, $origen, $temporada->id);
            if ($revision['errores'] !== []) {
                throw new FoliosCargaInvalidos($revision['errores'], 'Uno o más folios no se pueden transferir.');
            }

            $cajas = fn (Folio $folio): int => $this->cajas($folio);
            $transferencia = TransferenciaClientePt::create([
                'codigo' => $this->siguienteCodigo(),
                'operacion_id' => $datos['operacion_id'],
                'payload_hash' => $hash,
                'temporada_id' => $temporada->id,
                'cliente_origen_id' => $origen->id,
                'cliente_destino_id' => $destino->id,
                'motivo' => $motivo,
                'referencia' => $referencia,
                'cantidad_folios' => count($numeros),
                'cajas' => $folios->sum($cajas),
                'user_id' => $usuario->id,
                'transferida_at' => now(),
            ]);
            foreach ($numeros as $numero) {
                $folio = $folios[$numero];
                TransferenciaClientePtFolio::create([
                    'transferencia_id' => $transferencia->id,
                    'folio_id' => $folio->id,
                    'numero_folio' => $folio->numero_folio,
                    'exportadora_anterior' => $folio->exportadora,
                    'cliente_comercial_anterior_id' => $folio->cliente_comercial_id,
                    'cajas' => $cajas($folio),
                ]);
                $folio->update(['exportadora' => $destino->nombre, 'cliente_comercial_id' => $destino->id]);
            }

            return $this->cargar($transferencia);
        }, attempts: 3);
    }

    /**
     * @param  list<string>  $numeros
     * @param  Collection<string, Folio>  $folios
     * @return array{folios: list<array<string, mixed>>, errores: list<array{folio: string, codigo: string, mensaje: string}>}
     */
    private function evaluar(array $numeros, Collection $folios, Cliente $origen, ?string $temporadaId = null): array
    {
        $temporadaId ??= $this->temporadas->buscar()?->id;
        $reservados = ReservaCargaFolio::query()
            ->whereIn('folio_id', $folios->pluck('id'))
            ->with('asignacion.carga:id,codigo')
            ->get()->keyBy('folio_id');
        $nombresOrigen = $this->nombres->nombresExportadora($origen);

        $validos = [];
        $errores = [];
        foreach ($numeros as $numero) {
            $folio = $folios->get($numero);
            $error = match (true) {
                $folio === null => ['no_existe', "El folio {$numero} no existe en FoliOS."],
                $folio->temporada_id !== $temporadaId => ['temporada_no_coincide', "El folio {$numero} es de otra temporada."],
                ! in_array($folio->tipo_bulto, [TipoBulto::Pallet, TipoBulto::Saldo], true) => ['tipo_bulto_no_permitido', "El folio {$numero} no es un pallet ni un saldo de producto."],
                ! $folio->activo => ['inactivo', sprintf('El folio %s no está en planta (%s).', $numero, $folio->estado_operacional->value)],
                $reservados->has($folio->id) => ['en_carga', sprintf('El folio %s está en la carga %s. Quítalo de la carga antes de transferirlo.',
                    $numero, $reservados[$folio->id]->asignacion?->carga?->codigo ?? 'asignada')],
                ! $this->esDelCliente($folio, $origen, $nombresOrigen) => ['no_es_del_vendedor', sprintf('El folio %s es de %s, no de %s.',
                    $numero, $folio->exportadora ?: 'otro cliente', $origen->nombre)],
                default => null,
            };
            if ($error) {
                $errores[] = ['folio' => $numero, 'codigo' => $error[0], 'mensaje' => $error[1]];

                continue;
            }
            $validos[] = [
                'id' => $folio->id,
                'numero_folio' => $folio->numero_folio,
                'tipo_bulto' => $folio->tipo_bulto->value,
                'exportadora' => $folio->exportadora,
                'cajas' => $this->cajas($folio),
                'marca' => $folio->marca,
                'variedad' => $folio->variedad,
                'camara' => $folio->ubicacionActual?->camara?->codigo,
                'ubicacion' => $folio->ubicacionActual?->posicion?->etiqueta,
            ];
        }

        return ['folios' => $validos, 'errores' => $errores];
    }

    /**
     * Es del cliente si ya se le transfirió; si nunca se transfirió, si su exportadora es uno de
     * los nombres con que la planta registra a ese cliente (nombre, código, alias, Validación).
     *
     * @param  list<string>  $nombres
     */
    private function esDelCliente(Folio $folio, Cliente $cliente, array $nombres): bool
    {
        if ($folio->cliente_comercial_id !== null) {
            return $folio->cliente_comercial_id === $cliente->id;
        }

        return in_array(AlcancePortalCliente::normalizar($folio->exportadora), $nombres, true);
    }

    private function cajas(Folio $folio): int
    {
        $composicion = array_filter((array) data_get($folio->datos_externos, 'composicion', []), 'is_array');

        return $composicion !== []
            ? array_sum(array_map(fn (array $linea): int => (int) ($linea['cantidad_cajas'] ?? 0), $composicion))
            : (int) data_get($folio->datos_externos, 'cantidad_cajas', 0);
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array{0: Cliente, 1: Cliente}
     */
    private function clientes(array $datos): array
    {
        $origen = Cliente::query()->find($datos['cliente_origen_id']);
        $destino = Cliente::query()->where('activo', true)->find($datos['cliente_destino_id']);
        if (! $origen || ! $destino) {
            throw new DomainException('El vendedor debe existir y el comprador debe estar activo.');
        }
        if ($origen->id === $destino->id) {
            throw new DomainException('El vendedor y el comprador deben ser clientes distintos.');
        }

        return [$origen, $destino];
    }

    /**
     * @param  list<string>  $folios
     * @return list<string>
     */
    private function numeros(array $folios): array
    {
        return array_values(array_unique(array_map(fn ($numero): string => mb_strtoupper(trim((string) $numero)), $folios)));
    }

    private function siguienteCodigo(): string
    {
        $ultimo = DB::table('secuencias_documentos')->where('clave', 'transferencias_cliente_pt')->lockForUpdate()->value('ultimo_numero');
        if ($ultimo === null) {
            throw new LogicException('No existe la secuencia configurada para las transferencias entre clientes.');
        }
        $siguiente = (int) $ultimo + 1;
        DB::table('secuencias_documentos')->where('clave', 'transferencias_cliente_pt')->update(['ultimo_numero' => $siguiente]);

        return sprintf('TCL-%06d', $siguiente);
    }

    private function cargar(TransferenciaClientePt $transferencia): TransferenciaClientePt
    {
        return $transferencia->load(['clienteOrigen:id,codigo,nombre', 'clienteDestino:id,codigo,nombre', 'usuario:id,name', 'folios']);
    }

    private function asegurarAutorizado(User $usuario): void
    {
        if (! $this->alcance->puedeResolverComercialmenteCarga($usuario)) {
            throw new OperacionNoAutorizada('Solo despacho o administración pueden transferir folios entre clientes.');
        }
    }
}
