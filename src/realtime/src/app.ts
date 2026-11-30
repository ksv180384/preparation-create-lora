import Fastify from 'fastify'
import { Server } from 'socket.io'

export function createApp(logger = false) {
  const app = Fastify({ logger })
  const io = new Server(app.server, { serveClient: false, maxHttpBufferSize: 64 * 1024 })

  // На этапе каркаса билеты ещё не выдаются. Подписки откроются вместе с их проверкой.
  io.use((_socket, next) => next(new Error('TICKET_REQUIRED')))
  app.get('/health', async () => ({ status: 'ok' }))
  app.addHook('preClose', async () => {
    io.disconnectSockets(true)
    io.engine.close()
  })
  return app
}
