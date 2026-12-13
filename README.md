# LoRA Dataset Studio

Локальная студия для подготовки датасетов изображений. Создайте коллекцию, импортируйте кадры и подписи, проверьте результат в редакторе и опубликуйте версию датасета для экспорта в папку или ZIP. Для этого достаточно базовой установки на CPU. Автоматические подписи, поиск 3D-фигур и генерацию фона можно подключить позже.

## Установка с нуля

### 1. Подготовьте Docker и Ubuntu

На Windows используйте Docker Desktop с Linux-контейнерами и Ubuntu в WSL 2. Если WSL ещё не установлен, откройте PowerShell от имени администратора и выполните:

```powershell
wsl --install -d Ubuntu
```

Перезагрузите компьютер, если установщик попросит. Откройте Ubuntu и создайте пользователя Linux. Команда `wsl --list --verbose` в PowerShell должна показать версию `2` напротив Ubuntu. [Установка WSL](https://learn.microsoft.com/windows/wsl/install)

Установите и запустите Docker Desktop. В **Settings → General** включите **Use the WSL 2 based engine**, а в **Resources → WSL Integration** разрешите доступ для Ubuntu и примените изменения. [Скачать Docker Desktop для Windows](https://docs.docker.com/desktop/setup/install/windows-install/) · [Настройка WSL Integration](https://docs.docker.com/desktop/features/wsl/)

На компьютере с Ubuntu Linux достаточно Docker Engine с плагином Compose и прав на запуск контейнеров от своего пользователя. Все дальнейшие команды выполняются в Bash в Ubuntu. [Установка Docker Engine и Compose](https://docs.docker.com/engine/install/ubuntu/)

```bash
docker version
docker compose version
openssl version
```

У первой команды должны быть разделы `Client` и `Server`. Если в Ubuntu отсутствуют OpenSSL или curl, установите их командой `sudo apt update && sudo apt install -y openssl curl`. Для первого запуска понадобится интернет. PHP, Composer, Node.js, Python и uv устанавливаются внутри контейнеров.

### 2. Подготовьте исходники

Распакуйте **полный комплект исходников** в домашний каталог Linux, например в `~/projects/preparation-create-lora.local`. Можно открыть домашний каталог Ubuntu из Проводника Windows командой `explorer.exe .`, выполненной в терминале Ubuntu. Включите скрытые файлы при копировании. В корне должны находиться `docker-compose.yml`, `scripts/`, `src/`, `template/` и файлы из проверки ниже.

```bash
cd ~/projects/preparation-create-lora.local
ls -d docker-compose.yml scripts/start .env.example src/api/.env.example \
  .node-version .python-version template/assets/build/studio.css
```

Файл `src/worker/models/nanodet.onnx` нужен штатному детектору людей и CPU-тестам. В рабочем комплекте он лежит рядом с лицензией. Команда из корня проекта проверит, что это полные веса:

```bash
echo '4b82da9944b88577175ee23a459dce2e26e6e4be573def65b1055dc2d9720186  src/worker/models/nanodet.onnx' | sha256sum --check
```

Ожидаемый результат — `OK`. Если файл отсутствует или контрольная сумма отличается, скачайте оригинал OpenCV под локальным именем `nanodet.onnx` и повторите проверку. [Файл NanoDet в OpenCV Zoo](https://huggingface.co/opencv/object_detection_nanodet/blob/main/object_detection_nanodet_2022nov.onnx)

```bash
curl -fL --retry 3 'https://huggingface.co/opencv/object_detection_nanodet/resolve/5bfd47077350a726ad440dd7bd1e1e35e8ebcfb2/object_detection_nanodet_2022nov.onnx' \
  -o src/worker/models/nanodet.onnx
```

### 3. Запустите студию

```bash
bash scripts/start
```

Запускайте скрипт из учётной записи, которой принадлежит каталог проекта. На чистой установке он сам создаст корневой `.env` с паролем PostgreSQL и внутренними токенами, а также `src/api/.env` с ключом шифрования Laravel. Копировать шаблоны вручную не требуется. Если вы уже создали корневой `.env` из шаблона, заполните `DB_PASSWORD` перед запуском. Для существующей базы используйте её прежний пароль и исходный `APP_KEY`.

Скрипт загружает образы Docker и пакеты Composer, npm и Python по lock-файлам, собирает интерфейс и realtime-сервис, применяет миграции и запускает обработчики очереди. Дождитесь завершения команды. Образы и пакеты кешируются для повторных запусков. [Скрипт запуска](scripts/start) · [Состав сервисов](docker-compose.yml)

### 4. Проверьте результат

```bash
docker compose ps
curl -fsS http://localhost:8800/api/health
```

Откройте [библиотеку коллекций](http://localhost:8800). При первой установке библиотека пуста. Создайте коллекцию и импортируйте JPEG, PNG или WebP. Чтобы добавить готовую подпись, выберите вместе с изображением одноимённый TXT в UTF-8, например `portrait.jpg` и `portrait.txt`. Состояние PostgreSQL и realtime видно в [диагностике](http://localhost:8800/system/status), а весь путь до экспорта описан в [справке студии](http://localhost:8800/help).

## Дополнительные модели и сервисы

Подключайте только то, что нужно для вашей работы. Веса YOLOE читает Python-обработчик студии. Моделями для подписей управляет LM Studio, а моделями для дорисовки — ComfyUI.

### Поиск 3D-фигур и масок · YOLOE

На Linux/WSL x86-64 скачайте веса из закреплённого релиза. В комплекте проекта уже есть второй входной файл — визуальные эталоны `src/worker/models/yoloe-visual.npy`. Следующие команды проверят веса и подключат YOLOE при успешной проверке. [Скачать YOLOE-26m-seg](https://github.com/ultralytics/assets/releases/download/v8.4.0/yoloe-26m-seg.pt) · [Происхождение весов и эталонов](src/worker/models/README.md)

```bash
curl -fL --retry 3 'https://github.com/ultralytics/assets/releases/download/v8.4.0/yoloe-26m-seg.pt' \
  -o src/worker/models/yoloe-26m-seg.pt.part &&
echo '585f5ec9028fd358035da8d860c27c56be285a795cba2076fba536a4391c2c83  src/worker/models/yoloe-26m-seg.pt.part' | sha256sum --check &&
mv src/worker/models/yoloe-26m-seg.pt.part src/worker/models/yoloe-26m-seg.pt &&
bash scripts/start
```

При наличии весов скрипт установит дополнительные пакеты, в том числе PyTorch. Если в WSL доступна NVIDIA, он подключит GPU к контейнеру. Для явного выбора CPU используйте `YOLOE_DEVICE=cpu bash scripts/start` вместо последней строки. В коллекции откройте «Анализ коллекции» и запустите «Найти 3D-фигуры и маски · YOLOE». [Инструкция для обработчика](src/worker/README.md)

### Автоматические подписи · LM Studio

1. Установите LM Studio на хосте. В каталоге приложения скачайте модель с поддержкой изображений. В проекте проверена Qwen3.5 9B в квантизации Q4_K_M. [Скачать LM Studio](https://lmstudio.ai/download) · [Модель Qwen3.5 9B](https://lmstudio.ai/qwen/qwen3.5-9b) · [Результаты проверки в студии](docs/evaluation/VLM.md)
2. Загрузите модель, откройте **Developer** и запустите локальный API-сервер. Запишите порт и идентификатор загруженной модели. Сервер должен быть доступен из контейнера worker. [Локальный сервер LM Studio](https://lmstudio.ai/docs/developer/core/server)
3. В коллекции откройте «Модельные сервисы». В разделе LM Studio укажите идентификатор модели и адрес с суффиксом `/v1`. Для Docker Desktop и порта 1234 это `http://host.docker.internal:1234/v1`. Если сервер требует токен, введите его в соответствующее поле. Нажмите «Сохранить настройки», затем «Проверить подключение». Выберите импортированный кадр и нажмите «Проверить изображение».

### Расширение фона · ComfyUI

Установите ComfyUI на хосте. Для поставляемого графа FLUX.2 [klein] 9B FP8 нужны три файла. Поместите их в соответствующие подпапки каталога `models` вашей установки ComfyUI. Для загрузки основной модели Hugging Face попросит войти и принять условия автора. [Установка ComfyUI для Windows](https://docs.comfy.org/installation/desktop/windows) · [Граф, который использует студия](profiles/workflows/background-flux2-klein-9b-v1.json)

| Файл | Куда положить в ComfyUI | Источник |
| --- | --- | --- |
| `flux-2-klein-9b-fp8.safetensors` | `models/diffusion_models/` | [Black Forest Labs](https://huggingface.co/black-forest-labs/FLUX.2-klein-9b-fp8/tree/main) |
| `qwen_3_8b_fp8mixed.safetensors` | `models/text_encoders/` | [Текстовый энкодер Comfy-Org](https://huggingface.co/Comfy-Org/flux2-klein-9B/resolve/main/split_files/text_encoders/qwen_3_8b_fp8mixed.safetensors) |
| `flux2-vae.safetensors` | `models/vae/` | [VAE Comfy-Org](https://huggingface.co/Comfy-Org/flux2-dev/resolve/main/split_files/vae/flux2-vae.safetensors) |

1. Запустите ComfyUI с установленными моделями. В разделе коллекции «Модельные сервисы → ComfyUI · расширение фона» сохраните адрес его API, доступный из контейнеров. Для Docker Desktop и порта 8188 это `http://host.docker.internal:8188`.
2. Нажмите «Проверить установленный workflow». Студия сверит нужные узлы и имена моделей. При генерации обработчик передаёт изображения через API ComfyUI. [Проверка интеграции и графа](docs/evaluation/TRAINER_AND_COMFY.md)

При переносе старой установки сохраните также `models/checkpoints/realisticVisionV51_v51VAE.safetensors`, если в ней остались задания с графом `background-sd15-v1`. Новые задания используют три файла из таблицы. [Граф прежних заданий](profiles/workflows/background-sd15-v1.json)

Чтобы дополнительно просматривать и очищать временные файлы ComfyUI из студии, создайте по подпапке `studio` в рабочих каталогах `input` и `output` ComfyUI. В корневом `.env` проекта укажите их абсолютные пути со стороны WSL. Например, для установки в `C:\ComfyUI`:

```dotenv
COMFY_STUDIO_INPUT_DIR=/mnt/c/ComfyUI/input/studio
COMFY_STUDIO_OUTPUT_DIR=/mnt/c/ComfyUI/output/studio
```

Повторите `bash scripts/start`, чтобы Compose подключил обе папки. Их содержимое для обслуживания доступно на [странице файлов ComfyUI](http://localhost:8800/system/comfy-files).

## Повторный запуск и диагностика

| Задача | Команда из корня проекта |
| --- | --- |
| Остановить сервисы, сохранив библиотеку и БД | `docker compose stop` |
| Запустить остановленные контейнеры с прежними настройками | `docker compose start` |
| Применить изменения в коде, зависимостях или конфигурации | `bash scripts/start` |
| Посмотреть состояние и последние сообщения | `docker compose ps -a` и `docker compose logs --tail=80` |
| Выполнить CPU-проверки после установки | `bash scripts/check` |

Если Docker сообщает, что порт 8800 занят, освободите его и повторите запуск. Если скрипт обнаружил таблицы и просит исходный `APP_KEY`, восстановите `src/api/.env` из копии этой установки. Ключ нужен для чтения сохранённых токенов. PostgreSQL хранит данные в томе Compose `pgdata`, а оригиналы, артефакты и экспорты по умолчанию находятся в `src/api/storage/app/studio/`. Для переноса используйте резервную копию, включающую обе части и ключи. [Резервная копия и восстановление](docs/operations/BACKUP.md) · [Обновление и откат](docs/operations/UPDATE.md)

## Разработка

Код приложения расположен в `src/`. Инфраструктура Docker и Nginx — в `infra/`, контракты API и событий — в `contracts/`, профили подготовки — в `profiles/`, команды обслуживания — в `scripts/`. Каталог `template/` содержит автономный макет и ресурсы, которые использует сборка Vue. Старые `apps/` и `services/` зарезервированы.

- Устройство компонентов и команды разработки — [Laravel API](src/api/README.md), [Vue](src/web/README.md), [Python worker](src/worker/README.md), [Fastify/Socket.IO](src/realtime/README.md).
- Архитектура и история решений — [архитектура](docs/architecture/README.md), [решения](docs/decisions/README.md), [среда](docs/environment.md), [версии](docs/versions.md).
- План и проверки — [план](PLAN.md), [этапы](docs/plan/STAGES.md), [прогресс](docs/plan/PROGRESS.md), [матрица приёмки T01–T22](docs/acceptance.md), [Trello](docs/plan/TRELLO_BACKLOG.md). Команда `bash scripts/check` проверяет форматирование, типы, тесты и обе сборки TypeScript. Для PHPUnit создаётся временная PostgreSQL. В GitHub Actions те же команды доступны в ручном workflow «CPU checks».
- Порядок работы — [правила разработки](CONTRIBUTING.md) и [инструкции для ИИ](AGENTS.md). Любая операция Git требует отдельного явного разрешения пользователя.
