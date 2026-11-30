# LoRA Dataset Studio

Локальная студия подготовки изображений: Vue 3 + Laravel + Python + PostgreSQL +
Fastify/Socket.IO. Целевой адрес http://localhost:8800.
Каркас S01 включает страницу диагностики, Laravel API, Python worker и realtime-сервис.

## Документы

- [План](PLAN.md), [этапы](docs/plan/STAGES.md), [прогресс](docs/plan/PROGRESS.md)
- [Среда](docs/environment.md), [версии](docs/versions.md)
- [Архитектура](docs/architecture/README.md), [решения](docs/decisions/README.md)
- Структура и стиль компонентов — [Laravel API](src/api/README.md), [Vue](src/web/README.md), [Python worker](src/worker/README.md), [Fastify/Socket.IO](src/realtime/README.md)
- [Правила разработки](CONTRIBUTING.md), [Trello](docs/plan/TRELLO_BACKLOG.md)

## Работа в WSL

Из корня проекта в WSL с запущенным Docker Desktop:

```sh
bash scripts/start
```

При первой установке скрипт создаёт отсутствующие локальные файлы окружения и ключ Laravel, устанавливает зависимости из lock-файлов, собирает TypeScript и применяет миграции к настроенной PostgreSQL. Для существующей БД используются её реквизиты из корневого `.env`. Для чистого запуска оставь создание этого файла скрипту либо самостоятельно задай `DB_PASSWORD`. Сервисы запускаются через [docker-compose.yml](docker-compose.yml).

Открой [LoRA Dataset Studio](http://localhost:8800). Vue запрашивает у Laravel состояние PostgreSQL и realtime. Worker проверяет готовность API через внутренний listener. LM Studio и ComfyUI для запуска каркаса не требуются.

```sh
docker compose ps
docker compose logs --tail=50 pcl-php pcl-worker pcl-realtime
docker compose stop
docker compose up -d --wait
```

Для пересборки после изменения зависимостей или исходников повтори `bash scripts/start`. Команды разработки приведены в README компонентов. Текущий объём проверок записан в [журнале проекта](docs/plan/PROGRESS.md).

## Целевая структура

Весь код приложения размещается в подготовленной папке src:

    src/
      api/          Laravel
      web/          Vue 3
      worker/       Python
      realtime/     Node/Fastify/Socket.IO
    infra/          Dockerfile и Nginx
    contracts/      Контракты API и событий
    profiles/       Профили подготовки датасетов
    scripts/        Команды обслуживания
    docs/           Документация
    docker-compose.yml
    .env.example
    README.md

Старые пустые заготовки apps/ и services/ не являются целевыми путями; код в них не добавлять.

## Правила работы ИИ

См. [AGENTS.md](AGENTS.md): любые операции Git, включая status/diff/log, требуют отдельного явного разрешения на конкретную операцию. Правки файлов не разрешают коммит или push.

