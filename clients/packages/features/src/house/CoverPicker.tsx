import { t } from '@collabhub/i18n';
import { Button, CoverCropper, Sheet, cropToBlob, useToast, type CropRect } from '@collabhub/ui';
import { forwardRef, useEffect, useImperativeHandle, useRef, useState } from 'react';

export interface CoverPickerHandle {
  /** Opens the file chooser. */
  open: () => void;
}

/**
 * Choose a photo, then frame it 16:9 in a sheet. The crop is drawn on the
 * device (so phone photos keep their orientation) and handed back as a JPEG.
 */
export const CoverPicker = forwardRef<CoverPickerHandle, { onCropped: (file: File) => Promise<unknown> | void; busy?: boolean }>(function CoverPicker({ onCropped, busy }, ref) {
  const input = useRef<HTMLInputElement>(null);
  const [src, setSrc] = useState<string | null>(null);
  const crop = useRef<{ rect: CropRect; image: HTMLImageElement } | null>(null);
  const [working, setWorking] = useState(false);
  const toast = useToast();

  useImperativeHandle(ref, () => ({ open: () => input.current?.click() }), []);
  useEffect(() => () => { if (src) URL.revokeObjectURL(src); }, [src]);

  const close = () => setSrc(null);
  const confirm = async () => {
    if (!crop.current) return;
    setWorking(true);
    try {
      const blob = await cropToBlob(crop.current.image, crop.current.rect);
      await onCropped(new File([blob], 'cover.jpg', { type: 'image/jpeg' }));
      close();
    } catch {
      toast.show(t('builder.coverFailed'), 'error');
    } finally {
      setWorking(false);
    }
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
        title={t('builder.frameCover')}
        description={t('builder.frameCoverHint')}
        closeLabel={t('common.close')}
        footer={
          <Button size="lg" disabled={working || busy} onClick={() => void confirm()}>
            {working || busy ? t('builder.uploading') : t('builder.useCover')}
          </Button>
        }
      >
        {src ? (
          <CoverCropper
            src={src}
            label={t('builder.cropArea')}
            zoomLabel={t('builder.zoom')}
            onChange={(rect, image) => {
              crop.current = { rect, image };
            }}
          />
        ) : null}
      </Sheet>
    </>
  );
});
