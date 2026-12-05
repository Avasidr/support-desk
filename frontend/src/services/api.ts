import axios from 'axios'
import type { Page } from '../types/api'

export type Params = Record<string, string | number | undefined>
export const api = axios.create({
  baseURL: import.meta.env.VITE_API_URL || 'http://127.0.0.1:8000',
  withCredentials: true,
  withXSRFToken: true,
  timeout: 20000,
  headers: { Accept: 'application/json' },
})

let csrfRefresh: Promise<unknown> | undefined
export function refreshCsrf() {
  csrfRefresh ??= api.get('/sanctum/csrf-cookie').finally(() => { csrfRefresh = undefined })
  return csrfRefresh
}

export async function resource<T>(url: string, signal?: AbortSignal, params?: Params) {
  return (await api.get<{ data: T }>(url, { signal, params })).data.data
}

export async function page<T>(url: string, signal?: AbortSignal, params?: Params) {
  return (await api.get<Page<T>>(url, { signal, params })).data
}

export function statusOf(error: unknown) {
  return axios.isAxiosError(error) ? error.response?.status : undefined
}

export function fieldErrors(error: unknown) {
  if (!axios.isAxiosError(error) || !error.response?.data?.errors) return []
  return Object.keys(error.response.data.errors)
}

export function errorText(error: unknown, fallback = 'No se pudo completar la solicitud. Comprueba la conexión e inténtalo de nuevo.') {
  const messages: Record<number, string> = {
    400: 'La solicitud tiene un formato incorrecto.',
    401: 'La sesión ya no está disponible. Vuelve a iniciar sesión.',
    403: 'La cuenta está inactiva o no tiene permiso para esta operación.',
    404: 'El recurso ya no está disponible o ha cambiado tu acceso.',
    409: 'La operación entra en conflicto con el estado actual. Revisa los datos e inténtalo de nuevo.',
    413: 'La solicitud supera el tamaño máximo.',
    415: 'El servidor no admite ese formato de solicitud.',
    419: 'La verificación de sesión caducó. Revisa el estado antes de volver a enviar.',
    422: 'Revisa los campos indicados y las opciones disponibles.',
    429: 'Se alcanzó el límite de solicitudes. Espera antes de volver a intentarlo.',
  }
  if (axios.isAxiosError(error) && statusOf(error) === 429) {
    const seconds = Number(error.response?.headers['retry-after'])
    if (Number.isFinite(seconds) && seconds > 0) return `Se alcanzó el límite de solicitudes. Espera al menos ${seconds} s.`
  }
  return messages[statusOf(error) ?? 0] ?? fallback
}
