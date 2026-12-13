import { MpCamera, MpPlacementRequest, MpPlan, MpSuggestion } from '../domain/camarasMp';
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
    throw new ApiError(Object.values(detail.errors ?? {}).flat()[0] ?? detail.message ?? 'No se pudo completar la operación del plano.', response.status, data);
  }
  return data as T;
}

export async function listMpCameras(baseUrl: string, token: string) {
  return (await request<{ data: MpCamera[] }>(baseUrl, '/api/materia-prima/camaras', token)).data;
}

export async function getMpPlan(baseUrl: string, token: string, cameraId: string) {
  return (await request<{ data: MpPlan }>(baseUrl, `/api/materia-prima/camaras/${cameraId}/plano`, token)).data;
}

export async function getMpSuggestion(baseUrl: string, token: string, lotId: string, band: number | null) {
  const query = band ? `?banda=${band}` : '';
  return (await request<{ data: MpSuggestion }>(baseUrl, `/api/materia-prima/lotes/${lotId}/sugerencia-ubicacion${query}`, token)).data;
}

/** Ubica o reubica (reemplaza la ubicación completa) y devuelve el plano actualizado. */
export async function placeMpLot(baseUrl: string, token: string, lotId: string, input: MpPlacementRequest, relocate: boolean) {
  return (await request<{ data: MpPlan }>(baseUrl, `/api/materia-prima/lotes/${lotId}/${relocate ? 'reubicar' : 'ubicar'}`, token, {
    method: 'POST', body: JSON.stringify(input),
  })).data;
}
