import QRCode from 'qrcode';
import { useMemo } from 'react';
import { cx } from '../cx';

export interface QrCodeProps {
  value: string;
  /** Accessible name; the code itself is not readable by screen readers. */
  label: string;
  /** Error correction: M (default) or L, which draws fewer, larger modules. */
  level?: 'L' | 'M';
  /** No paper behind it: drawn in the current text colour on whatever it sits on. */
  bare?: boolean;
  className?: string;
}

/**
 * A QR code drawn as one SVG path. Colours come from the fixed `qr-ink` and
 * `qr-paper` tokens, which stay dark-on-light in every theme so cameras can read it.
 */
export function QrCode({ value, label, level = 'M', bare, className }: QrCodeProps) {
  const { size, path } = useMemo(() => {
    const qr = QRCode.create(value, { errorCorrectionLevel: level });
    const n = qr.modules.size;
    const data = qr.modules.data as unknown as ArrayLike<number>;
    let d = '';
    for (let y = 0; y < n; y++) {
      for (let x = 0; x < n; x++) {
        if (data[y * n + x]) d += `M${x + 1} ${y + 1}h1v1h-1z`;
      }
    }
    return { size: n, path: d };
  }, [value, level]);

  return (
    <svg
      role="img"
      aria-label={label}
      viewBox={`0 0 ${size + 2} ${size + 2}`}
      shapeRendering="crispEdges"
      className={cx(!bare && 'bg-qr-paper text-qr-ink', className)}
    >
      <path d={path} fill="currentColor" />
    </svg>
  );
}
