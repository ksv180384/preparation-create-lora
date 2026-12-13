import Fastify from 'fastify'
import { Server } from 'socket.io'

import { registerInternalEvents } from './http/internalEvents.ts'

import { registerSubscriptions } from './socket/tickets.ts'

export function createApp(logger = false, ticketSecret = process.env.REALTIME_TICKET_SECRET) {
  const app = Fastify({
    logger,
    ajv: { customOptions: { removeAdditional: false, coerceTypes: false } },
  })
  const io = new Server(app.server, { serveClient: false, maxHttpBufferSize: 64 * 1024 })

  registerSubscriptions(io, ticketSecret)
  registerInternalEvents(app, io, process.env.REALTIME_EVENT_TOKEN)
  app.get('/health', async () => ({ status: 'ok' }))
  app.addHook('preClose', async () => {
    io.disconnectSockets(true)
    io.engine.close()
  })
  return app
}
