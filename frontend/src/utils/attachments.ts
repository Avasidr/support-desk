export const extensions = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'pdf', 'docx', 'xlsx', 'pptx', 'txt', 'log', 'csv']
export const maxBytes = 10 * 1024 * 1024

export function validateFile(file: Pick<File, 'name' | 'size'>) {
  if (file.size < 1 || file.size > maxBytes) return 'El archivo debe tener entre 1 byte y 10 MiB.'
  const filename = /^([\p{L}\p{N}][\p{L}\p{M}\p{N} _()-]*)\.([a-z0-9]+)$/iu.exec(file.name)
  if (!filename || new TextEncoder().encode(file.name).length > 240 || /^(con|prn|aux|nul|com[1-9]|lpt[1-9])$/i.test(filename[1].trim())) {
    return 'Usa un nombre válido con una sola extensión y hasta 240 bytes.'
  }
  if (!extensions.includes(filename[2].toLowerCase())) return 'El formato del archivo no está admitido.'
  return ''
}

export function sizeLabel(bytes: number) {
  if (bytes < 1024) return `${bytes} B`
  const units = bytes < 1024 * 1024 ? 'KiB' : 'MiB'
  const value = bytes / (units === 'KiB' ? 1024 : 1024 * 1024)
  return `${new Intl.NumberFormat('es-ES', { maximumFractionDigits: 1 }).format(value)} ${units}`
}
