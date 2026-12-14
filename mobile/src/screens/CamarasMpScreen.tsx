import * as Crypto from 'expo-crypto';
import { useEffect, useMemo, useState } from 'react';
import { ActivityIndicator, Pressable, ScrollView, StyleSheet, Text, View } from 'react-native';

import { FieldHeader } from '../components/field/FieldHeader';
import { MpCamera, MpLot, MpPlan, MpSuggestion, lotStatus, needsCoverConfirmation, placementRequest, sortLotsForWork, suggestionSummary } from '../domain/camarasMp';
import { AuthSession } from '../domain/estiba';
import { getMpPlan, getMpSuggestion, listMpCameras, placeMpLot } from '../services/camarasMpApi';
import { colors } from '../theme/colors';
import { font } from '../theme/typography';

// Plano de estiba de cámaras MP en terreno: quien deja el lote lo registra en el momento, con sugerencia y aviso de tapado.
type Props = { auth: AuthSession; baseUrl: string; onLogout: () => void };
type Placement = { lot: MpLot; band: number | null; suggestion: MpSuggestion | null; operationId: string; confirm: boolean };

const PALETTE = ['#5FD3E6', '#F3B94F', '#6FD6A0', '#C9A0FF', '#FF8B7B', '#7DBCEB', '#E3D27A', '#9AD0C2'];

function errorMessage(reason: unknown) { return reason instanceof Error ? reason.message : 'No fue posible completar la operación.'; }

