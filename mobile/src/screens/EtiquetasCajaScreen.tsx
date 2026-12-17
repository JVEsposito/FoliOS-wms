import * as Crypto from 'expo-crypto';
import { useEffect, useMemo, useState } from 'react';
import { ActivityIndicator, Pressable, ScrollView, StyleSheet, Text, TextInput, View } from 'react-native';

import { isDirectPrinterAvailable, sendToPrinter, testPrinterConnection } from '../../modules/estiba-printer-socket';
import { FieldHeader } from '../components/field/FieldHeader';
import { AuthSession } from '../domain/estiba';
import {
  BoxLabelDraft, BoxLabelFieldDefinition, BoxLabelLine, BoxLabelPrint, BoxLabelProfile, BoxLabelTemplate,
  buildPrintRequest, correctedKeys, draftLines, ipPrintProfiles, isVersionConflict, needsReprintReason, printFingerprint, totalLabels, validLines,
} from '../domain/etiquetasCaja';
import {
  createBoxLabelPrint, getBoxLabelDraft, listBoxLabelPrints, listBoxLabelProfiles, listBoxLabelTemplates, reportBoxLabelPrint, searchBoxLabelFolio,
} from '../services/etiquetasCajaApi';
import { loadPrinterConfiguration, PrinterConfiguration, savePrinterConfiguration } from '../services/printerConfiguration';
import { colors } from '../theme/colors';
import { font } from '../theme/typography';

// Etiquetas de caja en terreno: una por línea del folio, todo editable, enviadas por IP a la Zebra/Bixolon.
type Props = { auth: AuthSession; baseUrl: string; onLogout: () => void };

function errorMessage(reason: unknown) { return reason instanceof Error ? reason.message : 'No fue posible completar la operación.'; }

