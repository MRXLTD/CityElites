import { t } from '@collabhub/i18n';
import { Button, CoverCropper, Sheet, cropToBlob, useToast, type CropRect } from '@collabhub/ui';
import { forwardRef, useEffect, useImperativeHandle, useRef, useState } from 'react';
import { errorMessage } from '../errors';

export interface PhotoPickerHandle {
  /** Opens the file chooser. */
  open: () => void;
}

/** What is framed: an invitation's photo (16:9) or a profile picture, shown everywhere as a circle. */
const kinds = {
  cover: { aspect: 16 / 9, width: 1600, height: 900, title: 'photo.frameCover', area: 'photo.coverArea' },
  profile: { aspect: 1, width: 1000, height: 1000, title: 'photo.frameProfile', area: 'photo.profileArea' },
} as const;

/**
 * Choose a photo, then frame it in a sheet: drag, zoom, use it (profile
 * pictures too: user decision 2026-12-24). The crop is drawn on the device (so
 * phone photos keep their orientation) and handed back as a JPEG.
 */
export const PhotoPicker = forwardRef<PhotoPickerHandle, { kind: keyof typeof kinds; onPicked: (file: File) => Promise<unknown>; busy?: boolean }>(
  function PhotoPicker({ kind, onPicked, busy }, ref) {
    const frame = kinds[kind];
    const input = useRef<HTMLInputElement>(null);
    const [src, setSrc] = useState<string | null>(null);
    const crop = useRef<{ rect: CropRect; image: HTMLImageElement } | null>(null);
    const [working, setWorking] = useState(false);
    const toast = useToast();

    useImperativeHandle(ref, () => ({ open: () => input.current?.click() }), []);
    useEffect(() => () => { if (src) URL.revokeObjectURL(src); }, [src]);

    const close = () => {
      crop.current = null;
      setSrc(null);
    };
    const unusable = () => toast.show(t('photo.failed'), 'error');
    const confirm = async () => {
      if (!crop.current) return;
      setWorking(true);
      const blob = await cropToBlob(crop.current.image, crop.current.rect, frame.width, frame.height).catch(() => null);
      if (!blob) unusable();
      else {
        // Refused by the server: its reason, and the framing stays for another try.
        await onPicked(new File([blob], `${kind}.jpg`, { type: 'image/jpeg' })).then(close, (e: unknown) => toast.show(errorMessage(e), 'error'));
      }
      setWorking(false);
    };

    return (
      <>
        <input
          ref={input}
          type="file"
          accept="image/jpeg,image/png,image/webp,image/gif"
          className="sr-only"
          tabIndex={-1}
          aria-hidden="true"
          onChange={(e) => {
            const file = e.target.files?.[0];
            if (file) setSrc(URL.createObjectURL(file));
            e.target.value = '';
          }}
        />
        <Sheet
          open={src !== null}
          onOpenChange={(o) => !o && close()}
          title={t(frame.title)}
          description={t('photo.hint')}
          closeLabel={t('common.close')}
          footer={
            <Button size="lg" disabled={working || busy} onClick={() => void confirm()}>
              {working || busy ? t('photo.uploading') : t('photo.use')}
            </Button>
          }
        >
          {src ? (
            <CoverCropper
              src={src}
              aspect={frame.aspect}
              round={kind === 'profile'}
              label={t(frame.area)}
              zoomLabel={t('photo.zoom')}
              onChange={(rect, image) => {
                crop.current = { rect, image };
              }}
              onError={() => {
                unusable();
                close();
              }}
            />
          ) : null}
        </Sheet>
      </>
    );
  },
);
