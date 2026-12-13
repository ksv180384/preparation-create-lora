import { toolkitPanels, type ToolkitField, type ToolkitValues } from './aiToolkitPanels';

export type ToolkitModel = {
  id: string;
  preset: string;
  arch: string;
  checkpoint: string;
  settings: ToolkitValues;
  note: string;
  source: string;
};

const docs = 'https://ostris.com/docs/ai-toolkit/models/';
const toolkitPresets =
  'https://github.com/ostris/ai-toolkit/blob/main/extensions_built_in/diffusion_models/ui.tsx';
const controlInputs: ToolkitValues = {
  'Control Dataset 1': 'Оставить пустым',
  'Control Dataset 2': 'Оставить пустым',
  'Control Dataset 3': 'Оставить пустым',
  'Control Images': 'Оставить пустыми',
};
const cachedCaptions: ToolkitValues = {
  'Cache Text Embeddings': 'Вкл.',
  'Caption Dropout Rate': '0',
};

export const toolkitModels: ToolkitModel[] = [
  {
    id: 'flux2-klein-9b',
    preset: 'FLUX.2-klein-base-9B',
    arch: 'flux2_klein_9b',
    checkpoint: 'black-forest-labs/FLUX.2-klein-base-9B',
    settings: { ...controlInputs, 'Match Target Res': 'Выкл.', Width: '512', Height: '512' },
    note: 'Для загрузки весов примите условия на странице Base 9B и передайте HF_TOKEN с правом чтения в окружение AI Toolkit. При ошибке CUDA out of memory проверьте свободную видеопамять и попробуйте Layer Offloading.',
    source: docs + 'flux2-klein-9b',
  },
  {
    id: 'flux2-klein-4b',
    preset: 'FLUX.2-klein-base-4B',
    arch: 'flux2_klein_4b',
    checkpoint: 'black-forest-labs/FLUX.2-klein-base-4B',
    settings: {
      ...controlInputs,
      'Match Target Res': 'Выкл.',
      'Linear Rank': '16',
      Steps: '1000',
      'Save Every': '100',
      'Max Step Saves to Keep': '2',
      'Disable Sampling': 'Вкл.',
      'Sample Every': '100',
      Width: '512',
      Height: '512',
    },
    note: 'Если в экспорте есть train.yaml, откройте README.txt. Из папки экспорта запустите python prepare-trainer.py с путём к каталогу кеша вне экспорта. Запишите выведенный путь в PCL_TRAIN_ROOT, а путь к файлу весов Base 4B из manifest.json — в PCL_KLEIN_BASE. Из каталога AI Toolkit запустите python run.py /полный/путь/train.yaml. Для этого шаблона студия проверила чтение YAML и кадрирование загрузчиком.',
    source: docs + 'flux2-klein-4b',
  },
  {
    id: 'flux1',
    preset: 'FLUX.1',
    arch: 'flux',
    checkpoint: 'black-forest-labs/FLUX.1-dev',
    settings: {
      'Low VRAM': null,
      'Layer Offloading': null,
      'Linear Rank': '16',
      'Timestep Type': 'Sigmoid',
      'Sample Steps': '20',
    },
    note: 'Для загрузки FLUX.1-dev примите условия доступа на странице весов и задайте HF_TOKEN для AI Toolkit.',
    source: docs + 'flux',
  },
  {
    id: 'flux2-dev',
    preset: 'FLUX.2',
    arch: 'flux2',
    checkpoint: 'black-forest-labs/FLUX.2-dev',
    settings: {
      ...controlInputs,
      ...cachedCaptions,
      'Match Target Res': 'Выкл.',
      'Sample Steps': '25',
    },
    note: 'Пресет использует текстовый энкодер Mistral Small 3.1 24B. Предусмотрите место для энкодера и весов FLUX.2-dev.',
    source: docs + 'flux2',
  },
  {
    id: 'flux3-image-klein',
    preset: 'FLUX.3 Image Klein (base)',
    arch: 'flux3',
    checkpoint: 'black-forest-labs/flux-3-image-klein-base',
    settings: {
      ...controlInputs,
      'Match Target Res': 'Вкл.',
      Transformer: 'convrot8',
      'Text Encoder': 'convrot8',
      'Timestep Type': 'Shift',
      'Guidance Scale': '3.5',
      'Sample Steps': '28',
    },
    note: 'Выберите Base в группе моделей Image. Для датасета из пар изображение–подпись оставьте поля Control Images пустыми.',
    source: toolkitPresets,
  },
  {
    id: 'qwen-image',
    preset: 'Qwen-Image',
    arch: 'qwen_image',
    checkpoint: 'Qwen/Qwen-Image',
    settings: {
      ...cachedCaptions,
      'Linear Rank': '16',
      'Guidance Scale': '3',
      'Sample Steps': '25',
    },
    note: 'Для генерации по TXT выберите исходный пресет Qwen-Image. Пресеты Edit предназначены для обучения с управляющими изображениями.',
    source: docs + 'qwen-image',
  },
  {
    id: 'z-image-turbo',
    preset: 'Z-Image Turbo (w/ Training Adapter)',
    arch: 'zimage:turbo',
    checkpoint: 'Tongyi-MAI/Z-Image-Turbo',
    settings: {
      'Training Adapter Path':
        'ostris/zimage_turbo_training_adapter/zimage_turbo_training_adapter_v2.safetensors',
      Steps: '3000',
      'Guidance Scale': '1',
      'Sample Steps': '9',
    },
    note: 'Здесь показано обучение непосредственно на Turbo. В профиле студии кандидатом для обучения также указана базовая Z-Image. Для её весов выберите пресет Z-Image, архитектуру zimage и Tongyi-MAI/Z-Image.',
    source: docs + 'zimage-turbo',
  },
  {
    id: 'minimax-h3-image',
    preset: 'MiniMax-H3-Image',
    arch: 'minimax_h3_image',
    checkpoint: 'Comfy-Org/MiniMax-H3-Image',
    settings: {
      ...controlInputs,
      ...cachedCaptions,
      'Low VRAM': 'Выкл.',
      Transformer: 'convrot8',
      'Text Encoder': 'nvfp4',
      'Linear Rank': '16',
      'Timestep Type': 'Shift',
      'Training Adapter Path':
        'ostris/minimax_h3_training_adapter/minimax_h3_image_training_adapter_v1.safetensors',
      'network.network_kwargs.ignore_if_contains': '["adaln_proj"]',
      Resolutions: '1024',
      Width: '2048',
      Height: '2048',
      'Guidance Scale': '1',
      'Sample Steps': '6',
    },
    note: 'Для исходной MiniMaxAI/MiniMax-H3-Image тренер использует сборку весов Comfy-Org. Для обучения по подписям оставьте пути Control Images пустыми.',
    source: toolkitPresets,
  },
];

function valueFor(model: ToolkitModel, [label, fallback]: ToolkitField) {
  if (label === 'Model Architecture') {
    return model.preset;
  }
  if (label === 'Name or Path') {
    return model.checkpoint;
  }
  const override = model.settings[label];
  return override === undefined ? fallback : override;
}

export function panelsForModel(model: ToolkitModel) {
  return toolkitPanels.map((panel) => ({
    title: panel.title,
    wide: 'wide' in panel,
    columns: panel.columns
      .map((column) =>
        column.flatMap((field: ToolkitField) => {
          const [label, , help] = field;
          const value = valueFor(model, field);
          if (value === null) {
            return [];
          }
          const variants = new Set(toolkitModels.map((entry) => valueFor(entry, field)));
          return [{ label, value, help, varies: variants.size > 1 }];
        }),
      )
      .filter((column) => column.length),
  }));
}
