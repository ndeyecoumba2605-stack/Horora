import { apiErrorMessage } from './api';

export function downloadResponse(response, fallbackFilename = 'horora-export') {
  const disposition = response.headers?.['content-disposition'] || '';
  const encodedName = disposition.match(/filename\*=UTF-8''([^;]+)/i)?.[1];
  const plainName = disposition.match(/filename="?([^";]+)"?/i)?.[1];
  const filename = encodedName
    ? decodeURIComponent(encodedName)
    : plainName || fallbackFilename;
  const blob = response.data instanceof Blob ? response.data : new Blob([response.data]);
  const url = window.URL.createObjectURL(blob);
  const link = document.createElement('a');

  link.href = url;
  link.download = filename;
  document.body.appendChild(link);
  link.click();
  link.remove();
  window.setTimeout(() => window.URL.revokeObjectURL(url), 1000);
}

export async function downloadErrorMessage(error, fallback) {
  const data = error?.response?.data;
  if (typeof Blob !== 'undefined' && data instanceof Blob) {
    const text = await data.text();
    try {
      const parsed = JSON.parse(text);
      return apiErrorMessage({ ...error, response: { ...error.response, data: parsed } }, fallback);
    } catch {
      return fallback;
    }
  }

  return apiErrorMessage(error, fallback);
}