export function EtiquetasCajaScreen({ auth, baseUrl, onLogout }: Props) {
  const canManage = auth.usuario.capacidades.puede_gestionar_plantillas_etiqueta_caja === true;
  const deviceId = auth.dispositivo.id;
  const [templates, setTemplates] = useState<BoxLabelTemplate[]>([]);
  const [fields, setFields] = useState<BoxLabelFieldDefinition[]>([]);
  const [profiles, setProfiles] = useState<BoxLabelProfile[]>([]);
  const [templateId, setTemplateId] = useState('');
  const [printer, setPrinter] = useState<PrinterConfiguration>({ name: 'Impresora de cajas', host: '', port: 9100, profileId: '' });
  const [showPrinter, setShowPrinter] = useState(false);
  const [folioText, setFolioText] = useState('');
  const [draft, setDraft] = useState<BoxLabelDraft | null>(null);
  const [lines, setLines] = useState<BoxLabelLine[]>([]);
  const [open, setOpen] = useState<number | null>(null);
  const [reason, setReason] = useState('');
  const [askReason, setAskReason] = useState(false);
  const [saveDefaults, setSaveDefaults] = useState(false);
  const [attempt, setAttempt] = useState<{ fingerprint: string; operationId: string } | null>(null);
  const [history, setHistory] = useState<BoxLabelPrint[]>([]);
  const [busy, setBusy] = useState(true);
  const [error, setError] = useState('');
  const [notice, setNotice] = useState('');

  useEffect(() => { void initialize(); }, [baseUrl, auth.token]);

  async function initialize() {
    setBusy(true);
    try {
      const [catalog, available, saved] = await Promise.all([
        listBoxLabelTemplates(baseUrl, auth.token), listBoxLabelProfiles(baseUrl, auth.token).then(ipPrintProfiles), loadPrinterConfiguration(deviceId),
      ]);
      const active = catalog.data.filter((t) => t.activo !== false);
      setTemplates(active);
      setFields(catalog.campos);
      setProfiles(available);
      setTemplateId((current) => current || active[0]?.id || '');
      if (saved && available.some((p) => p.id === saved.profileId)) setPrinter(saved);
      else {
        setPrinter((current) => ({ ...current, profileId: available[0]?.id ?? '' }));
        setShowPrinter(true);
      }
    } catch (reason) { setError(errorMessage(reason)); }
    finally { setBusy(false); }
  }

  async function openFolio(selectedTemplate = templateId, keep = false) {
    const number = folioText.trim();
    if (!number || !selectedTemplate) return;
    setBusy(true); setError(''); setNotice('');
    try {
      const found = draft && keep ? [draft.folio] : await searchBoxLabelFolio(baseUrl, auth.token, number);
      if (!found.length) {
        setDraft(null); setLines([]);
        setError(`No hay un folio activo ${number} en la temporada para etiquetar.`);
        return;
      }
      const next = await getBoxLabelDraft(baseUrl, auth.token, found[0].id, selectedTemplate);
      setLines((previous) => draftLines(next, keep ? previous : []));
      setDraft(next);
      setAttempt(null); setAskReason(false);
      setHistory(await listBoxLabelPrints(baseUrl, auth.token, next.folio.id));
    } catch (reason) { setError(errorMessage(reason)); }
    finally { setBusy(false); }
  }

  function updateLine(indice: number, change: (line: BoxLabelLine) => BoxLabelLine) {
    setLines((current) => current.map((line) => (line.indice === indice ? change(line) : line)));
  }

  async function savePrinter(test: boolean) {
    setError(''); setNotice('');
    try {
      const saved = await savePrinterConfiguration(deviceId, printer);
      setPrinter(saved);
      if (test) {
        const result = await testPrinterConnection(saved.host, saved.port);
        if (result.status !== 'connected') throw new Error(result.message || 'La impresora no respondió.');
        setNotice(`Impresora ${saved.host}:${saved.port} conectada.`);
      } else setShowPrinter(false);
    } catch (reason) { setError(errorMessage(reason)); }
  }

  async function print() {
    if (!draft || busy) return;
    if (!isDirectPrinterAvailable()) { setError('La impresión IP requiere instalar una APK que incluya el módulo de impresora.'); return; }
    if (!printer.host || !printer.profileId) { setShowPrinter(true); setError('Configura la IP y el perfil de la impresora antes de imprimir.'); return; }
    const base = buildPrintRequest(draft, lines, { profileId: printer.profileId, operationId: '', reason, saveDefaults: canManage && saveDefaults });
    const fingerprint = printFingerprint(base);
    const operationId = attempt?.fingerprint === fingerprint ? attempt.operationId : Crypto.randomUUID();
    setAttempt({ fingerprint, operationId });
    setBusy(true); setError(''); setNotice('');
    try {
      const generated = await createBoxLabelPrint(baseUrl, auth.token, { ...base, operacion_id: operationId });
      const sent = await sendToPrinter(printer.host, printer.port, generated.zpl).catch((reason) => ({ status: 'failed' as const, bytesSent: 0, message: errorMessage(reason) }));
      const ok = sent.status === 'sent';
      await reportBoxLabelPrint(baseUrl, auth.token, generated.data.id, ok ? 'enviado' : 'fallido', ok ? undefined : sent.message).catch(() => undefined);
      setAttempt(null); setReason(''); setAskReason(false); setSaveDefaults(false);
      if (ok) setNotice(`${generated.data.total_etiquetas} etiquetas enviadas a ${printer.name}.`);
      else setError(`Se generaron las etiquetas pero no llegaron a la impresora: ${sent.message}. Revisa la impresora y vuelve a imprimir con motivo.`);
      setHistory(await listBoxLabelPrints(baseUrl, auth.token, draft.folio.id));
    } catch (reason) {
      const failure = reason as { status?: number; message?: string };
      setError(errorMessage(reason));
      if (needsReprintReason(failure)) setAskReason(true);
      if (isVersionConflict(failure)) void openFolio(templateId, true);
    } finally { setBusy(false); }
  }

  const total = totalLabels(lines);
  const ready = validLines(lines) && !!draft;
  const profileName = useMemo(() => profiles.find((p) => p.id === printer.profileId)?.nombre ?? 'sin perfil', [profiles, printer.profileId]);

  return (
    <View style={styles.root}>
      <FieldHeader area="frigorifico" auth={auth} title="Etiquetas de caja" subtitle={printer.host ? `${printer.host} · ${profileName}` : 'Sin impresora'} onLogout={onLogout}>
        <Button title="Impresora" onPress={() => setShowPrinter((v) => !v)} />
      </FieldHeader>
      <ScrollView contentContainerStyle={styles.content} keyboardShouldPersistTaps="handled">
        {showPrinter ? (
          <View style={styles.section}>
            <Text style={styles.sectionTitle}>Impresora por IP (ZPL)</Text>
            <Input label="Nombre" value={printer.name} onChange={(name) => setPrinter({ ...printer, name })} />
            <Input label="IP" value={printer.host} onChange={(host) => setPrinter({ ...printer, host: host.trim() })} placeholder="10.0.0.50" />
            <Input label="Puerto RAW" value={String(printer.port)} onChange={(port) => setPrinter({ ...printer, port: Number(port.replace(/\D/g, '')) || 0 })} numeric />
            <Text style={styles.label}>Perfil</Text>
            <View style={styles.row}>{profiles.map((p) => (
              <Button key={p.id} title={`${p.nombre} · ${p.dpi} dpi`} active={p.id === printer.profileId} onPress={() => setPrinter({ ...printer, profileId: p.id })} />
            ))}</View>
            <View style={styles.row}>
              <Button title="Probar conexión" onPress={() => void savePrinter(true)} />
              <Button title="Guardar" active onPress={() => void savePrinter(false)} />
            </View>
          </View>
        ) : null}

        <View style={styles.section}>
          <Input label="Folio" value={folioText} onChange={setFolioText} placeholder="700006795" numeric onSubmit={() => void openFolio()} />
          <Text style={styles.label}>Plantilla</Text>
          <View style={styles.row}>{templates.map((t) => (
            <Button key={t.id} title={t.nombre} active={t.id === templateId} onPress={() => { setTemplateId(t.id); if (draft) void openFolio(t.id, true); }} />
          ))}</View>
          <Button title="Buscar folio" active onPress={() => void openFolio()} />
        </View>

        {error ? <Text style={styles.error}>{error}</Text> : null}
        {notice ? <Text style={styles.notice}>{notice}</Text> : null}
        {busy ? <ActivityIndicator color={colors.cyan} /> : null}

        {draft ? <Text style={styles.muted}>Folio {draft.folio.numero_folio} · {draft.folio.cantidad_cajas} cajas · {lines.length} {lines.length === 1 ? 'línea' : 'líneas'}. Corrige lo que haga falta: el folio no cambia.</Text> : null}
        {lines.map((line) => {
          const corrected = correctedKeys(line);
          return (
            <View key={line.indice} style={[styles.line, !line.incluir && styles.excluded]}>
              <View style={styles.lineHeader}>
                <View style={styles.grow}>
                  <Text style={styles.lineTitle}>Línea {line.indice + 1} · CSG {line.originales.csg || '—'} · {line.originales.calibre || '—'}</Text>
                  <Text style={styles.muted}>{line.campos.variedad} · {line.campos.fecha_embalaje || 'sin fecha'} · GGN {line.campos.ggn || '—'}</Text>
                </View>
                <Button title={line.incluir ? 'Se imprime' : 'No se imprime'} active={line.incluir} onPress={() => updateLine(line.indice, (l) => ({ ...l, incluir: !l.incluir }))} />
              </View>
              <View style={styles.row}>
                <Input label="Etiquetas" value={String(line.cantidad || '')} numeric onChange={(v) => updateLine(line.indice, (l) => ({ ...l, cantidad: Number(v.replace(/\D/g, '')) || 0 }))} />
                <Button title={open === line.indice ? 'Cerrar datos' : `Editar datos${corrected.length ? ` (${corrected.length} corregidos)` : ''}`} onPress={() => setOpen(open === line.indice ? null : line.indice)} />
                {corrected.length ? <Button title="Restaurar" onPress={() => updateLine(line.indice, (l) => ({ ...l, campos: { ...l.originales } }))} /> : null}
              </View>
              {open === line.indice ? (
                <View style={styles.fields}>{fields.map((field) => (
                  <Input key={field.clave} label={`${field.etiqueta}${field.de_plantilla ? ' (plantilla)' : ''}`} value={line.campos[field.clave] ?? ''}
                    highlight={(line.campos[field.clave] ?? '').trim() !== (line.originales[field.clave] ?? '')}
                    onChange={(v) => updateLine(line.indice, (l) => ({ ...l, campos: { ...l.campos, [field.clave]: ['fecha_embalaje', 'hora'].includes(field.clave) ? v : v.toUpperCase() } }))} />
                ))}</View>
              ) : null}
            </View>
          );
        })}

        {draft ? (
          <View style={styles.section}>
            {askReason ? <Input label="Motivo de reimpresión" value={reason} onChange={setReason} placeholder="Ej.: cajas reembaladas" /> : null}
            {canManage ? <Button title={saveDefaults ? 'Guardará los datos fijos en la plantilla' : 'Guardar datos fijos en la plantilla'} active={saveDefaults} onPress={() => setSaveDefaults((v) => !v)} /> : null}
            <Button title={`Imprimir ${total} ${total === 1 ? 'etiqueta' : 'etiquetas'}`} active disabled={!ready || busy} onPress={() => void print()} />
          </View>
        ) : null}

        {history.length ? (
          <View style={styles.section}>
            <Text style={styles.sectionTitle}>Historial del folio</Text>
            {history.slice(0, 8).map((item) => (
              <Text key={item.id} style={styles.fact}>
                {item.created_at ? new Date(item.created_at).toLocaleString('es-CL') : ''} · {item.total_etiquetas} etiquetas · {item.usuario ?? ''}
                {item.resultado_envio === 'fallido' ? ' · NO LLEGÓ A LA IMPRESORA' : item.resultado_envio === 'enviado' ? ' · enviada' : ''}
                {item.motivo_reimpresion ? ` · ${item.motivo_reimpresion}` : ''}
              </Text>
            ))}
          </View>
        ) : null}
      </ScrollView>
    </View>
  );
}

