const MAX_SIDE = 1800;

/**
 * Phone screenshots and photos can be several MB. Shrink them before sending
 * so they upload quickly; the text in them stays readable.
 */
export async function compressImage(file) {
  if (file.size < 400 * 1024 && /^image\/(png|jpeg)$/.test(file.type)) return file;

  try {
    const url = URL.createObjectURL(file);
    const image = new Image();
    image.src = url;
    await image.decode();

    const scale = Math.min(1, MAX_SIDE / Math.max(image.naturalWidth, image.naturalHeight));
    const canvas = document.createElement("canvas");
    canvas.width = Math.round(image.naturalWidth * scale);
    canvas.height = Math.round(image.naturalHeight * scale);
    const context = canvas.getContext("2d");
    context.fillStyle = "#fff"; // JPEG has no transparency
    context.fillRect(0, 0, canvas.width, canvas.height);
    context.drawImage(image, 0, 0, canvas.width, canvas.height);
    URL.revokeObjectURL(url);

    const blob = await new Promise((resolve) => canvas.toBlob(resolve, "image/jpeg", 0.85));
    if (blob && (blob.size < file.size || !/^image\/(png|jpeg)$/.test(file.type))) {
      return new File([blob], "screenshot.jpg", { type: "image/jpeg" });
    }
  } catch {
    // Not a picture this browser can open; the check below decides.
  }

  if (!/^image\/(png|jpeg)$/.test(file.type)) throw new Error("Please choose a JPG or PNG picture.");
  return file;
}
