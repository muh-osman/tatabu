import { CircleHelp } from 'lucide-react'
import { useEffect, useLayoutEffect, useRef, useState } from 'react'
import { createPortal } from 'react-dom'

const WIDTH = 256
const GAP = 8

export function InfoTip({ label, text }: { label: string; text: string }) {
  const [open, setOpen] = useState(false)
  const buttonRef = useRef<HTMLButtonElement>(null)
  const tipRef = useRef<HTMLSpanElement>(null)
  const [box, setBox] = useState({ top: -9999, left: 0, dir: 'rtl' as 'rtl' | 'ltr' })

  useLayoutEffect(() => {
    if (!open) return

    function place() {
      const anchor = buttonRef.current
      const panel = tipRef.current
      if (!anchor || !panel) return
      const rect = anchor.getBoundingClientRect()
      const dir = getComputedStyle(anchor).direction === 'rtl' ? 'rtl' : 'ltr'
      let left = dir === 'rtl' ? rect.left : rect.right - WIDTH
      let top = rect.bottom + GAP
      const height = panel.offsetHeight
      if (top + height > window.innerHeight - GAP) top = Math.max(GAP, rect.top - height - GAP)
      left = Math.min(Math.max(GAP, left), window.innerWidth - WIDTH - GAP)
      setBox({ top, left, dir })
    }

    place()
    window.addEventListener('resize', place)
    window.addEventListener('scroll', place, true)
    return () => {
      window.removeEventListener('resize', place)
      window.removeEventListener('scroll', place, true)
    }
  }, [open, text])

  useEffect(() => {
    if (!open) return
    function onPointer(event: MouseEvent) {
      const target = event.target as Node
      if (buttonRef.current?.contains(target) || tipRef.current?.contains(target)) return
      setOpen(false)
    }
    function onKey(event: KeyboardEvent) {
      if (event.key === 'Escape') setOpen(false)
    }
    document.addEventListener('mousedown', onPointer)
    document.addEventListener('keydown', onKey)
    return () => {
      document.removeEventListener('mousedown', onPointer)
      document.removeEventListener('keydown', onKey)
    }
  }, [open])

  if (!text) return null

  return (
    <span className="relative ms-1 inline-flex">
      <button
        ref={buttonRef}
        type="button"
        className="text-[var(--color-muted-foreground)] hover:text-[var(--color-foreground)]"
        aria-label={label}
        aria-expanded={open}
        onClick={() => setOpen((value) => !value)}
      >
        <CircleHelp className="size-3.5" />
      </button>
      {open && createPortal(
        <span
          ref={tipRef}
          dir={box.dir}
          style={{ position: 'fixed', top: box.top, left: box.left, width: WIDTH, zIndex: 50 }}
          className="whitespace-normal rounded-xl border bg-white p-3 text-start text-xs font-normal leading-6 text-[var(--color-foreground)] shadow-lg"
        >
          {text}
        </span>,
        document.body,
      )}
    </span>
  )
}
