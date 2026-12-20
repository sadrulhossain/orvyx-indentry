import qrcode from 'qrcode-generator'
import { useMemo } from 'react'

// Encode as UTF-8, so Bangla and other scripts scan correctly.
qrcode.stringToBytes = (text) => Array.from(new TextEncoder().encode(text))

/** The code as an SVG path, one square per dark module, with the 4-module quiet zone scanners need. */
export function qrPath(value: string): { path: string; size: number } {
  const qr = qrcode(0, 'M')
  qr.addData(value)
  qr.make()
  const count = qr.getModuleCount()
  let path = ''
  for (let row = 0; row < count; row++) {
    for (let col = 0; col < count; col++) if (qr.isDark(row, col)) path += `M${col + 4} ${row + 4}h1v1h-1z`
  }

  return { path, size: count + 8 }
}

/** Always black on white, whatever the theme. */
export function QrCode({ value, className = 'size-24' }: { value: string; className?: string }) {
  const { path, size } = useMemo(() => qrPath(value), [value])

  return (
    <svg role="img" aria-label={`QR code: ${value}`} viewBox={`0 0 ${size} ${size}`} shapeRendering="crispEdges" className={className}>
      <rect width={size} height={size} fill="#fff" />
      <path d={path} fill="#000" />
    </svg>
  )
}
