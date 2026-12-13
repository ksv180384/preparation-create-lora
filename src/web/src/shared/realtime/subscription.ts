import { io, type Socket } from 'socket.io-client';
import { apiFetch } from '../api/apiFetch';
import { forgetSession, openSession } from '../api/session';

type Status = 'connecting' | 'online' | 'offline';

export function subscribe(
  rooms: string[],
  status: (state: Status) => void,
  receive?: (event: unknown) => void,
): () => void {
  let socket: Socket | undefined;
  let timer: ReturnType<typeof setTimeout>;
  let closed = false;

  function disconnect() {
    socket?.removeAllListeners();
    socket?.disconnect();
    socket = undefined;
  }

  function retry() {
    if (closed) {
      return;
    }
    disconnect();
    clearTimeout(timer);
    status('offline');
    timer = setTimeout(connect, 5000);
  }

  async function connect() {
    clearTimeout(timer);
    disconnect();
    if (closed) {
      return;
    }
    status('connecting');
    try {
      await openSession();
      const response = await apiFetch('/api/realtime/ticket', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ rooms }),
      });
      if (!response.ok) {
        if (response.status === 401 || response.status === 419) {
          forgetSession();
        }
        throw new Error('Ticket request failed');
      }
      const { data } = await response.json();
      if (closed) {
        return;
      }
      const client = io({
        auth: { ticket: data.ticket },
        reconnection: false,
        autoConnect: false,
        forceNew: true,
      });
      socket = client;
      client.on('connect_error', retry);
      client.on('disconnect', retry);
      if (receive) {
        client.on('studio.event', receive);
      }
      client.on('connect', async () => {
        try {
          const replies = await Promise.all(
            rooms.map((room) => client.timeout(4000).emitWithAck('subscribe', room)),
          );
          if (socket !== client) {
            return;
          }
          if (!replies.every((reply) => reply?.ok === true)) {
            retry();
            return;
          }
          status('online');
          timer = setTimeout(connect, Math.max(1000, data.expires_at * 1000 - Date.now() - 30000));
        } catch {
          if (socket === client) {
            retry();
          }
        }
      });
      client.connect();
    } catch {
      retry();
    }
  }
  void connect();
  return () => {
    closed = true;
    clearTimeout(timer);
    disconnect();
  };
}
