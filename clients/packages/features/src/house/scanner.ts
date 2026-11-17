/**
 * Device port for camera QR scanning. The web adapter uses the browser's
 * BarcodeDetector when present and falls back to jsQR on canvas frames. A
 * native shell can swap this file for a plugin without touching screens.
 */
export interface ScannerHandle {
  stop: () => void;
}

type Detector = { detect: (v: CanvasImageSource) => Promise<{ rawValue: string }[]> };
type DetectorCtor = new (opts: { formats: string[] }) => Detector;

export async function startScanner(video: HTMLVideoElement, onCode: (code: string) => void): Promise<ScannerHandle> {
  const stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' }, audio: false });
  video.srcObject = stream;
  video.setAttribute('playsinline', 'true');
  await video.play();

  // Only loaded when the browser has no native QR detector.
  const jsQR = (await import('jsqr')).default;
  const Native = (globalThis as unknown as { BarcodeDetector?: DetectorCtor }).BarcodeDetector;
  const detector = Native ? new Native({ formats: ['qr_code'] }) : null;
  const canvas = document.createElement('canvas');
  const ctx = canvas.getContext('2d', { willReadFrequently: true });
  let alive = true;
  let last = '';

  const tick = async () => {
    if (!alive) return;
    if (video.readyState >= 2) {
      let value: string | null = null;
      if (detector) {
        const found = await detector.detect(video).catch(() => []);
        value = found[0]?.rawValue ?? null;
      } else if (ctx) {
        canvas.width = video.videoWidth;
        canvas.height = video.videoHeight;
        ctx.drawImage(video, 0, 0);
        const img = ctx.getImageData(0, 0, canvas.width, canvas.height);
        value = jsQR(img.data, img.width, img.height)?.data ?? null;
      }
      if (value && value !== last) {
        last = value;
        onCode(value);
      }
    }
    window.setTimeout(() => void tick(), 250);
  };
  void tick();

  return {
    stop: () => {
      alive = false;
      stream.getTracks().forEach((tr) => tr.stop());
      video.srcObject = null;
    },
  };
}
