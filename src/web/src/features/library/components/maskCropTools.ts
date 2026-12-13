import { notify } from '../../../shared/ui/toasts';
import { computed, inject, provide, ref, shallowRef, type InjectionKey } from 'vue';
import { apiFetch } from '../../../shared/api/apiFetch';
import {
  cropProtectionIssue,
  collectionFrameCrop,
  profileTarget,
  marginForOutpaint,
  outpaintEdgeConflict,
  fitCropToMask,
  type FrameCrop,
  type PixelRect,
  type PixelSize,
} from './cropFrame';
import { useCollectionCrop } from '../api/collectionCrop';
import { useFrameAutosave } from './useFrameAutosave';
import { createFrameEditHistory } from './frameEditHistory';
import { useFrameVisibility } from './frameVisibility';
import { apiData } from '../../../shared/api/apiData';
import { loadProfiles, profiles, usePreparationProfile } from '../api/preparationProfiles';

function createMaskCropTools(asset: string, collection: string, draft?: string) {
  const preference = usePreparationProfile(collection);
  const settings = useCollectionCrop(collection);
  const fixedProfile = ref<string>();
  const profileId = computed(() => fixedProfile.value ?? preference.id.value);
  const profile = computed(() => profiles.value.find((row) => row.id === profileId.value));
  const fixedTarget = computed(() =>
    settings.snapshot.value?.crop_resolution
      ? profileTarget(
          settings.snapshot.value.crop_resolution,
          profile.value?.dimension_multiple ?? 1,
        )
      : null,
  );
  const crop = shallowRef<FrameCrop>();
  const storedCrop = shallowRef<FrameCrop | null>(null);
  const history = createFrameEditHistory();
  const gestureStart = shallowRef<FrameCrop>();
  const editingCrop = computed(() => !!gestureStart.value);
  const pendingCropEdit = computed(
    () => !!gestureStart.value && !!crop.value && !sameFrame(gestureStart.value, crop.value),
  );
  const restoredCrop = ref(0);
  function sameFrame(a: FrameCrop, b: FrameCrop) {
    return a.rect.every((n, i) => n === b.rect[i]) && a.target.every((n, i) => n === b.target[i]);
  }
  function applyFrame(frame: FrameCrop) {
    crop.value = frame;
    persistence.schedule();
  }
  function recordCrop(before: FrameCrop, after: FrameCrop) {
    if (!sameFrame(before, after)) {
      history.record({
        kind: 'crop',
        undo: () => applyFrame(before),
        redo: () => applyFrame(after),
      });
    }
  }
  function beginCropEdit() {
    gestureStart.value ??= crop.value;
  }
  function endCropEdit() {
    if (gestureStart.value && crop.value) {
      recordCrop(gestureStart.value, crop.value);
    }
    gestureStart.value = undefined;
  }
  const outpaintDialog = shallowRef<HTMLDialogElement | null>(null);
  const outpaintState = ref<string | null>(null);
  const normalized = ref('');
  const captionFrame = shallowRef<{ frame_item_id: string; frame_artifact_id: string }>();
  const captionFrameLoading = ref(true);
  const maskBounds = shallowRef<PixelRect | null>(null);
  const protection = shallowRef<PixelRect | null>(null);
  const margin = ref(Number(localStorage.getItem('frame-margin:' + asset) ?? 0.02));
  const cropIssue = computed(() =>
    crop.value ? cropProtectionIssue(crop.value.rect, maskBounds.value, protection.value) : null,
  );
  const fittingMargin = computed(() =>
    cropIssue.value?.kind === 'margin' && crop.value && maskBounds.value
      ? marginForOutpaint(crop.value, maskBounds.value)
      : null,
  );
  const edgeConflict = computed(() =>
    crop.value && protection.value
      ? outpaintEdgeConflict(crop.value, protection.value, profile.value?.dimension_multiple ?? 1)
      : null,
  );
  const blockedSides = computed(() =>
    edgeConflict.value ? new Intl.ListFormat('ru').format(edgeConflict.value.sides) : '',
  );
  const guide = computed(() => crop.value?.rect);
  const { visible: showGuide, choose: chooseGuide } = useFrameVisibility('frame-guide', asset);
  const version = ref(0);
  let initialized = false;
  const conflictVersion = ref<number>();
  const persistence = useFrameAutosave(
    async () => {
      if (conflictVersion.value !== undefined) {
        throw new Error('Сохранённая рамка изменилась. Ваши правки ещё не сохранены.');
      }
      const current = crop.value!;
      const response = await apiFetch(`/api/images/${asset}/frame-crop`, {
        method: 'PUT',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          expected_version: version.value,
          rect: current.rect,
          target: current.target,
        }),
      });
      const data = await response.json();
      if (response.status === 409) {
        conflictVersion.value = data.error.current_version;
      }
      if (!response.ok) {
        throw new Error(
          response.status === 409
            ? 'Сохранённая рамка изменилась. Ваши правки ещё не сохранены.'
            : (data.error?.message_ru ?? 'Не удалось сохранить рамку.'),
        );
      }
      version.value = data.data.version;
      storedCrop.value = current;
    },
    (text) => notify(text, 'error'),
  );
  function keepCrop() {
    if (conflictVersion.value !== undefined) {
      version.value = conflictVersion.value;
      conflictVersion.value = undefined;
    }
    return persistence.flush();
  }
  async function initialize(
    source: PixelSize,
    media: string,
    saved: FrameCrop | null,
    revision: number,
  ) {
    normalized.value = media;
    if (initialized) {
      return;
    }
    await Promise.all([loadProfiles(), settings.load()]);
    if (draft) {
      const context = await apiData<{ drafts: { draft: string; profile_id: string }[] }>(
        'images/' + asset + '/frame-drafts',
      );
      fixedProfile.value = context.drafts.find((row) => row.draft === draft)?.profile_id;
    }
    storedCrop.value = saved;
    crop.value = collectionFrameCrop(source, saved, profile.value, fixedTarget.value);
    version.value = revision;
    initialized = true;
  }
  const unsavedResolution = computed(
    () =>
      !!fixedTarget.value &&
      !!crop.value &&
      (!storedCrop.value || !sameFrame(crop.value, storedCrop.value)),
  );
  function saveForProcessing() {
    if (unsavedResolution.value && !persistence.pending.value) {
      persistence.schedule();
    }
    return persistence.flush();
  }
  function update(rect: PixelRect, target?: PixelSize) {
    if (!crop.value) {
      return;
    }
    const current = crop.value;
    const resized = rect[2] !== current.rect[2] || rect[3] !== current.rect[3];
    target ??= resized
      ? profileTarget(current.target, profile.value?.dimension_multiple ?? 1)
      : current.target;
    const next = collectionFrameCrop(
      current.source,
      { source: current.source, target, rect },
      profile.value,
      fixedTarget.value,
    );
    if (!sameFrame(current, next)) {
      applyFrame(next);
      if (!gestureStart.value) {
        recordCrop(current, next);
      }
    }
  }
  function setGuide(value: boolean) {
    showGuide.value = value;
  }
  function restoreCrop(frame: FrameCrop) {
    endCropEdit();
    update([...frame.rect], [...frame.target]);
    setGuide(true);
    restoredCrop.value++;
  }
  function fitToMask(readBounds: () => PixelRect | null) {
    const current = crop.value;
    if (!current) {
      return;
    }
    try {
      const bounds = readBounds();
      if (!bounds) {
        notify('Сначала обозначьте силуэт кистью или загрузите PNG-маску.');
        return;
      }
      const multiple = profile.value?.dimension_multiple ?? 1;
      const target = profileTarget(current.target, multiple);
      const rect = fitCropToMask(current.source, target, bounds, true, multiple);
      if (!rect) {
        notify('Силуэт с запасом не помещается в рамку. Измените пропорции результата.');
        return;
      }
      update(rect, target);
      setGuide(true);
      notify('Рамка по маске · ' + rect[2] + ' × ' + rect[3] + ' пикс.', 'success');
    } catch (e) {
      notify(e instanceof Error ? e.message : 'Не удалось прочитать маску.', 'error');
    }
  }
  return {
    history,
    restoreCrop,
    restoredCrop,
    editingCrop,
    pendingCropEdit,
    beginCropEdit,
    endCropEdit,
    profile,
    profileId,
    crop,
    outpaintDialog,
    outpaintState,
    guide,
    edgeConflict,
    blockedSides,
    margin,
    cropIssue,
    fittingMargin,
    maskBounds,
    protection,
    normalized,
    captionFrame,
    captionFrameLoading,
    cropVersion: version,
    fixedTarget,
    unsavedResolution,
    saveForProcessing,
    savedCrop: () => ({
      frame_crop: storedCrop.value,
      frame_crop_version: version.value,
    }),
    initialize,
    showGuide,
    setGuide,
    toggleGuide: () => chooseGuide(!showGuide.value),
    fitToMask,
    update,
    persistence,
    keepCrop,
    conflictVersion,
  };
}
const key: InjectionKey<ReturnType<typeof createMaskCropTools>> = Symbol('maskCropTools');
export function provideMaskCropTools(asset: string, collection: string, draft?: string) {
  const tools = createMaskCropTools(asset, collection, draft);
  provide(key, tools);
  return tools;
}
export function useMaskCropTools() {
  return inject(key)!;
}
