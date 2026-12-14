// Plano de estiba de cámaras MP en la tablet: tipos y reglas de presentación puras (sin React ni red).
// Las reglas físicas (alcance, mismo cliente, altura, tapado) las decide el servidor. Ver docs/MODULO_MATERIA_PRIMA.md.

export type MpClient = { id: string; nombre: string };

export type MpCamera = {
  id: string;
  codigo: string;
  nombre: string;
  altura_maxima_bins: number | null;
  configurado: boolean;
  lotes_sin_ubicar: number;
};

export type MpStackPiece = { lote_id: string; numero_lote: string; cliente: MpClient; bins: number; orden: number };

export type MpColumn = {
  posicion_id: string;
  posicion: number;
  etiqueta: string;
  ocupados: number;
  libres: number;
  frente: boolean;
  pila: MpStackPiece[];
};

export type MpLot = {
  id: string;
  numero_lote: string;
  version: number;
  cliente: MpClient;
  saldo: number;
  ubicados: number;
  sin_ubicar: number;
  visible: boolean;
  tapado_por: string[];
};

export type MpPlan = {
  camara: { id: string; codigo: string; nombre: string; altura_maxima_bins: number | null; bandas: number; posiciones_por_banda: number };
  configurado: boolean;
  bandas: { numero: number; columnas: MpColumn[] }[];
  lotes: MpLot[];
};

export type MpSuggestion = {
  columnas: { posicion_id: string; banda: number; posicion: number; bins: number }[];
  completa: boolean;
  sin_ubicar: number;
  tapa: { numero_lote: string; cliente: string; mismo_cliente: boolean }[];
  exige_confirmacion: boolean;
};

export type MpPlacementRequest = {
  operacion_id: string;
  columnas: { posicion_id: string; bins: number }[];
  confirmar_tapado: boolean;
};

const pad = (value: number) => String(value).padStart(2, '0');

export function columnLabel(banda: number, posicion: number): string {
  return `B${pad(banda)}-P${pad(posicion)}`;
}

export function lotStatus(lot: MpLot): { tone: 'ok' | 'warning'; text: string } {
  if (lot.sin_ubicar > 0) return { tone: 'warning', text: `${lot.sin_ubicar} bins sin ubicar` };
  if (!lot.visible && lot.tapado_por.length > 0) return { tone: 'warning', text: `Tapado por ${lot.tapado_por.join(', ')}` };
  return { tone: 'ok', text: 'Visible' };
}

/** Primero lo que falta ubicar, luego lo tapado, al final lo visible; dentro de cada grupo por número de lote. */
export function sortLotsForWork(lots: MpLot[]): MpLot[] {
  const rank = (lot: MpLot) => (lot.sin_ubicar > 0 ? 0 : !lot.visible ? 1 : 2);
  return [...lots].sort((a, b) => rank(a) - rank(b) || a.numero_lote.localeCompare(b.numero_lote, 'es'));
}

export function suggestionSummary(suggestion: MpSuggestion) {
  const bins = suggestion.columnas.reduce((total, column) => total + column.bins, 0);
  return {
    bins,
    lines: suggestion.columnas.map((column) => `${columnLabel(column.banda, column.posicion)} · ${column.bins} bins`),
    missing: Math.max(0, suggestion.sin_ubicar - bins),
    cover: suggestion.tapa.length > 0 ? `Tapa ${suggestion.tapa.map((lot) => `${lot.numero_lote} (${lot.cliente})`).join(' · ')}` : '',
    mustConfirm: suggestion.exige_confirmacion,
  };
}

export function placementRequest(suggestion: MpSuggestion, operationId: string, confirmCover: boolean): MpPlacementRequest {
  return {
    operacion_id: operationId,
    columnas: suggestion.columnas.map((column) => ({ posicion_id: column.posicion_id, bins: column.bins })),
    confirmar_tapado: confirmCover,
  };
}

/** El servidor responde 409 cuando la ubicación tapa lotes de otro cliente y falta confirmar. */
export function needsCoverConfirmation(error: { status?: number; message?: string }): boolean {
  return error.status === 409 && /Confirma para continuar/.test(error.message ?? '');
}
