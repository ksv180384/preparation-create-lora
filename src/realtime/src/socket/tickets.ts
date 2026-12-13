import { createHmac, timingSafeEqual } from 'node:crypto'
import type { Server } from 'socket.io'

type Grant = { aud: string; iss: string; sub: string; iat: number; exp: number; rooms: string[] }
const uuid = '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}'
const roomPattern = new RegExp('^(?:owner:notifications|(?:job|collection):' + uuid + ')$', 'i')

export function verifyTicket(ticket: unknown, secret: string | undefined, now: number): Grant {
  if (typeof ticket !== 'string' || ticket.length > 8192 || !secret || secret.length < 32) {
    throw new Error('TICKET_REQUIRED')
  }
  const parts = ticket.split('.')
  if (parts.length !== 3 || parts.some((p) => !p || !/^[\w-]+$/.test(p))) {
    throw new Error('INVALID_TICKET')
  }
  const [header, body, signature] = parts
  const expected = createHmac('sha256', secret)
    .update(header + '.' + body)
    .digest('base64url')
  if (
    expected.length !== signature.length ||
    !timingSafeEqual(Buffer.from(expected), Buffer.from(signature))
  ) {
    throw new Error('INVALID_TICKET')
  }
  const algorithm = JSON.parse(Buffer.from(header, 'base64url').toString('utf8'))
  const grant = JSON.parse(Buffer.from(body, 'base64url').toString('utf8'))
  if (
    algorithm?.alg !== 'HS256' ||
    algorithm.typ !== 'JWT' ||
    grant?.aud !== 'realtime' ||
    grant.iss !== 'studio-api' ||
    typeof grant.sub !== 'string' ||
    !Number.isSafeInteger(grant.iat) ||
    !Number.isSafeInteger(grant.exp) ||
    grant.iat > now ||
    grant.exp <= now ||
    grant.exp <= grant.iat ||
    grant.exp - grant.iat > 300 ||
    !Array.isArray(grant.rooms) ||
    grant.rooms.length > 32 ||
    !grant.rooms.every((room: unknown) => typeof room === 'string' && roomPattern.test(room))
  ) {
    throw new Error('INVALID_TICKET')
  }
  return grant
}

export function registerSubscriptions(io: Server, secret: string | undefined) {
  io.use((socket, next) => {
    try {
      socket.data.grant = verifyTicket(
        socket.handshake.auth.ticket,
        secret,
        Math.floor(Date.now() / 1000),
      )
      next()
    } catch {
      next(new Error(socket.handshake.auth.ticket ? 'INVALID_TICKET' : 'TICKET_REQUIRED'))
    }
  })
  io.on('connection', (socket) => {
    const grant: Grant = socket.data.grant
    const expiry = setTimeout(
      () => socket.disconnect(true),
      Math.max(0, grant.exp * 1000 - Date.now()),
    )
    socket.once('disconnect', () => clearTimeout(expiry))
    socket.on('subscribe', async (room: unknown, ack: unknown) => {
      if (typeof ack !== 'function') {
        return
      }
      if (
        Date.now() >= grant.exp * 1000 ||
        typeof room !== 'string' ||
        !grant.rooms.includes(room)
      ) {
        ack({ ok: false })
        return
      }
      await socket.join(room === 'owner:notifications' ? room + ':' + grant.sub : room)
      ack({ ok: true })
    })
  })
}
