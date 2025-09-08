import Echo from 'laravel-echo'
import Pusher from 'pusher-js'
Pusher.logToConsole = true
window.Pusher = Pusher

export default new Echo({
  broadcaster: 'pusher',
  key: import.meta.env.VITE_PUSHER_APP_KEY,
  wsHost: import.meta.env.VITE_PUSHER_HOST,
  wsPort: Number(import.meta.env.VITE_PUSHER_PORT),
  forceTLS: false,              // in dev
  enabledTransports: ['ws'],
  disableStats: true,
  cluster: 'mt1',
})
