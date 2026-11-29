# Архитектура S00

Vue → Nginx → Laravel → PostgreSQL.
Python получает ProcessingJobItem через internal HTTP, пишет только attempts и сообщает Laravel.
Laravel публикует immutable artifacts и transactional outbox → Fastify → Socket.IO → Vue.
LM Studio и ComfyUI — внешние локальные AI через адаптер Python, общий GPU-slot.
Файлы — локальное хранилище WSL; в БД метаданные и версии.
Единственный публичный listener: 127.0.0.1:8800. Внутренние маршруты не открывать браузеру.
Сбой realtime не отменяет HTTP-сохранение; восстановление через snapshot.
Подробные схемы: ../plan/DATA_MODEL.md и ../plan/CONTRACTS.md.

Внутреннее устройство Laravel описано в [руководстве API](../../src/api/README.md). Обоснование границ модулей и роли Actions приведено в [ADR-006](../decisions/ADR-006-laravel-modules.md).

Карта файлов и порядок разработки остальных компонентов приведены в руководствах [Vue](../../src/web/README.md), [Python worker](../../src/worker/README.md) и [Fastify/Socket.IO](../../src/realtime/README.md). Основание для разделения кода зафиксировано в [ADR-007](../decisions/README.md#adr-007-структура-web-worker-и-realtime).
