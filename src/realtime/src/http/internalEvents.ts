import { createHash, timingSafeEqual } from 'node:crypto'
import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { fileURLToPath } from 'node:url'
import type { FastifyInstance } from 'fastify'
import type { Server } from 'socket.io'

type Envelope = {
  type: string
  event_id: string
  correlation_id: string
  aggregate_type: string
  aggregate_id: string
  collection_id: string
}

export function registerInternalEvents(
  app: FastifyInstance,
  io: Server,
  token: string | undefined,
  limit = 120,
) {
  const root =
    process.env.CONTRACTS_DIR ?? fileURLToPath(new URL('../../../../contracts', import.meta.url))
  const schema = JSON.parse(readFileSync(resolve(root, 'events/envelope.schema.json'), 'utf8'))
  const digest = (value: string) => createHash('sha256').update(value).digest()
  const expected = token ? digest('Bearer ' + token) : null
  let windowStarted = Date.now()
  let accepted = 0

  app.post<{ Body: Envelope }>(
    '/internal/events',
    {
      bodyLimit: 16 * 1024,
      schema: { body: schema },
      onRequest: async (request, reply) => {
        if (!expected || !timingSafeEqual(expected, digest(request.headers.authorization ?? ''))) {
          return reply.code(401).send({ code: 'UNAUTHENTICATED' })
        }
        if (Date.now() - windowStarted >= 1000) {
          windowStarted = Date.now()
          accepted = 0
        }
        if (++accepted > limit) {
          return reply.header('Retry-After', '1').code(429).send({ code: 'RATE_LIMIT' })
        }
      },
    },
    async (request) => {
      const event = request.body
      request.log.info(
        {
          event_id: event.event_id,
          correlation_id: event.correlation_id,
          aggregate_id: event.aggregate_id,
        },
        'event.accepted',
      )
      const rooms = ['collection:' + event.collection_id]
      if (event.aggregate_type === 'job') {
        rooms.push('job:' + event.aggregate_id)
      }
      const owner = request.headers['x-notification-owner']
      if (
        typeof owner === 'string' &&
        /^[a-f0-9-]{36}$/i.test(owner) &&
        (event.aggregate_type === 'job' || event.type === 'caption.proposed')
      ) {
        rooms.push('owner:notifications:' + owner)
      }
      io.to(rooms).emit('studio.event', event)
      return { accepted: true }
    },
  )
}
