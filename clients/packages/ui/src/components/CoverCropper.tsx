import { useCallback, useEffect, useRef, useState, type KeyboardEvent, type PointerEvent } from 'react';
import { cx } from '../cx';

/** A crop in the image's own pixels. */
export interface CropRect {
  x: number;
  y: number;
  width: number;
  height: number;
}

export interface CoverCropperProps {
  /** Object URL or URL of the photo. */
  src: string;
  /** Width / height of the result. Covers are 16:9. */
  aspect?: number;
  /** Where it opens: the part shown until now, each number 0 to 1 of the picture. */
  start?: CropRect | null;
  /** A profile picture: what its circle leaves out is dimmed. */
  round?: boolean;
  onChange: (rect: CropRect, image: HTMLImageElement) => void;
  /** The file is no picture the browser can show. */
  onError?: () => void;
  /** Accessible names (the kit has no strings of its own). */
  label: string;
  zoomLabel: string;
  hint?: string;
  className?: string;
}

const MAX_ZOOM = 4;

/**
 * Interactive cropper: drag (or arrow keys) to move the photo inside a fixed
 * frame, zoom with the slider, a pinch, or +/−. Reports the visible rectangle
 * in the image's own pixels.
 */
export function CoverCropper({ src, aspect = 16 / 9, start, round, onChange, onError, label, zoomLabel, hint, className }: CoverCropperProps) {
  const frame = useRef<HTMLDivElement>(null);
  const img = useRef<HTMLImageElement>(null);
  const [natural, setNatural] = useState<{ w: number; h: number } | null>(null);
  const [box, setBox] = useState<{ w: number; h: number }>({ w: 0, h: 0 });
  const [zoom, setZoom] = useState(1);
  // Centre of the visible area, in image pixels.
  const [center, setCenter] = useState<{ x: number; y: number }>({ x: 0, y: 0 });
  const pointers = useRef(new Map<number, { x: number; y: number }>());
  const pinch = useRef<{ dist: number; zoom: number } | null>(null);

  useEffect(() => {
    const el = frame.current;
    if (!el) return;
    const ro = new ResizeObserver(() => setBox({ w: el.clientWidth, h: el.clientHeight }));
    ro.observe(el);
    return () => ro.disconnect();
  }, []);

  const scale = natural && box.w ? Math.max(box.w / natural.w, box.h / natural.h) * zoom : 1;

  const clamp = useCallback(
    (c: { x: number; y: number }, s: number) => {
      if (!natural || !box.w) return c;
      const halfW = box.w / (2 * s);
      const halfH = box.h / (2 * s);
      return { x: Math.min(Math.max(c.x, halfW), natural.w - halfW), y: Math.min(Math.max(c.y, halfH), natural.h - halfH) };
    },
    [natural, box],
  );

  const c = clamp(center, scale);

  useEffect(() => {
    if (!natural || !box.w || !img.current) return;
    const width = box.w / scale;
    const height = box.h / scale;
    onChange({ x: Math.round(c.x - width / 2), y: Math.round(c.y - height / 2), width: Math.round(width), height: Math.round(height) }, img.current);
    // onChange is a callback prop; reporting on geometry changes only.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [natural, box.w, box.h, scale, c.x, c.y]);

  const move = (dx: number, dy: number) => setCenter(clamp({ x: c.x - dx / scale, y: c.y - dy / scale }, scale));
  const setZoomClamped = (z: number) => setZoom(Math.min(Math.max(z, 1), MAX_ZOOM));

  const onPointerDown = (e: PointerEvent<HTMLDivElement>) => {
    e.currentTarget.setPointerCapture(e.pointerId);
    pointers.current.set(e.pointerId, { x: e.clientX, y: e.clientY });
    if (pointers.current.size === 2) {
      const [a, b] = [...pointers.current.values()];
      pinch.current = { dist: Math.hypot(a!.x - b!.x, a!.y - b!.y), zoom };
    }
  };
  const onPointerMove = (e: PointerEvent<HTMLDivElement>) => {
    const prev = pointers.current.get(e.pointerId);
    if (!prev) return;
    pointers.current.set(e.pointerId, { x: e.clientX, y: e.clientY });
    if (pointers.current.size === 2 && pinch.current) {
      const [a, b] = [...pointers.current.values()];
      setZoomClamped((pinch.current.zoom * Math.hypot(a!.x - b!.x, a!.y - b!.y)) / pinch.current.dist);
    } else if (pointers.current.size === 1) {
      move(e.clientX - prev.x, e.clientY - prev.y);
    }
  };
  const onPointerUp = (e: PointerEvent<HTMLDivElement>) => {
    pointers.current.delete(e.pointerId);
    if (pointers.current.size < 2) pinch.current = null;
  };
  const onKeyDown = (e: KeyboardEvent<HTMLDivElement>) => {
    const step = box.w * 0.05;
    const keys: Record<string, () => void> = {
      ArrowLeft: () => move(step, 0),
      ArrowRight: () => move(-step, 0),
      ArrowUp: () => move(0, step),
      ArrowDown: () => move(0, -step),
      '+': () => setZoomClamped(zoom + 0.1),
      '=': () => setZoomClamped(zoom + 0.1),
      '-': () => setZoomClamped(zoom - 0.1),
    };
    const run = keys[e.key];
    if (run) {
      e.preventDefault();
      run();
    }
  };

  return (
    <div className={cx('flex flex-col gap-3', className)}>
      {/* A draggable picture has no native element: an application region with full key support. */}
      {/* eslint-disable jsx-a11y/no-noninteractive-tabindex, jsx-a11y/no-noninteractive-element-interactions */}
      <div
        ref={frame}
        role="application"
        aria-label={label}
        aria-describedby={hint ? 'cover-cropper-hint' : undefined}
        tabIndex={0}
        onPointerDown={onPointerDown}
        onPointerMove={onPointerMove}
        onPointerUp={onPointerUp}
        onPointerCancel={onPointerUp}
        onKeyDown={onKeyDown}
        className={cx(
          'ch-crop-area relative w-full cursor-grab touch-none overflow-hidden rounded-lg ring-1 ring-border outline-focus select-none focus-visible:outline-2 active:cursor-grabbing',
          round && 'mx-auto max-w-sm',
        )}
        style={{ aspectRatio: aspect }}
      >
        {/* eslint-enable jsx-a11y/no-noninteractive-tabindex, jsx-a11y/no-noninteractive-element-interactions */}
        <img
          ref={img}
          src={src}
          alt=""
          draggable={false}
          onLoad={(e) => {
            const el = e.currentTarget;
            setNatural({ w: el.naturalWidth, h: el.naturalHeight });
            const w = el.naturalWidth;
            const h = el.naturalHeight;
            setCenter(start ? { x: (start.x + start.width / 2) * w, y: (start.y + start.height / 2) * h } : { x: w / 2, y: h / 2 });
            setZoom(start?.width ? Math.min(Math.max(Math.min(w, h * aspect) / (start.width * w), 1), MAX_ZOOM) : 1);
          }}
          onError={onError}
          className="pointer-events-none absolute top-0 left-0 max-w-none origin-top-left"
          style={
            natural
              ? { width: natural.w, height: natural.h, transform: `translate(${box.w / 2 - c.x * scale}px, ${box.h / 2 - c.y * scale}px) scale(${scale})` }
              : { opacity: 0 }
          }
        />
        {round ? (
          <div className="ch-crop-circle pointer-events-none absolute inset-1 rounded-round border-2 border-accent" />
        ) : (
          <div className="pointer-events-none absolute inset-0 rounded-lg ring-1 ring-inset ring-border-strong" />
        )}
      </div>
      <input
        type="range"
        min={1}
        max={MAX_ZOOM}
        step={0.01}
        value={zoom}
        aria-label={zoomLabel}
        onChange={(e) => setZoomClamped(Number(e.target.value))}
        className="w-full accent-accent"
      />
      {hint ? (
        <p id="cover-cropper-hint" className="text-xs text-fg-muted">
          {hint}
        </p>
      ) : null}
    </div>
  );
}

/** Draws the chosen rectangle onto a canvas and returns it as a JPEG (the server makes the final WebP). */
export async function cropToBlob(image: HTMLImageElement, rect: CropRect, width = 1600, height = 900): Promise<Blob> {
  const canvas = document.createElement('canvas');
  canvas.width = width;
  canvas.height = height;
  const ctx = canvas.getContext('2d');
  if (!ctx) throw new Error('Canvas is not available');
  ctx.imageSmoothingQuality = 'high';
  ctx.drawImage(image, rect.x, rect.y, rect.width, rect.height, 0, 0, width, height);
  return new Promise((resolve, reject) => canvas.toBlob((b) => (b ? resolve(b) : reject(new Error('Could not read the photo'))), 'image/jpeg', 0.92));
}

/** The whole picture, no larger than `longest` on its longer side: kept to be framed again. */
export async function wholeToBlob(image: HTMLImageElement, longest = 2400): Promise<Blob> {
  const { naturalWidth: w, naturalHeight: h } = image;
  const k = Math.min(1, longest / Math.max(w, h));
  return cropToBlob(image, { x: 0, y: 0, width: w, height: h }, Math.round(w * k), Math.round(h * k));
}
