// Etiquetas de caja Zebra/Bixolon: una por línea del folio; todos los campos son editables y el folio no cambia.

export type BoxLabelFields = Record<string, string>;
export type BoxLabelFieldDefinition = { clave: string; etiqueta: string; de_plantilla: boolean };
export type BoxLabelTemplate = { id: string; codigo: string; nombre: string; diseno?: string; activo?: boolean; valores?: BoxLabelFields };
export type BoxLabelProfile = { id: string; codigo: string; nombre: string; fabricante?: string; lenguaje?: string; dpi: number; ancho_mm: number; alto_mm: number; orientacion?: string };
export type BoxLabelFolio = { id: string; numero_folio: string; cantidad_cajas?: number; cliente?: string | null; variedad?: string | null };
export type BoxLabelDraft = {
  folio: BoxLabelFolio & { cantidad_cajas: number };
  version: string;
  plantilla: BoxLabelTemplate;
  campos: BoxLabelFieldDefinition[];
  lineas: { indice: number; cantidad: number; campos: BoxLabelFields }[];
};
export type BoxLabelLine = { indice: number; cantidad: number; incluir: boolean; campos: BoxLabelFields; originales: BoxLabelFields };
export type BoxLabelPrintRequest = {
  operacion_id: string;
  folio_id: string;
  version: string;
  plantilla_id: string;
  perfil_id: string;
  motivo_reimpresion: string | null;
  guardar_valores_plantilla: boolean;
  etiquetas: { indice: number; cantidad: number; campos: BoxLabelFields }[];
};
export type BoxLabelPrint = { id: string; total_etiquetas: number; created_at?: string; usuario?: string | null;
  resultado_envio?: string | null; motivo_reimpresion?: string | null; etiquetas?: { corregidos: string[] }[] };

export const MAX_PER_LINE = 500;
export const MAX_PER_JOB = 1000;

/** Líneas editables del borrador; si hay líneas previas (otra plantilla), conserva lo corregido, la cantidad y la selección. */
export function draftLines(draft: BoxLabelDraft, previous: BoxLabelLine[] = []): BoxLabelLine[] {
  const before = new Map(previous.map((line) => [line.indice, line]));
  return draft.lineas.map((line) => {
    const old = before.get(line.indice);
    const campos = { ...line.campos };
    if (old) {
      for (const key of correctedKeys(old)) campos[key] = old.campos[key];
    }
    return { indice: line.indice, cantidad: old?.cantidad ?? line.cantidad, incluir: old?.incluir ?? true, campos, originales: { ...line.campos } };
  });
}

export function correctedKeys(line: BoxLabelLine): string[] {
  return Object.keys(line.campos).filter((key) => (line.campos[key] ?? '').trim() !== (line.originales[key] ?? ''));
}

export function totalLabels(lines: BoxLabelLine[]): number {
  return lines.filter((line) => line.incluir).reduce((sum, line) => sum + (Number(line.cantidad) || 0), 0);
}

export function validLines(lines: BoxLabelLine[]): boolean {
  const included = lines.filter((line) => line.incluir);
  const total = totalLabels(lines);
  return included.length > 0 && total <= MAX_PER_JOB
    && included.every((line) => Number.isInteger(line.cantidad) && line.cantidad >= 1 && line.cantidad <= MAX_PER_LINE);
}

export function buildPrintRequest(
  draft: BoxLabelDraft,
  lines: BoxLabelLine[],
  options: { profileId: string; operationId: string; reason: string; saveDefaults: boolean },
): BoxLabelPrintRequest {
  return {
    operacion_id: options.operationId,
    folio_id: draft.folio.id,
    version: draft.version,
    plantilla_id: draft.plantilla.id,
    perfil_id: options.profileId,
    motivo_reimpresion: options.reason.trim() || null,
    guardar_valores_plantilla: options.saveDefaults,
    etiquetas: lines.filter((line) => line.incluir).map((line) => ({
      indice: line.indice,
      cantidad: Number(line.cantidad),
      campos: Object.fromEntries(Object.entries(line.campos).map(([key, value]) => [key, String(value ?? '').trim()])),
    })),
  };
}

/** Huella del pedido sin el identificador: un reintento idéntico reutiliza el mismo UUID. */
export function printFingerprint(request: BoxLabelPrintRequest): string {
  const { operacion_id: _ignored, ...rest } = request;
  return JSON.stringify(rest);
}

export function needsReprintReason(error: { status?: number; message?: string }): boolean {
  return error.status === 422 && /reimpresi[oó]n/i.test(error.message ?? '');
}

export function isVersionConflict(error: { status?: number; message?: string }): boolean {
  return error.status === 409 && /El folio cambi[oó]/.test(error.message ?? '');
}

/** La tablet envía ZPL por IP: solo sirven perfiles ZPL (Zebra, o Bixolon en emulación BPL-Z). */
export function ipPrintProfiles<T extends { lenguaje?: string }>(profiles: T[]): T[] {
  return profiles.filter((profile) => profile.lenguaje === 'zpl' || profile.lenguaje === 'bpl-z');
}
