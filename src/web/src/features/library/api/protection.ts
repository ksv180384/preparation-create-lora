import { apiFetch } from '../../../shared/api/apiFetch';
import type { FrameCrop, PixelRect } from '../components/cropFrame';

export type CurrentMask = { id: string; margin: number; bounds: PixelRect };
type Protection = {
  version: number;
  normalized: string | null;
  mask: CurrentMask | null;
  crop: FrameCrop | null;
  crop_version: number;
};
export type MaskSnapshot = { version: number; maskId: string | null };

export async function readProtection(asset: string, signal?: AbortSignal): Promise<Protection> {
  const response = await apiFetch(`/api/images/${asset}/protection`, { signal });
  if (!response.ok) {
    throw new Error('Не удалось загрузить защитную маску.');
  }
  return response.json();
}

export class MaskChanged extends Error {
  constructor(readonly version: number) {
    super(
      'Сохранённая маска уже изменилась. Откройте кадр заново, чтобы проверить её перед заменой.',
    );
  }
}

export async function writeProtection(asset: string, data: FormData, base: MaskSnapshot) {
  let expected = base.version;
  for (;;) {
    data.set('expected_version', String(expected));
    const response = await apiFetch(`/api/images/${asset}/protection`, {
      method: 'POST',
      body: data,
    });
    if (response.status !== 409) {
      const result = await response.json();
      if (!response.ok) {
        throw new Error(
          result.error?.field_errors?.mask?.[0] ??
            result.error?.message_ru ??
            'Не удалось сохранить маску.',
        );
      }
      return { mask: result.data as CurrentMask | null, version: expected + 1 };
    }
    const current = await readProtection(asset);
    if ((current.mask?.id ?? null) !== base.maskId) {
      throw new MaskChanged(current.version);
    }
    // Retry an unrelated frame change once. The server still checks the version on each write.
    if (expected !== base.version || expected === current.version) {
      throw new Error('Версия кадра снова изменилась. Повторите сохранение маски.');
    }
    expected = current.version;
  }
}