export function CamarasMpScreen({ auth, baseUrl, onLogout }: Props) {
  const canView = auth.usuario.capacidades.puede_ver_plano_camaras_mp === true;
  const canPlace = auth.usuario.capacidades.puede_ubicar_lotes_camara_mp === true;
  const [cameras, setCameras] = useState<MpCamera[]>([]);
  const [cameraId, setCameraId] = useState<string | null>(null);
  const [plan, setPlan] = useState<MpPlan | null>(null);
  const [busy, setBusy] = useState(true);
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState('');
  const [notice, setNotice] = useState('');
  const [placement, setPlacement] = useState<Placement | null>(null);

  const clientColor = useMemo(() => {
    const ids = [...new Set((plan?.lotes ?? []).map((lot) => lot.cliente.id))];
    return (clientId: string) => PALETTE[Math.max(0, ids.indexOf(clientId)) % PALETTE.length];
  }, [plan]);

  useEffect(() => { if (canView) void loadCameras(); }, [baseUrl, auth.token, canView]);

  async function loadCameras() {
    setBusy(true); setError('');
    try {
      const list = await listMpCameras(baseUrl, auth.token);
      setCameras(list);
      const selected = cameraId ?? list.find((camera) => camera.configurado)?.id ?? list[0]?.id ?? null;
      setCameraId(selected);
      setPlan(selected ? await getMpPlan(baseUrl, auth.token, selected) : null);
    } catch (reason) { setError(errorMessage(reason)); }
    finally { setBusy(false); }
  }

  async function selectCamera(id: string) {
    setCameraId(id); setPlacement(null); setBusy(true); setError('');
    try { setPlan(await getMpPlan(baseUrl, auth.token, id)); }
    catch (reason) { setError(errorMessage(reason)); }
    finally { setBusy(false); }
  }

  async function openPlacement(lot: MpLot, band: number | null = null) {
    setError(''); setNotice('');
    const operationId = placement?.lot.id === lot.id ? placement.operationId : Crypto.randomUUID();
    setPlacement({ lot, band, suggestion: null, operationId, confirm: false });
    try {
      const suggestion = await getMpSuggestion(baseUrl, auth.token, lot.id, band);
      // Una sugerencia distinta es otra operación; la misma conserva el identificador para reintentar o confirmar.
      setPlacement((current) => current && current.lot.id === lot.id ? {
        ...current, band, suggestion, confirm: false,
        operationId: JSON.stringify(current.suggestion?.columnas) === JSON.stringify(suggestion.columnas) ? current.operationId : Crypto.randomUUID(),
      } : current);
    } catch (reason) { setError(errorMessage(reason)); }
  }

  async function confirmPlacement() {
    if (!placement?.suggestion || saving) return;
    setSaving(true); setError('');
    const relocate = placement.lot.ubicados > 0 && placement.lot.sin_ubicar === 0;
    try {
      const updated = await placeMpLot(baseUrl, auth.token, placement.lot.id, placementRequest(placement.suggestion, placement.operationId, placement.confirm), relocate);
      setPlan(updated); setPlacement(null);
      setNotice(`${placement.lot.numero_lote} quedó registrado en el plano.`);
    } catch (reason) {
      const failure = reason as { status?: number; message?: string };
      setError(errorMessage(reason));
      if (needsCoverConfirmation(failure)) setPlacement((current) => current ? { ...current, confirm: true } : current);
    } finally { setSaving(false); }
  }

  if (!canView) return <View style={styles.center}><Text style={styles.error}>Tu cuenta no tiene acceso al plano de cámaras MP.</Text><Button title="Salir" onPress={onLogout} /></View>;

  const height = plan?.camara.altura_maxima_bins ?? 0;
  const summary = placement?.suggestion ? suggestionSummary(placement.suggestion) : null;

  return (
    <View style={styles.root}>
      <FieldHeader area="materia-prima" auth={auth} title="Cámaras MP" subtitle={plan ? `${plan.camara.codigo} · altura ${height} bins` : undefined} onLogout={onLogout}>
        <Button title="Actualizar" onPress={() => void loadCameras()} />
      </FieldHeader>
      <ScrollView contentContainerStyle={styles.content}>
        <View style={styles.row}>{cameras.map((camera) => (
          <Button key={camera.id} active={camera.id === cameraId} title={`${camera.codigo}${camera.lotes_sin_ubicar ? ` · ${camera.lotes_sin_ubicar} sin ubicar` : ''}`} onPress={() => void selectCamera(camera.id)} />
        ))}</View>
        {error ? <Text style={styles.error}>{error}</Text> : null}
        {notice ? <Text style={styles.notice}>{notice}</Text> : null}
        {busy ? <ActivityIndicator color={colors.cyan} /> : null}
        {plan && !plan.configurado ? <Text style={styles.muted}>Esta cámara no tiene plano. Pide que configuren sus bandas, posiciones y altura en bins.</Text> : null}

        {placement ? (
          <View style={styles.section}>
            <Text style={styles.eyebrow}>{placement.lot.ubicados > 0 && placement.lot.sin_ubicar === 0 ? 'Reubicar' : 'Ubicar'} en el plano</Text>
            <Text style={styles.sectionTitle}>{placement.lot.numero_lote} · {placement.lot.cliente.nombre}</Text>
            <View style={styles.row}>
              <Button title="Sugerencia" active={placement.band === null} onPress={() => void openPlacement(placement.lot, null)} />
              {plan?.bandas.map((band) => <Button key={band.numero} title={`B${String(band.numero).padStart(2, '0')}`} active={placement.band === band.numero} onPress={() => void openPlacement(placement.lot, band.numero)} />)}
            </View>
            {summary ? <>
              {summary.lines.map((line) => <Text key={line} style={styles.fact}>{line}</Text>)}
              {summary.missing > 0 ? <Text style={styles.warning}>No hay espacio para todo: quedan {summary.missing} bins sin ubicar.</Text> : null}
              {summary.cover ? <Text style={styles.warning}>{summary.cover}</Text> : null}
              <View style={styles.row}>
                <Button title="Cancelar" onPress={() => setPlacement(null)} />
                <Button title={placement.confirm ? 'Confirmar y tapar' : `Ubicar ${summary.bins} bins`} active disabled={saving || summary.bins === 0} onPress={() => void confirmPlacement()} />
              </View>
            </> : <ActivityIndicator color={colors.cyan} />}
          </View>
        ) : null}

        {plan?.configurado ? (
          <View style={styles.section}>
            <Text style={styles.sectionTitle}>Plano · el frente está a la derecha</Text>
            <ScrollView horizontal>
              <View style={styles.grid}>{plan.bandas.map((band) => (
                <View key={band.numero} style={styles.band}>
                  <Text style={styles.bandName}>B{String(band.numero).padStart(2, '0')}</Text>
                  {band.columnas.map((column) => (
                    <View key={column.posicion_id} style={[styles.column, column.frente && styles.columnFront]} accessibilityLabel={`${column.etiqueta}: ${column.ocupados} de ${height}`}>
                      <View style={styles.stack}>{column.pila.map((piece) => (
                        <View key={`${piece.lote_id}-${piece.orden}`} style={[styles.piece, { flex: piece.bins, backgroundColor: clientColor(piece.cliente.id) }]}><Text numberOfLines={1} style={styles.pieceText}>{piece.numero_lote}</Text></View>
                      ))}{column.libres > 0 ? <View style={{ flex: column.libres }} /> : null}</View>
                      <Text style={styles.columnLabel}>P{String(column.posicion).padStart(2, '0')} · {column.ocupados}/{height}</Text>
                    </View>
                  ))}
                </View>
              ))}</View>
            </ScrollView>
          </View>
        ) : null}

        {plan ? sortLotsForWork(plan.lotes).map((lot) => {
          const status = lotStatus(lot);
          return (
            <View key={lot.id} style={[styles.lot, { borderLeftColor: clientColor(lot.cliente.id) }]}>
              <View style={styles.lotHeader}>
                <View style={styles.grow}><Text style={styles.lotTitle}>{lot.numero_lote}</Text><Text style={styles.muted}>{lot.cliente.nombre} · {lot.saldo} bins</Text></View>
                <Text style={status.tone === 'warning' ? styles.warning : styles.ok}>{status.text}</Text>
                {canPlace && plan.configurado ? <Button title={lot.ubicados > 0 && lot.sin_ubicar === 0 ? 'Reubicar' : 'Ubicar'} onPress={() => void openPlacement(lot)} /> : null}
              </View>
            </View>
          );
        }) : null}
      </ScrollView>
    </View>
  );
}

