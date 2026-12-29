// Vacío en local: Vite reenvía /api a Laravel. En producción, https://api.tu-dominio.com.
const base = (import.meta.env.VITE_API_URL ?? '').replace(/\/$/, '');

export class ApiError extends Error {
  constructor(message: string, readonly status: number) {
    super(message);
  }
}

const cookie = (name: string) =>
  document.cookie.split('; ').find((c) => c.startsWith(`${name}=`))?.slice(name.length + 1);

async function request<T>(method: string, path: string, body?: unknown): Promise<T> {
  if (method !== 'GET' && !cookie('XSRF-TOKEN')) await fetch(`${base}/sanctum/csrf-cookie`, { credentials: 'include' });

  const response = await fetch(`${base}/api${path}`, {
    method,
    credentials: 'include',
    headers: {
      Accept: 'application/json',
      ...(body === undefined ? {} : { 'Content-Type': 'application/json' }),
      ...(method === 'GET' ? {} : { 'X-XSRF-TOKEN': decodeURIComponent(cookie('XSRF-TOKEN') ?? '') }),
    },
    body: body === undefined ? undefined : JSON.stringify(body),
  });
  if (response.status === 204) return undefined as T;

  const json = await response.json().catch(() => null);
  if (!response.ok) throw new ApiError(errorText(response.status, json), response.status);
  return json.data as T;
}

function errorText(status: number, json: { message?: string; errors?: Record<string, string[]> } | null): string {
  const first = json?.errors && Object.values(json.errors)[0]?.[0];
  if (first) return first;
  if (status === 419) return 'La sesión caducó. Recarga la página e inténtalo otra vez.';
  if (status === 429) return 'Demasiados intentos. Espera un minuto y vuelve a probar.';
  if (status >= 500) return 'El servidor falló. Inténtalo de nuevo en un momento.';
  return json?.message ?? 'No se pudo completar la acción.';
}

export const api = {
  get: <T>(path: string) => request<T>('GET', path),
  post: <T>(path: string, body: unknown = {}) => request<T>('POST', path, body),
  put: <T>(path: string, body: unknown) => request<T>('PUT', path, body),
  patch: <T>(path: string, body: unknown) => request<T>('PATCH', path, body),
  delete: (path: string) => request<void>('DELETE', path),
};
