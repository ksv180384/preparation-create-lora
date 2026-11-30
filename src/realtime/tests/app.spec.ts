import { io } from 'socket.io-client'
import { expect, it } from 'vitest'
import { createApp } from '../src/app.ts'

it('serves health and keeps subscriptions closed until tickets are supported', async () => {
  const app = createApp()
  const url = await app.listen({ port: 0, host: '127.0.0.1' })
  const client = io(url, { reconnection: false, autoConnect: false })
  try {
    expect((await app.inject('/health')).json()).toEqual({ status: 'ok' })
    const reason = new Promise<string>((resolve) => {
      client.once('connect_error', (error) => resolve(error.message))
    })
    client.connect()
    expect(await reason).toBe('TICKET_REQUIRED')
  } finally {
    client.close()
    await app.close()
  }
})