function Input({ label, value, onChange, placeholder, numeric = false, highlight = false, onSubmit }: {
  label: string; value: string; onChange: (value: string) => void; placeholder?: string; numeric?: boolean; highlight?: boolean; onSubmit?: () => void;
}) {
  return (
    <View style={styles.inputBox}>
      <Text style={[styles.label, highlight && styles.highlightText]}>{label}</Text>
      <TextInput accessibilityLabel={label} value={value} onChangeText={onChange} placeholder={placeholder} placeholderTextColor={colors.muted}
        keyboardType={numeric ? 'number-pad' : 'default'} autoCapitalize="characters" autoCorrect={false} onSubmitEditing={onSubmit}
        style={[styles.input, highlight && styles.inputHighlight]} />
    </View>
  );
}

function Button({ title, onPress, active = false, disabled = false }: { title: string; onPress: () => void; active?: boolean; disabled?: boolean }) {
  return <Pressable accessibilityRole="button" disabled={disabled} onPress={onPress} style={[styles.button, active && styles.buttonActive, disabled && styles.disabled]}><Text style={[styles.buttonText, active && styles.buttonTextActive]}>{title}</Text></Pressable>;
}

const styles = StyleSheet.create({
  root: { flex: 1, backgroundColor: colors.background },
  content: { padding: 18, gap: 14, paddingBottom: 48 },
  row: { flexDirection: 'row', flexWrap: 'wrap', gap: 8, alignItems: 'flex-end' },
  grow: { flex: 1, minWidth: 200 },
  section: { backgroundColor: colors.panel, borderColor: colors.border, borderWidth: 1, borderRadius: 12, padding: 14, gap: 10 },
  sectionTitle: { color: colors.text, fontSize: 16, fontFamily: font.heavy },
  muted: { fontFamily: font.regular, color: colors.muted, fontSize: 12, lineHeight: 18 },
  error: { color: colors.red, fontSize: 13, lineHeight: 19, fontFamily: font.bold },
  notice: { fontFamily: font.regular, color: colors.green, fontSize: 13, lineHeight: 19 },
  fact: { fontFamily: font.regular, color: colors.text, fontSize: 13, lineHeight: 19 },
  line: { padding: 14, gap: 10, borderWidth: 1, borderColor: colors.border, borderRadius: 12, backgroundColor: colors.panel },
  excluded: { opacity: 0.55 },
  lineHeader: { flexDirection: 'row', flexWrap: 'wrap', gap: 10, alignItems: 'center' },
  lineTitle: { color: colors.text, fontSize: 17, fontFamily: font.heavy },
  fields: { flexDirection: 'row', flexWrap: 'wrap', gap: 10 },
  inputBox: { minWidth: 150, flexGrow: 1, flexBasis: 150, gap: 4 },
  label: { color: colors.muted, fontFamily: font.bold, fontSize: 12 },
  highlightText: { color: colors.amber },
  input: { borderWidth: 1, borderColor: colors.border, borderRadius: 8, paddingHorizontal: 10, paddingVertical: 9, color: colors.text, fontFamily: font.medium, fontSize: 15, backgroundColor: colors.panelStrong },
  inputHighlight: { borderColor: colors.amber },
  button: { borderColor: colors.cyanDark, borderWidth: 1, borderRadius: 8, paddingVertical: 11, paddingHorizontal: 14, backgroundColor: colors.panelStrong, minHeight: 44, justifyContent: 'center' },
  buttonActive: { backgroundColor: colors.cyan, borderColor: colors.cyan },
  disabled: { opacity: 0.5 },
  buttonText: { color: colors.text, fontFamily: font.bold, fontSize: 13 },
  buttonTextActive: { color: colors.accentText },
});