function Button({ title, onPress, active = false, disabled = false }: { title: string; onPress: () => void; active?: boolean; disabled?: boolean }) {
  return <Pressable accessibilityRole="button" disabled={disabled} onPress={onPress} style={[styles.button, active && styles.buttonActive, disabled && styles.disabled]}><Text style={[styles.buttonText, active && styles.buttonTextActive]}>{title}</Text></Pressable>;
}

const styles = StyleSheet.create({
  root: { flex: 1, backgroundColor: colors.background },
  content: { padding: 18, gap: 14, paddingBottom: 48 },
  center: { flex: 1, justifyContent: 'center', alignItems: 'center', gap: 16, backgroundColor: colors.background },
  row: { flexDirection: 'row', flexWrap: 'wrap', gap: 8, alignItems: 'center' },
  grow: { flex: 1 },
  eyebrow: { color: colors.cyan, fontSize: 12, fontFamily: font.heavy, textTransform: 'uppercase', letterSpacing: 0.7 },
  muted: { fontFamily: font.regular, color: colors.muted, fontSize: 12, lineHeight: 18 },
  error: { color: colors.red, fontSize: 13, lineHeight: 19, fontFamily: font.bold },
  notice: { fontFamily: font.regular, color: colors.green, fontSize: 13, lineHeight: 19 },
  warning: { color: colors.amber, fontSize: 13, lineHeight: 19, fontFamily: font.bold },
  ok: { color: colors.green, fontSize: 13, fontFamily: font.bold },
  section: { backgroundColor: colors.panel, borderColor: colors.border, borderWidth: 1, borderRadius: 12, padding: 14, gap: 10 },
  sectionTitle: { color: colors.text, fontSize: 16, fontFamily: font.heavy },
  fact: { fontFamily: font.mono, color: colors.text, fontSize: 14 },
  grid: { gap: 10 },
  band: { flexDirection: 'row', alignItems: 'flex-end', gap: 6 },
  bandName: { width: 40, color: colors.text, fontFamily: font.heavy, alignSelf: 'center' },
  column: { width: 70, gap: 4, alignItems: 'center', padding: 2, borderRadius: 8 },
  columnFront: { borderWidth: 2, borderColor: colors.cyan },
  stack: { width: '100%', height: 120, flexDirection: 'column-reverse', backgroundColor: colors.free, borderColor: colors.freeBorder, borderWidth: 1, borderRadius: 6, overflow: 'hidden' },
  piece: { justifyContent: 'center', alignItems: 'center', borderTopWidth: 1, borderTopColor: colors.background },
  pieceText: { color: colors.accentText, fontFamily: font.heavy, fontSize: 11, paddingHorizontal: 2 },
  columnLabel: { color: colors.muted, fontFamily: font.medium, fontSize: 11 },
  lot: { padding: 14, borderWidth: 1, borderLeftWidth: 6, borderColor: colors.border, borderRadius: 12, backgroundColor: colors.panel },
  lotHeader: { flexDirection: 'row', flexWrap: 'wrap', justifyContent: 'space-between', gap: 12, alignItems: 'center' },
  lotTitle: { color: colors.text, fontSize: 19, fontFamily: font.heavy },
  button: { borderColor: colors.cyanDark, borderWidth: 1, borderRadius: 8, paddingVertical: 11, paddingHorizontal: 14, backgroundColor: colors.panelStrong, minHeight: 44, justifyContent: 'center' },
  buttonActive: { backgroundColor: colors.cyan, borderColor: colors.cyan },
  disabled: { opacity: 0.5 },
  buttonText: { color: colors.text, fontFamily: font.bold, fontSize: 13 },
  buttonTextActive: { color: colors.accentText },
});
