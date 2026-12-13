import { readFileSync } from 'node:fs'
import Fastify from 'fastify'
import { Server } from 'socket.io'
import { io as connect } from 'socket.io-client'
import { expect, it } from 'vitest'
import { registerInternalEvents } from '../src/http/internalEvents.ts'

it('validates, throttles and delivers a real Socket.IO packet to its room', async () => {
  const app = Fastify({ ajv: { customOptions: { removeAdditional: false } } })
  const io = new Server(app.server)
  const file = process.env.CONTRACTS_DIR
    ? process.env.CONTRACTS_DIR + '/events/examples/job.updated.json'
    : new URL('../../../contracts/events/examples/job.updated.json', import.meta.url)
  const event = JSON.parse(readFileSync(file, 'utf8'))
  registerInternalEvents(app, io, 'service', 4)
  io.on('connection', (socket) => {
    socket.join('job:' + event.aggregate_id)
    socket.emit('joined')
  })
  const url = await app.listen({ port: 0, host: '127.0.0.1' })
  const client = connect(url, { autoConnect: false, reconnection: false })
  const post = (payload: object, token = 'service') =>
    app.inject({
      method: 'POST',
      url: '/internal/events',
      payload,
      headers: { authorization: 'Bearer ' + token },
    })
  try {
    const joined = new Promise<void>((resolve) => client.once('joined', resolve))
    client.connect()
    await joined
    expect((await post(event, 'bad')).statusCode).toBe(401)
    const received = new Promise((resolve) => client.once('studio.event', resolve))
    expect((await post(event)).statusCode).toBe(200)
    expect(await received).toEqual(event)
    expect((await post({ ...event, schema_version: 2 })).statusCode).toBe(400)
    expect((await post({ ...event, data: { ...event.data, secret: 'bad' } })).statusCode).toBe(400)
    expect((await post({ ...event, padding: 'x'.repeat(20000) })).statusCode).toBe(413)
    expect((await post(event)).statusCode).toBe(429)
  } finally {
    client.close()
    io.close()
    await app.close()
  }
})
