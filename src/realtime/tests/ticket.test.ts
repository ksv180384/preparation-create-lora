import { createHmac } from 'node:crypto'
import { io } from 'socket.io-client'
import { expect, it } from 'vitest'
import { createApp } from '../src/app.ts'
import { verifyTicket } from '../src/socket/tickets.ts'

it('rejects altered grants, enforces each room and disconnects at expiry', async () => {
  const secret = 'x'.repeat(48)
  const now = Math.floor(Date.now() / 1000)
  const room = 'collection:12345678-4321-4321-8321-000000000001'
  function sign(aud = 'realtime', exp = now + 2) {
    const enc = (x: object) => Buffer.from(JSON.stringify(x)).toString('base64url')
    const body =
      enc({ alg: 'HS256', typ: 'JWT' }) +
      '.' +
      enc({ aud, iss: 'studio-api', sub: 'test-owner', iat: now, exp, rooms: [room] })
    return body + '.' + createHmac('sha256', secret).update(body).digest('base64url')
  }
  const ticket = sign()
  expect(() => verifyTicket(sign('other'), secret, now)).toThrow()
  expect(() => verifyTicket(ticket + 'x', secret, now)).toThrow()
  expect(() => verifyTicket(ticket, secret, now + 2)).toThrow()
  const app = createApp(false, secret)
  const url = await app.listen({ port: 0, host: '127.0.0.1' })
  const client = io(url, { auth: { ticket }, autoConnect: false, reconnection: false })
  try {
    const connected = new Promise<void>((resolve, reject) => {
      client.once('connect', resolve)
      client.once('connect_error', reject)
    })
    client.connect()
    await connected
    expect(await client.emitWithAck('subscribe', room)).toEqual({ ok: true })
    expect(await client.emitWithAck('subscribe', 'owner:notifications')).toEqual({ ok: false })
    await new Promise<void>((resolve) => client.once('disconnect', () => resolve()))
    expect(client.connected).toBe(false)
  } finally {
    client.close()
    await app.close()
  }
})
