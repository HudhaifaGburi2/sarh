// Photos of papers are made smaller on the phone: mobile data is slow and costs the driver.

/** Longest side of a photo sent to us: readable, and light on mobile data. */
const PHOTO_EDGE = 2200;

/** Shrinks a photo on the phone. Anything the browser cannot read is sent as it is. */
export async function shrink(file) {
  try {
    const bitmap = await createImageBitmap(file, { imageOrientation: 'from-image' });
    const scale = Math.min(1, PHOTO_EDGE / Math.max(bitmap.width, bitmap.height));
    const canvas = document.createElement('canvas');
    canvas.width = Math.round(bitmap.width * scale);
    canvas.height = Math.round(bitmap.height * scale);
    canvas.getContext('2d').drawImage(bitmap, 0, 0, canvas.width, canvas.height);
    const blob = await new Promise((resolve) => { canvas.toBlob(resolve, 'image/jpeg', 0.85); });
    return blob && blob.size < file.size ? blob : file;
  } catch {
    return file;
  }
}
