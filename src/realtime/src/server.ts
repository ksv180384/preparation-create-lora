import { createApp } from './app.ts'

const app = createApp(true)
const port = Number(process.env.PORT ?? 3001)
if (!Number.isInteger(port) || port < 1 || port > 65535) {
  app.log.error('PORT must be an integer between 1 and 65535')
  process.exit(2)
}
for (const signal of ['SIGINT', 'SIGTERM'] as const) {
  process.once(signal, async () => {
    await app.close()
  })
}
await app.listen({ host: process.env.HOST ?? '127.0.0.1', port })
