# Выбор версий — LDS-002

Целевые линии выбраны 12 ноября 2026. Фактические версии каркасов сверены 30 ноября по lock-файлам и запущенным контейнерам.
Ранее записанные Docker 24, Node 20 и «CUDA 12.1 подтверждена» не соответствовали измерениям.
Предыдущий рабочий текст сохранён в archive/versions-before-s00.md.

| Компонент | Версия | Где зафиксирована или проверена |
| --- | --- | --- |
| PHP | 8.5.13 | `infra/docker/php.dockerfile` |
| Laravel | 13.43.0 | `src/api/composer.lock` |
| Composer | 2.11.2 в проверенном образе | `composer --version` внутри `pcl-php`. Dockerfile выбирает линию 2.x. |
| Node | 24.22.3 LTS | `.node-version`, образ realtime в Compose |
| Vue / TypeScript | 3.5.46 / 5.9.3 | `src/web/package-lock.json` |
| Vite / Router / Pinia | 7.3.8 / 4.6.5 / 3.0.4 | `src/web/package-lock.json` |
| Fastify / Socket.IO | 5.12.8 / 4.8.4 | `src/realtime/package-lock.json`, клиент тестов Socket.IO 4.8.4 |
| Python | 3.12.16 | `.python-version`, образ worker в Compose, зависимости в `src/worker/uv.lock` |
| PostgreSQL | 17.12 | Образ и digest в `docker-compose.yml` |
| Nginx | 1.30.7 | Версия проверена через `nginx -v`, digest в `docker-compose.yml` |
| PyTorch / CUDA runtime / CV | не выбраны | S08: матрица конкретной модели и реальная GPU-проба |
| LM Studio / ComfyUI | внешний установленный runtime | версии/workflow фиксировать при интеграции |

Python 3.12 используется для CPU-каркаса. Совместимость пакетов inference и GPU проверяется на этапе S08.

## Основания (проверено 12 ноября 2026)

- Laravel 13 требует PHP >=8.3: https://laravel.com/framework/docs/13.x/deployment
- Поддержка PHP: https://www.php.net/supported-versions.php ; исходная 8.5.13: https://www.php.net/downloads.php?version=8.5
- Node 24.22.3 LTS: https://nodejs.org/en/blog/release/v24.22.3
- Vue tooling: https://vuejs.org/guide/quick-start.html
- Vite требует Node 20.19+ / 22.12+: https://vite.dev/guide/
- Fastify LTS следует поддерживаемым Node LTS: https://github.com/fastify/fastify/blob/main/docs/Reference/LTS.md
- Socket.IO 4: https://socket.io/docs/v4/
- Python 3.12.16: https://www.python.org/downloads/release/python-31216/
- PostgreSQL 17 поддерживается до ноября 2029: https://www.postgresql.org/support/versioning/

## Правила обновлений

Коммитить composer.lock, package-lock.json и Python lock с точными зависимостями/хешами.
Не использовать latest и плавающие production-образы. Обновление — отдельная задача с
changelog, проверкой совместимости и обновлением матрицы. Не переносить автоматически
обновление модели/workflow на существующие датасеты.
