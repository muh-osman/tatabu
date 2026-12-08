import { useId } from 'react'
import type { TrafficPlatform } from '@/lib/trafficSource'

export function PlatformLogo({ platform }: { platform: Exclude<TrafficPlatform, 'unknown'> }) {
  if (platform === 'tiktok') return <img src="/integrations/tiktok.svg" alt="" className="size-5 shrink-0 object-contain" />
  if (platform === 'snapchat') return <img src="/integrations/snapchat.svg" alt="" className="size-5 shrink-0 object-contain" />
  if (platform === 'facebook' || platform === 'meta') {
    return <img src="/integrations/meta.svg" alt="" className="size-5 shrink-0 object-contain" />
  }
  if (platform === 'google') return <GoogleMark />
  if (platform === 'instagram') return <InstagramMark />
  if (platform === 'whatsapp') return <WhatsAppMark />
  if (platform === 'youtube') return <YouTubeMark />
  return <XMark />
}

function GoogleMark() {
  return (
    <svg viewBox="0 0 24 24" className="size-5 shrink-0" aria-hidden="true">
      <path fill="#4285F4" d="M23.5 12.3c0-.8-.1-1.6-.2-2.3H12v4.4h6.5c-.3 1.5-1.1 2.8-2.4 3.6v3h3.9c2.3-2.1 3.5-5.2 3.5-8.7z" />
      <path fill="#34A853" d="M12 24c3.2 0 5.9-1.1 7.9-2.9l-3.9-3c-1.1.7-2.4 1.2-4 1.2-3.1 0-5.7-2.1-6.6-4.9H1.4v3.1C3.4 21.3 7.4 24 12 24z" />
      <path fill="#FBBC05" d="M5.4 14.4c-.2-.7-.4-1.5-.4-2.4s.1-1.7.4-2.4V6.5H1.4C.5 8.3 0 10.1 0 12s.5 3.7 1.4 5.5l4-3.1z" />
      <path fill="#EA4335" d="M12 4.8c1.7 0 3.3.6 4.5 1.8l3.4-3.4C17.9 1.1 15.2 0 12 0 7.4 0 3.4 2.7 1.4 6.5l4 3.1C6.3 6.8 8.9 4.8 12 4.8z" />
    </svg>
  )
}

function InstagramMark() {
  const id = useId().replace(/:/g, '')
  return (
    <svg viewBox="0 0 24 24" className="size-5 shrink-0" aria-hidden="true">
      <defs>
        <radialGradient id={id} cx="30%" cy="110%" r="120%">
          <stop offset="0%" stopColor="#feda75" />
          <stop offset="45%" stopColor="#d62976" />
          <stop offset="100%" stopColor="#4f5bd5" />
        </radialGradient>
      </defs>
      <rect x="2" y="2" width="20" height="20" rx="6" fill={`url(#${id})`} />
      <circle cx="12" cy="12" r="4.2" fill="none" stroke="#fff" strokeWidth="1.6" />
      <circle cx="17.2" cy="6.8" r="1" fill="#fff" />
    </svg>
  )
}

function WhatsAppMark() {
  return (
    <svg viewBox="0 0 24 24" className="size-5 shrink-0" aria-hidden="true">
      <circle cx="12" cy="12" r="10" fill="#25D366" />
      <path
        fill="#fff"
        d="M12.1 6.4A5.5 5.5 0 0 0 7 14.2l-.5 2.6 2.7-.5a5.5 5.5 0 1 0 2.9-9.9zm3.2 7.8c-.1.4-.7.7-1 .8-.3 0-.6.1-2-.4-1.6-.7-2.6-2.2-2.7-2.3-.1-.1-.9-1.2-.9-2.2s.5-1.5.8-1.7c.2-.2.5-.2.6-.2h.5c.1 0 .3 0 .4.3.2.5.6 1.6.6 1.7.1.1 0 .3-.1.4l-.3.4c-.1.1-.2.2-.1.4.1.2.5.9 1.2 1.4.8.6 1.4.8 1.6.9.2.1.3 0 .4-.1l.5-.6c.1-.2.3-.1.5-.1.2.1 1.2.6 1.4.7.2.1.3.2.3.3 0 .3-.1.8-.3 1.1z"
      />
    </svg>
  )
}

function YouTubeMark() {
  return (
    <svg viewBox="0 0 24 24" className="size-5 shrink-0" aria-hidden="true">
      <rect x="1.5" y="5.5" width="21" height="13" rx="3.5" fill="#FF0033" />
      <path fill="#fff" d="M10 9.2v5.6l5-2.8-5-2.8z" />
    </svg>
  )
}

function XMark() {
  return (
    <svg viewBox="0 0 24 24" className="size-5 shrink-0" aria-hidden="true">
      <circle cx="12" cy="12" r="10" fill="#0f1419" />
      <path fill="#fff" d="M15.8 7.5h1.5l-3.3 3.8 3.9 5.2h-3l-2.3-3.1-2.7 3.1H8.4l3.5-4L8.2 7.5h3.1l2.1 2.8 2.4-2.8z" />
    </svg>
  )
}
