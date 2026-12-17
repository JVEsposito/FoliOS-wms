import { useState } from 'react';
import { ActivityIndicator, Pressable, ScrollView, StyleSheet, Text, View } from 'react-native';

import { isFinishedLoad, operatorLoadCounts, operatorLoadDate, operatorLoadLabel, operatorLoadState, type OperatorLoad } from '../../domain/operatorLoads';
import { useOperatorLoadFeed } from '../../hooks/useOperatorLoadFeed';
import type { OperationalTasksApi } from '../../services/operationalTasksApi';
import { operatorTheme as o } from '../../theme/operatorTheme';
import { font } from '../../theme/typography';
import { SagLotAlerts } from '../SagLotAlerts';
import { OperatorPalletProgress } from './OperatorPalletProgress';

type Filter = 'todas' | 'activas' | 'terminadas';

export function OperatorLoadStatus({ api, token, onBack }: { api: OperationalTasksApi; token: string; onBack: () => void }) {
  const { feed, busy, error, checkedAt, refresh } = useOperatorLoadFeed(api, token);
  const [filter, setFilter] = useState<Filter>('todas');
  const [expandedId, setExpandedId] = useState<string | null>(null);
  const all = feed?.data ?? [];
  const active = all.filter((load) => !isFinishedLoad(load));
  const finished = all.filter(isFinishedLoad);
  const loads = filter === 'activas' ? active : filter === 'terminadas' ? finished : [...active, ...finished];
  const zone = feed?.meta.turno.zona_horaria ?? 'America/Santiago';

  return (
    <ScrollView style={styles.screen} contentContainerStyle={styles.content}>
      <View style={styles.header}>
        <Pressable accessibilityRole="button" onPress={onBack} style={styles.button}><Text style={styles.buttonText}>‹ Volver a labores</Text></Pressable>
        <Pressable accessibilityRole="button" disabled={busy} onPress={() => void refresh()} style={styles.button}><Text style={styles.buttonText}>{busy ? 'Actualizando…' : '↻ Actualizar'}</Text></Pressable>
      </View>
      <Text accessibilityRole="header" style={styles.title}>Cargas de la operación</Text>
      <Text style={styles.copy}>Cargas activas y terminadas durante el turno. Toca una carga para ver sus pallets, saldos y ubicación.</Text>
      {feed ? <Text style={styles.turn}>Turno {feed.meta.turno.nombre} · {operatorLoadDate(feed.meta.turno.inicio_at, zone)} a {operatorLoadDate(feed.meta.turno.fin_at, zone)}</Text> : null}
      {checkedAt ? <Text style={styles.copy}>Última actualización: {operatorLoadDate(checkedAt, zone)}{error ? ' · información sin actualizar' : ' · actualización automática'}</Text> : null}
      {error ? <Text accessibilityRole="alert" style={styles.error}>{error}</Text> : null}
      {busy && !feed ? <ActivityIndicator color={o.color.primary} /> : null}
      <View style={styles.filters}>
        {([['todas', `Todas · ${all.length}`], ['activas', `Activas · ${active.length}`], ['terminadas', `Terminadas del turno · ${finished.length}`]] as const).map(([value, label]) => (
          <Pressable key={value} accessibilityRole="button" accessibilityState={{ selected: filter === value }} onPress={() => setFilter(value)} style={[styles.button, filter === value && styles.selected]}><Text style={styles.buttonText}>{label}</Text></Pressable>
        ))}
      </View>
      {feed && !loads.length ? <Text style={styles.copy}>No hay cargas en esta selección.</Text> : null}
      {loads.map((load) => <LoadStatusCard key={load.id} load={load} zone={zone} expanded={expandedId === load.id} onToggle={() => setExpandedId(expandedId === load.id ? null : load.id)} />)}
    </ScrollView>
  );
}

