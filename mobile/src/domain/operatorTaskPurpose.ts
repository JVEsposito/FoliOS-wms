import type { Folio } from './estiba';
import type { OperationalTask } from './operationalTasks';

export function palletLoadLabel(load: Folio['carga_actual']) {
  return load?.numero_externo?.trim() || load?.codigo || null;
}

// Al despejar un acceso el pallet puede pertenecer a otra carga. Solo traducir
// el código completo que coincide con la asignación vigente de este folio.
export function operatorLoadText(text: string, load: Folio['carga_actual']) {
  const external = load?.numero_externo?.trim();
  if (!external || !text) return text;
  return text.replace(/\bCAR-\d+\b/g, (code) => code === load?.codigo ? external : code);
}


const PURPOSES: Record<string, string> = {
  recepcion_tunel: 'Recepción desde prefrío',
  recepcion_repaletizaje: 'Recepción desde repaletizaje',
  almacenamiento_pallet: 'Almacenamiento de producto',
  concentracion_carga: 'Separación y preparación de carga',
  despacho_directo: 'Despacho de carga',
  preparacion_inspeccion: 'Preparación de inspección SAG / USDA',
  segregacion_retenido: 'Separación de producto retenido',
  movimiento_oportunidad: 'Mejora de ubicación',
  reordenamiento_camara: 'Reordenamiento de cámara',
  desocupacion_camara: 'Desocupación de cámara',
  evacuacion_emergencia: 'Evacuación de emergencia',
  correccion_discrepancia: 'Corrección de una incidencia',
};

/** El propósito pertenece al objetivo principal; el paso puede mover otro pallet para despejarlo. */
export function operatorTaskPurpose(task: OperationalTask) {
  const objectives = task.maniobra?.objetivos ?? [];
  const primary = objectives.find((objective) => objective.es_principal) ?? task.plan;
  const label = PURPOSES[primary.tipo] ?? 'Movimiento operacional';
  const load = task.folio?.carga_actual;
  const display = (text: string) => operatorLoadText(text, load);
  const goal = display(primary.titulo?.trim() || task.maniobra?.titulo || label);
  const reason = primary.motivo?.trim() || (primary === task.plan ? task.plan.motivo?.trim() : '');
  let step: string;
  if (task.tipo_paso_maniobra === 'extraccion_temporal') step = 'Retiro temporal para despejar el acceso';
  else if (task.tipo_paso_maniobra === 'retorno_banda') step = 'Retorno del pallet retirado temporalmente';
  else if (task.tipo_paso_maniobra === 'entrega_anden') step = 'Entrega del pallet en andén';
  else if (task.tipo_movimiento === 'ubicacion_inicial') step = 'Ubicación inicial del pallet';
  else if (task.tipo_movimiento === 'retiro') step = 'Retiro del pallet';
  else step = 'Traslado del pallet a su destino';
  const reentry = task.contexto?.origen_logico === 'reingreso_despacho';
  if (reentry && task.tipo_movimiento === 'ubicacion_inicial') {
    const dock = typeof task.contexto?.anden === 'string' ? ` desde el andén ${task.contexto.anden}` : ' desde el andén';
    step = `Reingreso a cámara${dock}`;
  }
  const acopio = task.contexto?.acopio_carga;
  if (acopio && typeof acopio === 'object' && 'carga_codigo' in acopio && !('despacho_directo' in acopio && acopio.despacho_directo)) {
    step = `Entregar directamente al acopio de ${String(acopio.carga_codigo)}`;
  }

  return {
    label: reentry ? 'Reingreso a cámara' : label,
    goal,
    heading: task.maniobra?.titulo ? display(task.maniobra.titulo) : goal,
    palletLoad: palletLoadLabel(load),
    reason: reason ? display(reason) : null,
    step: display(step),
    otherGoals: [...new Set(objectives.filter((objective) => objective.id !== primary.id)
      .map((objective) => objective.titulo).filter(Boolean).map(display))],
  };
}
