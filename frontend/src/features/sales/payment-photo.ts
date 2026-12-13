export async function preparePaymentPhoto(file: File): Promise<File> {
  if (
    !['image/jpeg', 'image/png', 'image/webp'].includes(file.type) ||
    file.size > 20 * 1024 * 1024
  )
    throw new Error('Selecciona una imagen JPEG, PNG o WebP de hasta 20 MiB.')
  const url = URL.createObjectURL(file)
  try {
    const image = new Image()
    image.src = url
    await image.decode()
    if (image.naturalWidth * image.naturalHeight > 64000000)
      throw new Error('La fotografia es demasiado grande.')
    const scale = Math.min(1, 2400 / Math.max(image.naturalWidth, image.naturalHeight))
    const canvas = document.createElement('canvas')
    canvas.width = Math.max(1, Math.round(image.naturalWidth * scale))
    canvas.height = Math.max(1, Math.round(image.naturalHeight * scale))
    const ctx = canvas.getContext('2d')
    if (!ctx) throw new Error('No se pudo preparar la foto.')
    ctx.fillStyle = '#ffffff'
    ctx.fillRect(0, 0, canvas.width, canvas.height)
    ctx.drawImage(image, 0, 0, canvas.width, canvas.height)
    for (const quality of [0.88, 0.72, 0.55]) {
      const blob = await new Promise<Blob | null>((resolve) =>
        canvas.toBlob(resolve, 'image/jpeg', quality),
      )
      if (blob && blob.size <= 2 * 1024 * 1024)
        return new File([blob], 'comprobante.jpg', { type: 'image/jpeg' })
    }
    throw new Error(
      'La imagen sigue siendo muy pesada. Toma una fotografia mas cercana del comprobante.',
    )
  } finally {
    URL.revokeObjectURL(url)
  }
}