function LoadStatusCard({ load, zone, expanded, onToggle }: { load: OperatorLoad; zone: string; expanded: boolean; onToggle: () => void }) {
  const counts = operatorLoadCounts(load);
  const finished = isFinishedLoad(load);
  const dock = load.camion_en_anden?.anden?.nombre ?? load.anden_previsto?.nombre;
  const reference = operatorLoadLabel(load);
  const plate = load.camion_en_anden?.patente ?? load.cierre?.patente;
  return (
    <View style={styles.card}>
      <Pressable accessibilityRole="button" accessibilityState={{ expanded }} onPress={onToggle} style={styles.cardHeading}>
        <Text style={styles.code}>{reference}</Text>
        <Text style={styles.copy}>{load.estado === 'despachada' && !finished ? 'Todo en andén' : operatorLoadState(load.estado)}</Text>
        <Text style={styles.priority}>Prioridad {load.prioridad} · {expanded ? 'Ocultar detalle −' : 'Ver detalle +'}</Text>
      </Pressable>
      {load.numero_orden_externa && load.numero_orden_externa !== reference ? <Text style={styles.copy}>Orden: {load.numero_orden_externa}</Text> : null}
      {load.estado === 'cancelada'
        ? <Text style={styles.summary}>Carga cancelada · sin asignaciones vigentes</Text>
        : <Text style={styles.summary}>{counts.total} bultos · {counts.dock} fuera de cámara · {counts.shipped} despachados · {counts.pending} pendientes</Text>}
      {!finished ? <OperatorPalletProgress load={load} phase="separacion" /> : null}
      {load.estado !== 'cancelada' ? <OperatorPalletProgress load={load} phase="carguio" /> : null}
      <Text style={styles.copy}>{dock ? `Andén: ${dock}` : 'Andén sin asignar'}{plate ? ` · Camión ${plate}` : ''}</Text>
      {load.camara_objetivo ? <Text style={styles.copy}>Cámara objetivo: {load.camara_objetivo.nombre}</Text> : null}
      {load.incidencias_abiertas ? <Text style={styles.warning}>{load.incidencias_abiertas} incidencias abiertas</Text> : null}
      {!finished ? <SagLotAlerts alerts={load.alertas_sag} /> : null}
      {load.cierre ? <Text style={styles.copy}>Cerrada: {operatorLoadDate(load.cierre.cerrada_at, zone)}</Text> : null}
      {load.cancelada_at ? <Text style={styles.copy}>Cancelada: {operatorLoadDate(load.cancelada_at, zone)}</Text> : null}
      {expanded ? <View style={styles.detail}>
        {reference !== load.codigo ? <Text style={styles.copy}>Código interno · {load.codigo}</Text> : null}
        {load.embarque ? <Text style={styles.copy}>Embarque {load.embarque.codigo}{load.embarque.fecha_programada ? ` · ${load.embarque.fecha_programada} ${load.embarque.hora_programada ?? ''}` : ''}{load.embarque.numeros_externos.length ? ` · Instructivos ${load.embarque.numeros_externos.join(', ')}` : ''}</Text> : null}
        {load.observacion ? <Text style={styles.copy}>Observación: {load.observacion}</Text> : null}
        {load.folios.map((folio) => <View key={folio.asignacion_id} style={styles.folio}>
          <Text style={styles.folioCode}>{folio.numero_folio} · {folio.tipo_bulto === 'saldo' ? 'Saldo' : 'Pallet'} · {operatorLoadState(folio.estado_carga)}</Text>
          {folio.instructivo ? <Text style={styles.copy}>Instructivo {folio.instructivo.numero_externo || folio.instructivo.orden}{folio.instructivo.booking ? ` · Booking ${folio.instructivo.booking}` : ''}</Text> : null}
          <Text style={styles.copy}>{folio.estado_carga === 'despachado' ? 'Despachado de la planta' : folio.ubicacion ? `${folio.ubicacion.camara.nombre} · ${folio.ubicacion.posicion.etiqueta ?? `B${folio.ubicacion.posicion.banda}-P${folio.ubicacion.posicion.posicion}-N${folio.ubicacion.posicion.nivel}`}` : folio.anden ? `En ${folio.anden.nombre}` : 'Sin ubicación de cámara'}</Text>
        </View>)}
      </View> : null}
    </View>
  );
}

const styles = StyleSheet.create({
  screen: { flex: 1, backgroundColor: o.color.canvas },
  content: { padding: 20, gap: 14 },
  header: { flexDirection: 'row', flexWrap: 'wrap', justifyContent: 'space-between', gap: 10 },
  title: { fontFamily: font.heavy, color: o.color.text, fontSize: o.type.title },
  copy: { fontFamily: font.regular, color: o.color.textSecondary, fontSize: o.type.body },
  turn: { fontFamily: font.bold, color: o.color.primaryPressed, fontSize: o.type.body },
  filters: { flexDirection: 'row', flexWrap: 'wrap', gap: 10 },
  button: { minHeight: o.touch.minimum, justifyContent: 'center', padding: 14, borderRadius: o.radius.control, borderWidth: 1, borderColor: o.color.borderStrong, backgroundColor: o.color.surface },
  selected: { borderColor: o.color.primary, backgroundColor: o.color.selected },
  buttonText: { fontFamily: font.bold, color: o.color.primaryPressed, fontSize: o.type.body },
  card: { padding: 18, gap: 8, backgroundColor: o.color.surface, borderWidth: 1, borderColor: o.color.border, borderRadius: o.radius.panel },
  cardHeading: { minHeight: o.touch.minimum, gap: 8, justifyContent: 'center' },
  code: { color: o.color.text, fontSize: o.type.heading },
  priority: { fontFamily: font.bold, color: o.color.primary, fontSize: o.type.small },
  summary: { fontFamily: font.bold, color: o.color.text, fontSize: o.type.body },
  detail: { borderTopWidth: 1, borderTopColor: o.color.border, paddingTop: 14, gap: 12 },
  folio: { gap: 4, paddingVertical: 8 },
  folioCode: { fontFamily: font.bold, color: o.color.text, fontSize: o.type.body },
  error: { fontFamily: font.regular, color: o.color.critical, fontSize: o.type.body },
  warning: { fontFamily: font.bold, color: o.color.warning, fontSize: o.type.body },
});
