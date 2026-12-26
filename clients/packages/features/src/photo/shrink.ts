import { cropToBlob } from '@collabhub/ui';

/** The longer side of a picture as it is sent: enough to read a screenshot. */
const EDGE = 2000;

/**
 * A photo of the phone's camera or a screenshot, made smaller on the device
 * before it is sent. As it came when the browser cannot read it: then the
 * server says what it thinks of it.
 */
export async function shrink(file: File): Promise<File> {
  const src = URL.createObjectURL(file);
  try {
    const image = new Image();
    image.src = src;
    await image.decode();
    const [w, h] = [image.naturalWidth, image.naturalHeight];
    const scale = Math.min(1, EDGE / Math.max(w, h));
    const blob = await cropToBlob(image, { x: 0, y: 0, width: w, height: h }, Math.round(w * scale), Math.round(h * scale));
    return blob.size < file.size || scale < 1 ? new File([blob], `${file.name.replace(/\.[^.]*$/, '') || 'photo'}.jpg`, { type: 'image/jpeg' }) : file;
  } catch {
    return file;
  } finally {
    URL.revokeObjectURL(src);
  }
}
