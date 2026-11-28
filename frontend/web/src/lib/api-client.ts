import { readAccessToken } from "@/lib/auth-token";
import { platform } from "@/lib/platform";

type LaravelError = { message?: string; errors?: Record<string, string[]> };

/** Calls the Laravel API as the signed-in user and throws the first validation message on failure. */
export async function apiRequest<T = unknown>(path: string, options: { method?: string; body?: unknown } = {}): Promise<T> {
  const isForm = options.body instanceof FormData;
  const headers: Record<string, string> = { Accept: "application/json", Authorization: `Bearer ${readAccessToken()}` };
  if (options.body !== undefined && !isForm) headers["Content-Type"] = "application/json";
  const response = await fetch(`${platform.apiUrl}${path}`, {
    method: options.method ?? (options.body === undefined ? "GET" : "POST"),
    headers,
    body: options.body === undefined ? undefined : isForm ? (options.body as FormData) : JSON.stringify(options.body),
  });
  if (response.status === 204) return undefined as T;
  const body = await response.json().catch(() => ({}));
  if (!response.ok) throw new Error(firstError(body as LaravelError));
  return body as T;
}

/** Downloads a protected file with the user's token and opens it in a new tab. */
export async function openProtectedFile(path: string): Promise<void> {
  const response = await fetch(`${platform.apiUrl}${path}`, { headers: { Authorization: `Bearer ${readAccessToken()}` } });
  if (!response.ok) throw new Error(firstError(await response.json().catch(() => ({}))));
  const url = URL.createObjectURL(await response.blob());
  window.open(url, "_blank", "noopener");
  setTimeout(() => URL.revokeObjectURL(url), 60_000);
}

export function errorText(error: unknown): string {
  return error instanceof Error ? error.message : "Something went wrong. Please try again.";
}

function firstError(body: LaravelError): string {
  return Object.values(body.errors ?? {})[0]?.[0] ?? body.message ?? "Request failed.";
}

/** Zimbabwe has no daylight saving, so Harare is always UTC+02:00. */
export function harareInputToIso(value: string): string {
  return `${value}:00+02:00`;
}

export function formatHarare(iso: string): string {
  return new Intl.DateTimeFormat("en-ZW", { timeZone: "Africa/Harare", weekday: "short", day: "numeric", month: "short", hour: "2-digit", minute: "2-digit", hour12: false }).format(new Date(iso));
}
