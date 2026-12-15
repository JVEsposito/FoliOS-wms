import { BoxLabelDraft, BoxLabelFieldDefinition, BoxLabelFolio, BoxLabelPrint, BoxLabelPrintRequest, BoxLabelProfile, BoxLabelTemplate } from '../domain/etiquetasCaja';
import { ApiError } from './apiError';
import { fetchWithTimeout } from './httpClient';

async function request<T>(baseUrl: string, path: string, token: string, init: RequestInit = {}): Promise<T> {
  const headers = new Headers(init.headers);
  headers.set('Accept', 'application/json');
  headers.set('Authorization', `Bearer ${token}`);
  if (init.body) headers.set('Content-Type', 'application/json');
  let response: Response;
  try { response = await fetchWithTimeout(`${baseUrl}${path}`, { ...init, headers }); }
  catch { throw new ApiError('No hay conexión con el servidor. Reintenta cuando vuelva la red.', 0); }
  const data = await response.json().catch(() => ({}));
  if (!response.ok) {
    const detail = data as { message?: string; errors?: Record<string, string[]> };
    throw new ApiError(Object.values(detail.errors ?? {}).flat()[0] ?? detail.message ?? 'No se pudo completar la operación de etiquetas.', response.status, data);
  }
  return data as T;
}

export async function listBoxLabelTemplates(baseUrl: string, token: string) {
  return request<{ data: BoxLabelTemplate[]; campos: BoxLabelFieldDefinition[] }>(baseUrl, '/api/etiquetas-caja/plantillas', token);
}

export async function listBoxLabelProfiles(baseUrl: string, token: string) {
  return (await request<{ data: BoxLabelProfile[] }>(baseUrl, '/api/etiquetas-caja/perfiles', token)).data;
}

export async function searchBoxLabelFolio(baseUrl: string, token: string, folio: string) {
  return (await request<{ data: BoxLabelFolio[] }>(baseUrl, `/api/etiquetas-caja/folios?folio=${encodeURIComponent(folio)}`, token)).data;
}

export async function getBoxLabelDraft(baseUrl: string, token: string, folioId: string, templateId: string) {
  return (await request<{ data: BoxLabelDraft }>(baseUrl, `/api/etiquetas-caja/folios/${folioId}/borrador?plantilla_id=${encodeURIComponent(templateId)}`, token)).data;
}

export async function createBoxLabelPrint(baseUrl: string, token: string, input: BoxLabelPrintRequest) {
  return request<{ data: BoxLabelPrint; zpl: string }>(baseUrl, '/api/etiquetas-caja/impresiones', token, { method: 'POST', body: JSON.stringify(input) });
}

export async function listBoxLabelPrints(baseUrl: string, token: string, folioId: string) {
  return (await request<{ data: BoxLabelPrint[] }>(baseUrl, `/api/etiquetas-caja/impresiones?folio_id=${encodeURIComponent(folioId)}`, token)).data;
}

/** Informa si el ZPL llegó a la impresora por IP. */
export async function reportBoxLabelPrint(baseUrl: string, token: string, printId: string, result: 'enviado' | 'fallido', message?: string) {
  return request<{ data: BoxLabelPrint }>(baseUrl, `/api/etiquetas-caja/impresiones/${printId}/resultado`, token, {
    method: 'POST', body: JSON.stringify({ resultado: result, mensaje: message?.slice(0, 255) ?? null }),
  });
}
