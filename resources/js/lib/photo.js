/** Phone photos are often 3 to 8 MB. Make them smaller before sending, but keep an ID card readable. */
export async function shrinkPhoto(file, longest = 1800) {
    if (!file?.type.startsWith('image/') || file.size < 500_000) return file;

    try {
        const image = await createImageBitmap(file);
        const scale = Math.min(1, longest / Math.max(image.width, image.height));
        const canvas = document.createElement('canvas');
        canvas.width = Math.round(image.width * scale);
        canvas.height = Math.round(image.height * scale);
        canvas.getContext('2d').drawImage(image, 0, 0, canvas.width, canvas.height);
        const blob = await new Promise((done) => canvas.toBlob(done, 'image/jpeg', 0.85));

        return blob && blob.size < file.size ? new File([blob], 'photo.jpg', { type: 'image/jpeg' }) : file;
    } catch {
        return file; // The server still checks it.
    }
}
